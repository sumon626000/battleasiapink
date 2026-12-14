{{-- Big 6-digit code box. Vars: $code, $ttl --}}
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin:24px 0;">
    <tr>
        <td align="center" bgcolor="#f6f1ff" style="background-color:#f6f1ff; border:1px solid #e4d8fb; border-radius:12px; padding:22px 16px;">
            <div class="ba-code" style="font-family:'Poppins','Inter','Segoe UI',Helvetica,Arial,sans-serif; font-size:36px; font-weight:700; line-height:44px; letter-spacing:8px; color:#1b0f3b;">{{ $code }}</div>
            <div style="font-family:'Inter','Poppins','Segoe UI',Helvetica,Arial,sans-serif; font-size:12px; line-height:18px; color:#7b7490; margin-top:8px;">Code expires in <strong style="color:#7a2bf5;">{{ $ttl }} minutes</strong></div>
        </td>
    </tr>
</table>
