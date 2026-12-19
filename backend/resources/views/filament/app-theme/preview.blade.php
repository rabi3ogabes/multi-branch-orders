{{-- Live preview of an event theme: the app icon and the store's home as a customer sees it. --}}
<div style="--p: {{ $primary }}; --a: {{ $accent }};" class="atp">
    <style>
        .atp{display:grid;gap:14px;justify-items:center}
        .atp-icon{display:flex;align-items:center;gap:10px;font-size:13px;color:rgb(107 114 128)}
        .atp-icon img{width:56px;height:56px;border-radius:14px;box-shadow:0 6px 16px -8px rgb(0 0 0/.45)}
        .atp-phone{width:100%;max-width:260px;border-radius:28px;border:8px solid #17150F;background:#FAF8F5;overflow:hidden;font-family:inherit}
        .atp-top{padding:14px 14px 18px;background:linear-gradient(160deg,var(--p),color-mix(in srgb,var(--p) 70%,#000));color:#fff}
        .atp-top small{opacity:.75;font-size:10px}
        .atp-top strong{display:block;font-size:14px;margin-top:2px}
        .atp-banner{margin:-10px 12px 0;padding:10px 12px;border-radius:14px;background:#fff;border:1px solid color-mix(in srgb,var(--p) 25%,#fff);box-shadow:0 8px 18px -12px rgb(0 0 0/.35);font-size:12px;line-height:1.35;color:#17150F;position:relative}
        .atp-banner::before{content:"";position:absolute;inset-inline-start:0;top:10px;bottom:10px;width:3px;border-radius:3px;background:var(--a)}
        .atp-banner p{margin:0 0 0 6px}
        .atp-banner p+p{margin-top:4px;direction:rtl;text-align:right;color:rgb(107 114 128)}
        .atp-list{display:grid;gap:8px;padding:12px}
        .atp-card{display:flex;gap:8px;align-items:center;padding:8px;border-radius:12px;background:#fff;border:1px solid #ECE6DC}
        .atp-card i{width:28px;height:28px;border-radius:8px;background:color-mix(in srgb,var(--p) 18%,#fff)}
        .atp-card b{display:block;height:7px;width:70px;border-radius:4px;background:#E5DED3}
        .atp-card b+b{width:44px;margin-top:5px;background:#F0EBE3}
        .atp-cta{margin:0 12px 14px;padding:9px;border-radius:999px;background:var(--p);color:#fff;text-align:center;font-size:12px;font-weight:600}
    </style>
    <div class="atp-icon"><img src="{{ $icon }}" alt="">{{ __('admin_themes.fields.icon_caption') }}</div>
    <div class="atp-phone" aria-hidden="true">
        <div class="atp-top"><small>Delivering to</small><strong>West Bay, Doha</strong></div>
        <div class="atp-banner"><p>{{ $headline }}</p>@if ($headlineAr !== '')<p>{{ $headlineAr }}</p>@endif</div>
        <div class="atp-list">
            <div class="atp-card"><i></i><div><b></b><b></b></div></div>
            <div class="atp-card"><i></i><div><b></b><b></b></div></div>
        </div>
        <div class="atp-cta">Order now</div>
    </div>
</div>
