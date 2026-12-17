@extends('web.layouts.shell')

@section('content')
<div class="center">
<div class="spin" role="status" aria-label="{{ __('web.shell.loading', [], $locale->lang) }}"></div>
<h1>{{ $heading }}</h1>
<noscript><p class="lead">{{ __('web.shell.noscript', [], $locale->lang) }}</p></noscript>
</div>
@endsection
