@extends('emails.layout')

@section('content')
    {{-- intro --}}
    @foreach ($intro as $line)
        <p style="margin:{{ $loop->first ? '22px' : '14px' }} 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:26px;color:#1F2A24;">{{ $line }}</p>
    @endforeach

    {{-- summary --}}
    @if (! empty($summary))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;background-color:#FFFFFF;border:1px solid #E6DFC9;border-left:4px solid #003726;">
            @foreach ($summary as $row)
                <tr>
                    <td style="padding:14px 20px;{{ ! $loop->last ? 'border-bottom:1px solid #EFE9D8;' : '' }}">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td class="stack" valign="middle" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;letter-spacing:1px;text-transform:uppercase;color:#5E6B63;">{{ $row[0] }}</td>
                                <td class="stack val" valign="middle" align="right" style="font-family:{{ ! empty($row[2]) ? "'Courier New',Courier,monospace" : 'Arial,Helvetica,sans-serif' }};font-size:15px;line-height:22px;font-weight:bold;color:#003726;text-align:right;">{{ $row[1] }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- action --}}
    @if (! empty($actionUrl))
        <div style="padding-top:30px;">
            @include('emails.partials.button', ['url' => $actionUrl, 'label' => $actionText])
        </div>
        <p style="margin:20px 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:19px;color:#5E6B63;">
            {{ __('documents.email.fallback_link') }}<br>
            <a href="{{ $actionUrl }}" style="color:#003726;word-break:break-all;">{{ $actionUrl }}</a>
        </p>
    @endif

    {{-- steps --}}
    @if (! empty($steps))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:30px;">
            <tr>
                <td style="padding-bottom:4px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:16px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:#9A6B0F;">{{ __('documents.email.where_to_begin') }}</td>
            </tr>
            @foreach ($steps as $step)
                <tr>
                    <td style="padding:14px 0;{{ ! $loop->last ? 'border-bottom:1px solid #E6DFC9;' : '' }}">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td width="40" valign="top" style="width:40px;">
                                    <div style="width:28px;height:28px;border-radius:14px;background-color:#003726;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:28px;font-weight:bold;color:#EEB337;text-align:center;">{{ $loop->iteration }}</div>
                                </td>
                                <td valign="top" style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:24px;color:#1F2A24;"><strong style="color:#003726;">{{ $step[0] }}.</strong> {{ $step[1] }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- outro --}}
    @foreach ($outro as $line)
        <p style="margin:{{ $loop->first ? '26px' : '12px' }} 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:23px;color:#4A5650;">{{ $line }}</p>
    @endforeach

    {{-- sign-off --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:30px;border-top:1px solid #E6DFC9;">
        <tr>
            <td valign="middle" style="padding-top:20px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:22px;color:#4A5650;">
                {{ __('documents.email.regards') }}<br>
                @if (! empty($signedBy))
                    <span style="display:inline-block;padding-top:6px;font-family:Georgia,serif;font-size:19px;line-height:26px;font-weight:bold;color:#003726;">{{ $signedBy }}</span><br>
                    <span style="font-size:12px;line-height:18px;letter-spacing:1px;text-transform:uppercase;color:#5E6B63;">{{ $signedTitle ?? '' }}</span>
                @else
                    <span style="display:inline-block;padding-top:4px;font-family:Georgia,serif;font-size:17px;line-height:24px;font-weight:bold;color:#003726;">{{ __('documents.email.team', ['app' => $appName]) }}</span>
                @endif
            </td>
            <td valign="middle" align="right" width="72" style="padding-top:20px;width:72px;">
                <img src="{{ asset('images/brand/seal-variants/fecapme-seal-official-128.png') }}" width="64" height="64" alt="{{ __('documents.seal_alt') }}" style="width:64px;height:64px;">
            </td>
        </tr>
    </table>
@endsection
