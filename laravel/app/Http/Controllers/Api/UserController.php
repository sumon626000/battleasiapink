<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Follow;
use App\Models\KycRecord;
use App\Models\User;
use App\Models\UserBlock;
use App\Support\PlayerStats;
use App\Support\UserSerializer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    // ---- PUT /me ----
    public function updateMe(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        $map = [
            'displayName' => 'display_name',
            'bio' => 'bio',
            'website' => 'website',
            'twitterLink' => 'twitter_link',
            'facebookLink' => 'facebook_link',
            'instagramLink' => 'instagram_link',
            'avatar' => 'avatar',
            'coverUrl' => 'cover_url',
            'countryCode' => 'country_code',
            'mobileNo' => 'mobile_no',
            'gameServer' => 'game_server',
            'pubgId' => 'pubg_id',
        ];
        foreach ($map as $in => $col) {
            if ($request->exists($in)) {
                $user->{$col} = (string) $request->input($in, '');
            }
            // also accept snake_case keys
            if ($request->exists($col)) {
                $user->{$col} = (string) $request->input($col, '');
            }
        }
        if ($request->exists('privacy') && is_array($request->input('privacy'))) {
            $user->privacy = array_merge((array) ($user->privacy ?? []), $request->input('privacy'));
        }
        if ($request->exists('muteWords')) {
            $user->mute_words = array_values((array) $request->input('muteWords', []));
        } elseif ($request->exists('mute_words')) {
            $user->mute_words = array_values((array) $request->input('mute_words', []));
        }

        $user->save();

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)]);
    }

    // ---- POST /me/presence ----
    public function presence(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $user->last_seen_at = now();
        $user->save();

        return response()->json(['status' => true]);
    }

    // ---- POST /me/push-token ----
    public function pushToken(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $platform = $request->input('platform') === 'android' ? 'android' : 'web';
        $token = (string) $request->input('token', '');

        $fcm = (array) ($user->fcm ?? []);
        $fcm[$platform] = $token;
        $user->fcm = $fcm;
        $user->fcm_updated_at = now();
        $user->save();

        return response()->json(['status' => true]);
    }

    // ---- GET /me/followers ----
    public function myFollowers(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return $this->followersList((string) $user->id, $user);
    }

    // ---- GET /me/following ----
    public function myFollowing(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return $this->followingList((string) $user->id, $user);
    }

    // ---- GET /suggested-follows ----
    public function suggestedFollows(Request $request): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        $followingIds = Follow::where('follower_id', $viewer->id)->pluck('following_id')->all();
        $followingIds[] = $viewer->id;
        $limit = max(1, min(30, (int) $request->query('limit', 12)));

        // Most-followed players first so the rail shows active demo/real creators, not just the newest signups.
        // Correlated count instead of JOIN + GROUP BY: `users.* ... GROUP BY users.id`
        // fails under ONLY_FULL_GROUP_BY on MariaDB (prod 500).
        $rows = User::where('users.status', true)
            ->where('users.role_type', 'player')
            ->whereNotIn('users.id', $followingIds)
            ->select('users.*')
            ->selectRaw('(SELECT COUNT(*) FROM follows WHERE follows.following_id = users.id) AS followers_total')
            ->orderByDesc('followers_total')
            ->orderByDesc('users.id')
            ->limit($limit)
            ->get();

        // Frontend reads data.results (same shape as /followers and /following).
        return response()->json([
            'status' => true,
            'data' => [
                'results' => $rows->map(fn (User $u) => $this->publicUser($u, $viewer))->all(),
                'total' => $rows->count(),
            ],
        ]);
    }

    // ---- GET /by-username/{username} ----
    public function byUsername(Request $request, string $username): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $user = User::where('username', $username)->first();
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        return response()->json(['status' => true, 'user' => $this->publicUser($user, $viewer)]);
    }

    // ---- GET /leaderboard?period=all|weekly|monthly ----
    public function leaderboard(Request $request): JsonResponse
    {
        $period = strtolower((string) $request->query('period', 'all'));
        if (! in_array($period, PlayerStats::PERIODS, true)) {
            $period = 'all';
        }

        return response()->json([
            'status' => true,
            'period' => $period,
            'data' => PlayerStats::leaderboard($period, 50),
        ]);
    }

    // ---- GET /{id} ----
    public function showPublic(Request $request, string $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $user = User::find($id);
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $profile = $this->profileUser($user, $viewer);

        // `user` for the web client, `data` for the app (Node contract).
        return response()->json(['status' => true, 'user' => $profile, 'data' => $profile]);
    }

    // ---- GET /{id}/followers ----
    public function followers(Request $request, string $id): JsonResponse
    {
        return $this->followersList($id, $this->optionalViewer($request));
    }

    // ---- GET /{id}/following ----
    public function following(Request $request, string $id): JsonResponse
    {
        return $this->followingList($id, $this->optionalViewer($request));
    }

    // ---- POST /{id}/follow ----
    public function follow(Request $request, string $id): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        if ((string) $viewer->id === (string) $id) {
            return response()->json(['status' => false, 'message' => "You can't follow yourself"], 400);
        }
        if (! User::whereKey($id)->exists()) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        Follow::firstOrCreate(['follower_id' => $viewer->id, 'following_id' => $id]);

        return response()->json(['status' => true, 'following' => true]);
    }

    // ---- DELETE /{id}/follow ----
    public function unfollow(Request $request, string $id): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        Follow::where('follower_id', $viewer->id)->where('following_id', $id)->delete();

        return response()->json(['status' => true, 'following' => false]);
    }

    // ---- POST /{id}/block ----
    public function block(Request $request, string $id): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        if ((string) $viewer->id === (string) $id) {
            return response()->json(['status' => false, 'message' => "You can't block yourself"], 400);
        }

        UserBlock::firstOrCreate(['blocker_id' => $viewer->id, 'blocked_id' => $id]);
        // break any follow relationship both ways
        Follow::where(function ($q) use ($viewer, $id) {
            $q->where('follower_id', $viewer->id)->where('following_id', $id);
        })->orWhere(function ($q) use ($viewer, $id) {
            $q->where('follower_id', $id)->where('following_id', $viewer->id);
        })->delete();

        return response()->json(['status' => true, 'blocked' => true]);
    }

    // ---- DELETE /{id}/block ----
    public function unblock(Request $request, string $id): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        UserBlock::where('blocker_id', $viewer->id)->where('blocked_id', $id)->delete();

        return response()->json(['status' => true, 'blocked' => false]);
    }

    // ---- GET /{id}/mutual-followers ----
    public function mutualFollowers(Request $request, string $id): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        if (! $viewer) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $viewerFollowing = Follow::where('follower_id', $viewer->id)->pluck('following_id')->all();
        $theirFollowing = Follow::where('follower_id', $id)->pluck('following_id')->all();
        $mutualIds = array_values(array_intersect($viewerFollowing, $theirFollowing));

        $rows = User::whereIn('id', $mutualIds)->limit(50)->get();

        return response()->json([
            'status' => true,
            'data' => $rows->map(fn (User $u) => $this->publicUser($u, $viewer))->all(),
        ]);
    }

    // ---- GET /{id}/recent-follows ----
    public function recentFollows(Request $request, string $id): JsonResponse
    {
        $viewer = $this->optionalViewer($request);
        $ids = Follow::where('follower_id', $id)->orderByDesc('id')->limit(10)->pluck('following_id')->all();
        $rows = User::whereIn('id', $ids)->get();

        return response()->json([
            'status' => true,
            'data' => $rows->map(fn (User $u) => $this->publicUser($u, $viewer))->all(),
        ]);
    }

    // ---- GET /match-history ----
    public function myMatchHistory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'data' => ['results' => \App\Support\MatchHistory::forUser($user->id)]]);
    }

    // ---- GET /{userId}/match-history ----
    public function userMatchHistory(Request $request, string $userId): JsonResponse
    {
        return response()->json(['status' => true, 'data' => ['results' => \App\Support\MatchHistory::forUser($userId)]]);
    }

    // ===================== helpers =====================

    private function viewer(Request $request): ?User
    {
        return $request->attributes->get('authUser');
    }

    /** Viewer from an optional bearer token on public routes (jwt.auth not applied). */
    private function optionalViewer(Request $request): ?User
    {
        if ($u = $this->viewer($request)) {
            return $u;
        }
        $header = (string) $request->header('Authorization', '');
        $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : ($header ?: $request->cookie(config('battleasia.cookie.access')));
        if (! $token) {
            return null;
        }
        $payload = \App\Support\Jwt::verify($token);
        if (! $payload || empty($payload['userId']) || ($payload['typ'] ?? null) === 'refresh') {
            return null;
        }

        return User::find($payload['userId']);
    }

    /** publicUser + the extra profile fields Node's serializePublicUser exposed. */
    private function profileUser(User $u, ?User $viewer): array
    {
        $base = $this->publicUser($u, $viewer);
        $isSelf = $viewer && (string) $viewer->id === (string) $u->id;
        $stats = PlayerStats::aggregate('all', true)->firstWhere('userId', (string) $u->id) ?? [];
        $matches = (int) ($stats['totalMatches'] ?? 0);
        $wins = (int) ($stats['wins'] ?? 0);
        $kills = (int) ($stats['totalKills'] ?? 0);

        // Module 16: personal info fields filtered by the owner's per-field visibility (privacy.fields)
        return $base + \App\Support\M16\PersonalInfo::publicFields($u, $viewer) + [
            'email' => $isSelf ? $u->email : '',
            'referralCode' => $isSelf ? ($u->referral_code ?: '') : '',
            'countryCode' => $u->country_code ?: '',
            'website' => $u->website ?: '',
            'twitterLink' => $u->twitter_link ?: '',
            'facebookLink' => $u->facebook_link ?: '',
            'instagramLink' => $u->instagram_link ?: '',
            'pubgId' => $u->pubg_id ?: '',
            'gameServer' => $u->game_server ?: '',
            'status' => (bool) $u->status,
            'createdAt' => $u->created_at?->toIso8601String(),
            'followers' => $base['followersCount'],
            'following' => $base['followingCount'],
            'posts' => \App\Models\Feed::where('author_id', $u->id)->where('status', 'published')->count(),
            'isOwnProfile' => $isSelf,
            'lastSeenAt' => $u->last_seen_at?->toIso8601String(),
            'isOnline' => (bool) ($u->last_seen_at && $u->last_seen_at->gt(now()->subMinutes(2))),
            'cosmeticId' => $u->cosmetic_id ?: '',
            'gamingStats' => [
                'totalMatches' => $matches,
                'totalWins' => $wins,
                'totalLosses' => max(0, $matches - $wins),
                'winRate' => $matches ? round($wins / $matches * 100, 1) : 0,
                'totalKills' => $kills,
            ],
        ];
    }

    private function followersList(string $id, ?User $viewer): JsonResponse
    {
        $followerIds = Follow::where('following_id', $id)->orderByDesc('id')->limit(200)->pluck('follower_id')->all();
        $rows = User::whereIn('id', $followerIds)->get();

        return response()->json([
            'status' => true,
            'data' => [
                'results' => $rows->map(fn (User $u) => $this->publicUser($u, $viewer))->all(),
                'total' => Follow::where('following_id', $id)->count(),
            ],
        ]);
    }

    private function followingList(string $id, ?User $viewer): JsonResponse
    {
        $followingIds = Follow::where('follower_id', $id)->orderByDesc('id')->limit(200)->pluck('following_id')->all();
        $rows = User::whereIn('id', $followingIds)->get();

        return response()->json([
            'status' => true,
            'data' => [
                'results' => $rows->map(fn (User $u) => $this->publicUser($u, $viewer))->all(),
                'total' => Follow::where('follower_id', $id)->count(),
            ],
        ]);
    }

    private function publicUser(User $u, ?User $viewer): array
    {
        $id = (string) $u->id;
        $privacy = (array) ($u->privacy ?? []);
        $isSelf = $viewer && (string) $viewer->id === $id;

        $isFollowing = false;
        $isBlocked = false;
        if ($viewer && ! $isSelf) {
            $isFollowing = Follow::where('follower_id', $viewer->id)->where('following_id', $u->id)->exists();
            $isBlocked = UserBlock::where('blocker_id', $viewer->id)->where('blocked_id', $u->id)->exists();
        }

        $hideStats = ($privacy['profile'] ?? 'public') === 'private' && ! $isSelf && ! $isFollowing;

        $followersCount = $hideStats ? 0 : Follow::where('following_id', $u->id)->count();
        $followingCount = $hideStats ? 0 : Follow::where('follower_id', $u->id)->count();

        return [
            'id' => $id,
            '_id' => $id,
            'username' => $u->username,
            'displayName' => $u->display_name ?: '',
            'avatar' => $u->avatar ?: '',
            'coverUrl' => $u->cover_url ?: '',
            'bio' => $u->bio ?: '',
            'isPremium' => $u->isPremiumActive(),
            'isVerified' => $u->isPremiumActive() || (bool) $u->email_verified,
            'followersCount' => $followersCount,
            'followingCount' => $followingCount,
            'isFollowing' => $isFollowing,
            'isBlocked' => $isBlocked,
        ];
    }

    // ---- POST /v2/users/me/kyc  { dateOfBirth } (p1 kycBeforeWithdraw) ----
    public function submitKyc(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $dob = trim((string) $request->input('dateOfBirth', $request->input('date_of_birth', '')));
        if ($dob === '') {
            return response()->json(['status' => false, 'message' => 'dateOfBirth required'], 400);
        }
        try {
            $date = Carbon::parse($dob)->startOfDay();
        } catch (\Throwable) {
            return response()->json(['status' => false, 'message' => 'Invalid date'], 400);
        }
        if ($date->isFuture() || $date->diffInYears(now()) < 18) {
            return response()->json(['status' => false, 'message' => 'You must be 18 or older'], 403);
        }
        $user->date_of_birth = $date;
        $user->kyc_status = 'pending';
        $user->save();
        KycRecord::updateOrCreate(['user_id' => $user->id], ['date_of_birth' => $date, 'status' => 'pending']);

        return response()->json(['status' => true, 'data' => ['kycStatus' => 'pending', 'dateOfBirth' => $date->toDateString()]]);
    }
}
