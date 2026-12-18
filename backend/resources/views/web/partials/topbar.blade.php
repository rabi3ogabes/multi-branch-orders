<div class="top">
<a class="mark" href="{{ $homeUrl }}"><img src="/brand/sufra-symbol-color.svg" alt="" width="28" height="28">{{ $siteName }}</a>
@if ($switchUrl)
<a class="pill" href="{{ $switchUrl }}" hreflang="{{ $locale->other() }}" lang="{{ $locale->other() }}" title="{{ __('web.language.switch_label', [], $locale->lang) }}">{{ __('web.language.switch', [], $locale->lang) }}</a>
@endif
</div>
