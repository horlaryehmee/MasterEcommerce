@php($available = collect($downloads ?? [])->where('available', true))
@if ($available->isNotEmpty())

Your downloads:
@foreach ($available as $d)
- {{ $d['name'] }}{{ $d['format'] ? ' ('.$d['format'].')' : '' }}: {{ $d['url'] }}
@endforeach
@endif
