<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BalanceHistory;
use App\Models\BusinessWallet;
use App\Models\DepositHistory;
use App\Models\PaymentChannel;
use App\Models\User;
use App\Models\WithdrawalHistory;
use App\Support\Input;
use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    // ---------- deposits ----------
    public function depositStatistics(Request $request): JsonResponse
    {
        $b = fn () => DepositHistory::query()->when($request->query('showDemo') !== '1', fn ($q) => $q->where('is_demo', false)); // Module 06

        return response()->json(['status' => true, 'data' => [
            'pending' => $b()->where('status', 'pending')->count(),
            'completed' => $b()->where('status', 'completed')->count(),
            'rejected' => $b()->where('status', 'rejected')->count(),
            'pendingAmount' => (float) $b()->where('status', 'pending')->sum('coin_amount'),
            'completedAmount' => (float) $b()->where('status', 'completed')->sum('coin_amount'),
        ]]);
    }

    public function depositsPending(): JsonResponse
    {
        return $this->depositList(DepositHistory::where('status', 'pending')->where('is_demo', false)); // Module 06: demo never pending
    }

    public function deposits(Request $request): JsonResponse
    {
        $q = DepositHistory::query()->when($request->query('showDemo') !== '1', fn ($x) => $x->where('is_demo', false)); // Module 06
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return $this->depositList($q);
    }

    private function depositList($q): JsonResponse
    {
        $rows = $q->orderByDesc('id')->limit(200)->get()->map(fn ($d) => $this->serializeDeposit($d));

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function approveDeposit(Request $request, string $id): JsonResponse
    {
        // Module 06: locked state machine (pending|rejected -> completed once), bonus/coupon, audit, wallet.deposit_credited.
        return \App\Support\M06\AdminOps::approveDeposit($request, $id);
    }

    public function rejectDeposit(Request $request, string $id): JsonResponse
    {
        // Module 06: row lock, coupon released, audit, wallet.deposit_rejected.
        return \App\Support\M06\AdminOps::rejectDeposit($request, $id);
    }

    private function depositResult($out): JsonResponse
    {
        return match (true) {
            $out === 'notfound' => response()->json(['status' => false, 'message' => 'Deposit not found'], 404),
            $out === 'nouser' => response()->json(['status' => false, 'message' => 'User not found'], 404),
            $out === 'already' => response()->json(['status' => false, 'message' => 'Already completed'], 409),
            default => response()->json(['status' => true, 'data' => $this->serializeDeposit($out)]),
        };
    }

    // ---------- withdrawals ----------
    public function withdrawalStats(Request $request): JsonResponse
    {
        $b = fn () => WithdrawalHistory::query()->when($request->query('showDemo') !== '1', fn ($q) => $q->where('is_demo', false)); // Module 06

        return response()->json(['status' => true, 'data' => [
            'pending' => $b()->where('status', 'pending')->count(),
            'completed' => $b()->where('status', 'completed')->count(),
            'rejected' => $b()->where('status', 'rejected')->count(),
            'onHold' => $b()->where('status', 'on_hold')->count(),
            'pendingAmount' => (float) $b()->where('status', 'pending')->sum('coin_amount'),
            'completedAmount' => (float) $b()->where('status', 'completed')->sum('coin_amount'),
        ]]);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $q = WithdrawalHistory::query()->when($request->query('showDemo') !== '1', fn ($x) => $x->where('is_demo', false)); // Module 06
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }
        $rows = $q->orderByDesc('id')->limit(200)->get()->map(fn ($w) => $this->serializeWithdrawal($w));

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function approveWithdrawal(Request $request, string $id): JsonResponse
    {
        // Module 06: pending -> processing (on_hold must go through the holds queue), audit, event.
        return \App\Support\M06\AdminOps::processWithdrawal($request, $id);
    }

    public function completeWithdrawal(Request $request, string $id): JsonResponse
    {
        // Module 06: row lock, ledger split net/fee, audit, wallet.withdrawal_successful.
        return \App\Support\M06\AdminOps::completeWithdrawal($request, $id);
    }

    public function rejectWithdrawal(Request $request, string $id): JsonResponse
    {
        // Module 06: refund via ledger, closes an open hold, audit, wallet.withdrawal_rejected.
        return \App\Support\M06\AdminOps::rejectWithdrawal($request, $id);
    }

    public function balanceHistories(Request $request): JsonResponse
    {
        $q = BalanceHistory::query();
        if ($uid = $request->query('userId')) {
            $q->where('user_id', $uid);
        }
        $rows = $q->orderByDesc('id')->limit(200)->get();

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    // ---------- channels ----------
    public function channels(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => PaymentChannel::orderByDesc('id')->get()]);
    }

    public function channelShow(string $id): JsonResponse
    {
        $c = PaymentChannel::find($id);

        return $c ? response()->json(['status' => true, 'data' => $c]) : response()->json(['status' => false, 'message' => 'Not found'], 404);
    }

    public function channelStore(Request $request): JsonResponse
    {
        $c = PaymentChannel::create(Input::pick($request, ['channel_name', 'description', 'icon', 'enabled']));

        return response()->json(['status' => true, 'data' => $c], 201);
    }

    public function channelUpdate(Request $request, string $id): JsonResponse
    {
        $c = PaymentChannel::find($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $c->fill(Input::pick($request, ['channel_name', 'description', 'icon', 'enabled']))->save();

        return response()->json(['status' => true, 'data' => $c]);
    }

    public function channelToggle(string $id): JsonResponse
    {
        $c = PaymentChannel::find($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $c->enabled = ! $c->enabled;
        $c->save();

        return response()->json(['status' => true, 'data' => $c]);
    }

    public function channelDestroy(string $id): JsonResponse
    {
        PaymentChannel::where('id', $id)->delete();

        return response()->json(['status' => true, 'message' => 'Deleted']);
    }

    // ---------- business wallets ----------
    public function wallets(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => BusinessWallet::orderByDesc('id')->get()]);
    }

    public function walletShow(string $id): JsonResponse
    {
        $w = BusinessWallet::find($id);

        return $w ? response()->json(['status' => true, 'data' => $w]) : response()->json(['status' => false, 'message' => 'Not found'], 404);
    }

    public function walletStore(Request $request): JsonResponse
    {
        $w = BusinessWallet::create(Input::pick($request, ['channel_id', 'wallet_address', 'currency_type', 'enabled', 'qr_code']));

        return response()->json(['status' => true, 'data' => $w], 201);
    }

    public function walletUpdate(Request $request, string $id): JsonResponse
    {
        $w = BusinessWallet::find($id);
        if (! $w) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $w->fill(Input::pick($request, ['channel_id', 'wallet_address', 'currency_type', 'enabled', 'qr_code']))->save();

        return response()->json(['status' => true, 'data' => $w]);
    }

    public function walletToggle(string $id): JsonResponse
    {
        $w = BusinessWallet::find($id);
        if (! $w) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $w->enabled = ! $w->enabled;
        $w->save();

        return response()->json(['status' => true, 'data' => $w]);
    }

    public function walletDestroy(string $id): JsonResponse
    {
        BusinessWallet::where('id', $id)->delete();

        return response()->json(['status' => true, 'message' => 'Deleted']);
    }

    // ---------- serializers ----------
    private function serializeDeposit(DepositHistory $d): array
    {
        return \App\Support\M06\Present::deposit($d, true); // Module 06: superset of the legacy fields
    }

    private function serializeWithdrawal(WithdrawalHistory $w): array
    {
        return \App\Support\M06\Present::withdrawal($w, true); // Module 06: superset of the legacy fields
    }
}
