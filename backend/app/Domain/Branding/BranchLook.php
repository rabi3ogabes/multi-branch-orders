<?php

namespace App\Domain\Branding;

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Branches\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * A branch's own logo, cover, colours and tagline over its brand's. Whoever
 * manages the brand changes it at once; a branch manager's change is a
 * request that goes live when HQ approves it.
 */
final class BranchLook
{
    public const FIELDS = ['logo_path', 'cover_path', 'colors', 'tagline_en', 'tagline_ar'];

    public function __construct(private readonly AccessRequests $requests) {}

    /** The account changes the look straight away (it manages the brand). */
    public static function appliesAtOnce(?User $user, Branch $branch): bool
    {
        return $user !== null && Gate::forUser($user)->allows('update', $branch->brand);
    }

    /**
     * The branch's own values, as the look form and a request carry them.
     *
     * @return array{logo_path: string|null, cover_path: string|null, colors: array<string, string>|null, tagline_en: string|null, tagline_ar: string|null}
     */
    public static function of(Branch $branch): array
    {
        return [
            'logo_path' => $branch->logo_path,
            'cover_path' => $branch->cover_path,
            'colors' => $branch->colors === null || $branch->colors === [] ? null : $branch->colors,
            'tagline_en' => $branch->tagline_en,
            'tagline_ar' => $branch->tagline_ar,
        ];
    }

    /**
     * Saves the look, or sends it to HQ. Returns the request when it waits.
     *
     * @param  array<string, mixed>  $look
     */
    public function propose(User $user, Branch $branch, array $look): ?AccessRequest
    {
        if (! Gate::forUser($user)->allows('update', $branch)) {
            throw new AuthorizationException;
        }
        $look = self::clean($look);

        if (self::appliesAtOnce($user, $branch)) {
            $this->write($branch, $look);

            return null;
        }

        // One look waits at a time: a newer one replaces the older.
        $this->pendingFor($branch)->each(function (AccessRequest $older) use ($user): void {
            if ($older->user_id === $user->id) {
                $this->requests->withdraw($user, $older);
                $this->discard($older);
            }
        });

        return $this->requests->submit(
            $user,
            RequestType::BranchLook,
            __('admin_access.look.subject', ['branch' => $branch->localized('name')]),
            branchId: $branch->id,
            payload: ['look' => $look, 'before' => self::of($branch)],
        );
    }

    /** HQ approved: the requested look goes live. */
    public function apply(AccessRequest $request): void
    {
        $branch = Branch::query()->withoutGlobalScopes()->find($request->branch_id);
        $look = $request->payload['look'] ?? null;
        if ($branch === null || ! is_array($look)) {
            return;
        }
        $this->write($branch, self::clean($look));
    }

    /** Declined or withdrawn: drop the pictures uploaded only for it. */
    public function discard(AccessRequest $request): void
    {
        $look = $request->payload['look'] ?? [];
        $before = $request->payload['before'] ?? [];
        $branch = Branch::query()->withoutGlobalScopes()->find($request->branch_id);
        foreach (['logo_path', 'cover_path'] as $field) {
            $path = is_array($look) ? ($look[$field] ?? null) : null;
            if (is_string($path) && $path !== '' && $path !== ($before[$field] ?? null) && $path !== $branch?->{$field}) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /** @return Collection<int, AccessRequest> */
    public function pendingFor(Branch $branch): Collection
    {
        return AccessRequest::query()
            ->where('branch_id', $branch->id)
            ->where('type', RequestType::BranchLook->value)
            ->where('status', RequestStatus::Pending->value)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $look
     * @return array{logo_path: string|null, cover_path: string|null, colors: array<string, string>|null, tagline_en: string|null, tagline_ar: string|null}
     */
    public static function clean(array $look): array
    {
        $text = fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;
        $colors = [];
        foreach (['primary', 'secondary'] as $key) {
            $value = is_array($look['colors'] ?? null) ? ($look['colors'][$key] ?? null) : null;
            if (is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1) {
                $colors[$key] = strtoupper($value);
            }
        }

        return [
            'logo_path' => $text($look['logo_path'] ?? null),
            'cover_path' => $text($look['cover_path'] ?? null),
            'colors' => $colors === [] ? null : $colors,
            'tagline_en' => $text($look['tagline_en'] ?? null),
            'tagline_ar' => $text($look['tagline_ar'] ?? null),
        ];
    }

    /** @param  array{logo_path: string|null, cover_path: string|null, colors: array<string, string>|null, tagline_en: string|null, tagline_ar: string|null}  $look */
    private function write(Branch $branch, array $look): void
    {
        $previous = self::of($branch);
        $branch->forceFill($look)->save();

        // A picture the branch no longer uses (and the brand never did) goes.
        foreach (['logo_path', 'cover_path'] as $field) {
            $old = $previous[$field];
            if ($old !== null && $old !== $look[$field] && $old !== $branch->brand->{$field}) {
                Storage::disk('public')->delete($old);
            }
        }
    }
}
