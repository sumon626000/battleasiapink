<?php

namespace App\Http\Controllers\Api\M06;

use App\Http\Controllers\Controller;
use App\Models\DepositHistory;
use App\Models\LedgerEntry;
use App\Models\PaymentChannel;
use App\Models\ShopItem;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WalletCurrency;
use App\Models\WalletHold;
use App\Models\WalletPromoCode;
use App\Models\WalletPromoRedemption;
use App\Models\WalletRateSnapshot;
use App\Models\WithdrawalHistory;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M06\AdminOps;
use App\Support\M06\Channels;
use App\Support\M06\Demo;
use App\Support\M06\Fx;
use App\Support\M06\Holds;
use App\Support\M06\Money;
use App\Support\M06\Packages;
use App\Support\M06\Present;
use App\Support\M06\Rates;
use App\Support\M06\Receipts;
use App\Support\M06\Timeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Module 06 — admin wallet API (`/api/v3/wallet/*`, jwt.admin). Permissions: payments.view (read),
 * wallet.config (currencies/rates/channels/packages/promo codes), wallet.holds (hold review).
 * Every config change requires a reason and is audited with before/after.
 */
class AdminWalletController extends Controller
{
    private function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $status);
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => (string) reset($errors), 'errors' => $errors], 422);
    }

    private function reason(Request $r): ?string
    {
        $x = trim((string) $r->input('reason', ''));

        return mb_strlen($x) >= 3 ? mb_substr($x, 0, 250) : null;
    }

    private function showDemo(Request $r): bool
    {
        return in_array((string) $r->query('showDemo', $r->input('showDemo', '')), ['1', 'true'], true);
    }

    private function num(mixed $v): ?float
    {
        return is_numeric($v) ? (float) $v : null;
    }

    private function date(mixed $v): Carbon|false|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $v);
        } catch (\Throwable) {
            return false;
        }
    }

    // ================================================================ overview + reconciliation

    public function overview(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $demo = $this->showDemo($request);
        $dep = fn () => DepositHistory::query()->when(! $demo, fn ($q) => $q->where('is_demo', false));
        $wd = fn () => WithdrawalHistory::query()->when(! $demo, fn ($q) => $q->where('is_demo', false));
        $tr = fn () => UserTransferHistory::query()->when(! $demo, fn ($q) => $q->where('is_demo', false));
        $today = now()->startOfDay();
        $acct = function (string $a) {
            $in = (float) LedgerEntry::where('credit_account', $a)->sum('amount');
            $out = (float) LedgerEntry::where('debit_account', $a)->sum('amount');

            return Money::r($in - $out);
        };
        $users = User::query()->when(! $demo && Demo::userIds(), fn ($q) => $q->whereNotIn('id', Demo::userIds()));

        return $this->ok([
            'showDemo' => $demo,
            'deposits' => [
                'pending' => $dep()->where('status', 'pending')->count(), 'pendingBac' => (float) $dep()->where('status', 'pending')->sum('coin_amount'),
                'creditedTodayBac' => (float) $dep()->where('status', 'completed')->where('processed_at', '>=', $today)->sum(DB::raw('coin_amount + bonus_coins')),
                'creditedBac' => (float) $dep()->where('status', 'completed')->sum(DB::raw('coin_amount + bonus_coins')),
            ],
            'withdrawals' => [
                'pending' => $wd()->where('status', 'pending')->count(), 'processing' => $wd()->where('status', 'processing')->count(),
                'onHold' => $wd()->where('status', 'on_hold')->count(),
                'openBac' => (float) $wd()->whereIn('status', ['pending', 'processing', 'on_hold'])->sum('coin_amount'),
                'paidTodayBac' => (float) $wd()->where('status', 'completed')->where('processed_at', '>=', $today)->sum('coin_amount'),
                'paidBac' => (float) $wd()->where('status', 'completed')->sum('coin_amount'),
            ],
            'transfers' => ['todayCount' => $tr()->where('created_at', '>=', $today)->count(), 'todayBac' => (float) $tr()->where('created_at', '>=', $today)->sum('amount'),
                'onHold' => $tr()->where('status', 'on_hold')->count()],
            'holdsOpen' => WalletHold::where('status', 'on_hold')->when(! $demo, fn ($q) => $q->where('is_demo', false))->count(),
            'ledger' => ['reserve' => $acct('platform:reserve'), 'hold' => $acct('platform:hold'), 'fees' => $acct('platform:fees'),
                'payouts' => $acct('platform:payouts'), 'depositsIn' => -1 * $acct('platform:deposits')],
            'liabilitiesBac' => (float) $users->sum('balance'),
            'generatedAt' => now()->toIso8601String(),
        ]);
    }

    /** GET /reconcile?user=&onlyMismatch=1&limit= — users.balance vs ledger net vs balance-history sum. */
    public function reconcile(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $limit = max(1, min(500, (int) $request->query('limit', 100)));
        $uq = User::query()->orderBy('id');
        if ($s = trim((string) $request->query('user', ''))) {
            $uq->where(fn ($x) => ctype_digit($s) ? $x->whereKey((int) $s) : $x->where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
        }
        $users = $uq->limit(5000)->get(['id', 'username', 'balance']);
        $accts = $users->mapWithKeys(fn ($u) => ['user:'.$u->id.':wallet' => $u->id]);
        $cred = LedgerEntry::whereIn('credit_account', $accts->keys())->groupBy('credit_account')->selectRaw('credit_account a, SUM(amount) s')->pluck('s', 'a');
        $deb = LedgerEntry::whereIn('debit_account', $accts->keys())->groupBy('debit_account')->selectRaw('debit_account a, SUM(amount) s')->pluck('s', 'a');
        $hist = \App\Models\BalanceHistory::whereIn('user_id', $users->pluck('id'))->groupBy('user_id')->selectRaw('user_id, SUM(amount) s')->pluck('s', 'user_id');
        $rows = [];
        $mismatch = 0;
        foreach ($users as $u) {
            $a = 'user:'.$u->id.':wallet';
            $ledger = Money::r((float) ($cred[$a] ?? 0) - (float) ($deb[$a] ?? 0));
            $bal = Money::r((float) $u->balance);
            $diff = Money::r($bal - $ledger);
            $bad = abs($diff) >= 0.01;
            $mismatch += $bad ? 1 : 0;
            if ($request->query('onlyMismatch') === '1' && ! $bad) {
                continue;
            }
            $rows[] = ['userId' => (string) $u->id, 'username' => $u->username, 'balance' => $bal, 'ledgerNet' => $ledger,
                'historySum' => Money::r((float) ($hist[$u->id] ?? 0)), 'difference' => $diff, 'matches' => ! $bad];
        }

        return $this->ok(['checked' => $users->count(), 'mismatched' => $mismatch, 'results' => array_slice($rows, 0, $limit),
            'note' => 'A difference means the balance was changed outside the ledger (opening balances, legacy admin edits or pre-ledger data). Corrections are new ledger entries, never edits.']);
    }

    // ================================================================ currencies + rates

    public function currencies(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }

        return $this->ok(WalletCurrency::orderBy('sort')->orderBy('code')->get()->map(fn ($c) => Rates::serializeCurrency($c, true))->values());
    }

    private function currencyInput(Request $r, ?WalletCurrency $c): array
    {
        $e = [];
        $v = [];
        if (! $c || $r->has('code')) {
            $code = strtoupper(trim((string) $r->input('code', '')));
            if (! preg_match('/^[A-Z0-9]{2,10}$/', $code)) {
                $e['code'] = 'Code must be 2–10 letters/digits';
            } elseif (WalletCurrency::where('code', $code)->when($c, fn ($q) => $q->where('id', '!=', $c->id))->exists()) {
                $e['code'] = 'This currency already exists';
            }
            $v['code'] = $code;
        }
        if (! $c || $r->has('name')) {
            $name = trim((string) $r->input('name', ''));
            if ($name === '' || mb_strlen($name) > 60) {
                $e['name'] = 'Name is required (max 60)';
            }
            $v['name'] = $name;
        }
        if ($r->has('symbol')) {
            $v['symbol'] = mb_substr(trim((string) $r->input('symbol')), 0, 10);
        }
        if ($r->has('decimals')) {
            $d = (int) $r->input('decimals');
            $d < 0 || $d > 8 ? $e['decimals'] = 'Decimals 0–8' : $v['decimals'] = $d;
        }
        if ($r->has('countries')) {
            $list = array_values(array_unique(array_filter(array_map(fn ($x) => strtoupper(trim((string) $x)), (array) $r->input('countries')))));
            foreach ($list as $x) {
                if (! preg_match('/^[A-Z]{2}$/', $x)) {
                    $e['countries'] = 'Use ISO-2 country codes (BD, IN, …)';
                }
            }
            $v['countries'] = $list;
        }
        foreach (['enabled' => 'enabled', 'autoRate' => 'auto_rate'] as $in => $col) {
            if ($r->has($in)) {
                $v[$col] = filter_var($r->input($in), FILTER_VALIDATE_BOOLEAN);
            }
        }
        if ($r->has('sort')) {
            $v['sort'] = (int) $r->input('sort');
        }

        return [$v, $e];
    }

    public function currencyStore(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        [$v, $e] = $this->currencyInput($request, null);
        $bpu = $this->num($request->input('bacPerUnit'));
        if ($request->filled('bacPerUnit') && ($bpu === null || $bpu <= 0)) {
            $e['bacPerUnit'] = 'Rate must be greater than 0';
        }
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $c = DB::transaction(function () use ($v, $bpu, $reason, $request) {
            $c = WalletCurrency::create($v + ['symbol' => $v['symbol'] ?? '', 'countries' => $v['countries'] ?? []]);
            Audit::log(AdminAccess::actorId($request), 'wallet.currency_created', 'wallet_currency', (string) $c->id, [], $c->toArray(), $reason);
            if ($bpu) {
                Rates::set($c->code, $bpu, null, $reason, AdminAccess::actorId($request));
            }

            return $c;
        });

        return $this->ok(Rates::serializeCurrency($c->fresh(), true), 201);
    }

    public function currencyUpdate(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        $c = WalletCurrency::find($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        [$v, $e] = $this->currencyInput($request, $c);
        unset($v['code']); // the code is the rate history key; never renamed
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $before = $c->only(array_keys($v));
        $c->fill($v)->save();
        Audit::log(AdminAccess::actorId($request), 'wallet.currency_updated', 'wallet_currency', (string) $c->id, $before, $c->only(array_keys($v)), $reason);

        return $this->ok(Rates::serializeCurrency($c, true));
    }

    public function rateHistory(Request $request, string $code): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $rows = WalletRateSnapshot::where('currency_code', strtoupper($code))->orderByDesc('effective_at')->orderByDesc('id')->limit(200)->get();
        $names = User::whereIn('id', $rows->pluck('created_by')->filter()->unique())->pluck('username', 'id');
        $now = now();

        return $this->ok($rows->map(fn ($r) => [
            'id' => (string) $r->id, 'currency' => $r->currency_code, 'bacPerUnit' => (float) $r->bac_per_unit,
            'unitsPerBac' => (float) $r->bac_per_unit > 0 ? round(1 / (float) $r->bac_per_unit, 8) : null,
            'source' => $r->source, 'effectiveAt' => $r->effective_at?->toIso8601String(), 'scheduled' => $r->effective_at?->gt($now),
            'reason' => $r->reason, 'actor' => $r->created_by ? ($names[$r->created_by] ?? (string) $r->created_by) : 'system',
            'createdAt' => $r->created_at?->toIso8601String(),
        ])->values());
    }

    public function rateStore(Request $request, string $code): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        $c = Rates::currency($code);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Unknown currency'], 404);
        }
        $e = [];
        $bpu = $this->num($request->input('bacPerUnit'));
        if ($bpu === null && ($upb = $this->num($request->input('unitsPerBac'))) && $upb > 0) {
            $bpu = 1 / $upb;
        }
        if ($bpu === null || $bpu <= 0 || $bpu > 1e9) {
            $e['bacPerUnit'] = 'Rate must be greater than 0';
        }
        $eff = $this->date($request->input('effectiveAt'));
        if ($eff === false) {
            $e['effectiveAt'] = 'Invalid date/time';
        } elseif ($eff && $eff->lt(now()->subMinute())) {
            $e['effectiveAt'] = 'Effective time cannot be in the past (history is never rewritten)';
        }
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $row = Rates::set($c->code, $bpu, $eff ?: null, $reason, AdminAccess::actorId($request));

        return $this->ok(['snapshotId' => (string) $row->id, 'currency' => Rates::serializeCurrency($c, true)], 201);
    }

    public function fxRefresh(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        $res = Fx::refresh(true);
        Audit::log(AdminAccess::actorId($request), 'wallet.fx_refresh', 'wallet_rate', null, [], $res);

        return $this->ok($res);
    }

    // ================================================================ channels

    public function channels(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }

        return $this->ok(PaymentChannel::orderBy('sort')->orderBy('id')->get()->map(fn ($c) => Channels::serialize($c, true, true))->values());
    }

    private function channelInput(Request $r, ?PaymentChannel $c): array
    {
        $e = [];
        $v = [];
        if (! $c || $r->has('name')) {
            $n = trim((string) $r->input('name', ''));
            $n === '' || mb_strlen($n) > 60 ? $e['name'] = 'Name is required (max 60)' : $v['channel_name'] = $n;
        }
        if ($r->has('code')) {
            $code = strtolower(trim((string) $r->input('code')));
            if ($code !== '' && ! preg_match('/^[a-z0-9_]{2,40}$/', $code)) {
                $e['code'] = 'Code: 2–40 lowercase letters, digits or _';
            } elseif ($code !== '' && PaymentChannel::whereRaw('LOWER(code) = ?', [$code])->when($c, fn ($q) => $q->where('id', '!=', $c->id))->exists()) {
                $e['code'] = 'Code already used';
            }
            $v['code'] = $code ?: null;
        }
        foreach (['description' => 190, 'icon' => 255, 'network' => 30] as $k => $max) {
            if ($r->has($k)) {
                $v[$k] = mb_substr(trim((string) $r->input($k)), 0, $max) ?: null;
            }
        }
        foreach (['warning' => 'warning_text', 'instructions' => 'instructions'] as $in => $col) {
            if ($r->has($in)) {
                $v[$col] = mb_substr(trim((string) $r->input($in)), 0, 2000) ?: null;
            }
        }
        if ($r->has('kind')) {
            $k = (string) $r->input('kind');
            in_array($k, ['mobile', 'crypto', 'bank', 'card', 'other'], true) ? $v['kind'] = $k : $e['kind'] = 'Invalid kind';
        }
        if ($r->has('direction')) {
            $d = (string) $r->input('direction');
            in_array($d, ['deposit', 'withdraw', 'both'], true) ? $v['direction'] = $d : $e['direction'] = 'Invalid direction';
        }
        if ($r->has('currency')) {
            $cur = strtoupper(trim((string) $r->input('currency')));
            if ($cur !== '' && ! WalletCurrency::where('code', $cur)->exists()) {
                $e['currency'] = 'Unknown currency (add it under Currencies first)';
            }
            $v['currency_code'] = $cur ?: null;
        }
        if ($r->has('countries')) {
            $list = array_values(array_unique(array_filter(array_map(fn ($x) => strtoupper(trim((string) $x)), (array) $r->input('countries')))));
            foreach ($list as $x) {
                if (! preg_match('/^[A-Z]{2}$/', $x)) {
                    $e['countries'] = 'Use ISO-2 country codes';
                }
            }
            $v['countries'] = $list;
        }
        foreach (['minBac' => 'min_bac', 'maxBac' => 'max_bac', 'feeFixedBac' => 'fee_fixed_bac', 'feePercent' => 'fee_percent'] as $in => $col) {
            if ($r->has($in)) {
                $n = $this->num($r->input($in));
                if ($n === null || $n < 0 || ($in === 'feePercent' && $n > 50)) {
                    $e[$in] = $in === 'feePercent' ? 'Fee % must be 0–50' : 'Must be 0 or more';
                } else {
                    $v[$col] = $n;
                }
            }
        }
        if (isset($v['min_bac'], $v['max_bac']) && $v['max_bac'] > 0 && $v['max_bac'] < $v['min_bac']) {
            $e['maxBac'] = 'Maximum must be greater than the minimum';
        }
        if ($r->has('estConfirmMinutes')) {
            $m = (int) $r->input('estConfirmMinutes');
            $m < 0 || $m > 10080 ? $e['estConfirmMinutes'] = '0–10080 minutes' : $v['est_confirm_minutes'] = $m;
        }
        if ($r->has('enabled')) {
            $v['enabled'] = filter_var($r->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        }
        if ($r->has('sort')) {
            $v['sort'] = (int) $r->input('sort');
        }

        return [$v, $e];
    }

    public function channelStore(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        [$v, $e] = $this->channelInput($request, null);
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $c = PaymentChannel::create($v + ['enabled' => $v['enabled'] ?? false]);
        Audit::log(AdminAccess::actorId($request), 'wallet.channel_created', 'payment_channel', (string) $c->id, [], $v, $reason);

        return $this->ok(Channels::serialize($c->fresh(), true, true), 201);
    }

    public function channelUpdate(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        $c = PaymentChannel::find($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        [$v, $e] = $this->channelInput($request, $c);
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $before = $c->only(array_keys($v));
        $c->fill($v)->save();
        Audit::log(AdminAccess::actorId($request), 'wallet.channel_updated', 'payment_channel', (string) $c->id, $before, $c->only(array_keys($v)), $reason);

        return $this->ok(Channels::serialize($c, true, true));
    }

    // ================================================================ packages + promo codes

    public function packages(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $demo = $this->showDemo($request);

        return $this->ok(ShopItem::when(! $demo, fn ($q) => $q->where('is_demo', false))->orderBy('sort_order')->orderBy('amount')->get()
            ->map(function ($p) {
                $row = Packages::serialize($p, null, null, null, true);
                $row['sold'] = DepositHistory::where('shop_item_id', $p->id)->where('status', 'completed')->count();

                return $row;
            })->values());
    }

    private function packageInput(Request $r, ?ShopItem $p): array
    {
        $e = [];
        $v = [];
        if (! $p || $r->has('amount')) {
            $a = $this->num($r->input('amount'));
            $a === null || $a < 1 || $a > 10000000 ? $e['amount'] = 'BAC amount 1–10,000,000' : $v['amount'] = round($a, 2);
        }
        foreach (['bonusBac' => 'bonus_bac'] as $in => $col) {
            if ($r->has($in)) {
                $n = $this->num($r->input($in));
                $n === null || $n < 0 ? $e[$in] = 'Must be 0 or more' : $v[$col] = round($n, 2);
            }
        }
        if ($r->has('discountPercent')) {
            $d = $this->num($r->input('discountPercent'));
            $d === null || $d < 0 || $d > 90 ? $e['discountPercent'] = 'Discount 0–90 %' : $v['discount_percent'] = (int) round($d);
        }
        if ($r->has('title')) {
            $v['title'] = mb_substr(trim((string) $r->input('title')), 0, 80) ?: null;
        }
        if ($r->has('badge')) {
            $v['badge'] = mb_substr(trim((string) $r->input('badge')), 0, 40) ?: null;
        }
        if ($r->has('image')) {
            $v['image'] = mb_substr(trim((string) $r->input('image')), 0, 255);
        }
        foreach (['activeFrom' => 'active_from', 'activeUntil' => 'active_until'] as $in => $col) {
            if ($r->has($in)) {
                $d = $this->date($r->input($in));
                $d === false ? $e[$in] = 'Invalid date/time' : $v[$col] = $d;
            }
        }
        if (! empty($v['active_from']) && ! empty($v['active_until']) && $v['active_until']->lte($v['active_from'])) {
            $e['activeUntil'] = 'End must be after start';
        }
        if ($r->has('perUserLimit')) {
            $n = (int) $r->input('perUserLimit');
            $n < 0 ? $e['perUserLimit'] = '0 = unlimited' : $v['per_user_limit'] = $n;
        }
        if ($r->has('isActive')) {
            $v['is_active'] = filter_var($r->input('isActive'), FILTER_VALIDATE_BOOLEAN);
        }
        if ($r->has('sortOrder')) {
            $v['sort_order'] = (int) $r->input('sortOrder');
        }
        if ($r->has('paymentOptions')) {
            $v['payment_options'] = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 30), (array) $r->input('paymentOptions'))));
        }
        // keep the legacy price columns coherent (product-wise discount only; price = list price after discount)
        $amount = $v['amount'] ?? ($p ? (float) $p->amount : 0);
        $disc = $v['discount_percent'] ?? ($p ? (int) $p->discount_percent : 0);
        if (isset($v['amount']) || isset($v['discount_percent'])) {
            $v['original_price'] = $disc > 0 ? $amount : null;
            $v['price'] = round($amount * (1 - $disc / 100), 2);
        }

        return [$v, $e];
    }

    public function packageStore(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        [$v, $e] = $this->packageInput($request, null);
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $p = ShopItem::create($v + ['symbol' => 'BAC', 'status' => 'available', 'is_active' => $v['is_active'] ?? true, 'payment_options' => $v['payment_options'] ?? []]);
        Audit::log(AdminAccess::actorId($request), 'wallet.package_created', 'shop_item', (string) $p->id, [], $p->toArray(), $reason);

        return $this->ok(Packages::serialize($p->fresh(), null, null, null, true), 201);
    }

    public function packageUpdate(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        $p = ShopItem::find($id);
        if (! $p) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        [$v, $e] = $this->packageInput($request, $p);
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $before = $p->only(array_keys($v));
        $p->fill($v)->save();
        Audit::log(AdminAccess::actorId($request), 'wallet.package_updated', 'shop_item', (string) $p->id, $before, $p->only(array_keys($v)), $reason);

        return $this->ok(Packages::serialize($p, null, null, null, true));
    }

    private function promoRow(WalletPromoCode $p): array
    {
        return ['id' => (string) $p->id, 'code' => $p->code, 'kind' => $p->kind, 'value' => (float) $p->value, 'minBac' => (float) $p->min_bac,
            'maxBonusBac' => (float) $p->max_bonus_bac, 'maxUses' => (int) $p->max_uses, 'perUserLimit' => (int) $p->per_user_limit,
            'usedCount' => (int) $p->used_count, 'startsAt' => $p->starts_at?->toIso8601String(), 'endsAt' => $p->ends_at?->toIso8601String(),
            'enabled' => (bool) $p->enabled, 'note' => $p->note, 'isDemo' => (bool) $p->is_demo, 'createdAt' => $p->created_at?->toIso8601String()];
    }

    public function promoCodes(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $demo = $this->showDemo($request);

        return $this->ok(WalletPromoCode::when(! $demo, fn ($q) => $q->where('is_demo', false))->orderByDesc('id')->limit(500)->get()->map(fn ($p) => $this->promoRow($p))->values());
    }

    private function promoInput(Request $r, ?WalletPromoCode $p): array
    {
        $e = [];
        $v = [];
        if (! $p || $r->has('code')) {
            $code = strtoupper(trim((string) $r->input('code', '')));
            if (! preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
                $e['code'] = 'Code: 3–40 letters, digits, - or _';
            } elseif (WalletPromoCode::whereRaw('UPPER(code) = ?', [$code])->when($p, fn ($q) => $q->where('id', '!=', $p->id))->exists()) {
                $e['code'] = 'Code already exists';
            }
            $v['code'] = $code;
        }
        if (! $p || $r->has('kind')) {
            $k = (string) $r->input('kind', 'bonus_percent');
            in_array($k, ['bonus_percent', 'bonus_fixed'], true) ? $v['kind'] = $k : $e['kind'] = 'Invalid kind';
        }
        if (! $p || $r->has('value')) {
            $n = $this->num($r->input('value'));
            $kind = $v['kind'] ?? $p?->kind;
            $n === null || $n <= 0 || ($kind === 'bonus_percent' && $n > 100) ? $e['value'] = 'Value must be > 0 (percent ≤ 100)' : $v['value'] = round($n, 2);
        }
        foreach (['minBac' => 'min_bac', 'maxBonusBac' => 'max_bonus_bac'] as $in => $col) {
            if ($r->has($in)) {
                $n = $this->num($r->input($in));
                $n === null || $n < 0 ? $e[$in] = 'Must be 0 or more' : $v[$col] = round($n, 2);
            }
        }
        foreach (['maxUses' => 'max_uses', 'perUserLimit' => 'per_user_limit'] as $in => $col) {
            if ($r->has($in)) {
                $n = (int) $r->input($in);
                $n < 0 ? $e[$in] = '0 = unlimited' : $v[$col] = $n;
            }
        }
        foreach (['startsAt' => 'starts_at', 'endsAt' => 'ends_at'] as $in => $col) {
            if ($r->has($in)) {
                $d = $this->date($r->input($in));
                $d === false ? $e[$in] = 'Invalid date/time' : $v[$col] = $d;
            }
        }
        if ($r->has('enabled')) {
            $v['enabled'] = filter_var($r->input('enabled'), FILTER_VALIDATE_BOOLEAN);
        }
        if ($r->has('note')) {
            $v['note'] = mb_substr(trim((string) $r->input('note')), 0, 255) ?: null;
        }

        return [$v, $e];
    }

    public function promoStore(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        [$v, $e] = $this->promoInput($request, null);
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $p = WalletPromoCode::create($v);
        Audit::log(AdminAccess::actorId($request), 'wallet.promo_created', 'wallet_promo_code', (string) $p->id, [], $v, $reason);

        return $this->ok($this->promoRow($p->fresh()), 201);
    }

    public function promoUpdate(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.config')) {
            return $deny;
        }
        $p = WalletPromoCode::find($id);
        if (! $p) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        [$v, $e] = $this->promoInput($request, $p);
        if (! ($reason = $this->reason($request))) {
            $e['reason'] = 'A reason is required';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $before = $p->only(array_keys($v));
        $p->fill($v)->save();
        Audit::log(AdminAccess::actorId($request), 'wallet.promo_updated', 'wallet_promo_code', (string) $p->id, $before, $p->only(array_keys($v)), $reason);

        return $this->ok($this->promoRow($p));
    }

    public function promoRedemptions(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $rows = WalletPromoRedemption::where('promo_code_id', $id)->orderByDesc('id')->limit(200)->get();
        $names = User::whereIn('id', $rows->pluck('user_id')->unique())->pluck('username', 'id');

        return $this->ok($rows->map(fn ($r) => ['id' => (string) $r->id, 'userId' => (string) $r->user_id, 'username' => $names[$r->user_id] ?? null,
            'depositId' => (string) $r->deposit_id, 'depositReference' => Money::ref('deposit', $r->deposit_id), 'bonusBac' => (float) $r->bonus_bac,
            'status' => $r->status, 'createdAt' => $r->created_at?->toIso8601String()])->values());
    }

    // ================================================================ holds

    public function holds(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $status = (string) $request->query('status', 'on_hold');
        $demo = $this->showDemo($request);
        $per = max(1, min(100, (int) $request->query('perPage', 25)));
        $q = WalletHold::query()->when($status !== 'all', fn ($x) => $x->where('status', $status))->when(! $demo, fn ($x) => $x->where('is_demo', false))
            ->when($request->query('kind'), fn ($x, $k) => $x->where('subject_type', $k));
        $p = $q->orderByDesc('id')->paginate($per);
        $names = User::whereIn('id', collect($p->items())->pluck('user_id')->unique())->get(['id', 'username', 'account_number'])->keyBy('id');
        $counts = WalletHold::query()->when(! $demo, fn ($x) => $x->where('is_demo', false))->groupBy('status')->selectRaw('status, COUNT(*) c')->pluck('c', 'status');

        return $this->ok([
            'results' => collect($p->items())->map(fn ($h) => Holds::serialize($h, true) + ['username' => $names[$h->user_id]->username ?? null,
                'accountNumber' => $names[$h->user_id]->account_number ?? null])->values(),
            'counts' => $counts, 'page' => $p->currentPage(), 'lastPage' => $p->lastPage(), 'total' => $p->total(),
        ]);
    }

    public function holdShow(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $h = WalletHold::find($id);
        if (! $h) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $u = User::find($h->user_id);
        $subject = $h->subject_type === 'withdrawal'
            ? (($w = WithdrawalHistory::find($h->subject_id)) ? Present::withdrawal($w, true, $h) : null)
            : (($t = UserTransferHistory::find($h->subject_id)) ? Present::transfer($t, (string) $t->sender_id, User::whereIn('id', [$t->sender_id, $t->recipient_id])->pluck('username', 'id')->all()) : null);
        $recent = Timeline::query(['userId' => (int) $h->user_id, 'perPage' => 10, 'showDemo' => true, 'admin' => true]);

        return $this->ok([
            'hold' => Holds::serialize($h, true),
            'subject' => $subject,
            'user' => $u ? ['id' => (string) $u->id, 'username' => $u->username, 'email' => $u->email, 'accountNumber' => $u->account_number,
                'balance' => (float) $u->balance, 'country' => $u->country, 'createdAt' => $u->created_at?->toIso8601String(),
                'completedWithdrawals' => WithdrawalHistory::where('user_id', $u->id)->where('status', 'completed')->count(),
                'previousHolds' => WalletHold::where('user_id', $u->id)->where('id', '!=', $h->id)->count(),
                'recentSecurityEvents' => \App\Models\SecurityEvent::where('user_id', $u->id)->orderByDesc('id')->limit(8)->get(['type', 'severity', 'created_at'])
                    ->map(fn ($e) => ['type' => $e->type, 'severity' => $e->severity, 'at' => $e->created_at?->toIso8601String()])] : null,
            'recent' => $recent['results'],
        ]);
    }

    public function holdRelease(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.holds')) {
            return $deny;
        }

        return AdminOps::reviewHold($request, $id, true);
    }

    public function holdReject(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'wallet.holds')) {
            return $deny;
        }

        return AdminOps::reviewHold($request, $id, false);
    }

    // ================================================================ transactions + receipts

    private function resolveUser(string $s): ?int
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        if (ctype_digit($s)) {
            return (int) (User::whereKey((int) $s)->orWhere('account_number', $s)->value('id') ?? 0);
        }

        return (int) (User::where('username', $s)->orWhere('email', $s)->value('id') ?? 0);
    }

    private function txFilters(Request $request): array
    {
        $uid = $this->resolveUser((string) $request->query('user', ''));

        return ['userId' => $uid, 'kind' => (string) $request->query('kind', ''), 'status' => (string) $request->query('status', ''),
            'q' => mb_substr((string) $request->query('q', ''), 0, 80), 'from' => (string) $request->query('from', ''), 'to' => (string) $request->query('to', ''),
            'showDemo' => $this->showDemo($request), 'admin' => true];
    }

    public function transactions(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $f = $this->txFilters($request);
        if ($f['userId'] === 0) {
            return $this->ok(['results' => [], 'total' => 0, 'page' => 1, 'perPage' => 25, 'lastPage' => 1, 'note' => 'User not found']);
        }

        return $this->ok(Timeline::query($f + ['page' => (int) $request->query('page', 1), 'perPage' => (int) $request->query('perPage', 25)]));
    }

    public function export(Request $request)
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $f = $this->txFilters($request);
        $res = $f['userId'] === 0 ? ['results' => []] : Timeline::query($f + ['page' => 1, 'perPage' => 100]);
        // walk pages up to 10k rows
        $rows = $res['results'];
        for ($p = 2; $f['userId'] !== 0 && $p <= 100 && count($rows) < ($res['total'] ?? 0); $p++) {
            $rows = array_merge($rows, Timeline::query($f + ['page' => $p, 'perPage' => 100])['results']);
        }
        Audit::log(AdminAccess::actorId($request), 'wallet.transactions_exported', 'wallet_transactions', null, [], ['rows' => count($rows)], null, ['filters' => array_diff_key($f, ['admin' => 1])]);
        $safe = function ($v) {
            $s = is_bool($v) ? ($v ? 'yes' : 'no') : (string) ($v ?? '');
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s)) {
                $s = "'".$s;
            }

            return '"'.str_replace('"', '""', $s).'"';
        };
        $cols = ['reference', 'kind', 'createdAt', 'userId', 'username', 'title', 'status', 'direction', 'amountBac', 'feeBac', 'bonusBac', 'fiatAmount', 'currency', 'txid', 'counterparty', 'note', 'isDemo'];
        $out = implode(',', $cols)."\n";
        foreach ($rows as $r) {
            $out .= implode(',', array_map(fn ($c) => $safe($r[$c] ?? ''), $cols))."\n";
        }

        return response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="wallet-transactions-'.now()->format('Ymd-His').'.csv"']);
    }

    public function receipt(Request $request, string $kind, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'payments.view')) {
            return $deny;
        }
        $r = Receipts::build($kind, $id, null, true);

        return $r ? $this->ok($r) : response()->json(['status' => false, 'message' => 'Not found'], 404);
    }
}
