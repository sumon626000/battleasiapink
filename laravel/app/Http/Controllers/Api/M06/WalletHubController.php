<?php

namespace App\Http\Controllers\Api\M06;

use App\Http\Controllers\Controller;
use App\Models\DepositHistory;
use App\Models\Game;
use App\Models\ShopItem;
use App\Models\WalletCurrency;
use App\Models\WalletHold;
use App\Models\WithdrawalHistory;
use App\Support\M06\Channels;
use App\Support\M06\Money;
use App\Support\M06\OptionalAuth;
use App\Support\M06\Ops;
use App\Support\M06\Packages;
use App\Support\M06\Quote;
use App\Support\M06\Rates;
use App\Support\M06\Receipts;
use App\Support\M06\Timeline;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 06 — player wallet API (`/api/v2/wallet/*`). Public reads + owner-scoped history/receipts. */
class WalletHubController extends Controller
{
    private function ok(array $data): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data]);
    }

    public static function quickJoin(): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) Settings::get('wallet.quick_join_game_ids', []))));
        $q = Game::query()->where('coming_soon', false)->whereIn('status', ['active', '1']);
        if ($ids) {
            $q->whereIn('id', $ids);
        }
        $games = $q->orderBy('id')->limit(5)->get(['id', 'name', 'logo', 'image']);
        $seen = [];

        return $games->filter(function ($g) use (&$seen) {
            $k = strtolower($g->name);
            if (isset($seen[$k])) {
                return false;
            }

            return $seen[$k] = true;
        })->map(fn ($g) => ['gameId' => (string) $g->id, 'name' => $g->name, 'logo' => $g->logo ?: $g->image, 'path' => '/user/play/'.$g->id])->values()->all();
    }

    /** GET /api/v2/wallet/config — currencies with current rates, channels, public limits, quick-join games. */
    public function config(Request $request): JsonResponse
    {
        $user = OptionalAuth::user($request);
        $country = strtoupper((string) ($user ? ($user->country ?: '') : ($request->query('country') ?: '')));
        $currencies = WalletCurrency::where('enabled', true)->where('is_demo', false)->orderBy('sort')->orderBy('code')->get()
            ->map(fn ($c) => Rates::serializeCurrency($c))->filter(fn ($c) => $c['bacPerUnit'] !== null)->values();
        $s = Settings::module('wallet');
        $pub = [];
        foreach ((Settings::schema('wallet')['fields'] ?? []) as $f) {
            if (! empty($f['public'])) {
                $pub[$f['key']] = $s[$f['key']] ?? null;
            }
        }

        return $this->ok([
            'currencies' => $currencies,
            'channels' => [
                'deposit' => Channels::list('deposit', $country ?: null, false)->map(fn ($c) => Channels::serialize($c, true))->filter(fn($item)=>filled($item['destination']['address'] ?? null))->values(),
                'withdraw' => Channels::list('withdraw', $country ?: null, false)->map(fn ($c) => Channels::serialize($c))->values(),
            ],
            'settings' => $pub,
            'transfer' => Ops::transferSettings(),
            'quickJoin' => self::quickJoin(),
            'user' => $user ? ['country' => $user->country, 'timezone' => Money::tz($user), 'locale' => Money::locale($user)] : null,
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    /** GET /api/v2/wallet/packages?currency=BDT */
    public function packages(Request $request): JsonResponse
    {
        $user = OptionalAuth::user($request);
        $code = strtoupper((string) $request->query('currency', Settings::get('wallet.base_currency', 'BDT')));
        $cur = Rates::currency($code);
        $rate = Rates::current($code);
        $rows = ShopItem::where('is_active', true)->where('is_demo', false)
            ->orderBy('sort_order')->orderBy('amount')->get()
            ->filter(fn ($p) => Quote::packageAvailable($p))
            ->map(fn ($p) => Packages::serialize($p, $user, $rate, $cur))->values();

        return $this->ok(['currency' => $code, 'rate' => Rates::snapshot($rate, $cur), 'results' => $rows]);
    }

    /** POST /api/v2/wallet/quote {direction, currency, channel, amount|bac|packageId, coupon} — same math as submission. */
    public function quote(Request $request): JsonResponse
    {
        $user = OptionalAuth::user($request);
        $dir = (string) $request->input('direction', 'deposit');
        $in = [
            'currency' => (string) $request->input('currency', ''),
            'channel' => (string) $request->input('channel', ''),
            'coupon' => (string) $request->input('coupon', ''),
        ];
        foreach (['amount', 'bac', 'packageId'] as $k) {
            if ($request->filled($k)) {
                $in[$k] = $request->input($k);
            }
        }
        if (! isset($in['packageId'])) {
            $in['_custom'] = true;
        }
        if ($dir === 'withdraw') {
            $q = Quote::withdraw($in, $user);
        } elseif ($dir === 'deposit') {
            $q = Quote::deposit($in, $user);
        } else {
            return response()->json(['status' => false, 'message' => 'direction must be deposit or withdraw', 'errors' => ['direction' => 'Invalid']], 422);
        }

        return $this->ok(Quote::public($q));
    }

    /** GET /api/v2/wallet/summary — balance (exact), open items, recent activity, quick-join. */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        // Escrow is debited on acceptance. Requested and sandbox orders are not wallet holds.
        $wallet = $user->newQuery()->whereKey($user->id)->select('balance')
            ->selectSub(\Illuminate\Support\Facades\DB::table('agent_manual_orders')
                ->where('seller_id', $user->id)->whereIn('status', ['reserved','paid','disputed'])
                ->selectRaw('COALESCE(SUM(amount),0)'), 'locked')
            ->firstOrFail();
        $open = WithdrawalHistory::where('user_id', $user->id)->whereIn('status', ['pending', 'processing', 'on_hold'])->orderByDesc('id')->first();
        $recent = Timeline::query(['userId' => (int) $user->id, 'perPage' => (int) $request->query('recent', 5), 'showDemo' => true]);

        return $this->ok([
            'balance' => (float) $wallet->balance,
            'availableBac' => (float) $wallet->balance,
            'lockedBac' => (float) $wallet->locked,
            'totalBac' => round($wallet->balance + $wallet->locked, 2),
            'pendingDeposits' => DepositHistory::where('user_id', $user->id)->where('status', 'pending')->count(),
            'pendingDepositBac' => (float) DepositHistory::where('user_id', $user->id)->where('status', 'pending')->sum('coin_amount'),
            'openWithdrawal' => $open ? \App\Support\M06\Present::withdrawal($open) : null,
            'holdsOpen' => WalletHold::where('user_id', $user->id)->where('status', 'on_hold')->count(),
            'recent' => $recent['results'],
            'quickJoin' => self::quickJoin(),
            'timezone' => Money::tz($user),
            'locale' => Money::locale($user),
        ]);
    }

    /** GET /api/v2/wallet/timeline?kind=&status=&q=&from=&to=&page=&perPage= */
    public function timeline(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return $this->ok(Timeline::query([
            'userId' => (int) $user->id, 'kind' => (string) $request->query('kind', ''), 'status' => (string) $request->query('status', ''),
            'q' => mb_substr((string) $request->query('q', ''), 0, 80), 'from' => (string) $request->query('from', ''), 'to' => (string) $request->query('to', ''),
            'page' => (int) $request->query('page', 1), 'perPage' => (int) $request->query('perPage', 20), 'showDemo' => true,
        ]) + ['timezone' => Money::tz($user)]);
    }

    /** GET /api/v2/wallet/receipts/{kind}/{id} — owner only (transfer: sender or recipient). */
    public function receipt(Request $request, string $kind, string $id): JsonResponse
    {
        $r = Receipts::build($kind, $id, $request->attributes->get('authUser'));

        return $r ? $this->ok($r) : response()->json(['status' => false, 'message' => 'Not found'], 404);
    }
}
