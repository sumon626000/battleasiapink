@extends('emails.layout', [
    'preheader' => 'Your Battle Asia password was changed on '.$changedAt.'. If this was not you, contact support immediately.',
    'footerNote' => "If you didn't make this change, contact support@battleasia.gg right away.",
])

@section('content')
    <p style="margin:0 0 8px 0; font-size:12px; font-weight:600; letter-spacing:1.5px; text-transform:uppercase; color:#b04cf2;">Security notice</p>
    <h1 class="ba-h1" style="margin:0 0 16px 0; font-size:26px; line-height:34px; font-weight:700; color:#1b0f3b;">Your password was changed</h1>
    <p style="margin:0 0 20px 0;">Hi{{ $name ? ' '.$name : '' }}, this is a confirmation that the password for your Battle Asia account was changed.</p>

    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin:0 0 24px 0;">
        <tr>
            <td bgcolor="#f6f1ff" style="background-color:#f6f1ff; border-left:4px solid #ffb800; border-radius:10px; padding:16px 18px; font-size:14px; line-height:22px; color:#1b0f3b;">
                <strong style="color:#7a2bf5;">When:</strong> {{ $changedAt }}<br />
                <strong style="color:#7a2bf5;">Account:</strong> {{ $email }}
                @if(!empty($ip))
                    <br /><strong style="color:#7a2bf5;">IP address:</strong> {{ $ip }}
                @endif
            </td>
        </tr>
    </table>

    <p style="margin:0 0 20px 0;"><strong>Was this you?</strong> Great — no further action is needed. All other active sessions have been signed out for your safety.</p>
    <p style="margin:0 0 24px 0;"><strong>Wasn't you?</strong> Reset your password immediately and contact our support team so we can secure your account.</p>

    @include('emails.partials.button', ['url' => 'https://battleasia.gg/forgot-password', 'label' => 'Secure my account'])

    <p style="margin:24px 0 0 0; font-size:13px; line-height:20px; color:#5b5272;">Need help? Email <a href="mailto:support@battleasia.gg" style="color:#7a2bf5; text-decoration:none; font-weight:600;">support@battleasia.gg</a>.</p>
@endsection
