<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Support\Audit;
use App\Support\M16\AdminSecurity;
use App\Support\M16\SecurityLog;
use App\Support\M16\TwoFactor;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** W4 — POST /api/v3/users/auth/signin/2fa {challengeToken, code}: completes an ADMIN 2FA sign-in (TOTP or recovery code). */
class AdminTwoFactorLoginController extends Controller
{
    public function verify(Request $request): JsonResponse
    {
        $token = trim((string) $request->input('challengeToken', ''));
        $code = trim((string) $request->input('code', ''));
        if ($token === '' || $code === '') {
            return response()->json(['status' => false, 'message' => 'Challenge and code are required'], 400);
        }
        $ch = TwoFactor::findChallenge($token);
        if (! $ch || $ch->client !== AdminSecurity::CLIENT || $ch->consumed_at || $ch->expires_at->isPast()) {
            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'This sign-in expired. Please sign in again.'], 401);
        }
        $user = User::find($ch->user_id);
        if (! $user || ! $user->status || $user->locked_at || ! $user->isAdminRole() || ! TwoFactor::enabled($user)) {
            TwoFactorChallenge::whereKey($ch->id)->update(['consumed_at' => now()]);

            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'This sign-in is no longer valid.'], 401);
        }
        if (($wait = AdminSecurity::lockoutSeconds($user)) > 0) {
            TwoFactorChallenge::whereKey($ch->id)->update(['consumed_at' => now()]);

            return AdminSecurity::lockedOutResponse($wait);
        }
        $max = (int) Settings::get('account_security.challenge_max_attempts', 5);
        // Count the attempt first (atomic) so parallel guesses cannot exceed the limit.
        $claimed = TwoFactorChallenge::whereKey($ch->id)->whereNull('consumed_at')->where('attempts', '<', $max)->increment('attempts');
        if (! $claimed) {
            TwoFactorChallenge::whereKey($ch->id)->update(['consumed_at' => now()]);

            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'Too many attempts. Please sign in again.'], 429);
        }
        $method = TwoFactor::verifyAny($user, $code);
        if (! $method) {
            AdminSecurity::failure($request, $user, (string) $user->email, 'admin_2fa_failed');
            $left = max(0, $max - (int) $ch->attempts - 1);
            if (($wait = AdminSecurity::lockoutSeconds($user)) > 0) {
                TwoFactorChallenge::whereKey($ch->id)->update(['consumed_at' => now()]);

                return AdminSecurity::lockedOutResponse($wait);
            }

            return response()->json(['status' => false, 'message' => 'Invalid code', 'attemptsLeft' => $left, 'errors' => ['code' => 'Invalid code']], 401);
        }
        if (TwoFactorChallenge::whereKey($ch->id)->whereNull('consumed_at')->update(['consumed_at' => now()]) !== 1) {
            return response()->json(['status' => false, 'challengeExpired' => true, 'message' => 'This sign-in was already used.'], 401);
        }
        $extra = [];
        if ($method === 'recovery') {
            $left = TwoFactor::remainingCodes($user);
            SecurityLog::event((int) $user->id, 'admin_recovery_code_used', 'warning', ['remaining' => $left], $request);
            Audit::log((int) $user->id, 'admin_security.recovery_code_used', 'user', (string) $user->id, [], ['remaining' => $left]);
            $extra = ['recoveryCodeUsed' => true, 'recoveryCodesLeft' => $left];
        }

        return AdminSecurity::issue($user, $request, $method, $extra);
    }
}
