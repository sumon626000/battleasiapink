<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BalanceHistory;
use App\Models\BusinessWallet;
use App\Models\DepositHistory;
use App\Models\PaymentChannel;
use App\Models\User;
use App\Models\WithdrawalHistory;
use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentsController extends Controller
{
    // ---- deposits ----
    public function depositSubmit(Request $request): JsonResponse
    {
        // Module 06: server-side quote (rate/fee/limits snapshot), coupons, idempotency, events.
        return \App\Support\M06\Ops::submitDeposit($request);
    }

    public function depositMyHistory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $rows = DepositHistory::where('user_id', $user->id)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($r) => $this->deposit($r));

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function depositShow(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $row = DepositHistory::where('id', $id)->where('user_id', $user->id)->first();
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->deposit($row)]);
    }

    // ---- withdrawals ----
    public function withdrawalSubmit(Request $request): JsonResponse
    {
        // Module 06: quote + limits + suspicious-transaction holds; Module 16 wallet PIN is enforced inside.
        return \App\Support\M06\Ops::submitWithdrawal($request);
    }

    public function withdrawalMyHistory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $rows = WithdrawalHistory::where('user_id', $user->id)->orderByDesc('id')->limit(100)->get()
            ->map(fn ($r) => $this->withdrawal($r));

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function withdrawalCancel(Request $request, string $id): JsonResponse
    {
        return \App\Support\M06\Ops::cancelWithdrawal($request, $id); // Module 06 (also cancels on-hold requests)
    }

    public function withdrawalShow(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $row = WithdrawalHistory::where('id', $id)->where('user_id', $user->id)->first();
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->withdrawal($row)]);
    }

    // ---- public lists ----
    public function businessWalletsPublic(): JsonResponse
    {
        $rows = BusinessWallet::where('enabled', true)->get()->map(fn ($w) => [
            'id' => (string) $w->id,
            'channelId' => $w->channel_id ? (string) $w->channel_id : null,
            'walletAddress' => $w->wallet_address,
            'currencyType' => $w->currency_type,
            'qrCode' => $w->qr_code,
            // Module 06: snake_case aliases the shop web reads
            'channel_id' => $w->channel_id ? (string) $w->channel_id : null,
            'wallet_address' => $w->wallet_address,
            'currency_type' => $w->currency_type,
            'qr_code' => $w->qr_code,
        ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function paymentChannelsPublic(): JsonResponse
    {
        $rows = PaymentChannel::where('enabled', true)->get()->map(fn ($c) => [
            'id' => (string) $c->id,
            'channelName' => $c->channel_name,
            'channel_name' => $c->channel_name,
            'description' => $c->description,
            'icon' => $c->icon,
        ] + \App\Support\M06\Channels::serialize($c)); // Module 06: country/currency/network/limits/fees/ETA

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function couponsApply(Request $request): JsonResponse
    {
        // Module 06: admin promo codes + Module 3 wallet coupons (bonus BAC). Legacy shape {code, kind, value, label, bonusCoins}.
        $user = \App\Support\M06\OptionalAuth::user($request);
        $coin = round((float) $request->input('coin_amount', 0), 2);
        $res = \App\Support\M06\Promo::check((string) $request->input('code', ''), $user?->id ? (int) $user->id : null, $coin);
        if (! $res['ok']) {
            return response()->json(['status' => false, 'message' => $res['message']], 422);
        }

        return response()->json(['status' => true, 'data' => ['valid' => true, 'code' => $res['code'], 'kind' => 'bonus', 'value' => $res['value'],
            'label' => $res['label'], 'bonusCoins' => $res['bonus'], 'source' => $res['source']]]);
    }

    // ---- serializers ----
    private function deposit(DepositHistory $r): array
    {
        return \App\Support\M06\Present::deposit($r); // Module 06: superset of the legacy fields
    }

    private function withdrawal(WithdrawalHistory $r): array
    {
        return \App\Support\M06\Present::withdrawal($r); // Module 06: superset of the legacy fields
    }
}
