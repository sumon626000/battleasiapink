<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Support\M16\AuthFlow;
use App\Support\M16\SecurityLog;
use App\Support\M16\TwoFactor;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 16 — POST /api/v2/users/signin/2fa {challengeToken, code}: completes a 2FA sign-in. */
class TwoFactorLoginController extends Controller
{
    public function verify(Request $request): JsonResponse
    {
        $token = trim((string) $request->input('challengeToken', ''));
        $code = trim((string) $request->input('code', ''));
        if ($token === '' || $code === '') {
            return response()->json(['status' => false, 'message' => 'Challenge and code are required'], 400);
        }
        $ch = TwoFactor::findChallenge($token);
        // W4: admin sign-in challenges can only be completed on the admin endpoint (/api/v3/users/auth/signin/2fa).
        if (! $ch || $ch->consumed_at || $ch->expires_at->isPast() || $ch->client === 'admin') {
            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'This sign-in expired. Please sign in again.'], 401);
        }
        $max = (int) Settings::get('account_security.challenge_max_attempts', 5);
        // Count the attempt first (atomic) so parallel guesses cannot exceed the limit.
        $claimed = TwoFactorChallenge::whereKey($ch->id)->whereNull('consumed_at')->where('attempts', '<', $max)->increment('attempts');
        if (! $claimed) {
            TwoFactorChallenge::whereKey($ch->id)->update(['consumed_at' => now()]);

            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'Too many attempts. Please sign in again.'], 429);
        }
        $user = User::find($ch->user_id);
        if (! $user || ! $user->status || $user->locked_at || ! TwoFactor::enabled($user)) {
            TwoFactorChallenge::whereKey($ch->id)->update(['consumed_at' => now()]);

            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'This sign-in is no longer valid.'], 401);
        }
        $method = TwoFactor::verifyAny($user, $code);
        if (! $method) {
            AuthFlow::failure($request, $user, (string) $user->email, '2fa_failed');
            $left = max(0, $max - (int) $ch->attempts - 1);

            return response()->json(['status' => false, 'message' => 'Invalid code', 'attemptsLeft' => $left, 'errors' => ['code' => 'Invalid code']], 401);
        }
        // single use
        if (TwoFactorChallenge::whereKey($ch->id)->whereNull('consumed_at')->update(['consumed_at' => now()]) !== 1) {
            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'This sign-in was already used.'], 401);
        }
        if ($method === 'recovery') {
            SecurityLog::event((int) $user->id, 'recovery_code_used', 'warning', ['remaining' => TwoFactor::remainingCodes($user)], $request);
        }

        return AuthFlow::issue($user, $request, $method === 'recovery' ? ['recoveryCodeUsed' => true, 'recoveryCodesLeft' => TwoFactor::remainingCodes($user)] : []);
    }
}
