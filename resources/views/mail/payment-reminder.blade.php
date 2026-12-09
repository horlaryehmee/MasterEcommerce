@extends('mail.layouts.brand')

@section('preheader')Your order #{{ $detail['number'] }} is saved, but the payment didn’t go through. Pay in a couple of taps.@endsection

@section('footnote')
    You received this email because of your order #{{ $detail['number'] }} on our website.
@endsection

@section('content')
    <h1 class="h1" style="margin:0 0 12px 0; font-family:Arial, Helvetica, sans-serif; font-size:26px; line-height:34px; font-weight:bold; color:#18181b;">Your order is waiting for payment</h1>
    <p style="margin:0 0 6px 0;">Hi {{ $detail['customer_name'] }},</p>
    <p style="margin:0;">We’ve saved order #{{ $detail['number'] }}, but the payment wasn’t completed. If something went wrong, no worries — you can pay securely from your order page. Unpaid orders are cancelled after {{ $hours }} hours, so items aren’t held forever.</p>

    @include('mail.partials.button', ['url' => $orderUrl, 'label' => 'Complete payment'])

    <h2 style="margin:28px 0 8px 0; font-family:Arial, Helvetica, sans-serif; font-size:13px; letter-spacing:0.6px; text-transform:uppercase; color:#71717a; font-weight:bold;">Your order</h2>
    @include('mail.partials.items')

    @if ($brand['phone'] || $brand['email'])
        <p style="margin:24px 0 0 0; font-size:13px; line-height:20px; color:#71717a; text-align:center;">
            Had trouble paying? {{ $brand['email'] ? 'Reply to this email' : '' }}{{ $brand['email'] && $brand['phone'] ? ' or call ' : ($brand['phone'] ? 'Call ' : '') }}{{ $brand['phone'] }} and we’ll help.
        </p>
    @endif
@endsection
