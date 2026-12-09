{{ $step > 1 ? 'Still thinking it over?' : 'You left something behind' }}

Hi{{ $name ? ' '.$name : '' }},

We've saved your cart. Pick up right where you left off — your details are already filled in.
@if ($deal)

Just for you: {{ $deal['offer'] }} with code {{ $deal['code'] }}{{ $deal['ends'] ? ' (ends '.$deal['ends'].')' : '' }}. It's applied when you use the link below.
@endif

@foreach ($items as $item)
- {{ $item['quantity'] }} x {{ $item['name'] }}{{ $item['variant'] ? ' ('.$item['variant'].')' : '' }}: {{ $item['line_total'] }}
@endforeach
Subtotal: {{ $subtotal }}

Complete my order: {{ $url }}

{{ $brand['name'] }}
{{ $brand['website'] }}

Don't send me reminder emails: {{ $unsubscribe }}
