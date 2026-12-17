<x-mail::message>
@if ($rtl)
<div dir="rtl" style="text-align: right;">

@endif
# {{ $title }}

**{{ $body }}**

@foreach ($lines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>

{{ $signature }}
@if ($rtl)

</div>
@endif
</x-mail::message>
