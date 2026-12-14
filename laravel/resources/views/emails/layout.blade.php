<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="x-apple-disable-message-reformatting" />
    <meta name="color-scheme" content="light" />
    <meta name="supported-color-schemes" content="light" />
    <title>{{ $subject ?? 'Battle Asia' }}</title>
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <![endif]-->
    <!--[if !mso]><!-->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet" type="text/css" />
    <!--<![endif]-->
    <style type="text/css">
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { -ms-interpolation-mode: bicubic; border: 0; outline: none; text-decoration: none; }
        body { margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #f3f0fa; }
        a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; }
        .ba-code { letter-spacing: 8px !important; }
        @media only screen and (max-width: 600px) {
            .ba-wrap { width: 100% !important; }
            .ba-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .ba-code { font-size: 30px !important; letter-spacing: 6px !important; }
            .ba-h1 { font-size: 22px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f3f0fa; font-family:'Poppins','Inter','Segoe UI',Helvetica,Arial,sans-serif;">
@isset($preheader)
    <div style="display:none; font-size:1px; color:#f3f0fa; line-height:1px; max-height:0; max-width:0; opacity:0; overflow:hidden; mso-hide:all;">{{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;</div>
@endisset

<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f3f0fa;">
    <tr>
        <td align="center" style="padding:32px 12px;">
            <!--[if mso]><table role="presentation" border="0" cellpadding="0" cellspacing="0" width="560"><tr><td><![endif]-->
            <table role="presentation" class="ba-wrap" border="0" cellpadding="0" cellspacing="0" width="560" style="width:560px; max-width:560px; margin:0 auto;">

                {{-- Logo header --}}
                <tr>
                    <td align="center" style="padding:0 0 20px 0;">
                        <a href="https://battleasia.gg" target="_blank" style="text-decoration:none;">
                            <img src="https://battleasia.gg/assets/logo-battleasia.png" width="150" alt="Battle Asia" style="display:block; width:150px; max-width:150px; height:auto; border:0;" />
                        </a>
                    </td>
                </tr>

                {{-- Card --}}
                <tr>
                    <td style="background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 8px 28px rgba(27,15,59,0.08);">
                        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                            {{-- Gradient top bar --}}
                            <tr>
                                <td height="6" bgcolor="#7a2bf5" style="height:6px; line-height:6px; font-size:0; background-color:#7a2bf5; background-image:linear-gradient(90deg,#7a2bf5 0%,#b04cf2 70%,#ffb800 100%); border-radius:16px 16px 0 0;">&nbsp;</td>
                            </tr>
                            <tr>
                                <td class="ba-pad" style="padding:36px 40px 32px 40px; color:#1b0f3b; font-family:'Poppins','Inter','Segoe UI',Helvetica,Arial,sans-serif; font-size:15px; line-height:24px;">
                                    @yield('content')
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td align="center" class="ba-pad" style="padding:24px 24px 0 24px; font-family:'Inter','Poppins','Segoe UI',Helvetica,Arial,sans-serif; font-size:12px; line-height:18px; color:#7b7490;">
                        <p style="margin:0 0 6px 0; color:#1b0f3b; font-weight:600;">Battle Asia &middot; <a href="https://battleasia.gg" style="color:#7a2bf5; text-decoration:none;">battleasia.gg</a> &middot; <a href="mailto:support@battleasia.gg" style="color:#7a2bf5; text-decoration:none;">support@battleasia.gg</a></p>
                        <p style="margin:0 0 6px 0;">{{ $footerNote ?? "If you didn't request this email, you can safely ignore it." }}</p>
                        <p style="margin:0; color:#a39bb8;">&copy; {{ date('Y') }} Battle Asia. All rights reserved.</p>
                    </td>
                </tr>

            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td>
    </tr>
</table>
</body>
</html>
