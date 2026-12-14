@extends('emails.layout', ['preheader' => "Your Battle Asia password reset code is {$code}. It expires in {$ttl} minutes."])

@section('content')
    <p style="margin:0 0 8px 0; font-size:12px; font-weight:600; letter-spacing:1.5px; text-transform:uppercase; color:#b04cf2;">Password reset</p>
    <h1 class="ba-h1" style="margin:0 0 16px 0; font-size:26px; line-height:34px; font-weight:700; color:#1b0f3b;">Reset your password</h1>
    <p style="margin:0;">Hi{{ $name ? ' '.$name : '' }}, we received a request to reset the password for your Battle Asia account. Use the code below to continue.</p>

    @include('emails.partials.code-box', ['code' => $code, 'ttl' => $ttl])

    <p style="margin:0 0 8px 0; font-size:13px; line-height:20px; color:#5b5272;">If you didn't request a password reset, no action is needed — your password stays the same. If you're worried about your account, contact <a href="mailto:support@battleasia.gg" style="color:#7a2bf5; text-decoration:none; font-weight:600;">support@battleasia.gg</a>.</p>
@endsection
