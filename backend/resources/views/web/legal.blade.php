<!DOCTYPE html>
@php($l = $locale->lang)
<html lang="{{ $l }}" dir="{{ $locale->dir() }}" style="--brand:{{ $theme->primary }};--on-brand:{{ $theme->onPrimary }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $title }} · {{ $siteName }}</title>
<meta name="description" content="{{ __("legal.{$page}.lead", $replace, $l) }}">
<meta name="robots" content="index, follow">
<link rel="canonical" href="{{ url($path) }}?lang={{ $l }}">
<link rel="alternate" hreflang="{{ $locale->other() }}" href="{{ url($path) }}?lang={{ $locale->other() }}">
<meta name="theme-color" content="{{ $theme->primary }}">
<meta name="color-scheme" content="light dark">
<link rel="icon" type="image/svg+xml" href="/brand/sufra-symbol-color.svg">
@include('web.partials.styles')
<style>
.legal{padding-block:8px 56px}
.legal h1{margin-top:28px}
.legal .lead{font-size:17px;margin-top:12px;max-width:62ch}
.legal .stamp{display:inline-block;margin-top:16px;font-size:13px;color:var(--muted);padding:4px 12px;border:1px solid var(--line);border-radius:999px;background:var(--card)}
.legal nav{display:flex;flex-wrap:wrap;gap:8px;margin-top:22px}
.legal nav a{font-size:14px;padding:8px 14px;border-radius:999px;text-decoration:none;border:1px solid var(--line);background:var(--card)}
.legal nav a[aria-current=page]{background:var(--ink);color:var(--bg);border-color:var(--ink)}
.legal section{margin-top:18px;padding:22px 24px;background:var(--card);border:1px solid var(--line);border-radius:20px}
.legal h2{font-size:18px;margin:0 0 10px;letter-spacing:-.01em}
.legal ul,.legal ol{margin:0;padding-inline-start:20px;display:grid;gap:8px}
.legal li::marker{color:var(--brand)}
.legal p{margin:0;text-wrap:pretty}
.legal .note{margin-top:12px;color:var(--muted);font-size:15px}
.legal .callout{border-color:color-mix(in srgb,var(--brand) 40%,var(--line));background:var(--soft)}
.legal footer{margin-top:28px;color:var(--muted);font-size:14px}
</style>
</head>
<body>
<div class="wrap">
@include('web.partials.topbar')
<main class="legal">
<h1>{{ $title }}</h1>
<p class="lead">{{ __("legal.{$page}.lead", $replace, $l) }}</p>
<span class="stamp">{{ __('legal.updated', ['date' => $updated], $l) }}</span>
<nav aria-label="{{ $siteName }}">
<a href="/privacy?lang={{ $l }}" @if ($page === 'privacy') aria-current="page" @endif>{{ __('legal.nav.privacy', [], $l) }}</a>
<a href="/account/delete?lang={{ $l }}" @if ($page === 'delete') aria-current="page" @endif>{{ __('legal.nav.delete', [], $l) }}</a>
</nav>

@if ($page === 'privacy')
@foreach (__('legal.privacy.sections', [], $l) as $key => $section)
<section id="{{ $key }}">
<h2>{{ $section['heading'] }}</h2>
@isset($section['items'])
<ul>
@foreach ($section['items'] as $item)
<li>{{ strtr($item, [':location_days' => $replace['location_days'], ':photo_days' => $replace['photo_days']]) }}</li>
@endforeach
</ul>
@endisset
@isset($section['body'])<p>{{ $section['body'] }}</p>@endisset
@isset($section['not'])<p class="note">{{ $section['not'] }}</p>@endisset
</section>
@endforeach
@else
<section class="callout">
<h2>{{ __('legal.delete.how_heading', [], $l) }}</h2>
<ol>
@foreach (__('legal.delete.how', [], $l) as $step)
<li>{{ $step }}</li>
@endforeach
</ol>
<p class="note">{{ __('legal.delete.active', [], $l) }}</p>
</section>
<section>
<h2>{{ __('legal.delete.no_app_heading', [], $l) }}</h2>
<p>{{ __('legal.delete.no_app', [], $l) }}</p>
</section>
<section>
<h2>{{ __('legal.delete.what_heading', [], $l) }}</h2>
<ul>
@foreach (__('legal.delete.what', [], $l) as $item)
<li>{{ $item }}</li>
@endforeach
</ul>
</section>
<section>
<h2>{{ __('legal.delete.kept_heading', [], $l) }}</h2>
<p>{{ __('legal.delete.kept', [], $l) }}</p>
</section>
@endif

<footer>
@if ($email)
{{ __('legal.contact_line', ['email' => $email], $l) }}
@else
{{ __('legal.contact_in_app', [], $l) }}
@endif
</footer>
</main>
</div>
</body>
</html>
