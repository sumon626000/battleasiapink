@extends('emails.layout', ['preheader' => "Your Battle Asia verification code is {$code}. It expires in {$ttl} minutes."])

@section('content')
    <p style="margin:0 0 8px 0; font-size:12px; font-weight:600; letter-spacing:1.5px; text-transform:uppercase; color:#b04cf2;">Email verification</p>
    <h1 class="ba-h1" style="margin:0 0 16px 0; font-size:26px; line-height:34px; font-weight:700; color:#1b0f3b;">Confirm your email</h1>
    <p style="margin:0;">Hi{{ $name ? ' '.$name : '' }}, welcome to the arena! Enter the code below to verify your email and activate your Battle Asia account.</p>

    @include('emails.partials.code-box', ['code' => $code, 'ttl' => $ttl])

    <p style="margin:0 0 8px 0; font-size:13px; line-height:20px; color:#5b5272;">For your security, never share this code with anyone. The Battle Asia team will never ask you for it.</p>
    <p style="margin:0; font-size:13px; line-height:20px; color:#5b5272;">Didn't create an account? You can safely ignore this email.</p>
@endsection
