<?php

namespace App\Domain\Notifications\Managers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationContent;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Reports\BranchReports;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * The managers' end-of-day numbers per branch: orders, revenue, average time
 * to accept, average prep time and cancellations.
 *
 * Sent once a day per branch at notifications.daily_summary_time in the
 * branch's own timezone (notifications:daily-summaries runs every minute and
 * catches up later that day if the scheduler was down). A time from noon on
 * covers that same day; an earlier time (a morning recap) covers yesterday.
 *
 * Restaurant-app push contract: data {type: 'manager.summary', branch_id, date}
 * plus a notification block. WhatsApp template `daily_summary`:
 * {{1}} branch, {{2}} date, {{3}} orders, {{4}} revenue, {{5}} cancellations.
 *
 * The e-mail button and the WhatsApp text link to the Reports page filtered
 * to that branch and day (reportUrl). The push contract is unchanged.
 */
final class DailySummary
{
    public const EVENT = 'manager.summary';

    public const TEMPLATE = 'daily_summary';

    public const PUSH_TYPE = 'manager.summary';

    public function __construct(
        private readonly NotificationRouter $router,
        private readonly BranchManagers $managers,
        private readonly BranchReports $reports,
        private readonly SettingsService $settings,
    ) {}

    /** @return int branches summarised */
    public function sweep(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;

        Branch::withoutGlobalScopes()->where('is_active', true)->orderBy('id')->each(function (Branch $branch) use ($now, &$sent) {
            $date = $this->dueDate($branch, $now);
            if ($date !== null && $this->send($branch, $date) > 0) {
                $sent++;
            }
        });

        return $sent;
    }

    /** The date to summarise now, or null when not due (too early, off, or already sent today). */
    public function dueDate(Branch $branch, CarbonImmutable $now): ?string
    {
        $scope = $branch->settingScope();
        if (! (bool) $this->settings->get('notifications.daily_summary', $scope, true)) {
            return null;
        }

        $time = (string) $this->settings->get('notifications.daily_summary_time', $scope, '23:30');
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            $time = '23:30';
        }

        $local = $now->setTimezone($branch->timezone);
        if ($local->format('H:i') < $time) {
            return null;
        }

        $dayStart = $local->startOfDay();
        $already = NotificationLog::query()
            ->where('event', self::EVENT)
            ->where('branch_id', $branch->id)
            ->where('created_at', '>=', $dayStart->utc())
            ->exists();
        if ($already) {
            return null;
        }

        return ($time >= '12:00' ? $local : $local->subDay())->toDateString();
    }

    /**
     * @return array{orders: int, completed: int, revenue: int, cancelled: int, avg_accept_seconds: int|null, avg_prep_min: float, currency: string}
     */
    public function figures(Branch $branch, string $date): array
    {
        $kpis = $this->reports->kpis($branch, $date);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $branch->timezone) ?: CarbonImmutable::now($branch->timezone)->startOfDay();

        $waits = Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $start->addDay()->utc())
            ->whereNotNull('accepted_at')
            ->get(['id', 'created_at', 'pending_since', 'accepted_at'])
            ->map(fn (Order $o) => max(0, (int) ($o->pending_since ?? $o->created_at)->diffInSeconds($o->accepted_at)));

        return [
            'orders' => (int) $kpis['orders'],
            'completed' => (int) $kpis['completed'],
            'revenue' => (int) $kpis['revenue'],
            'cancelled' => (int) $kpis['cancelled'],
            'avg_accept_seconds' => $waits->isEmpty() ? null : (int) round((float) $waits->avg()),
            'avg_prep_min' => (float) $kpis['avg_prep_min'],
            'currency' => (string) $kpis['currency'],
        ];
    }

    /** @return int managers reached */
    public function send(Branch $branch, string $date): int
    {
        $managers = $this->managers->for($branch);
        if ($managers->isEmpty()) {
            return 0;
        }

        $notification = $this->notification($branch, $date, $this->figures($branch, $date));
        $reached = 0;
        foreach ($managers as $manager) {
            if ($this->router->route($notification, Recipient::staff($manager))->reached()) {
                $reached++;
            }
        }

        return $reached;
    }

    /**
     * @param  array{orders: int, completed: int, revenue: int, cancelled: int, avg_accept_seconds: int|null, avg_prep_min: float, currency: string}  $figures
     */
    public function notification(Branch $branch, string $date, array $figures): Notification
    {
        $url = self::reportUrl($branch, $date);
        $content = function (string $locale) use ($branch, $date, $figures, $url): NotificationContent {
            $revenue = trim($figures['currency'].' '.number_format($figures['revenue'] / 100, 2, '.', ','));
            $replace = [
                'branch' => $branch->localized('name', $locale),
                'date' => $date,
                'orders' => $figures['orders'],
                'completed' => $figures['completed'],
                'revenue' => $revenue,
                'cancelled' => $figures['cancelled'],
            ];
            $title = __('notifications.manager.summary_title', $replace, $locale);
            $body = __('notifications.manager.summary_body', $replace, $locale);
            $lines = [
                __('notifications.manager.summary_lines.orders', $replace, $locale),
                __('notifications.manager.summary_lines.revenue', $replace, $locale),
                __('notifications.manager.summary_lines.accept', ['value' => $this->acceptTime($figures['avg_accept_seconds'], $locale)], $locale),
                __('notifications.manager.summary_lines.prep', ['value' => $figures['avg_prep_min'] > 0
                    ? __('notifications.manager.minutes', ['value' => rtrim(rtrim(number_format($figures['avg_prep_min'], 1, '.', ''), '0'), '.')], $locale)
                    : __('notifications.manager.none', [], $locale)], $locale),
                __('notifications.manager.summary_lines.cancelled', $replace, $locale),
            ];

            return new NotificationContent(
                title: $title,
                body: $body,
                whatsappText: $title."\n".implode("\n", $lines)."\n".$url,
                templateParams: [$replace['branch'], $date, (string) $figures['orders'], $revenue, (string) $figures['cancelled']],
                mailLines: $lines,
                actionUrl: $url,
                actionLabel: __('notifications.manager.report_action', [], $locale),
            );
        };

        return new Notification(
            event: self::EVENT,
            kind: NotificationKind::DailySummary,
            app: ClientApp::Restaurant,
            inApp: false,
            urgent: true,
            pushData: [
                'type' => self::PUSH_TYPE,
                'branch_id' => (string) $branch->id,
                'date' => $date,
            ],
            content: $content,
            collapseKey: 'summary-'.$branch->id,
            whatsappTemplate: self::TEMPLATE,
            companyId: $branch->company_id,
            brandId: $branch->brand_id,
            branchId: $branch->id,
            meta: ['date' => $date, 'figures' => $figures, 'report_url' => $url],
        );
    }

    /** The Reports page for one branch and one local day (hour by hour). */
    public static function reportUrl(Branch $branch, string $date): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/reports?'.http_build_query([
            'report' => 'sales_hour', 'from' => $date, 'to' => $date, 'branch' => $branch->id,
        ]);
    }

    private function acceptTime(?int $seconds, string $locale): string
    {
        return match (true) {
            $seconds === null => __('notifications.manager.none', [], $locale),
            $seconds < 120 => __('notifications.manager.seconds', ['value' => $seconds], $locale),
            default => __('notifications.manager.minutes', ['value' => (int) round($seconds / 60)], $locale),
        };
    }
}
