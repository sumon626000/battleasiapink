<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BalanceHistory;
use App\Models\ReferralHistory;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Support\Ledger;
use App\Support\ReferralMilestones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    private const PREMIUM_PRICE = 500.0;

    public function withdrawableAmount(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $balance = (float) ($user->balance ?? 0);
        $pending = \App\Models\WithdrawalHistory::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'processing', 'on_hold'])->orderByDesc('id')->first(['id', 'coin_amount', 'status']); // M06: on_hold counts as open
        $withdrawn = (float) \App\Models\WithdrawalHistory::where('user_id', $user->id)
            ->where('status', 'completed')->sum('coin_amount');

        // Node/web/app contract: withdrawableAmount + hasPendingWithdrawal (withdrawable kept as alias).
        return response()->json(['status' => true, 'data' => [
            'withdrawable' => $balance,
            'withdrawableAmount' => $balance,
            'balance' => $balance,
            'hasPendingWithdrawal' => (bool) $pending,
            'pendingWithdrawalId' => $pending ? (string) $pending->id : null,
            'pendingWithdrawalAmount' => $pending ? (float) $pending->coin_amount : 0, // Module 06
            'pendingWithdrawalStatus' => $pending ? $pending->status : null,      // Module 06
            'alreadyWithdrawn' => $withdrawn,
            'totalMatchBets' => 0,
        ]]);
    }

    public function balanceHistory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $rows = BalanceHistory::where('user_id', $user->id)
            ->orderByDesc('id')->limit(100)->get()
            ->map(fn ($r) => [
                'id' => (string) $r->id,
                'amount' => (float) $r->amount,
                'type' => $r->type,
                'balanceBefore' => (float) $r->balance_before,
                'balanceAfter' => (float) $r->balance_after,
                'detail' => $r->detail,
                'createdAt' => $r->created_at?->toIso8601String(),
            ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function tip(Request $request): JsonResponse
    {
        // Module 06: settings-driven fee/limits, Idempotency-Key, ordered row locks, suspicious-transaction holds,
        // wallet.transfer_* events. Module 16 wallet PIN is enforced inside. Response keeps {data:{balance}}.
        return \App\Support\M06\Ops::transfer($request);
    }

    // Referred users (one row per invited player) with per-user commission totals — mirrors Node.
    public function referrals(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $referred = User::where('referred_by', $user->id)->orderByDesc('id')
            ->get(['id', 'username', 'email', 'status', 'avatar', 'created_at']);

        $agg = $referred->isEmpty() ? collect() : ReferralHistory::where('referrer_id', $user->id)
            ->whereIn('referred_user_id', $referred->pluck('id'))
            ->groupBy('referred_user_id')
            ->selectRaw('referred_user_id, SUM(commission_amount) AS total_earnings, SUM(deposit_amount) AS total_deposits, COUNT(*) AS deposit_count, MAX(created_at) AS last_commission_at')
            ->get()
            ->keyBy('referred_user_id');

        $rows = $referred->map(function (User $u) use ($agg) {
            $a = $agg->get($u->id);
            $id = (string) $u->id;
            $status = $u->status ? 'active' : 'inactive';
            $earned = (float) ($a->total_earnings ?? 0);

            return [
                '_id' => $id,
                'id' => $id,
                'userId' => $id,
                'username' => $u->username,
                'email' => $u->email,
                'avatar' => $u->avatar ?: '',
                'status' => $status,
                'joinedAt' => $u->created_at?->toIso8601String(),
                'createdAt' => $u->created_at?->toIso8601String(),
                'earnings' => $earned,
                'totalEarnings' => $earned,
                'totalDeposits' => (float) ($a->total_deposits ?? 0),
                'depositCount' => (int) ($a->deposit_count ?? 0),
                'lastCommissionAt' => $a && $a->last_commission_at ? \Illuminate\Support\Carbon::parse($a->last_commission_at)->toIso8601String() : null,
                'user' => ['id' => $id, 'username' => $u->username, 'email' => $u->email, 'status' => $status],
            ];
        })->values();

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $rows->count(), 'referralCode' => $user->referral_code]]);
    }

    // Commission events (one row per referred deposit) — mirrors Node.
    public function referralCommissions(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $limit = max(1, min(100, (int) $request->query('limit', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $base = ReferralHistory::where('referrer_id', $user->id);
        $total = (float) (clone $base)->sum('commission_amount');
        $count = (clone $base)->count();
        $rows = (clone $base)->orderByDesc('id')->skip(($page - 1) * $limit)->limit($limit)->get();
        $names = User::whereIn('id', $rows->pluck('referred_user_id')->unique())->get(['id', 'username', 'email'])->keyBy('id');

        $results = $rows->map(function ($h) use ($names) {
            $ref = $names->get($h->referred_user_id);

            return [
                '_id' => (string) $h->id,
                'id' => (string) $h->id,
                'referredUserId' => (string) $h->referred_user_id,
                'referredUsername' => $ref?->username ?? '',
                'referredEmail' => $ref?->email ?? '',
                'depositAmount' => (float) $h->deposit_amount,
                'commissionRate' => (float) $h->commission_rate,
                'commissionAmount' => (float) $h->commission_amount,
                'depositSource' => $h->deposit_source ?: 'manual',
                'status' => $h->status,
                'createdAt' => $h->created_at?->toIso8601String(),
            ];
        })->values();

        return response()->json(['status' => true, 'data' => ['totalCommission' => $total, 'results' => $results, 'count' => $count, 'total' => $count]]);
    }

    public function referralStats(Request $request): JsonResponse
    {
        // Module 10: served by the referral system (same fields + additions)
        return app(\App\Http\Controllers\Api\M10\ReferralController::class)->legacyStats($request);
    }

    public function referralSettings(): JsonResponse
    {
        // Module 10: commission rate is admin-configurable (Settings Hub `referral.commission_rate`)
        return app(\App\Http\Controllers\Api\M10\ReferralController::class)->legacySettings();
    }

    public function premiumDetails(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'data' => [
            'isPremium' => $user->isPremiumActive(),
            'premiumSince' => $user->premium_since?->toIso8601String(),
            'premiumExpiresAt' => $user->premium_expires_at?->toIso8601String(),
            'price' => self::PREMIUM_PRICE,
            'durationDays' => 30,
        ]]);
    }

    public function premiumActivate(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $price = self::PREMIUM_PRICE;
        // Module 06: Idempotency-Key replay returns the current state instead of charging again.
        $idem = trim((string) $request->header('Idempotency-Key', ''));
        $premKey = $idem !== '' ? 'premium:'.$user->id.':'.mb_substr($idem, 0, 80) : null;
        if ($premKey && \App\Models\LedgerEntry::where('idempotency_key', $premKey)->exists()) {
            $cur = User::find($user->id);

            return response()->json(['status' => true, 'user' => \App\Support\UserSerializer::serialize($cur), 'data' => [
                'isPremium' => $cur->isPremiumActive(), 'premiumExpiresAt' => $cur->premium_expires_at?->toIso8601String(), 'balance' => (float) $cur->balance, 'replayed' => true,
            ]]);
        }

        try {
            $result = DB::transaction(function () use ($user, $price, $premKey) {
                $u = User::whereKey($user->id)->lockForUpdate()->first();
                if ((float) $u->balance < $price) {
                    throw new \RuntimeException('INSUFFICIENT');
                }
                $before = (float) $u->balance;
                $u->balance = $before - $price;
                $u->is_premium = true;
                $u->premium_since = now();
                $base = ($u->premium_expires_at && $u->premium_expires_at->isFuture()) ? $u->premium_expires_at : now();
                $u->premium_expires_at = $base->copy()->addDays(30);
                $u->save();

                Ledger::transfer(Ledger::userWallet($u->id), 'platform:fees', $price, $u->id, 'premium', null, $premKey);
                BalanceHistory::create([
                    'user_id' => $u->id, 'amount' => -$price, 'type' => 'premium',
                    'balance_before' => $before, 'balance_after' => $u->balance,
                    'detail' => ['premiumExpiresAt' => $u->premium_expires_at->toIso8601String()],
                ]);

                return $u;
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'INSUFFICIENT') {
                return response()->json(['status' => false, 'message' => 'Insufficient balance'], 400);
            }
            throw $e;
        }

        return response()->json(['status' => true, 'user' => \App\Support\UserSerializer::serialize($result), 'data' => [
            'isPremium' => true,
            'premiumExpiresAt' => $result->premium_expires_at?->toIso8601String(),
            'balance' => (float) $result->balance,
        ]]);
    }

    public function transferSettings(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => \App\Support\M06\Ops::transferSettings()]); // Module 06: Settings Hub `wallet.transfer_*`
    }

    public function transferHistory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $me = (string) $user->id;
        $limit = max(1, min(100, (int) $request->query('limit', 20)));
        $rows = UserTransferHistory::where(function ($q) use ($user) {
            $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id);
        })->orderByDesc('id')->limit($limit)->get();
        $names = User::whereIn('id', $rows->pluck('sender_id')->merge($rows->pluck('recipient_id'))->unique())
            ->pluck('username', 'id');

        // Mirrors Node serializeUserTransferHistory (direction sent|received + usernames).
        $results = $rows->map(function ($r) use ($me, $names) {
            $isSender = (string) $r->sender_id === $me;
            $sender = (string) ($names[$r->sender_id] ?? '');
            $recipient = (string) ($names[$r->recipient_id] ?? '');

            return [
                '_id' => (string) $r->id,
                'id' => (string) $r->id,
                'direction' => $isSender ? 'sent' : 'received',
                'senderId' => (string) $r->sender_id,
                'senderUsername' => $sender,
                'recipientId' => (string) $r->recipient_id,
                'recipientUsername' => $recipient,
                'counterpartyUsername' => $isSender ? $recipient : $sender,
                'amount' => (float) $r->amount,
                'feeAmount' => (float) $r->fee_amount,
                'feePercent' => (float) $r->fee_percent,
                'totalDebited' => (float) $r->total_debited,
                'note' => $r->note ?: '',
                'status' => $r->status,
                'createdAt' => $r->created_at?->toIso8601String(),
                'reference' => \App\Support\M06\Money::ref('transfer', $r->id), // Module 06
                'held' => $r->status === 'on_hold',
            ];
        })->values();

        return response()->json(['status' => true, 'data' => ['results' => $results, 'count' => $results->count()]]);
    }
}
