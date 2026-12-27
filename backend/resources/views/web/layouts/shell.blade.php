<!DOCTYPE html>
{{--
    The customer app's HTML shell. Search engines and first paint get the
    server-rendered page in <main id="seo">; the Flutter web app boots into
    <div id="app"> and calls window.__appReady() after its first frame,
    which removes the server-rendered block.
--}}
<html lang="{{ $locale->lang }}" dir="{{ $locale->dir() }}" style="--brand:{{ $theme->primary }};--on-brand:{{ $theme->onPrimary }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<base href="/">
<title>{{ $meta['title'] }}</title>
<meta name="description" content="{{ $meta['description'] }}">
<meta name="robots" content="{{ $meta['robots'] }}">
@if ($meta['canonical'])
<link rel="canonical" href="{{ $meta['canonical'] }}">
@endif
@foreach ($meta['alternates'] as $hreflang => $href)
<link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
@endforeach
<meta name="theme-color" content="{{ $theme->primary }}">
<meta name="color-scheme" content="light dark">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:title" content="{{ $meta['title'] }}">
<meta property="og:description" content="{{ $meta['description'] }}">
@if ($meta['canonical'])
<meta property="og:url" content="{{ $meta['canonical'] }}">
@endif
<meta property="og:image" content="{{ $meta['image'] }}">
<meta property="og:locale" content="{{ $locale->ogLocale() }}">
<meta property="og:locale:alternate" content="{{ $locale->ogLocale($locale->other()) }}">
<meta name="twitter:card" content="{{ $meta['card'] ?? 'summary_large_image' }}">
<meta name="twitter:title" content="{{ $meta['title'] }}">
<meta name="twitter:description" content="{{ $meta['description'] }}">
<meta name="twitter:image" content="{{ $meta['image'] }}">
<link rel="manifest" href="/manifest.json">
<link rel="icon" type="image/svg+xml" href="/brand/sufra-symbol-color.svg">
<link rel="icon" type="image/png" sizes="192x192" href="/brand/sufra-icon-192.png">
<link rel="apple-touch-icon" href="/brand/sufra-icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $siteName }}">
@if ($appBuilt)
@if ($mainScript = app(\App\Domain\Seo\AppShell::class)->mainScript())
<link rel="preload" href="{{ $mainScript }}" as="script">
@endif
<link rel="preconnect" href="https://www.gstatic.com" crossorigin>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
@endif
@include('web.partials.styles')
@if ($jsonLd)
<script type="application/ld+json">{!! \App\Domain\Seo\JsonLd::encode($jsonLd) !!}</script>
@endif
</head>
<body>
<main id="seo">
@yield('content')
</main>
<div id="app"></div>
<script>window.__appReady = () => document.getElementById('seo')?.remove();</script>
@if ($appBuilt)
<script src="/flutter_bootstrap.js?v={{ app(\App\Domain\Seo\AppShell::class)->version() }}" defer></script>
@else
<!-- The customer app isn't built yet: run `flutter build web --release` in apps/customer and copy build/web/* (except index.html) into backend/public/. -->
@endif
</body>
</html>
