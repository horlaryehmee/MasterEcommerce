How was your order?

Hi {{ $name }},

Thank you for shopping with us! We'd love to know what you think. Choose a rating for each product (1 = poor, 5 = excellent):

@foreach ($rows as $product)
{{ $product['name'] }}
@foreach ($product['stars'] as $rating => $url)
  {{ $rating }} {{ $rating === 1 ? 'star' : 'stars' }}: {{ $url }}
@endforeach

@endforeach
{{ $brand['name'] }}
{{ $brand['website'] }}

Don't send me review or reminder emails: {{ $unsubscribe }}
