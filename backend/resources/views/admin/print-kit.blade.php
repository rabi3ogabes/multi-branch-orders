@php
    /** @var \App\Domain\Branches\Models\Brand $brand */
    $rtl = app()->getLocale() === 'ar';
    $ar = fn (string $key) => __('branding.print.'.$key, [], 'ar');
    $en = fn (string $key) => __('branding.print.'.$key, [], 'en');
    $initials = collect(preg_split('/\s+/', trim($brand->name_en)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $tagAr = trim((string) $brand->tagline_ar);
    $tagEn = trim((string) $brand->tagline_en);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('admin_catalog.brands.print_kit.title', ['brand' => $brand->name_en]) }}</title>
<link rel="icon" type="image/png" href="/brand/sufra-icon-192.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&family=Manrope:wght@500;700;800&display=block">
<style>
    :root {
        --ink: {{ $primary }};
        --maroon: #8A1538;
        --gold: #D4A24E;
        --paper: #FFFFFF;
        --text: #1F1A17;
        --muted: #6E6259;
        --line: #E9E1D8;
        --ar: 'IBM Plex Sans Arabic', 'Segoe UI', Tahoma, sans-serif;
        --en: 'Manrope', 'Segoe UI', Helvetica, Arial, sans-serif;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: {{ $rtl ? 'var(--ar)' : 'var(--en)' }}; color: var(--text); background: #EFEAE4; -webkit-font-smoothing: antialiased; }
    .ar { font-family: var(--ar); direction: rtl; }
    .en { font-family: var(--en); direction: ltr; }

    /* Screen: a toolbar over the sheets, laid out like paper on a desk. */
    .bar { position: sticky; top: 0; z-index: 2; background: var(--maroon); color: #fff; padding: 14px 28px; display: flex; gap: 20px; align-items: center; box-shadow: 0 1px 0 rgba(0,0,0,.08), 0 8px 24px rgba(60,10,25,.18); }
    .bar img { height: 26px; }
    .bar h1 { font-size: 17px; font-weight: 700; letter-spacing: .01em; }
    .bar .back { margin-inline-start: auto; color: #F3E3C2; font-size: 14px; text-decoration: none; font-weight: 600; }
    .bar .back:hover { color: #fff; }
    .intro { max-width: 1180px; margin: 26px auto 0; padding: 0 28px; display: grid; gap: 6px; }
    .intro p { color: var(--muted); font-size: 14.5px; line-height: 1.6; }
    .intro .link { font-size: 13.5px; color: var(--text); }
    .intro .link a { color: var(--maroon); font-weight: 600; direction: ltr; unicode-bidi: isolate; }
    .desk { max-width: 1180px; margin: 22px auto 60px; padding: 0 28px; display: flex; flex-wrap: wrap; gap: 36px; align-items: flex-start; }
    .item { display: grid; gap: 12px; }
    .item header { display: flex; align-items: baseline; gap: 12px; }
    .item h2 { font-size: 16px; font-weight: 700; }
    .item small { color: var(--muted); font-size: 13px; }
    .item button { margin-inline-start: auto; font: inherit; font-size: 14px; font-weight: 700; color: #fff; background: var(--maroon); border: 0; border-radius: 999px; padding: 9px 20px; cursor: pointer; transition: background .15s ease, transform .15s ease; }
    .item button:hover { background: #6F0F2C; }
    .item button:active { transform: scale(.97); }
    .item button:focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }
    .sheet { background: var(--paper); box-shadow: 0 1px 2px rgba(40,20,10,.08), 0 18px 40px rgba(40,20,10,.12); overflow: hidden; position: relative; }

    /* ---- Counter sign, A5 ---- */
    .sign { width: 148mm; height: 210mm; padding: 12mm 13mm 9mm; display: flex; flex-direction: column; align-items: center; text-align: center; }
    .sign::before { content: ''; position: absolute; inset: 5mm; border: .45mm solid var(--ink); border-radius: 4mm; pointer-events: none; }
    .sign .corner { position: absolute; width: 3.2mm; height: 3.2mm; background: var(--gold); transform: rotate(45deg); }
    .sign .c1 { top: 3.4mm; left: 3.4mm; } .sign .c2 { top: 3.4mm; right: 3.4mm; } .sign .c3 { bottom: 3.4mm; left: 3.4mm; } .sign .c4 { bottom: 3.4mm; right: 3.4mm; }
    .brandrow { display: flex; align-items: center; gap: 4mm; direction: rtl; }
    .logo { width: 15mm; height: 15mm; border-radius: 50%; object-fit: cover; border: .35mm solid var(--line); background: #fff; }
    .mono { width: 15mm; height: 15mm; border-radius: 50%; background: var(--ink); color: #fff; display: grid; place-items: center; font: 800 6mm/1 var(--en); letter-spacing: .02em; }
    .names { text-align: start; }
    .names .ar { font-size: 6.4mm; font-weight: 700; line-height: 1.15; }
    .names .en { font-size: 3.6mm; font-weight: 700; color: var(--muted); letter-spacing: .04em; line-height: 1.3; text-align: right; }
    .tag { margin-top: 2mm; font-size: 3.1mm; color: var(--muted); line-height: 1.45; }
    .rule { width: 22mm; height: .5mm; background: var(--gold); border-radius: 1mm; margin: 5mm 0 4.5mm; }
    .headline .ar { font-size: 9.4mm; font-weight: 700; line-height: 1.1; color: var(--ink); }
    .headline .en { font-size: 5.2mm; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; margin-top: 1.4mm; }
    .qrcard { margin-top: 5.5mm; padding: 3.2mm; border: .5mm solid var(--gold); border-radius: 5mm; background: #fff; position: relative; }
    .qr { display: block; color: var(--ink); }
    /* The codes are <symbol>s drawn through <use>: their paths take the colour of the <svg class="qr"> using them. */
    symbol path { fill: currentColor; }
    .qrwrap { position: relative; }
    .qrmark { position: absolute; left: 50%; top: 50%; width: 15.5%; aspect-ratio: 1; transform: translate(-50%, -50%); display: grid; place-items: center; }
    .qrmark img { width: 82%; height: 82%; }
    .core { margin: auto 0; display: flex; flex-direction: column; align-items: center; }
    .sign .qr { width: 58mm; height: 58mm; }
    .sign.solo .qr { width: 74mm; height: 74mm; }
    .scan { margin-top: 4.5mm; display: grid; gap: 1mm; max-width: 104mm; }
    .scan .ar { font-size: 3.6mm; line-height: 1.5; }
    .scan .en { font-size: 3.05mm; color: var(--muted); line-height: 1.45; }
    .url { margin-top: 2.6mm; font: 700 3.1mm/1 var(--en); letter-spacing: .03em; color: var(--ink); direction: ltr; }
    .wa { margin-top: 4mm; display: flex; align-items: center; gap: 3.5mm; direction: rtl; border-top: .3mm solid var(--line); padding-top: 3.5mm; }
    .wa .qr { width: 28mm; height: 28mm; color: #0B6E5F; }
    .wa .ar { font-size: 3.6mm; font-weight: 600; text-align: right; }
    .wa .en { font-size: 3mm; color: var(--muted); text-align: right; }
    .by { margin-top: auto; display: flex; align-items: center; gap: 2.4mm; font-size: 2.7mm; color: var(--muted); direction: rtl; }
    .by img { height: 5.6mm; }

    /* ---- Stickers, A4, 3 × 4 at 60 mm ---- */
    .stickers { width: 210mm; height: 297mm; padding: 22.5mm 11mm; display: grid; grid-template-columns: repeat(3, 60mm); grid-auto-rows: 60mm; gap: 4mm; }
    .sticker { border: .25mm dashed #CFC6BD; border-radius: 4mm; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 3mm 3mm 2.6mm; position: relative; }
    .sticker .who { font-size: 2.9mm; font-weight: 700; line-height: 1.2; display: flex; gap: 1.4mm; align-items: baseline; justify-content: center; max-width: 100%; white-space: nowrap; overflow: hidden; }
    .sticker .who .en { font-size: 2.4mm; color: var(--muted); letter-spacing: .03em; }
    .sticker .qr { width: 35mm; height: 35mm; margin: 1.6mm 0 1.4mm; }
    .sticker .again { display: flex; gap: 1.6mm; align-items: baseline; color: var(--ink); }
    .sticker .again .ar { font-size: 3.6mm; font-weight: 700; }
    .sticker .again .en { font-size: 2.6mm; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .sticker .dot { position: absolute; top: 2.4mm; width: 1.6mm; height: 1.6mm; background: var(--gold); transform: rotate(45deg); }
    .sticker .dot.l { left: 2.4mm; } .sticker .dot.r { right: 2.4mm; }

    /* Print: only the chosen sheet, at true size, no shadows. */
    @page { margin: 0; }
    @page sign { size: A5 portrait; margin: 0; }
    @page stickers { size: A4 portrait; margin: 0; }
    @media print {
        body { background: #fff; }
        .bar, .intro, .item header { display: none !important; }
        .desk { display: block; margin: 0; padding: 0; max-width: none; }
        .item { display: block; }
        .sheet { box-shadow: none; }
        .sign { page: sign; }
        .stickers { page: stickers; }
        body[data-print="sign"] .item:not([data-sheet="sign"]),
        body[data-print="stickers"] .item:not([data-sheet="stickers"]) { display: none !important; }
        .sticker { border-color: #DDD5CC; }
    }
    @media (prefers-reduced-motion: reduce) { .item button { transition: none; } }
</style>
</head>
<body>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">{!! $qr !!}@if ($whatsapp_qr){!! $whatsapp_qr !!}@endif</svg>

<div class="bar">
    <img src="/brand/sufra-horizontal-reversed.svg" alt="Sufra">
    <h1>{{ __('admin_catalog.brands.print_kit.title', ['brand' => $rtl ? $brand->name_ar : $brand->name_en]) }}</h1>
    <a class="back" href="{{ $back }}">{{ __('admin_catalog.brands.print_kit.back') }}</a>
</div>

<div class="intro">
    <p>{{ __('admin_catalog.brands.print_kit.intro', ['brand' => $rtl ? $brand->name_ar : $brand->name_en]) }} {{ __('admin_catalog.brands.print_kit.check') }}</p>
    <p class="link">{{ __('admin_catalog.brands.print_kit.link') }}: <a href="{{ $link }}" target="_blank" rel="noopener">{{ $display_link }}</a></p>
    @unless ($whatsapp)
        <p>{{ __('admin_catalog.brands.print_kit.whatsapp_off') }}</p>
    @endunless
</div>

<div class="desk">
    <section class="item" data-sheet="sign">
        <header>
            <h2>{{ __('admin_catalog.brands.print_kit.sign') }}</h2>
            <small>{{ __('admin_catalog.brands.print_kit.sign_size') }}</small>
            <button type="button" data-print="sign">{{ __('admin_catalog.brands.print_kit.print') }}</button>
        </header>
        <article class="sheet sign{{ $whatsapp_qr ? '' : ' solo' }}" aria-label="{{ __('admin_catalog.brands.print_kit.sign') }}">
            <i class="corner c1"></i><i class="corner c2"></i><i class="corner c3"></i><i class="corner c4"></i>
            <div class="brandrow">
                @if ($logo)
                    <img class="logo" src="{{ $logo }}" alt="">
                @else
                    <span class="mono">{{ $initials }}</span>
                @endif
                <div class="names">
                    <div class="ar">{{ $brand->name_ar }}</div>
                    <div class="en">{{ $brand->name_en }}</div>
                </div>
            </div>
            @if ($tagAr !== '' || $tagEn !== '')
                <div class="tag"><span class="ar">{{ $tagAr }}</span>@if ($tagAr !== '' && $tagEn !== '') · @endif<span class="en">{{ $tagEn }}</span></div>
            @endif
            <div class="core">
            <div class="rule"></div>
            <div class="headline">
                <div class="ar">{{ $ar('headline') }}</div>
                <div class="en">{{ $en('headline') }}</div>
            </div>
            <div class="qrcard">
                <div class="qrwrap">
                    <svg class="qr" role="img" aria-label="{{ $link }}"><use href="#qr-store"/></svg>
                    <span class="qrmark"><img src="/brand/sufra-symbol-color.svg" alt=""></span>
                </div>
            </div>
            <div class="scan">
                <p class="ar">{{ $ar('scan') }}</p>
                <p class="en">{{ $en('scan') }}</p>
            </div>
            <div class="url">{{ $display_link }}</div>
            @if ($whatsapp_qr)
                <div class="wa">
                    <svg class="qr" role="img" aria-label="WhatsApp"><use href="#qr-whatsapp"/></svg>
                    <div>
                        <div class="ar">{{ $ar('whatsapp') }}</div>
                        <div class="en">{{ $en('whatsapp') }}</div>
                    </div>
                </div>
            @endif
            </div>
            <div class="by">
                <span class="ar">{{ $ar('by') }}</span>
                <img src="/brand/sufra-horizontal.svg" alt="Sufra سفرة">
                <span class="en">{{ $en('by') }}</span>
            </div>
        </article>
    </section>

    <section class="item" data-sheet="stickers">
        <header>
            <h2>{{ __('admin_catalog.brands.print_kit.stickers') }}</h2>
            <small>{{ __('admin_catalog.brands.print_kit.stickers_size') }}</small>
            <button type="button" data-print="stickers">{{ __('admin_catalog.brands.print_kit.print') }}</button>
        </header>
        <article class="sheet stickers" aria-label="{{ __('admin_catalog.brands.print_kit.stickers') }}">
            @for ($i = 0; $i < 12; $i++)
                <div class="sticker">
                    <i class="dot l"></i><i class="dot r"></i>
                    <div class="who"><span class="ar">{{ $brand->name_ar }}</span><span class="en">{{ $brand->name_en }}</span></div>
                    <div class="qrwrap">
                        <svg class="qr" role="img" aria-label="{{ $link }}"><use href="#qr-store"/></svg>
                        <span class="qrmark"><img src="/brand/sufra-symbol-color.svg" alt=""></span>
                    </div>
                    <div class="again"><span class="ar">{{ $ar('again') }}</span><span class="en">{{ $en('again') }}</span></div>
                </div>
            @endfor
        </article>
    </section>
</div>

<script>
    document.querySelectorAll('button[data-print]').forEach((button) => {
        button.addEventListener('click', async () => {
            document.body.dataset.print = button.dataset.print;
            if (document.fonts && document.fonts.ready) {
                await document.fonts.ready;
            }
            window.print();
        });
    });
    window.addEventListener('afterprint', () => delete document.body.dataset.print);
</script>
</body>
</html>
