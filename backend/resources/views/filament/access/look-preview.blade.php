{{-- A branch look request, side by side with the look customers see now. --}}
@php
    $branch = \App\Domain\Branches\Models\Branch::query()->withoutGlobalScopes()->with('brand')->find($request->branch_id);
    $new = \App\Domain\Branding\BranchLook::clean($request->payload['look'] ?? []);
    $now = $branch ? \App\Domain\Branding\BranchLook::of($branch) : \App\Domain\Branding\BranchLook::clean([]);
    $brand = $branch?->brand;
    $card = function (array $look) use ($brand): array {
        $logo = $look['logo_path'] ?: $brand?->logo_path;
        $cover = $look['cover_path'] ?: $brand?->cover_path;
        $colors = array_merge($brand?->colors ?? [], $look['colors'] ?? []);
        $tagline = (app()->getLocale() === 'ar' ? $look['tagline_ar'] : $look['tagline_en']) ?: $brand?->localized('tagline');

        return [
            'logo' => $logo ? asset('storage/'.$logo) : null,
            'cover' => $cover ? asset('storage/'.$cover) : null,
            'primary' => $colors['primary'] ?? '#8A1538',
            'secondary' => $colors['secondary'] ?? '#1B1B1B',
            'tagline' => $tagline,
        ];
    };
    $cards = [__('admin_access.look.preview_now') => $card($now), __('admin_access.look.preview_new') => $card($new)];
@endphp
<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem">
    @foreach ($cards as $label => $c)
        <div>
            <div style="font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;opacity:.65;margin-bottom:.4rem">{{ $label }}</div>
            <div style="border-radius:1rem;overflow:hidden;border:1px solid rgb(0 0 0 / .08)">
                <div style="aspect-ratio:16/9;background:{{ $c['cover'] ? 'url('.e($c['cover']).') center/cover' : 'linear-gradient(135deg,'.e($c['primary']).','.e($c['secondary']).')' }}"></div>
                <div style="display:flex;align-items:center;gap:.6rem;padding:.7rem .8rem">
                    @if ($c['logo'])
                        <img src="{{ $c['logo'] }}" alt="" style="width:2.4rem;height:2.4rem;border-radius:999px;object-fit:cover;border:2px solid {{ $c['primary'] }}">
                    @endif
                    <div style="min-width:0">
                        <div style="font-weight:600;font-size:.9rem">{{ $brand?->localized('name') }} · {{ $branch?->localized('name') }}</div>
                        <div style="font-size:.78rem;opacity:.7">{{ $c['tagline'] ?? '' }}</div>
                    </div>
                    <span style="margin-inline-start:auto;display:flex;gap:.25rem">
                        <i style="width:1rem;height:1rem;border-radius:999px;background:{{ $c['primary'] }}"></i>
                        <i style="width:1rem;height:1rem;border-radius:999px;background:{{ $c['secondary'] }}"></i>
                    </span>
                </div>
            </div>
        </div>
    @endforeach
</div>
