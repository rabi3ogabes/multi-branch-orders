@extends('web.layouts.shell')

@section('content')
<header class="hero">
<div class="wrap">
@include('web.partials.topbar')
<div class="id">
@include('web.partials.logo', ['logo' => $page['logo'], 'name' => $page['name'], 'size' => 76, 'lazy' => false])
<div>
<h1>{{ $page['name'] }}</h1>
@if ($page['tagline'])
<p class="lead">{{ $page['tagline'] }}</p>
@endif
</div>
</div>
@if ($page['branch'])
<ul class="facts">
<li>{{ $page['branch']['name'] }}</li>
@if ($page['branch']['address'])
<li>{{ $page['branch']['address'] }}</li>
@endif
@if ($page['branch']['phone'])
<li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $page['branch']['phone']) }}" dir="ltr">{{ $page['branch']['phone'] }}</a></li>
@endif
</ul>
@endif
</div>
</header>
@if ($page['categories'] !== [])
<nav class="cats" aria-label="{{ __('web.brand.menu', [], $locale->lang) }}">
<ol>
@foreach ($page['categories'] as $category)
<li><a href="{{ $selfUrl }}#c-{{ $category['id'] }}">{{ $category['name'] }}</a></li>
@endforeach
</ol>
</nav>
@endif
<div class="wrap">
@forelse ($page['categories'] as $category)
<section id="c-{{ $category['id'] }}" aria-labelledby="h-{{ $category['id'] }}">
<h2 id="h-{{ $category['id'] }}">{{ $category['name'] }}</h2>
<ul class="items">
@foreach ($category['items'] as $item)
<li class="item{{ $item['available'] ? '' : ' out' }}">
<div>
<h3>{{ $item['name'] }}</h3>
@if ($item['description'])
<p class="desc">{{ $item['description'] }}</p>
@endif
<span class="price">{{ $item['price'] }}</span>@unless ($item['available'])<span class="badge">{{ __('web.brand.sold_out', [], $locale->lang) }}</span>@endunless
</div>
@if ($item['image'])
<img class="thumb" src="{{ $item['thumb'] }}"@if ($item['thumb_2x']) srcset="{{ $item['thumb'] }} 1x, {{ $item['thumb_2x'] }} 2x"@endif alt="{{ $item['name'] }}" width="112" height="112" loading="lazy" decoding="async">
@endif
</li>
@endforeach
</ul>
</section>
@empty
<p class="empty">{{ __('web.brand.menu_soon', [], $locale->lang) }}</p>
@endforelse
@if ($page['branch'])
<section class="box" aria-labelledby="hours">
<h2 id="hours">{{ __('web.brand.hours', [], $locale->lang) }}</h2>
<table>
@foreach ($page['branch']['hours'] as $row)
<tr><td>{{ $row['day'] }}</td><td>@forelse ($row['times'] as $times)@if (! $loop->first){{ $locale->lang === 'ar' ? '، ' : ', ' }}@endif<span dir="ltr">{{ $times }}</span>@empty{{ __('web.hours.closed', [], $locale->lang) }}@endforelse</td></tr>
@endforeach
</table>
</section>
@endif
</div>
<footer class="wrap"><a href="{{ $homeUrl }}">{{ __('web.brand.all_restaurants', [], $locale->lang) }}</a> · © {{ $year }} {{ $siteName }}</footer>
@endsection
