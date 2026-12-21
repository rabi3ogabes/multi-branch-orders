<?php

namespace App\Domain\Identity\Impersonation;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\AuditLog;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use LogicException;

/**
 * "Sign in as": an HQ admin sees the admin exactly as a brand or branch
 * manager of their own company sees it, then comes back in one click.
 *
 * The session remembers who the HQ admin is; the guard is signed in as the
 * manager. Nothing else changes: no token, no package, no second guard.
 * Rules: only HQ admins start it, never on another HQ admin, never across
 * companies, never while already viewing as someone. Every start and stop
 * goes to the audit log.
 */
final class Impersonation
{
    public const SESSION_KEY = 'impersonation.impersonator_id';

    public const STARTED_AT_KEY = 'impersonation.started_at';

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Session $session,
        private readonly Request $request,
        private readonly TenantContext $tenants,
    ) {}

    /** Whether this session is an HQ admin viewing as someone else. */
    public function isActive(): bool
    {
        return $this->session->has(self::SESSION_KEY);
    }

    /** The HQ admin behind this session, while viewing as someone else. */
    public function impersonator(): ?User
    {
        $id = $this->session->get(self::SESSION_KEY);

        return is_int($id) ? User::query()->find($id) : null;
    }

    /** Whether $actor may sign in as $target right now. */
    public function canImpersonate(?User $actor, User $target): bool
    {
        if ($actor === null || $this->isActive()) {
            return false;
        }

        return $actor->is_active
            && $actor->isHqAdmin()
            && $actor->company_id !== null
            && ! $actor->is($target)
            && $target->is_active
            && $target->type === UserType::Staff
            && $target->company_id === $actor->company_id
            && ! $target->isHqAdmin()
            && $target->hasAnyRole(self::targetRoles());
    }

    /**
     * Signs the session in as $target, remembering $actor.
     *
     * @throws AuthorizationException when the rules above say no
     */
    public function start(User $actor, User $target): void
    {
        if (! $this->canImpersonate($actor, $target)) {
            throw new AuthorizationException(__('admin_impersonation.not_allowed'));
        }

        $this->guard()->login($target);
        $this->session->put(self::SESSION_KEY, $actor->id);
        $this->session->put(self::STARTED_AT_KEY, now()->toIso8601String());
        $this->forgetPasswordFingerprint();
        $this->tenants->forget();

        $this->record(AuditLog::IMPERSONATION_STARTED, $actor, $target);
    }

    /**
     * Comes back to the HQ account. Returns it, or null when there was
     * nothing to come back to (the session is then signed out).
     */
    public function stop(): ?User
    {
        if (! $this->isActive()) {
            return null;
        }

        $impersonator = $this->impersonator();
        $viewed = $this->currentUser();
        $startedAt = $this->session->get(self::STARTED_AT_KEY);
        $this->forgetSessionKeys();

        // Only an HQ admin who may still sign in gets their session back.
        $restorable = $impersonator !== null && $impersonator->is_active && $impersonator->isHqAdmin();

        if ($restorable) {
            $this->guard()->login($impersonator);
            $this->forgetPasswordFingerprint();
        } else {
            $this->guard()->logout();
        }
        $this->tenants->forget();

        $this->record(AuditLog::IMPERSONATION_STOPPED, $impersonator, $viewed, [
            'reason' => $restorable ? 'returned' : 'impersonator_unavailable',
            'started_at' => is_string($startedAt) ? $startedAt : null,
        ]);

        return $restorable ? $impersonator : null;
    }

    /** Called on sign-out: closes the audit trail of a session that never pressed "Back". */
    public function endBySignOut(?User $viewed): void
    {
        if (! $this->isActive()) {
            return;
        }

        $impersonator = $this->impersonator();
        $startedAt = $this->session->get(self::STARTED_AT_KEY);
        $this->forgetSessionKeys();

        $this->record(AuditLog::IMPERSONATION_STOPPED, $impersonator, $viewed, [
            'reason' => 'signed_out',
            'started_at' => is_string($startedAt) ? $startedAt : null,
        ]);
    }

    /**
     * Name, role and where they work, for the bar across the top.
     *
     * @return array{name: string, role: string, scope: string}
     */
    public function describe(User $user): array
    {
        $role = collect(Role::cases())->first(fn (Role $role) => $user->hasRole($role->value));
        $arabic = app()->getLocale() === 'ar';

        $scope = match ($role) {
            Role::BrandManager => $user->managedBrands()->get(['brands.id', 'brands.name_en', 'brands.name_ar'])
                ->map(fn (Brand $brand) => $arabic ? $brand->name_ar : $brand->name_en)
                ->join('، '),
            Role::BranchManager, Role::BranchStaff => $user->branches()->with('brand:id,name_en,name_ar')
                ->get(['branches.id', 'branches.brand_id', 'branches.name_en', 'branches.name_ar'])
                ->map(fn (Branch $branch) => $arabic
                    ? $branch->brand->name_ar.' › '.$branch->name_ar
                    : $branch->brand->name_en.' › '.$branch->name_en)
                ->join($arabic ? '، ' : ', '),
            default => '',
        };

        return [
            'name' => $user->name,
            'role' => $role === null ? '' : __("admin_users.roles.{$role->value}"),
            'scope' => $scope,
        ];
    }

    /**
     * The roles an HQ admin may view as: the other admin-panel roles.
     *
     * @return list<string>
     */
    public static function targetRoles(): array
    {
        return [Role::BrandManager->value, Role::BranchManager->value];
    }

    private function guard(): StatefulGuard
    {
        $guard = $this->auth->guard();
        if (! $guard instanceof StatefulGuard) {
            throw new LogicException('Signing in as someone needs a session guard.');
        }

        return $guard;
    }

    private function currentUser(): ?User
    {
        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user : null;
    }

    private function forgetSessionKeys(): void
    {
        $this->session->forget([self::SESSION_KEY, self::STARTED_AT_KEY]);
    }

    /**
     * AuthenticateSession keeps a fingerprint of the signed-in user's password
     * and signs the session out when it no longer matches. The user just
     * changed on purpose, so drop it; the next request records the new one.
     */
    private function forgetPasswordFingerprint(): void
    {
        foreach (array_keys($this->session->all()) as $key) {
            if (str_starts_with($key, 'password_hash_')) {
                $this->session->forget($key);
            }
        }
    }

    /** @param  array<string, mixed>  $context */
    private function record(string $action, ?User $actor, ?User $subject, array $context = []): void
    {
        AuditLog::query()->create([
            'company_id' => $actor->company_id ?? $subject?->company_id,
            'actor_id' => $actor?->id,
            'subject_user_id' => $subject?->id,
            'action' => $action,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
            'context' => $context === [] ? null : $context,
        ]);
    }
}
