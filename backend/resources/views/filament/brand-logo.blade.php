{{-- The colour lockup on light surfaces; the reversed one on the maroon rail and in dark mode.
     Each URL carries a short hash of the file, so a new logo replaces a cached old one at once. --}}
@php
    $versioned = fn (string $path): string => asset($path).'?v='.(is_file(public_path($path)) ? substr(md5_file(public_path($path)), 0, 8) : '1');
@endphp
<span class="sufra-logo">
    <img class="on-light" src="{{ $versioned('brand/sufra-horizontal.svg') }}" alt="Sufra سفرة">
    <img class="on-maroon" src="{{ $versioned('brand/sufra-horizontal-on-maroon.svg') }}" alt="" aria-hidden="true">
</span>
