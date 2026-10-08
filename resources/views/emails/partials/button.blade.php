{{-- Bulletproof button: real padding (not line-height), VML for Outlook, full width on phones.
     Brand style: primary green with a gold keyline, white label. --}}
<table role="presentation" class="btn-wrap" cellpadding="0" cellspacing="0" border="0" style="margin:0;">
    <tr>
        <td align="left">
            <!--[if mso]>
            <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="{{ $url }}" style="height:50px;v-text-anchor:middle;width:280px;" arcsize="12%" strokecolor="#CD911A" strokeweight="1px" fillcolor="#003726">
                <w:anchorlock/>
                <center style="color:#FFFFFF;font-family:Arial,sans-serif;font-size:15px;font-weight:bold;">{{ $label }}</center>
            </v:roundrect>
            <![endif]-->
            <!--[if !mso]><!-->
            <table role="presentation" class="btn-wrap" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td align="center" bgcolor="#003726" style="background-color:#003726;border:1px solid #CD911A;border-radius:6px;">
                        <a class="btn-link" href="{{ $url }}" target="_blank" style="display:inline-block;padding:15px 34px;background-color:#003726;border-radius:6px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:20px;font-weight:bold;text-decoration:none;color:#FFFFFF;text-align:center;mso-hide:all;">{{ $label }} &rarr;</a>
                    </td>
                </tr>
            </table>
            <!--<![endif]-->
        </td>
    </tr>
</table>
