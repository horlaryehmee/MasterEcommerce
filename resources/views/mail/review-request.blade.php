@extends('mail.layouts.brand')

@section('preheader')Tap a star to rate what you bought — it takes ten seconds and helps other shoppers.@endsection

@section('footnote')
    You received this email because of your order #{{ $number }}. <a href="{{ $unsubscribe }}" style="color:#a1a1aa; text-decoration:underline;">Don’t send me review or reminder emails</a>
@endsection

@section('content')
    <h1 class="h1" style="margin:0 0 12px 0; font-family:Arial, Helvetica, sans-serif; font-size:26px; line-height:34px; font-weight:bold; color:#18181b;">How was your order?</h1>
    <p style="margin:0 0 6px 0;">Hi {{ $name }},</p>
    <p style="margin:0;">Thank you for shopping with us! We’d love to know what you think. Tap a star below — it only takes a moment, and your review helps other shoppers choose.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 0 0;">
        @foreach ($rows as $product)
            <tr>
                <td width="72" valign="middle" style="padding:16px 14px 16px 0; border-top:1px solid #f0f0f1;">
                    @if ($product['image'])
                        <img src="{{ $product['image'] }}" alt="" width="64" height="64" style="display:block; width:64px; height:64px; object-fit:cover; border-radius:8px; background-color:#f4f4f5;">
                    @else
                        <div style="width:64px; height:64px; border-radius:8px; background-color:#f4f4f5;"></div>
                    @endif
                </td>
                <td valign="middle" style="padding:16px 0; border-top:1px solid #f0f0f1; font-family:Arial, Helvetica, sans-serif;">
                    <p style="margin:0 0 6px 0; font-size:15px; line-height:20px; font-weight:bold; color:#18181b;">{{ $product['name'] }}</p>
                    {{-- Five large tap targets; a star opens the review form with that rating. --}}
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            @foreach ($product['stars'] as $rating => $url)
                                <td style="padding:0 4px 0 0;">
                                    <a href="{{ $url }}" target="_blank" title="{{ $rating }} {{ $rating === 1 ? 'star' : 'stars' }}" style="display:block; width:36px; height:36px; line-height:36px; text-align:center; font-size:26px; color:#f59e0b; text-decoration:none; border-radius:8px; background-color:#fffbeb;">&#9733;</a>
                                </td>
                            @endforeach
                        </tr>
                    </table>
                    <p style="margin:6px 0 0 0; font-size:12px; line-height:16px; color:#a1a1aa;">1 = poor · 5 = excellent</p>
                </td>
            </tr>
        @endforeach
    </table>

    @if ($brand['phone'] || $brand['email'])
        <p style="margin:24px 0 0 0; font-size:13px; line-height:20px; color:#71717a; text-align:center;">
            Something not right with your order? {{ $brand['email'] ? 'Just reply to this email' : 'Call '.$brand['phone'] }} and we’ll make it right.
        </p>
    @endif
@endsection
