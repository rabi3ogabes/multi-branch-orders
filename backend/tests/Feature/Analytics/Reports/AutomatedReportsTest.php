<?php

use App\Domain\Analytics\Automated\AutomatedReports;
use App\Domain\Analytics\Automated\ReportMail;
use App\Domain\Analytics\Automated\ReportRun;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Managers\DailySummary;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-14 04:00:00');
    $this->kit = $kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    FakeWhatsApp::install($this->app);
    Mail::fake();

    $this->brandManager = User::factory()->staff(Role::BrandManager, $kit->company->id)->create(['locale' => 'en'])->refresh();
    $this->brandManager->managedBrands()->attach($kit->brand);
    Device::query()->create(['user_id' => $this->brandManager->id, 'fcm_token' => 'bm-phone', 'platform' => 'ios', 'app' => 'restaurant', 'locale' => 'en']);

    $inactive = User::factory()->staff(Role::BrandManager, $kit->company->id)->create(['is_active' => false]);
    $inactive->managedBrands()->attach($kit->brand);
    $kit->manager($kit->north); // branch managers get the daily summary, not the weekly report

    $this->pizza = Brand::factory()->for($kit->company)->create(['slug' => 'pizza', 'name_en' => 'Pizza Palace']);
    Branch::factory()->for($this->pizza)->create(['slug' => 'east']);
    $this->pizzaManager = User::factory()->staff(Role::BrandManager, $kit->company->id)->create(['locale' => 'ar'])->refresh();
    $this->pizzaManager->managedBrands()->attach($this->pizza);

    $this->hq = User::factory()->staff(Role::HqAdmin, $kit->company->id)->create(['locale' => 'en'])->refresh();

    // Last week (7–13 Dec) and the week before, for the comparison.
    $at = fn (string $utc) => CarbonImmutable::parse($utc, 'UTC');
    $kit->order($kit->north, ['total' => 6000, 'subtotal' => 6000, 'created_at' => $at('2026-12-08 12:00'), 'promised_at' => $at('2026-12-08 13:00'), 'delivered_at' => $at('2026-12-08 12:50')]);
    $kit->order($kit->south, ['total' => 4000, 'subtotal' => 4000, 'created_at' => $at('2026-12-10 12:00')]);
    $kit->order($kit->north, ['status' => 'cancelled_by_customer', 'total' => 2500, 'created_at' => $at('2026-12-11 12:00')]);
    $kit->order($kit->north, ['total' => 5000, 'subtotal' => 5000, 'created_at' => $at('2026-12-02 12:00')]);
    $kit->order($kit->north, ['total' => 8000, 'subtotal' => 8000, 'created_at' => $at('2026-11-20 12:00')]);

    $this->reports = app(AutomatedReports::class);
    $this->sheets = function (ReportMail $mail): array {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        file_put_contents($path, (string) $mail->xlsx);
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            $sheets[$sheet->getName()] = $rows;
        }
        $reader->close();
        @unlink($path);

        return $sheets;
    };
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('sends each brand manager last week’s report on Monday at 08:00 brand time, once', function () {
    // 07:59 in Riyadh.
    expect($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-14 04:59:00')))->toBe(0);

    CarbonImmutable::setTestNow('2026-12-14 05:00:00');
    $this->artisan('reports:send')->assertSuccessful();

    $runs = ReportRun::query()->where('kind', 'weekly')->orderBy('id')->get();
    expect($runs->pluck('user_id')->all())->toBe([$this->brandManager->id, $this->pizzaManager->id])
        ->and($runs->pluck('period')->unique()->all())->toBe(['2026-12-07'])
        ->and($runs[0]->channel)->toBe('push')
        ->and($runs[0]->emailed)->toBeTrue()
        ->and($runs[0]->sent_at)->not->toBeNull()
        ->and($runs[0]->meta)->toMatchArray(['orders' => 3, 'delivered' => 2, 'revenue' => 10000, 'previous_revenue' => 5000, 'cancelled' => 1, 'on_time' => 100.0]);

    $push = $this->push->ofType('reports.weekly');
    expect($push)->toHaveCount(1)
        ->and($push[0]['tokens'])->toBe(['bm-phone'])
        ->and($push[0]['message']->notification?->title)->toBe($this->kit->brand->name_en.' · week of 2026-12-07')
        ->and($push[0]['message']->notification?->body)->toBe('3 orders · SAR 100.00 · +100% vs last week');

    // The same run also sends HQ November's monthly report (due since the 1st).
    $weekly = fn () => Mail::sent(ReportMail::class, fn (ReportMail $mail) => str_starts_with($mail->digest->fileName, 'weekly-report_'))->count();
    expect($weekly())->toBe(2)
        ->and(ReportRun::query()->where('kind', 'monthly')->pluck('user_id')->all())->toBe([$this->hq->id]);
    Mail::assertSent(ReportMail::class, function (ReportMail $mail) {
        if (! $mail->hasTo($this->brandManager->email)) {
            return false;
        }
        $sheets = ($this->sheets)($mail);
        $branches = collect($sheets['Sales by branch'])->keyBy(0);

        return count($mail->attachments()) === 1
            && $mail->digest->fileName === 'weekly-report_burger-house_2026-12-07.xlsx'
            && array_keys($sheets) === ['Summary', 'Sales by branch', 'Product mix', 'Cancellation reasons', 'Delivery time breakdown', 'About']
            && (float) $branches[$this->kit->north->name_en][5] === 60.0
            && (float) $branches['Total'][5] === 100.0
            && str_contains($mail->digest->url, '/admin/reports?report=sales_branch&from=2026-12-07&to=2026-12-13&brand='.$this->kit->brand->id);
    });
    // The Arabic manager reads Arabic.
    Mail::assertSent(ReportMail::class, fn (ReportMail $mail) => $mail->hasTo($this->pizzaManager->email)
        && str_contains($mail->digest->title, 'أسبوع') && array_key_exists('الملخص', ($this->sheets)($mail)));

    expect(NotificationLog::query()->where('event', 'reports.weekly')->where('channel', 'email')->where('status', 'sent')->count())->toBe(2);

    // Idempotent: later that day and later that week, nothing more.
    expect($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-14 09:00:00')))->toBe(0)
        ->and($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-17 09:00:00')))->toBe(0)
        ->and($weekly())->toBe(2);

    // The next Monday covers the next week.
    expect($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-21 05:00:00')))->toBe(2)
        ->and(ReportRun::query()->where('period', '2026-12-14')->count())->toBe(2);
});

it('catches up later in the week when the Monday run was missed', function () {
    expect($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-16 10:00:00')))->toBe(2)
        ->and(ReportRun::query()->pluck('period')->unique()->all())->toBe(['2026-12-07']);
});

it('follows the brand’s timezone, time and switch', function () {
    $settings = app(SettingsService::class);
    $settings->set('reports.weekly_time', '10:30', SettingLevel::Brand, $this->kit->brand->id);
    $settings->set('reports.weekly_enabled', false, SettingLevel::Brand, $this->pizza->id);
    $this->kit->north->forceFill(['timezone' => 'Asia/Dubai'])->save(); // the brand's first branch: UTC+4

    // 10:29 in Dubai.
    expect($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-14 06:29:00')))->toBe(0)
        ->and($this->reports->sweepWeekly(CarbonImmutable::parse('2026-12-14 06:30:00')))->toBe(1)
        ->and(ReportRun::query()->sole()->user_id)->toBe($this->brandManager->id);
});

it('sends HQ the monthly report on the 1st at 09:00 company time, once', function () {
    expect($this->reports->sweepMonthly(CarbonImmutable::parse('2026-12-01 05:59:00')))->toBe(0);

    CarbonImmutable::setTestNow('2026-12-01 06:00:00');
    $sent = $this->reports->sweep();
    expect($sent['monthly'])->toBe(1);

    $run = ReportRun::query()->where('kind', 'monthly')->sole();
    expect($run->user_id)->toBe($this->hq->id)
        ->and($run->period)->toBe('2026-11')
        ->and($run->scope_key)->toBe('company:'.$this->kit->company->id)
        ->and($run->channel)->toBeNull() // no app, no WhatsApp: e-mail only
        ->and($run->emailed)->toBeTrue()
        ->and($run->meta)->toMatchArray(['revenue' => 8000, 'orders' => 1]);

    Mail::assertSent(ReportMail::class, function (ReportMail $mail) {
        $sheets = ($this->sheets)($mail);

        return $mail->hasTo($this->hq->email)
            && $mail->digest->title === $this->kit->company->name.' · 2026-11'
            && array_keys($sheets) === ['Summary', 'Success KPIs', 'Sales by brand', 'Customer cohorts & retention', 'Campaign ROI', 'About']
            && collect($sheets['Sales by brand'])->contains(fn (array $row) => $row[0] === 'Pizza Palace');
    });
    Mail::assertNotSent(ReportMail::class, fn (ReportMail $mail) => $mail->hasTo($this->brandManager->email)
        && str_starts_with($mail->digest->fileName, 'monthly-report_'));

    expect($this->reports->sweepMonthly(CarbonImmutable::parse('2026-12-15 06:00:00')))->toBe(0)
        ->and($this->reports->sweepMonthly(CarbonImmutable::parse('2027-01-01 06:00:00')))->toBe(1)
        ->and(ReportRun::query()->where('kind', 'monthly')->orderBy('id')->pluck('period')->all())->toBe(['2026-11', '2026-12']);
});

it('leaves the attachment out when reports.attach_xlsx is off', function () {
    app(SettingsService::class)->set('reports.attach_xlsx', false, SettingLevel::Company, $this->kit->company->id);
    $this->reports->sweepMonthly(CarbonImmutable::parse('2026-12-01 06:00:00'));

    Mail::assertSent(ReportMail::class, fn (ReportMail $mail) => $mail->xlsx === null && $mail->attachments() === []);
});

it('runs every five minutes from the scheduler', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'reports:send'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('*/5 * * * *');
});

it('links the daily branch summary to that branch’s day on the reports page', function () {
    $summary = app(DailySummary::class);
    $figures = $summary->figures($this->kit->north, '2026-12-13');
    $content = $summary->notification($this->kit->north, '2026-12-13', $figures)->content('en');
    $url = 'http://localhost/admin/reports?report=sales_hour&from=2026-12-13&to=2026-12-13&branch='.$this->kit->north->id;

    expect(DailySummary::reportUrl($this->kit->north, '2026-12-13'))->toBe(rtrim((string) config('app.url'), '/').'/admin/reports?report=sales_hour&from=2026-12-13&to=2026-12-13&branch='.$this->kit->north->id)
        ->and($content->actionUrl)->toBe(DailySummary::reportUrl($this->kit->north, '2026-12-13'))
        ->and($content->whatsappText)->toEndWith(DailySummary::reportUrl($this->kit->north, '2026-12-13'))
        ->and($url)->toContain('branch=');

    // The link opens the branch's day for its manager.
    $manager = User::query()->whereHas('branches', fn ($q) => $q->whereKey($this->kit->north->id))->where('type', 'staff')
        ->get()->first(fn (User $u) => $u->hasRole(Role::BranchManager->value));
    $path = parse_url(DailySummary::reportUrl($this->kit->north, '2026-12-13'));
    $this->actingAs($manager)->get(($path['path'] ?? '').'?'.($path['query'] ?? ''))->assertOk()->assertSee('2026-12-13');
});
