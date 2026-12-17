@extends('web.layouts.shell')

@section('content')
<div class="wrap">
@include('web.partials.topbar')
</div>
<div class="center">
<p class="big" aria-hidden="true">404</p>
<h1>{{ __('web.not_found.title', [], $locale->lang) }}</h1>
<p class="lead">{{ __('web.not_found.body', [], $locale->lang) }}</p>
<a class="btn" href="{{ $homeUrl }}">{{ __('web.not_found.cta', [], $locale->lang) }}</a>
</div>
@endsection
