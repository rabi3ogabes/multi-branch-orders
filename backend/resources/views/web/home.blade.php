@extends('web.layouts.shell')

@section('content')
<header class="hero">
<div class="wrap">
@include('web.partials.topbar')
<h1>{{ __('web.home.heading', [], $locale->lang) }}</h1>
<p class="lead">{{ __('web.home.lead', [], $locale->lang) }}</p>
@if ($event)
<p class="event" style="--accent:{{ $event['accent'] }}"><span aria-hidden="true"></span>{{ $event['headline'] }}</p>
<style>.event{display:inline-flex;align-items:center;gap:10px;margin:16px 0 0;padding:8px 16px 8px 10px;border-radius:999px;background:var(--brand);color:var(--on-brand);font-weight:600;font-size:15px;box-shadow:0 10px 24px -16px var(--brand)}.event span{width:10px;height:10px;border-radius:50%;background:var(--accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 35%,transparent)}</style>
@endif
</div>
</header>
<div class="wrap">
@if ($offers !== [])
<style>
.offers{display:flex;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;margin:0 0 8px;padding:0 0 6px;list-style:none;scrollbar-width:thin}
.offers li{flex:0 0 min(280px,82%);scroll-snap-align:start}
.offer{display:flex;flex-direction:column;gap:6px;height:100%;padding:16px;background:linear-gradient(135deg,var(--soft),var(--card));border:1px solid var(--line);border-radius:20px;color:inherit;text-decoration:none;transition:transform .25s cubic-bezier(.2,.8,.2,1),box-shadow .25s}
.offer .where{color:var(--muted);font-size:13px}
.offer strong{font-size:17px;line-height:1.3;text-wrap:balance}
.offer .code{align-self:flex-start;margin-top:auto;padding:3px 12px;border:1px dashed var(--brand);border-radius:999px;color:var(--brand);font-weight:700;letter-spacing:.08em;font-size:13px}
@media (hover:hover){a.offer:hover{transform:translateY(-2px);box-shadow:0 14px 30px -18px rgb(0 0 0/.4)}}
</style>
<h2>{{ __('web.home.offers', [], $locale->lang) }}</h2>
<ul class="offers">
@foreach ($offers as $offer)
<li>
@if ($offer['url'])<a class="offer" href="{{ $offer['url'] }}">@else<div class="offer">@endif
<span class="where">{{ $offer['where'] }}@if ($offer['first']) · {{ __('web.home.first_order', [], $locale->lang) }}@endif</span>
<strong>{{ $offer['headline'] }}</strong>
<span class="code" dir="ltr" aria-label="{{ __('web.home.use_code', [], $locale->lang) }} {{ $offer['code'] }}">{{ $offer['code'] }}</span>
@if ($offer['url'])</a>@else</div>@endif
</li>
@endforeach
</ul>
@endif
<h2>{{ __('web.home.restaurants', [], $locale->lang) }}</h2>
@if ($brands === [])
<p class="empty">{{ __('web.home.empty', [], $locale->lang) }}</p>
@else
<ul class="grid">
@foreach ($brands as $brand)
<li>
<a class="card" href="{{ $brand['url'] }}">
@include('web.partials.logo', ['logo' => $brand['logo'], 'name' => $brand['name'], 'size' => 58, 'lazy' => $loop->index >= 6])
<div><strong>{{ $brand['name'] }}</strong>@if ($brand['tagline'])<span>{{ $brand['tagline'] }}</span>@endif</div>
</a>
</li>
@endforeach
</ul>
@endif
</div>
<footer class="wrap">© {{ $year }} {{ $siteName }}</footer>
@endsection
