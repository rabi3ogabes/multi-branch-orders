@extends('web.layouts.shell')

@section('content')
<header class="hero">
<div class="wrap">
@include('web.partials.topbar')
<h1>{{ __('web.home.heading', [], $locale->lang) }}</h1>
<p class="lead">{{ __('web.home.lead', [], $locale->lang) }}</p>
</div>
</header>
<div class="wrap">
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
