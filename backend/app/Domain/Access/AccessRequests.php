<?php

namespace App\Domain\Access;

use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branding\BranchLook;
use App\Domain\Identity\Enums\Role;
use App\Domain\Menu\BranchMenus;
use App\Domain\Tenancy\TenantContext;
use App\Filament\Resources\AccessRequests\AccessRequestResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff ask their company's HQ; HQ approves or declines with a note. Both
 * sides hear about it in the admin bell.
 */
final class AccessRequests
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function submit(
        User $user,
        RequestType $type,
        string $subject,
        ?string $message = null,
        ?string $capability = null,
        ?int $branchId = null,
        ?int $brandId = null,
        ?array $payload = null,
    ): AccessRequest {
        if ($user->company_id === null || ! $user->hasAnyRole(Role::panelRoles())) {
            throw new AuthorizationException;
        }
        if ($capability !== null && ! (Capabilities::find($capability)->requestable ?? false)) {
            throw ValidationException::withMessages(['capability' => __('admin_access.errors.capability')]);
        }

        if ($branchId !== null) {
            $branch = $this->tenant->canAccessBranch($branchId)
                ? Branch::query()->whereKey($branchId)->first()
                : null;
            if ($branch === null) {
                throw ValidationException::withMessages(['branch_id' => __('admin_access.errors.scope')]);
            }
            $brandId = $branch->brand_id;
        } elseif ($brandId !== null && ! $this->tenant->canAccessBrand($brandId)) {
            throw ValidationException::withMessages(['brand_id' => __('admin_access.errors.scope')]);
        }

        $subject = trim($subject);
        if ($subject === '') {
            throw ValidationException::withMessages(['subject' => __('admin_access.errors.subject')]);
        }

        $request = AccessRequest::query()->create([
            'company_id' => $user->company_id,
            'brand_id' => $brandId,
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'type' => $type,
            'capability' => $capability,
            'subject' => mb_substr($subject, 0, 160),
            'message' => $message === null || trim($message) === '' ? null : trim($message),
            'payload' => $payload,
            'status' => RequestStatus::Pending,
        ]);

        $this->tellHq($request);

        return $request;
    }

    public function approve(User $hq, AccessRequest $request, ?string $note = null): AccessRequest
    {
        return $this->decide($hq, $request, RequestStatus::Approved, $note);
    }

    public function decline(User $hq, AccessRequest $request, ?string $note = null): AccessRequest
    {
        return $this->decide($hq, $request, RequestStatus::Declined, $note);
    }

    public function withdraw(User $user, AccessRequest $request): AccessRequest
    {
        if (! self::canWithdraw($user, $request)) {
            throw new AuthorizationException;
        }
        $request->update(['status' => RequestStatus::Withdrawn]);
        $this->settle($request);

        return $request;
    }

    public static function canDecide(?User $user, AccessRequest $request): bool
    {
        return $user !== null
            && $request->isPending()
            && $user->hasRole(Role::HqAdmin->value)
            && $user->company_id === $request->company_id;
    }

    public static function canWithdraw(?User $user, AccessRequest $request): bool
    {
        return $user !== null && $request->isPending() && $request->user_id === $user->id;
    }

    /**
     * HQ sees its company's requests; everyone else their own.
     *
     * @return Builder<AccessRequest>
     */
    public static function visibleTo(?User $user): Builder
    {
        $query = AccessRequest::query();
        if ($user === null || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole(Role::HqAdmin->value)
            ? $query->where('company_id', $user->company_id)
            : $query->where('user_id', $user->id);
    }

    public static function pendingCount(?User $user): int
    {
        return self::visibleTo($user)->where('status', RequestStatus::Pending->value)->count();
    }

    private function decide(User $hq, AccessRequest $request, RequestStatus $status, ?string $note): AccessRequest
    {
        if (! self::canDecide($hq, $request)) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($hq, $request, $status, $note): void {
            $request->update([
                'status' => $status,
                'decided_by' => $hq->id,
                'decided_at' => CarbonImmutable::now(),
                'decision_note' => $note === null || trim($note) === '' ? null : trim($note),
            ]);
            $this->settle($request);
        });

        $this->tellRequester($request);

        return $request;
    }

    /**
     * A request that carries a change applies it when approved, and drops
     * what was uploaded for it when declined or withdrawn.
     */
    private function settle(AccessRequest $request): void
    {
        if ($request->type === RequestType::OwnMenu && $request->status === RequestStatus::Approved) {
            $branch = Branch::query()->withoutGlobalScopes()->find($request->branch_id);
            if ($branch !== null) {
                app(BranchMenus::class)->separate($branch);
            }

            return;
        }
        if ($request->type !== RequestType::BranchLook) {
            return;
        }
        $look = app(BranchLook::class);
        $request->status === RequestStatus::Approved ? $look->apply($request) : $look->discard($request);
    }

    private function tellHq(AccessRequest $request): void
    {
        $request->loadMissing('requester');
        $admins = User::query()
            ->where('company_id', $request->company_id)
            ->where('is_active', true)
            ->whereKeyNot($request->user_id)
            ->role(Role::HqAdmin->value)
            ->get();

        foreach ($admins as $admin) {
            $locale = $admin->locale ?: app()->getLocale();
            Notification::make()
                ->title(__('admin_access.notify.new_title', ['name' => $request->requester->name], $locale))
                ->body($request->subject)
                ->icon('heroicon-o-inbox-arrow-down')
                ->iconColor('warning')
                ->actions([
                    Action::make('open')
                        ->label(__('admin_access.notify.open', [], $locale))
                        ->url(AccessRequestResource::getUrl('index')),
                ])
                ->sendToDatabase($admin);
        }
    }

    private function tellRequester(AccessRequest $request): void
    {
        $request->loadMissing('requester');
        $requester = $request->requester;
        $locale = $requester->locale ?: app()->getLocale();
        $approved = $request->status === RequestStatus::Approved;

        Notification::make()
            ->title(__($approved ? 'admin_access.notify.approved_title' : 'admin_access.notify.declined_title', ['subject' => $request->subject], $locale))
            ->body($request->decision_note)
            ->icon($approved ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
            ->iconColor($approved ? 'success' : 'danger')
            ->actions([
                Action::make('open')
                    ->label(__('admin_access.notify.open', [], $locale))
                    ->url(AccessRequestResource::getUrl('index')),
            ])
            ->sendToDatabase($requester);
    }
}
