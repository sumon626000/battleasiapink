<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PasswordChangedMail;
use App\Models\BalanceHistory;
use App\Models\User;
use App\Support\Ledger;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $limit = min(100, max(1, (int) $request->query('limit', 20)));
        $search = trim((string) $request->query('search', ''));

        $q = User::query();
        if ($search !== '') {
            $q->where(function ($w) use ($search) {
                $w->where('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('mobile_no', 'like', "%{$search}%");
            });
        }
        if ($role = $request->query('role')) {
            $q->where('role_type', $role);
        }

        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $limit)->get();

        return response()->json([
            'status' => true,
            'data' => [
                'results' => $rows->map(fn ($u) => UserSerializer::serialize($u)),
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'pages' => (int) ceil($total / $limit),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $username = trim((string) $request->input('username', ''));
        $password = (string) $request->input('password', '');
        if (! $email || ! $username || ! $password) {
            return response()->json(['status' => false, 'message' => 'Email, username and password are required'], 400);
        }
        if (User::where('email', $email)->orWhere('username', $username)->exists()) {
            return response()->json(['status' => false, 'message' => 'Email or username already exists'], 409);
        }

        $roleType = (string) $request->input('roleType', $request->input('role_type', 'player'));
        $user = User::create([
            'email' => $email,
            'username' => $username,
            'password' => Hash::make($password),
            'status' => (bool) $request->input('status', true),
            'email_verified' => true,
            'role_type' => $roleType,
            'role_name' => ucfirst($roleType),
            'role_permissions' => (array) $request->input('permissions', []),
            'referral_code' => strtoupper(substr($username, 0, 4)).rand(1000, 9999),
        ]);

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $user->fill($request->only([
            'display_name', 'bio', 'avatar', 'cover_url', 'country_code', 'mobile_no',
            'game_server', 'pubg_id', 'kyc_status',
        ]));
        if ($request->filled('roleType') || $request->filled('role_type')) {
            $type = (string) $request->input('roleType', $request->input('role_type'));
            $user->role_type = $type;
            $user->role_name = ucfirst($type);
        }
        if ($request->has('permissions')) {
            $user->role_permissions = (array) $request->input('permissions');
        }
        $passwordChanged = false;
        if ($request->filled('password')) {
            $user->password = Hash::make((string) $request->input('password'));
            $user->increment('token_version');
            $passwordChanged = true;
        }
        $user->save();

        if ($passwordChanged && $user->email_verified) {
            try {
                Mail::to($user->email)->send(new PasswordChangedMail($user->email, $user->display_name ?: $user->username, $request->ip()));
            } catch (Throwable $e) {
                Log::warning('password-changed mail failed: '.$e->getMessage());
            }
        }

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)]);
    }

    public function setStatus(Request $request, string $id): JsonResponse
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $user->status = (bool) $request->input('status', ! $user->status);
        $user->save();

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)]);
    }

    public function adjustBalance(Request $request, string $id): JsonResponse
    {
        $amount = round((float) $request->input('amount', 0), 2);
        $type = $request->input('type', 'credit') === 'debit' ? 'debit' : 'credit';
        $note = (string) $request->input('note', '');
        if ($amount <= 0) {
            return response()->json(['status' => false, 'message' => 'Amount must be positive'], 400);
        }

        $adminId = (int) $request->attributes->get('userId');

        try {
            $result = DB::transaction(function () use ($id, $amount, $type, $note, $adminId) {
                $user = User::whereKey($id)->lockForUpdate()->first();
                if (! $user) {
                    return null;
                }
                $before = (float) $user->balance;
                if ($type === 'debit' && $before < $amount) {
                    return 'insufficient';
                }
                $delta = $type === 'credit' ? $amount : -$amount;
                $user->balance = round($before + $delta, 2);
                $user->save();

                Ledger::transfer(
                    $type === 'credit' ? 'platform:adjust' : Ledger::userWallet($user->id),
                    $type === 'credit' ? Ledger::userWallet($user->id) : 'platform:adjust',
                    $amount,
                    (int) $user->id,
                    'admin_adjust',
                    (string) $user->id,
                );
                BalanceHistory::create([
                    'user_id' => $user->id,
                    'amount' => $delta,
                    'type' => $type === 'credit' ? 'deposit' : 'withdraw',
                    'balance_before' => $before,
                    'balance_after' => $user->balance,
                    'performed_by' => $adminId,
                    'detail' => ['reason' => 'admin_adjust', 'note' => $note],
                ]);

                return $user;
            });
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => 'Adjustment failed'], 500);
        }

        if ($result === null) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        if ($result === 'insufficient') {
            return response()->json(['status' => false, 'message' => 'Insufficient balance'], 400);
        }

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($result), 'data' => ['balance' => (float) $result->balance]]);
    }

    public function destroy(string $id): JsonResponse
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        if ($user->role_type === 'admin') {
            return response()->json(['status' => false, 'message' => 'Cannot delete an admin'], 403);
        }
        $user->delete();

        return response()->json(['status' => true, 'message' => 'User deleted']);
    }
}
