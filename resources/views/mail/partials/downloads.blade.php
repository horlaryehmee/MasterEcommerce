{{-- Digital products: the buyer's download links. Needs $downloads (OrderDownload::toCustomer()), $brand. --}}
@php($available = collect($downloads)->where('available', true))
@if ($available->isNotEmpty())
    <h2 style="margin:28px 0 8px 0; font-family:Arial, Helvetica, sans-serif; font-size:13px; letter-spacing:0.6px; text-transform:uppercase; color:#71717a; font-weight:bold;">Your downloads</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e4e4e7; border-radius:10px;">
        @foreach ($available as $d)
            <tr>
                <td valign="middle" style="padding:12px 14px; font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:20px; color:#18181b; {{ $loop->first ? '' : 'border-top:1px solid #f0f0f1;' }}">
                    <strong>{{ $d['name'] }}</strong>
                    <span style="display:block; font-size:12px; color:#71717a;">
                        {{ collect([$d['format'], $d['size'], $d['remaining'] !== null ? $d['remaining'].' '.($d['remaining'] === 1 ? 'download' : 'downloads').' left' : null, $d['expires'] ? 'until '.$d['expires'] : null])->filter()->implode(' · ') }}
                    </span>
                </td>
                <td align="right" valign="middle" style="padding:12px 14px; {{ $loop->first ? '' : 'border-top:1px solid #f0f0f1;' }}">
                    <a href="{{ $d['url'] }}" target="_blank" style="display:inline-block; padding:8px 16px; font-family:Arial, Helvetica, sans-serif; font-size:13px; font-weight:bold; color:{{ $brand['on_color'] }}; background-color:{{ $brand['color'] }}; text-decoration:none; border-radius:6px; white-space:nowrap;">{{ $d['is_link'] ? 'Open' : 'Download' }}</a>
                </td>
            </tr>
        @endforeach
    </table>
    <p style="margin:8px 0 0 0; font-family:Arial, Helvetica, sans-serif; font-size:12px; line-height:18px; color:#71717a;">These links are personal to your order. You can also download from your order page at any time.</p>
@endif
