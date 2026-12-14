<?php

namespace App\Support\M07;

use App\Models\EngagementSquad;
use App\Models\GameMatch;
use App\Models\LfgApplication;
use App\Models\MatchParticipant;
use App\Models\SquadInvite;
use App\Models\SquadMatch;
use App\Models\User;
use App\Models\UserEngagementSquad;
use App\Models\UserGameIdentity;
use App\Support\Audit;
use App\Support\M01\Tournament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 07 — persistent squads.
 *
 * ONE squad concept: a squad is an `engagement_squads` row (the same one the Earn "Squad" tab and the Flutter app use),
 * extended with tag/game/logo/privacy/recruiting/max size. Membership = `user_engagement_squads` (a player is in at most
 * one squad — existing unique key), captain = `owner_id` (mirrored in membership `role`). Chat = `squad_chat_messages`.
 *
 * Other modules: `SquadService::onSquadMatchCompleted($matchId)` (Module 3 squad challenge / Module 10 squad rewards)
 * records which squads played a finished match together and returns them; it never pays rewards.
 */
class SquadService
{
    // ------------------------------------------------------------------ lookups

    public static function membershipOf(int $userId): ?UserEngagementSquad
    {
        return UserEngagementSquad::where('user_id', $userId)->first();
    }

    /** The user's active squad (normalised), or null. */
    public static function squadOf(int $userId): ?EngagementSquad
    {
        $m = self::membershipOf($userId);
        if (! $m) {
            return null;
        }
        $s = EngagementSquad::find($m->squad_id);
        if (! $s || ($s->status ?? 'active') !== 'active') {
            return null;
        }

        return self::normalize($s);
    }

    /** @return Collection<int, UserEngagementSquad> */
    public static function members(EngagementSquad $s): Collection
    {
        return UserEngagementSquad::where('squad_id', $s->id)->orderBy('id')->get();
    }

    public static function memberIds(EngagementSquad $s): array
    {
        return UserEngagementSquad::where('squad_id', $s->id)->orderBy('id')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    public static function isMember(EngagementSquad $s, ?int $userId): bool
    {
        return $userId !== null && UserEngagementSquad::where('squad_id', $s->id)->where('user_id', $userId)->exists();
    }

    public static function isCaptain(EngagementSquad $s, ?int $userId): bool
    {
        return $userId !== null && (int) $s->owner_id === $userId && self::isMember($s, $userId);
    }

    public static function maxSize(EngagementSquad $s): int
    {
        $mode = in_array($s->mode, ['duo', 'squad'], true) ? $s->mode : 'squad';
        $cap = Lfg::maxSquadSize($mode);

        return $s->max_size ? max(2, min((int) $s->max_size, $cap)) : $cap;
    }

    /**
     * Repairs legacy state lazily: a captain that left through the old Earn endpoint hands the role to the oldest
     * member; a squad with no members is closed.
     */
    public static function normalize(EngagementSquad $s): EngagementSquad
    {
        if (($s->status ?? 'active') !== 'active') {
            return $s;
        }
        $members = self::members($s);
        if ($members->isEmpty()) {
            $s->status = 'disbanded';
            $s->disbanded_at = now();
            $s->disband_reason = 'No members left';
            $s->invite_code = self::retiredCode();
            $s->save();

            return $s;
        }
        if (! $members->contains(fn ($m) => (int) $m->user_id === (int) $s->owner_id)) {
            $s->owner_id = (int) $members->first()->user_id;
            $s->save();
        }
        foreach ($members as $m) {
            $role = (int) $m->user_id === (int) $s->owner_id ? 'captain' : 'member';
            if ($m->role !== $role) {
                $m->role = $role;
                $m->save();
            }
        }

        return $s;
    }

    private static function retiredCode(): string
    {
        return 'X'.strtoupper(Str::random(15)); // old Earn invite codes stop working after a disband
    }

    private static function newInviteCode(): string
    {
        do {
            $code = strtoupper(Str::random(6));
        } while (EngagementSquad::where('invite_code', $code)->exists());

        return $code;
    }

    // ------------------------------------------------------------------ lifecycle

    /** @throws SquadError */
    public static function create(User $u, array $data): EngagementSquad
    {
        return DB::transaction(function () use ($u, $data) {
            if (UserEngagementSquad::where('user_id', $u->id)->lockForUpdate()->exists()) {
                throw new SquadError('Leave your current squad before creating a new one', 409, 'already_in_squad');
            }
            $s = EngagementSquad::create(array_merge([
                'invite_code' => self::newInviteCode(), 'owner_id' => $u->id, 'status' => 'active',
            ], $data));
            try {
                UserEngagementSquad::create(['squad_id' => $s->id, 'user_id' => $u->id, 'role' => 'captain', 'game_role' => $data['captain_role'] ?? null]);
            } catch (QueryException) {
                throw new SquadError('Leave your current squad before creating a new one', 409, 'already_in_squad');
            }
            Audit::log($u->id, 'squad.created', 'squad', (string) $s->id, [], ['name' => $s->name, 'game' => $s->game_key]);

            return $s;
        });
    }

    /**
     * Add a member (after the player's own consent: accepted invite / link join / application accepted by captain).
     * Must be called inside or outside a transaction; takes a row lock on the squad.
     *
     * @throws SquadError
     */
    public static function addMember(int $squadId, int $userId, ?string $gameRole, string $via, ?int $actorId = null): EngagementSquad
    {
        $run = function () use ($squadId, $userId, $gameRole, $via, $actorId) {
            $s = EngagementSquad::whereKey($squadId)->lockForUpdate()->first();
            if (! $s || ($s->status ?? 'active') !== 'active') {
                throw new SquadError('This squad no longer exists', 404, 'squad_gone');
            }
            if (UserEngagementSquad::where('user_id', $userId)->exists()) {
                throw new SquadError(UserEngagementSquad::where('user_id', $userId)->where('squad_id', $s->id)->exists()
                    ? 'Already a member of this squad' : 'Already in another squad — leave it first', 409, 'already_in_squad');
            }
            $ids = self::memberIds($s);
            if (count($ids) >= self::maxSize($s)) {
                throw new SquadError('This squad is full', 409, 'squad_full');
            }
            foreach ($ids as $mid) {
                if (Lfg::isBlocked($userId, $mid)) {
                    throw new SquadError('You cannot join this squad', 403, 'blocked');
                }
            }
            try {
                UserEngagementSquad::create(['squad_id' => $s->id, 'user_id' => $userId, 'role' => 'member', 'game_role' => $gameRole ? mb_substr($gameRole, 0, 30) : null]);
            } catch (QueryException) {
                throw new SquadError('Already in another squad — leave it first', 409, 'already_in_squad');
            }
            // the new member's other open join requests / invites are now moot
            LfgApplication::where('applicant_id', $userId)->whereNull('post_id')->where('status', 'pending')
                ->update(['status' => 'cancelled', 'status_reason' => 'Joined another squad', 'decided_at' => now(), 'updated_at' => now()]);
            Audit::log($actorId ?? $userId, 'squad.member_joined', 'squad', (string) $s->id, [], ['user_id' => $userId, 'via' => $via]);
            $member = User::find($userId);
            if ((int) $s->owner_id !== $userId) {
                Lfg::notify('squad.joined', (int) $s->owner_id, [
                    'member' => (string) ($member?->username ?? 'A player'), 'squad' => (string) $s->name,
                    'cta_url' => Lfg::SITE.'/user/squads/'.$s->id, 'entity_type' => 'squad', 'entity_id' => (string) $s->id,
                ], "squad:{$s->id}:joined:{$userId}:".now()->timestamp);
            }

            return $s;
        };

        return DB::transactionLevel() > 0 ? $run() : DB::transaction($run);
    }

    /**
     * Remove a member. $kind = leave | kick | admin.
     *
     * @throws SquadError
     */
    public static function removeMember(EngagementSquad $s, int $userId, string $kind, ?int $actorId = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($s, $userId, $kind, $actorId, $reason) {
            $s = EngagementSquad::whereKey($s->id)->lockForUpdate()->first();
            if (! $s || ($s->status ?? 'active') !== 'active') {
                throw new SquadError('This squad no longer exists', 404, 'squad_gone');
            }
            $row = UserEngagementSquad::where('squad_id', $s->id)->where('user_id', $userId)->first();
            if (! $row) {
                throw new SquadError('Not a member of this squad', 404, 'not_member');
            }
            $count = UserEngagementSquad::where('squad_id', $s->id)->count();
            $isCaptain = (int) $s->owner_id === $userId;
            if ($isCaptain && $kind === 'leave' && $count > 1) {
                throw new SquadError('Hand the captain role to another member before leaving', 409, 'captain_must_transfer');
            }
            if ($isCaptain && $kind === 'kick') {
                throw new SquadError('The captain cannot be removed', 409, 'cannot_kick_captain');
            }
            $row->delete();
            $u = User::find($userId);
            Audit::log($actorId ?? $userId, 'squad.member_'.($kind === 'leave' ? 'left' : 'removed'), 'squad', (string) $s->id,
                ['user_id' => $userId], [], $reason);
            if ($count <= 1) {
                $s->status = 'disbanded';
                $s->disbanded_at = now();
                $s->disband_reason = 'Last member left';
                $s->invite_code = self::retiredCode();
                $s->recruiting = false;
                $s->save();
                self::closeOpenThings($s, 'Squad closed');

                return;
            }
            if ($kind === 'leave') {
                Lfg::notify('squad.left', (int) $s->owner_id, [
                    'member' => (string) ($u?->username ?? 'A player'), 'squad' => (string) $s->name,
                    'cta_url' => Lfg::SITE.'/user/squads/'.$s->id, 'entity_type' => 'squad', 'entity_id' => (string) $s->id,
                ], "squad:{$s->id}:left:{$userId}:".now()->timestamp);
            } else {
                Lfg::notify('squad.removed', $userId, [
                    'squad' => (string) $s->name,
                    'reason' => $kind === 'admin' ? 'A moderator removed you.'.($reason ? ' Reason: '.$reason : '') : 'The captain removed you from the squad.',
                    'entity_type' => 'squad', 'entity_id' => (string) $s->id,
                ], "squad:{$s->id}:removed:{$userId}:".now()->timestamp);
            }
        });
    }

    /** @throws SquadError */
    public static function transferCaptain(EngagementSquad $s, int $fromId, int $toId): EngagementSquad
    {
        return DB::transaction(function () use ($s, $fromId, $toId) {
            $s = EngagementSquad::whereKey($s->id)->lockForUpdate()->first();
            if (! $s || (int) $s->owner_id !== $fromId) {
                throw new SquadError('Only the captain can do that', 403, 'not_captain');
            }
            if ($toId === $fromId || ! UserEngagementSquad::where('squad_id', $s->id)->where('user_id', $toId)->exists()) {
                throw new SquadError('Pick another member of the squad', 422, 'not_member');
            }
            $s->owner_id = $toId;
            $s->save();
            UserEngagementSquad::where('squad_id', $s->id)->where('user_id', $fromId)->update(['role' => 'member']);
            UserEngagementSquad::where('squad_id', $s->id)->where('user_id', $toId)->update(['role' => 'captain']);
            Audit::log($fromId, 'squad.captain_transferred', 'squad', (string) $s->id, ['owner_id' => $fromId], ['owner_id' => $toId]);
            Lfg::notify('squad.captain', $toId, [
                'squad' => (string) $s->name, 'from' => (string) (User::find($fromId)?->username ?? 'The captain'),
                'cta_url' => Lfg::SITE.'/user/squads/'.$s->id, 'entity_type' => 'squad', 'entity_id' => (string) $s->id,
            ], "squad:{$s->id}:captain:{$toId}:".now()->timestamp);

            return $s;
        });
    }

    /** Disband (captain alone, or moderator). Removes every member, revokes invites, closes posts. */
    public static function disband(EngagementSquad $s, ?int $actorId, string $reason, bool $byAdmin): void
    {
        DB::transaction(function () use ($s, $actorId, $reason, $byAdmin) {
            $s = EngagementSquad::whereKey($s->id)->lockForUpdate()->first();
            if (! $s || ($s->status ?? 'active') !== 'active') {
                throw new SquadError('This squad is already closed', 409, 'squad_gone');
            }
            $ids = self::memberIds($s);
            $before = ['status' => 'active', 'members' => $ids, 'name' => $s->name];
            UserEngagementSquad::where('squad_id', $s->id)->delete();
            $s->status = 'disbanded';
            $s->disbanded_at = now();
            $s->disband_reason = mb_substr($reason, 0, 300);
            $s->disbanded_by = $actorId;
            $s->recruiting = false;
            $s->invite_code = self::retiredCode();
            $s->save();
            self::closeOpenThings($s, $byAdmin ? 'Squad removed by a moderator' : 'Squad closed');
            Audit::log($actorId, $byAdmin ? 'squad.disbanded_by_admin' : 'squad.disbanded', 'squad', (string) $s->id, $before, ['status' => 'disbanded'], $reason);
            foreach ($ids as $uid) {
                if ($uid === $actorId && ! $byAdmin) {
                    continue;
                }
                Lfg::notify('squad.removed', $uid, [
                    'squad' => (string) $s->name,
                    'reason' => $byAdmin ? 'A moderator closed this squad. Reason: '.$reason : 'The captain closed the squad.',
                    'entity_type' => 'squad', 'entity_id' => (string) $s->id,
                ], "squad:{$s->id}:disband:{$uid}");
            }
        });
    }

    /** Revoke pending invites, cancel pending join requests and close the squad's open LFG posts. */
    private static function closeOpenThings(EngagementSquad $s, string $reason): void
    {
        SquadInvite::where('squad_id', $s->id)->where('status', 'pending')->update(['status' => 'revoked', 'responded_at' => now(), 'updated_at' => now()]);
        LfgApplication::where('squad_id', $s->id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'status_reason' => mb_substr($reason, 0, 120), 'decided_at' => now(), 'updated_at' => now()]);
        foreach (\App\Models\LfgPost::where('squad_id', $s->id)->whereIn('status', ['open', 'filled'])->get() as $p) {
            $p->status = 'closed';
            $p->closed_at = now();
            $p->save();
            Lfg::cancelPending($p, $reason);
        }
    }

    // ------------------------------------------------------------------ invites

    public static function signToken(SquadInvite $i): string
    {
        $exp = $i->expires_at->getTimestamp();

        return $i->id.'.'.$exp.'.'.self::signature((int) $i->squad_id, (int) $i->id, $exp);
    }

    private static function signature(int $squadId, int $inviteId, int $exp): string
    {
        return substr(hash_hmac('sha256', "m07-squad-invite|{$squadId}|{$inviteId}|{$exp}", (string) config('app.key')), 0, 32);
    }

    /**
     * Verify a deep-link token for a squad. Returns [invite|null, error|null]; error = invalid|expired|used|revoked.
     */
    public static function verifyToken(int $squadId, string $token): array
    {
        if (! preg_match('/^(\d{1,12})\.(\d{9,11})\.([a-f0-9]{32})$/', $token, $m)) {
            return [null, 'invalid'];
        }
        [$inviteId, $exp, $sig] = [(int) $m[1], (int) $m[2], $m[3]];
        if (! hash_equals(self::signature($squadId, $inviteId, $exp), $sig)) {
            return [null, 'invalid'];
        }
        if ($exp <= time()) {
            return [null, 'expired'];
        }
        $i = SquadInvite::where('id', $inviteId)->where('squad_id', $squadId)->where('kind', 'link')->first();
        if (! $i) {
            return [null, 'invalid'];
        }
        if ($i->status === 'revoked') {
            return [null, 'revoked'];
        }
        if ($i->expires_at->isPast() || $i->status === 'expired') {
            return [null, 'expired'];
        }
        if ($i->status !== 'pending' || $i->uses >= $i->max_uses) {
            return [null, 'used'];
        }

        return [$i, null];
    }

    public static function linkPath(int $squadId, string $token): string
    {
        return '/user/squads/'.$squadId.'/join?invite='.rawurlencode($token);
    }

    // ------------------------------------------------------------------ serialization

    /** Small cards for lists (post cards etc.). @return array<string, array<string,mixed>> */
    public static function miniCards(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return [];
        }
        $counts = UserEngagementSquad::whereIn('squad_id', $ids)->select('squad_id', DB::raw('COUNT(*) as n'))->groupBy('squad_id')->pluck('n', 'squad_id');
        $out = [];
        foreach (EngagementSquad::whereIn('id', $ids)->get() as $s) {
            $out[(string) $s->id] = [
                'id' => (string) $s->id, 'name' => (string) $s->name, 'tag' => $s->tag, 'logo' => (string) ($s->logo ?? ''),
                'game' => $s->game_key, 'memberCount' => (int) ($counts[$s->id] ?? 0), 'maxSize' => self::maxSize($s),
                'status' => (string) ($s->status ?? 'active'),
            ];
        }

        return $out;
    }

    public static function serialize(EngagementSquad $s, ?int $viewerId, bool $detail = false, ?array $counts = null, ?array $cards = null): array
    {
        $memberRows = $detail ? self::members($s) : null;
        $count = $counts !== null ? (int) ($counts[$s->id] ?? 0) : ($memberRows ? $memberRows->count() : UserEngagementSquad::where('squad_id', $s->id)->count());
        $isMember = $memberRows ? $memberRows->contains(fn ($m) => (int) $m->user_id === $viewerId) : self::isMember($s, $viewerId);
        $isCaptain = $isMember && (int) $s->owner_id === $viewerId;
        $cards ??= Lfg::userCards(array_merge([(int) $s->owner_id], $memberRows ? $memberRows->pluck('user_id')->all() : []));
        $out = [
            'id' => (string) $s->id,
            'name' => (string) $s->name,
            'tag' => $s->tag,
            'game' => $s->game_key,
            'gameName' => $s->game_key ? Lfg::gameLabel($s->game_key) : null,
            'mode' => $s->mode ?: 'squad',
            'logo' => (string) ($s->logo ?? ''),
            'description' => (string) ($s->description ?? ''),
            'recruiting' => (bool) $s->recruiting,
            'privacy' => $s->privacy ?: 'private',
            'region' => $s->region,
            'language' => $s->language,
            'maxSize' => self::maxSize($s),
            'memberCount' => $count,
            'isFull' => $count >= self::maxSize($s),
            'status' => (string) ($s->status ?? 'active'),
            'winCount' => (int) $s->win_count,
            'captain' => $cards[(string) $s->owner_id] ?? null,
            'isMember' => $isMember,
            'isCaptain' => $isCaptain,
            'createdAt' => $s->created_at?->toIso8601String(),
            'isDemo' => (bool) $s->is_demo,
        ];
        if ($isMember) {
            $out['inviteCode'] = $s->invite_code; // legacy Earn-tab code, members only
        }
        if (! $detail) {
            return $out;
        }

        $igns = [];
        if ($isMember && $s->game_key) {
            $igns = UserGameIdentity::where('game_key', $s->game_key)->whereIn('user_id', $memberRows->pluck('user_id'))
                ->where('status', '!=', 'rejected')->pluck('ign', 'user_id')->all();
        }
        $out['members'] = $memberRows->map(fn ($m) => array_merge($cards[(string) $m->user_id] ?? ['id' => (string) $m->user_id, 'username' => 'player'], [
            'role' => (int) $m->user_id === (int) $s->owner_id ? 'captain' : 'member',
            'gameRole' => $m->game_role,
            'joinedAt' => $m->created_at?->toIso8601String(),
            'ign' => $isMember ? ($igns[$m->user_id] ?? null) : null, // in-game names only for squadmates
        ]))->values()->all();
        $out['roles'] = $s->game_key ? (Lfg::rolesPerGame()[$s->game_key] ?? []) : [];
        $out['recentMatches'] = self::recentMatches($s, $memberRows->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        if ($viewerId && ! $isMember) {
            $req = LfgApplication::where('squad_id', $s->id)->whereNull('post_id')->where('applicant_id', $viewerId)->orderByDesc('id')->first();
            $out['myRequest'] = $req ? ['id' => (string) $req->id, 'status' => $req->status] : null;
            $inv = SquadInvite::where('squad_id', $s->id)->where('invitee_id', $viewerId)->where('status', 'pending')->where('expires_at', '>', now())->first();
            $out['myInvite'] = $inv ? ['id' => (string) $inv->id, 'expiresAt' => $inv->expires_at->toIso8601String()] : null;
        }
        if ($isCaptain) {
            $out['pendingRequests'] = LfgApplication::where('squad_id', $s->id)->where('status', 'pending')->count();
            $out['pendingInvites'] = SquadInvite::where('squad_id', $s->id)->where('status', 'pending')->where('expires_at', '>', now())->count();
        }

        return $out;
    }

    /**
     * Matches where at least two current members played on the same team (team_no when admins set teams, otherwise the
     * same placement, otherwise simply the same match).
     */
    public static function recentMatches(EngagementSquad $s, array $memberIds): array
    {
        $limit = (int) Lfg::setting('recent_matches', 10);
        if ($limit <= 0 || count($memberIds) < 2) {
            return [];
        }
        $matchIds = DB::table('match_participants')->whereIn('user_id', $memberIds)
            ->select('match_id')->groupBy('match_id')->havingRaw('COUNT(DISTINCT user_id) >= 2')
            ->orderByDesc('match_id')->limit($limit * 3)->pluck('match_id')->all();
        if (! $matchIds) {
            return [];
        }
        $parts = MatchParticipant::whereIn('match_id', $matchIds)->whereIn('user_id', $memberIds)->get()->groupBy('match_id');
        $matches = GameMatch::whereIn('id', $matchIds)->get()->keyBy('id');
        $games = \App\Models\Game::whereIn('id', $matches->pluck('game_id')->unique())->get()->keyBy('id');
        $recorded = SquadMatch::where('squad_id', $s->id)->whereIn('match_id', $matchIds)->get()->keyBy('match_id');
        $cards = Lfg::userCards($memberIds);
        $out = [];
        foreach ($matchIds as $mid) {
            $m = $matches[$mid] ?? null;
            $group = self::teamGroup($parts[$mid] ?? collect());
            if (! $m || $m->team_type === 'solo' || $group->count() < 2) {
                continue; // solo rooms have no teams
            }
            $placements = $group->pluck('placement')->filter(fn ($p) => $p !== null)->map(fn ($p) => (int) $p);
            $placement = $placements->isNotEmpty() ? $placements->min() : null;
            $out[] = [
                'matchId' => (string) $m->id,
                'name' => (string) ($m->match_name ?: 'Match #'.$m->id),
                'game' => Tournament::gameKey($games[$m->game_id] ?? null),
                'teamType' => (string) $m->team_type,
                'schedule' => $m->match_schedule ? \Illuminate\Support\Carbon::parse($m->match_schedule)->toIso8601String() : null,
                'status' => (string) $m->status,
                'placement' => $placement,
                'kills' => (int) $group->sum('kills'),
                'teamNo' => $group->first()->team_no,
                'won' => $placement === 1,
                'recorded' => isset($recorded[$mid]),
                'players' => $group->map(fn ($p) => $cards[(string) $p->user_id]['username'] ?? $p->username)->values()->all(),
            ];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** Largest group of squad members that played on the same team in one match. */
    private static function teamGroup(Collection $parts): Collection
    {
        if ($parts->isEmpty()) {
            return $parts;
        }
        $hasTeams = $parts->contains(fn ($p) => $p->team_no !== null);
        $hasPlacement = $parts->contains(fn ($p) => $p->placement !== null);
        $key = fn ($p) => $hasTeams ? 't'.($p->team_no ?? 'none-'.$p->user_id) : ($hasPlacement ? 'p'.($p->placement ?? 'none-'.$p->user_id) : 'all');

        return $parts->groupBy($key)->sortByDesc(fn ($g) => $g->count())->first()->values();
    }

    // ------------------------------------------------------------------ hook for other modules

    /**
     * Module 3 (squad challenge) / Module 10 (squad rewards) call this once a match is finished (e.g. after
     * results are distributed). Records every active squad whose members played the match together (≥2 on the
     * same team) in `squad_matches` (idempotent per squad+match) and bumps `engagement_squads.win_count` the first
     * time a squad's team placed #1. It does NOT pay any reward — callers decide rewards from the returned rows:
     *
     *   [['squadId'=>int,'matchId'=>int,'memberIds'=>int[],'placement'=>?int,'won'=>bool,'firstRecord'=>bool], ...]
     *
     * `firstRecord=false` means an earlier call already recorded it (use it to stay idempotent). Never throws.
     */
    public static function onSquadMatchCompleted(int $matchId): array
    {
        try {
            $match = GameMatch::find($matchId);
            $parts = MatchParticipant::where('match_id', $matchId)->get();
            if (! $match || $match->team_type === 'solo' || $parts->isEmpty()) {
                return [];
            }
            $byUser = $parts->keyBy(fn ($p) => (int) $p->user_id);
            $memberships = UserEngagementSquad::whereIn('user_id', $byUser->keys())->get()->groupBy('squad_id');
            $out = [];
            foreach ($memberships as $squadId => $rows) {
                if ($rows->count() < 2) {
                    continue;
                }
                $squad = EngagementSquad::find($squadId);
                if (! $squad || ($squad->status ?? 'active') !== 'active') {
                    continue;
                }
                $group = self::teamGroup($rows->map(fn ($r) => $byUser[(int) $r->user_id])->values());
                if ($group->count() < 2) {
                    continue;
                }
                $placements = $group->pluck('placement')->filter(fn ($p) => $p !== null)->map(fn ($p) => (int) $p);
                $placement = $placements->isNotEmpty() ? $placements->min() : null;
                $won = $placement === 1;
                $ids = $group->pluck('user_id')->map(fn ($v) => (int) $v)->values()->all();
                $first = DB::transaction(function () use ($squadId, $matchId, $placement, $won, $ids, $squad) {
                    $inserted = DB::table('squad_matches')->insertOrIgnore([
                        'squad_id' => $squadId, 'match_id' => $matchId, 'placement' => $placement, 'won' => $won,
                        'member_ids' => json_encode($ids), 'is_demo' => (bool) $squad->is_demo, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if ($inserted && $won) {
                        EngagementSquad::whereKey($squadId)->increment('win_count');
                    }

                    return $inserted > 0;
                });
                $out[] = ['squadId' => (int) $squadId, 'matchId' => $matchId, 'memberIds' => $ids, 'placement' => $placement, 'won' => $won, 'firstRecord' => $first];
            }

            return $out;
        } catch (Throwable $e) {
            Log::error('M07 onSquadMatchCompleted failed', ['match' => $matchId, 'error' => $e->getMessage()]);

            return [];
        }
    }
}
