@extends('emails.layout', [
    'preheader' => 'Your email is verified. Welcome to Battle Asia — time to join your first match.',
    'footerNote' => "You're receiving this because you just verified your Battle Asia account.",
])

@section('content')
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin:0 0 20px 0;">
        <tr>
            <td align="center">
                <img src="https://battleasia.gg/assets/bac-coin.webp" width="72" height="72" alt="BAC coin" style="display:block; width:72px; height:72px; border:0;" />
            </td>
        </tr>
    </table>
    <h1 class="ba-h1" style="margin:0 0 12px 0; font-size:26px; line-height:34px; font-weight:700; color:#1b0f3b; text-align:center;">Welcome to Battle Asia{{ $name ? ', '.$name : '' }}!</h1>
    <p style="margin:0 0 28px 0; text-align:center; color:#5b5272;">Your email is verified and your account is live. Compete in daily matches, climb the leaderboard and earn BAC rewards.</p>

    {{-- 3 quick steps --}}
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin:0 0 28px 0;">
        @foreach([
            ['1', 'Complete your profile', 'Add your in-game ID and server so we can match you correctly.'],
            ['2', 'Join a match', 'Browse upcoming matches in Play and grab your slot before it fills.'],
            ['3', 'Earn &amp; withdraw', 'Win matches, collect BAC coins and cash out from your wallet.'],
        ] as $step)
        <tr>
            <td style="padding:0 0 12px 0;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td width="44" valign="top" style="width:44px;">
                            <table role="presentation" border="0" cellpadding="0" cellspacing="0"><tr>
                                <td align="center" width="34" height="34" bgcolor="#7a2bf5" style="width:34px; height:34px; border-radius:17px; background-color:#7a2bf5; color:#ffffff; font-size:15px; font-weight:700; line-height:34px;">{{ $step[0] }}</td>
                            </tr></table>
                        </td>
                        <td valign="top" style="padding:4px 0 0 4px; font-size:14px; line-height:21px;">
                            <strong style="color:#1b0f3b;">{{ $step[1] }}</strong><br />
                            <span style="color:#5b5272;">{!! $step[2] !!}</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        @endforeach
    </table>

    @include('emails.partials.button', ['url' => 'https://battleasia.gg/user/play', 'label' => 'Play your first match'])

    <p style="margin:24px 0 0 0; font-size:13px; line-height:20px; color:#5b5272; text-align:center;">Questions? Reply to this email or reach us at <a href="mailto:support@battleasia.gg" style="color:#7a2bf5; text-decoration:none; font-weight:600;">support@battleasia.gg</a>.</p>
@endsection
