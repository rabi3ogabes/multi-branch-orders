<x-mail::message>
@if ($rtl)
<div dir="rtl" style="text-align: right;">

@endif
# {{ $title }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($actionUrl && $actionLabel)
<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>

@endif
{{ $signature }}
@if ($rtl)

</div>
@endif
</x-mail::message>
