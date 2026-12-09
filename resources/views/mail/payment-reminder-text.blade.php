Your order is waiting for payment

Hi {{ $detail['customer_name'] }},

We've saved order #{{ $detail['number'] }}, but the payment wasn't completed. You can pay securely from your order page. Unpaid orders are cancelled after {{ $hours }} hours.

@foreach ($items as $item)
- {{ $item['quantity'] }} x {{ $item['name'] }}{{ $item['variant'] ? ' ('.$item['variant'].')' : '' }}: {{ $item['line_total'] }}
@endforeach
Total: {{ $detail['total'] }}

Complete payment: {{ $orderUrl }}

{{ $brand['name'] }}
{{ $brand['website'] }}
