@php
    $org = config('documents');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $heading }}</title>
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <style>table, td, div, p, a, h1 { font-family: Arial, Helvetica, sans-serif !important; }</style>
    <![endif]-->
    <style>
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; border-collapse: collapse; }
        img { -ms-interpolation-mode: bicubic; border: 0; outline: none; text-decoration: none; display: block; }
        body { margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #F3EFE3; }
        a { color: #003726; }
        .btn-link:hover { background-color: #00231D !important; }
        @media screen and (max-width: 620px) {
            .container { width: 100% !important; max-width: 100% !important; }
            .gutter { padding-left: 0 !important; padding-right: 0 !important; padding-top: 0 !important; }
            .px { padding-left: 24px !important; padding-right: 24px !important; }
            .h1 { font-size: 25px !important; line-height: 32px !important; }
            .btn-wrap { width: 100% !important; }
            .btn-link { display: block !important; padding-left: 16px !important; padding-right: 16px !important; }
            .stack { display: block !important; width: 100% !important; }
            .val { text-align: left !important; padding-top: 4px; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#F3EFE3;">
    {{-- Inbox preview text --}}
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        {{ $preheader ?? $heading }}
        &#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F3EFE3" style="background-color:#F3EFE3;">
        <tr>
            <td align="center" class="gutter" style="padding:32px 16px 40px 16px;">

                <!--[if mso]><table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">

                    {{-- ============ HEADER: emblem on green ============ --}}
                    <tr>
                        <td bgcolor="#003726" style="background-color:#003726;padding:22px 32px;" class="px">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td valign="middle" width="56" style="width:56px;">
                                        <img src="{{ asset('images/brand/fecapme-emblem-128.png') }}" width="56" height="56" alt="FECAPME" style="width:56px;height:56px;">
                                    </td>
                                    <td valign="middle" style="padding-left:14px;">
                                        <div style="font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:28px;font-weight:bold;letter-spacing:2px;color:#FFFFFF;">FECAPME</div>
                                        <div style="padding-top:3px;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:15px;color:#EEB337;">{{ __('documents.motto') }}</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    {{-- gold rule --}}
                    <tr><td bgcolor="#CD911A" style="background-color:#CD911A;height:4px;font-size:1px;line-height:4px;">&nbsp;</td></tr>

                    {{-- ============ BODY ============ --}}
                    <tr>
                        <td bgcolor="#FBF8EE" class="px" style="background-color:#FBF8EE;padding:40px 44px 40px 44px;border-left:1px solid #E6DFC9;border-right:1px solid #E6DFC9;">
                            @if (! empty($eyebrow))
                                <div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:16px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:#9A6B0F;">{{ $eyebrow }}</div>
                            @endif

                            <h1 class="h1" style="margin:{{ empty($eyebrow) ? '0' : '10px' }} 0 0 0;font-family:Georgia,'Times New Roman',serif;font-size:28px;line-height:36px;font-weight:bold;color:#003726;">{{ $heading }}@if (! empty($headingEm)) <span style="color:#9A6B0F;">{{ $headingEm }}</span>@endif</h1>

                            <table role="presentation" width="64" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;">
                                <tr><td bgcolor="#CD911A" style="background-color:#CD911A;height:3px;font-size:1px;line-height:3px;">&nbsp;</td></tr>
                            </table>

                            @yield('content')
                        </td>
                    </tr>

                    {{-- ============ FOOTER ============ --}}
                    <tr>
                        <td bgcolor="#00231D" class="px" style="background-color:#00231D;padding:26px 44px;">
                            <div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;font-weight:bold;color:#FFFFFF;">{{ $org['legal_name'] }}</div>
                            <div style="padding-top:6px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:21px;color:#D6D5C3;">
                                {{ $org['address'] }}<br>
                                <a href="mailto:{{ $org['email'] }}" style="color:#EEB337;text-decoration:none;">{{ $org['email'] }}</a>
                                @if (! empty($org['phone'])) &nbsp;&middot;&nbsp; {{ $org['phone'] }} @endif
                                &nbsp;&middot;&nbsp;
                                <a href="{{ url('/') }}" style="color:#EEB337;text-decoration:none;">{{ $org['website'] }}</a>
                                &nbsp;&middot;&nbsp;
                                <a href="{{ route('privacy') }}" style="color:#EEB337;text-decoration:none;">{{ __('documents.email.privacy') }}</a>
                            </div>
                            <div style="padding-top:12px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#A9B2A8;">
                                {{ $footerNote ?? __('documents.email.footer_note') }}<br>
                                &copy; {{ now()->year }} {{ config('app.legal_name') }}. {{ __('documents.email.rights') }} &middot; Powered by <a href="https://opesware.com" style="color:#A9B2A8;text-decoration:none;">opesware.com</a>
                            </div>
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->

            </td>
        </tr>
    </table>
</body>
</html>
