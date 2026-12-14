{{-- Bulletproof CTA button. Vars: $url, $label --}}
<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto;">
    <tr>
        <td align="center" bgcolor="#7a2bf5" style="border-radius:10px; background-color:#7a2bf5; background-image:linear-gradient(135deg,#7a2bf5 0%,#b04cf2 100%);">
            <a href="{{ $url }}" target="_blank" style="display:inline-block; padding:14px 32px; font-family:'Poppins','Inter','Segoe UI',Helvetica,Arial,sans-serif; font-size:15px; font-weight:600; color:#ffffff; text-decoration:none; border-radius:10px; mso-padding-alt:0; line-height:20px;">
                <!--[if mso]><i style="letter-spacing:32px; mso-font-width:-100%; mso-text-raise:28pt;">&nbsp;</i><![endif]-->
                <span style="mso-text-raise:14pt;">{{ $label }}</span>
                <!--[if mso]><i style="letter-spacing:32px; mso-font-width:-100%;">&nbsp;</i><![endif]-->
            </a>
        </td>
    </tr>
</table>
