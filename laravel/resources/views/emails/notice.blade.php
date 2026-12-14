@extends('emails.layout', [
    'preheader' => $preheader ?? \Illuminate\Support\Str::limit(trim(strip_tags($body)), 120),
    'footerNote' => "You're receiving this because you have a Battle Asia account.",
])

@section('content')
    <p style="margin:0 0 8px 0; font-size:12px; font-weight:600; letter-spacing:1.5px; text-transform:uppercase; color:#b04cf2;">{{ $label ?? 'Announcement' }}</p>
    <h1 class="ba-h1" style="margin:0 0 16px 0; font-size:26px; line-height:34px; font-weight:700; color:#1b0f3b;">{{ $title }}</h1>
    @if($name)
        <p style="margin:0 0 12px 0;">Hi {{ $name }},</p>
    @endif
    <div style="font-size:15px; line-height:24px; color:#1b0f3b;">{!! $body !!}</div>

    @if(!empty($ctaUrl))
        <div style="margin-top:28px;">
            @include('emails.partials.button', ['url' => $ctaUrl, 'label' => $ctaLabel ?? 'Open Battle Asia'])
        </div>
    @endif
@endsection
