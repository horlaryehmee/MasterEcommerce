@extends('mail.layouts.brand')

@section('preheader'){{ $deal ? 'Use code '.$deal['code'].' for '.$deal['offer'].' — your cart is saved.' : 'Your cart is saved — pick up right where you left off.' }}@endsection

@section('footnote')
    You received this email because you started a checkout on our website. <a href="{{ $unsubscribe }}" style="color:#a1a1aa; text-decoration:underline;">Don’t send me reminder emails</a>
@endsection

@section('content')
    <h1 class="h1" style="margin:0 0 12px 0; font-family:Arial, Helvetica, sans-serif; font-size:26px; line-height:34px; font-weight:bold; color:#18181b;">
        {{ $step > 1 ? 'Still thinking it over?' : 'You left something behind' }}
    </h1>
    <p style="margin:0 0 6px 0;">Hi{{ $name ? ' '.$name : '' }},</p>
    <p style="margin:0;">
        @if ($step > 1)
            Your cart is still saved, but popular items can sell out. Finish your order in a couple of taps — your details are already filled in.
        @else
            You didn’t quite finish your order, so we’ve saved your cart for you. Pick up right where you left off — your details are already filled in.
        @endif
    </p>

    @if ($deal)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 0 0;">
            <tr>
                <td align="center" style="padding:18px; border:2px dashed {{ $brand['color'] }}; border-radius:12px; font-family:Arial, Helvetica, sans-serif;">
                    <p style="margin:0; font-size:13px; letter-spacing:0.6px; text-transform:uppercase; color:#71717a;">Just for you: {{ $deal['offer'] }}</p>
                    <p style="margin:6px 0 0 0; font-size:24px; line-height:30px; font-weight:bold; letter-spacing:2px; color:#18181b;">{{ $deal['code'] }}</p>
                    <p style="margin:6px 0 0 0; font-size:12px; color:#71717a;">Already applied when you use the button below{{ $deal['ends'] ? ' · ends '.$deal['ends'] : '' }}.</p>
                </td>
            </tr>
        </table>
    @endif

    <h2 style="margin:28px 0 8px 0; font-family:Arial, Helvetica, sans-serif; font-size:13px; letter-spacing:0.6px; text-transform:uppercase; color:#71717a; font-weight:bold;">Your cart</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        @foreach ($items as $item)
            <tr>
                <td width="72" valign="top" style="padding:14px 14px 14px 0; border-bottom:1px solid #f0f0f1;">
                    @if ($item['email_image'])
                        <img src="{{ $item['email_image'] }}" alt="" width="64" height="64" style="display:block; width:64px; height:64px; object-fit:cover; border-radius:8px; background-color:#f4f4f5;">
                    @else
                        <div style="width:64px; height:64px; border-radius:8px; background-color:#f4f4f5;"></div>
                    @endif
                </td>
                <td valign="top" style="padding:14px 8px 14px 0; border-bottom:1px solid #f0f0f1; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:20px; color:#18181b;">
                    <strong>{{ $item['name'] }}</strong>
                    @if ($item['variant'])<br><span style="color:#71717a; font-size:13px;">{{ $item['variant'] }}</span>@endif
                    <br><span style="color:#71717a; font-size:13px;">Qty {{ $item['quantity'] }}</span>
                </td>
                <td valign="top" align="right" style="padding:14px 0; border-bottom:1px solid #f0f0f1; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:20px; font-weight:bold; color:#18181b; white-space:nowrap;">{{ $item['line_total'] }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="2" style="padding:12px 0 0 0; font-family:Arial, Helvetica, sans-serif; font-size:15px; font-weight:bold; color:#18181b;">Subtotal</td>
            <td align="right" style="padding:12px 0 0 0; font-family:Arial, Helvetica, sans-serif; font-size:16px; font-weight:bold; color:#18181b;">{{ $subtotal }}</td>
        </tr>
    </table>

    @include('mail.partials.button', ['url' => $url, 'label' => 'Complete my order'])

    @if ($brand['phone'] || $brand['email'])
        <p style="margin:24px 0 0 0; font-size:13px; line-height:20px; color:#71717a; text-align:center;">
            Questions about sizes, delivery or payment? {{ $brand['email'] ? 'Reply to this email' : '' }}{{ $brand['email'] && $brand['phone'] ? ' or call ' : ($brand['phone'] ? 'Call ' : '') }}{{ $brand['phone'] }}.
        </p>
    @endif
@endsection
