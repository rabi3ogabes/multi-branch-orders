@if ($logo)
<img class="logo" src="{{ $logo }}" alt="{{ $name }}" width="{{ $size }}" height="{{ $size }}"{!! $lazy ? ' loading="lazy" decoding="async"' : ' fetchpriority="high"' !!}>
@else
<span class="logo mono" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
@endif
