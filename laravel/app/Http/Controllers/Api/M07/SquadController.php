<?php

namespace App\Http\Controllers\Api\M07;

use App\Http\Controllers\Controller;
use App\Models\EngagementSquad;
use App\Models\LfgApplication;
use App\Models\SquadChatMessage;
use App\Models\SquadInvite;
use App\Models\User;
use App\Models\UserEngagementSquad;
use App\Support\Audit;
use App\Support\M07\Lfg;
use App\Support\M07\SquadError;
use App\Support\M07\SquadService;
use App\Support\UploadStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Module 07 — persistent squads: discover, create/edit, logo, invites (username + signed deep link), membership, chat. */
class SquadController extends Controller
{
    use RespondsM07;

    private const LOGO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** GET /api/v2/squads?game&recruiting=1&q&page&perPage — public squads directory. */
    public function index(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        if (! Lfg::squadsEnabled()) {
            return $this->ok(['results' => [], 'total' => 0, 'enabled' => false]);
        }
        [$page, $per] = $this->pageParams($request, 18);
        $q = EngagementSquad::query()->where('status', 'active')->where('privacy', 'public');
        if ($blocked = Lfg::blockedIds($me->id)) {
            $q->whereNotIn('owner_id', $blocked);
        }
        $game = (string) $request->query('game', '');
        if ($game !== '' && in_array($game, Lfg::games(), true)) {
            $q->where('game_key', $game);
        }
        if ($request->boolean('recruiting')) {
            $q->where('recruiting', true);
        }
        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(mb_substr($term, 0, 40))).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(tag) LIKE ?', [$like]));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('recruiting')->orderByDesc('win_count')->orderByDesc('id')->forPage($page, $per)->get();
        $counts = UserEngagementSquad::whereIn('squad_id', $rows->pluck('id'))->select('squad_id', DB::raw('COUNT(*) as n'))->groupBy('squad_id')->pluck('n', 'squad_id')->all();
        $cards = Lfg::userCards($rows->pluck('owner_id')->all());

        return $this->ok([
            'results' => $rows->map(fn ($s) => SquadService::serialize($s, $me->id, false, $counts, $cards))->values()->all(),
            'total' => $total, 'page' => $page, 'perPage' => $per, 'enabled' => true,
        ]);
    }

    /** GET /api/v2/squads/mine — my squad (detail) + invites I received + my pending join requests. */
    public function mine(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        $squad = SquadService::squadOf($me->id);
        $invites = SquadInvite::where('invitee_id', $me->id)->where('status', 'pending')->where('expires_at', '>', now())->orderByDesc('id')->limit(30)->get();

        return $this->ok([
            'squad' => $squad ? SquadService::serialize($squad, $me->id, true) : null,
            'invites' => $this->serializeInvites($invites, $me->id),
            'requests' => LfgApplication::where('applicant_id', $me->id)->whereNull('post_id')->where('status', 'pending')->count(),
            'enabled' => Lfg::squadsEnabled(),
        ]);
    }

    /** POST /api/v2/squads */
    public function store(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        if (! Lfg::squadsEnabled()) {
            return $this->fail('Squads are currently turned off', 403, 'disabled');
        }
        [$data, $errors] = $this->validateSquad($request, null);
        if ($errors) {
            return $this->fail(reset($errors), 422, 'validation', $errors);
        }
        try {
            $s = SquadService::create($me, $data);
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(SquadService::serialize($s, $me->id, true), 201, 'Squad created');
    }

    /** GET /api/v2/squads/{id} */
    public function show(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->visibleSquad($me, $id);
        if (! $s) {
            return $this->fail('Squad not found', 404, 'not_found');
        }

        return $this->ok(SquadService::serialize($s, $me->id, true));
    }

    /** PUT /api/v2/squads/{id} — captain only, partial. */
    public function update(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        [$data, $errors] = $this->validateSquad($request, $s);
        if ($errors) {
            return $this->fail(reset($errors), 422, 'validation', $errors);
        }
        unset($data['captain_role']);
        $before = array_intersect_key($s->only(array_keys($data)), $data);
        $s->fill($data)->save();
        Audit::log($me->id, 'squad.updated', 'squad', (string) $s->id, $before, $data);

        return $this->ok(SquadService::serialize($s->fresh(), $me->id, true), 200, 'Squad updated');
    }

    /** POST /api/v2/squads/{id}/logo (multipart `logo`) — captain only; type sniffed from the file header. */
    public function logo(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        $f = $request->file('logo');
        if (! $f instanceof UploadedFile || ! $f->isValid()) {
            return $this->fail($f instanceof UploadedFile ? UploadStorage::uploadErrorMessage($f) : 'Choose an image', 422, 'validation', ['logo' => 'required']);
        }
        $maxKb = (int) Lfg::setting('logo_max_kb', 512);
        if ($f->getSize() > $maxKb * 1024) {
            return $this->fail("Logo must be under {$maxKb} KB", 422, 'validation', ['logo' => 'too large']);
        }
        $mime = UploadStorage::detectMime($f->getRealPath());
        if (! $mime || ! isset(self::LOGO_TYPES[$mime])) {
            return $this->fail('Logo must be a JPG, PNG or WebP image', 422, 'validation', ['logo' => 'type']);
        }
        $dim = @getimagesize($f->getRealPath());
        if (! $dim || $dim[0] < 32 || $dim[1] < 32 || $dim[0] > 2048 || $dim[1] > 2048) {
            return $this->fail('Logo must be between 32×32 and 2048×2048 pixels', 422, 'validation', ['logo' => 'dimensions']);
        }
        $dir = UploadStorage::folderDir('squads');
        // Module 13 media pipeline: polyglot/decoder validation, metadata strip, WebP at the logo budget.
        $name = \App\Support\M13\MediaPipeline::newName('webp');
        try {
            \App\Support\Media::inspect($f->getRealPath(), ['formats' => ['jpeg', 'png', 'webp'], 'max_bytes' => $maxKb * 1024, 'max_width' => 2048, 'max_height' => 2048]);
            $b = \App\Support\M13\MediaPipeline::budget('logo');
            $out = \App\Support\Media::encodeWebp($f->getRealPath(), $dir.'/'.$name, ['max_width' => $b['max_px'], 'max_height' => $b['max_px'],
                'quality' => (int) \App\Support\M13\MediaPipeline::s('webp_quality', 82), 'target_bytes' => $b['budget_kb'] * 1024]);
            \App\Support\M13\MediaPipeline::record('squads/'.$name, ['folder' => 'squads', 'owner_id' => $me->id, 'mime' => 'image/webp', 'kind' => 'image',
                'profile' => 'logo', 'bytes' => $out['bytes'], 'original_bytes' => (int) $f->getSize(), 'width' => $out['width'], 'height' => $out['height'], 'source' => 'upload']);
        } catch (\RuntimeException $e) {
            \App\Support\M13\MediaPipeline::fail('squads', $me->id, 'validate', $e->getMessage(), $mime, (int) $f->getSize());

            return $this->fail($e->getMessage(), 422, 'validation', ['logo' => 'invalid']);
        } catch (Throwable) {
            return $this->fail('Upload failed, try again', 500, 'upload_failed');
        }
        $old = (string) ($s->logo ?? '');
        $s->logo = UploadStorage::publicUrl('squads', $name);
        $s->save();
        if ($old !== '' && preg_match('#/api/uploads/squads/([A-Za-z0-9._-]+)$#', $old, $m)) {
            @unlink($dir.'/'.basename($m[1]));
        }
        Audit::log($me->id, 'squad.logo_updated', 'squad', (string) $s->id, ['logo' => $old], ['logo' => $s->logo]);

        return $this->ok(['logo' => $s->logo], 200, 'Logo updated');
    }

    /** POST /api/v2/squads/{id}/invites {username} — captain invites a player (they must accept). */
    public function invite(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        $username = ltrim(trim((string) $request->input('username', '')), '@');
        if ($username === '' || mb_strlen($username) > 60) {
            return $this->fail('Enter a username', 422, 'validation', ['username' => 'required']);
        }
        $u = User::whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->first();
        if (! $u || ! $u->status || Lfg::isBlocked($me->id, (int) $u->id)) {
            return $this->fail('No player with that username', 404, 'user_not_found', ['username' => 'not found']);
        }
        if ((int) $u->id === $me->id) {
            return $this->fail("You can't invite yourself", 422, 'validation', ['username' => 'self']);
        }
        if (SquadService::isMember($s, (int) $u->id)) {
            return $this->fail($u->username.' is already in your squad', 409, 'already_member');
        }
        if (count(SquadService::memberIds($s)) >= SquadService::maxSize($s)) {
            return $this->fail('Your squad is full', 409, 'squad_full');
        }
        $res = DB::transaction(function () use ($s, $u, $me) {
            EngagementSquad::whereKey($s->id)->lockForUpdate()->first();
            if (SquadInvite::where('squad_id', $s->id)->where('invitee_id', $u->id)->where('status', 'pending')->where('expires_at', '>', now())->exists()) {
                return $this->fail($u->username.' already has a pending invite', 409, 'duplicate_invite');
            }
            $max = (int) Lfg::setting('max_pending_invites', 20);
            if (SquadInvite::where('squad_id', $s->id)->where('status', 'pending')->where('expires_at', '>', now())->count() >= $max) {
                return $this->fail("Too many pending invites (max {$max}) — revoke some first", 429, 'invite_limit');
            }

            return SquadInvite::create([
                'squad_id' => $s->id, 'inviter_id' => $me->id, 'invitee_id' => $u->id, 'kind' => 'direct', 'status' => 'pending',
                'expires_at' => now()->addHours((int) Lfg::setting('invite_expiry_hours', 72)), 'max_uses' => 1,
            ]);
        });
        if ($res instanceof JsonResponse) {
            return $res;
        }
        Lfg::notify('squad.invite', (int) $u->id, [
            'inviter' => (string) $me->username, 'squad' => (string) $s->name, 'expires' => $res->expires_at->diffForHumans(),
            'cta_url' => Lfg::SITE.'/user/squads/'.$s->id, 'entity_type' => 'squad_invite', 'entity_id' => (string) $res->id,
        ], "squad:{$s->id}:invite:{$res->id}");
        Audit::log($me->id, 'squad.invite_sent', 'squad', (string) $s->id, [], ['invitee_id' => $u->id, 'invite_id' => $res->id]);

        return $this->ok($this->serializeInvites(collect([$res]), $me->id)[0], 201, 'Invite sent to '.$u->username);
    }

    /** POST /api/v2/squads/{id}/invite-link — signed, expiring deep link (`/user/squads/:id/join?invite=<token>`). */
    public function inviteLink(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        $max = (int) Lfg::setting('max_pending_invites', 20);
        if (SquadInvite::where('squad_id', $s->id)->where('status', 'pending')->where('expires_at', '>', now())->count() >= $max) {
            return $this->fail("Too many pending invites (max {$max}) — revoke some first", 429, 'invite_limit');
        }
        $uses = max(1, min((int) $request->input('maxUses', Lfg::setting('link_max_uses', 5)), (int) Lfg::setting('link_max_uses', 5)));
        $i = SquadInvite::create([
            'squad_id' => $s->id, 'inviter_id' => $me->id, 'invitee_id' => null, 'kind' => 'link', 'status' => 'pending',
            'expires_at' => now()->addHours((int) Lfg::setting('link_expiry_hours', 48)), 'max_uses' => $uses,
        ]);
        $token = SquadService::signToken($i);
        $path = SquadService::linkPath((int) $s->id, $token);
        Audit::log($me->id, 'squad.invite_link_created', 'squad', (string) $s->id, [], ['invite_id' => $i->id, 'max_uses' => $uses, 'expires_at' => $i->expires_at->toIso8601String()]);

        return $this->ok(['id' => (string) $i->id, 'token' => $token, 'path' => $path, 'url' => Lfg::SITE.$path,
            'expiresAt' => $i->expires_at->toIso8601String(), 'maxUses' => $uses], 201);
    }

    /** GET /api/v2/squads/{id}/invites — captain: pending invites + links. */
    public function invites(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        $rows = SquadInvite::where('squad_id', $s->id)->where('status', 'pending')->where('expires_at', '>', now())->orderByDesc('id')->limit(100)->get();

        return $this->ok(['results' => $this->serializeInvites($rows, $me->id)]);
    }

    /** POST /api/v2/squads/invites/{inviteId}/revoke — captain. */
    public function revokeInvite(Request $request, string $inviteId): JsonResponse
    {
        $me = $this->authUser($request);
        $i = SquadInvite::find($inviteId);
        $s = $i ? EngagementSquad::find($i->squad_id) : null;
        if (! $i || ! $s || ! SquadService::isCaptain(SquadService::normalize($s), $me->id)) {
            return $this->fail('Invite not found', 404, 'not_found');
        }
        if ($i->status !== 'pending') {
            return $this->fail('This invite is already '.$i->status, 409, 'not_pending');
        }
        $i->status = 'revoked';
        $i->responded_at = now();
        $i->save();
        Audit::log($me->id, 'squad.invite_revoked', 'squad', (string) $s->id, [], ['invite_id' => $i->id]);

        return $this->ok(['id' => (string) $i->id, 'status' => 'revoked'], 200, 'Invite revoked');
    }

    /** GET /api/v2/squads/invites/mine */
    public function myInvites(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        $rows = SquadInvite::where('invitee_id', $me->id)->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(40)->get();

        return $this->ok(['results' => $this->serializeInvites($rows, $me->id)]);
    }

    /** POST /api/v2/squads/invites/{inviteId}/accept — invitee consents to join. */
    public function acceptInvite(Request $request, string $inviteId): JsonResponse
    {
        $me = $this->authUser($request);
        try {
            $s = DB::transaction(function () use ($me, $inviteId) {
                $i = SquadInvite::whereKey($inviteId)->lockForUpdate()->first();
                if (! $i || (int) $i->invitee_id !== $me->id) {
                    throw new SquadError('Invite not found', 404, 'not_found');
                }
                if ($i->status !== 'pending') {
                    throw new SquadError('This invite is '.$i->status, 409, 'not_pending');
                }
                if ($i->expires_at->isPast()) {
                    $i->status = 'expired';
                    $i->save();
                    throw new SquadError('This invite has expired', 410, 'expired');
                }
                $s = SquadService::addMember((int) $i->squad_id, $me->id, null, 'invite');
                $i->status = 'accepted';
                $i->uses = 1;
                $i->responded_at = now();
                $i->save();

                return $s;
            });
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(SquadService::serialize($s->fresh(), $me->id, true), 200, 'Welcome to '.$s->name);
    }

    /** POST /api/v2/squads/invites/{inviteId}/decline */
    public function declineInvite(Request $request, string $inviteId): JsonResponse
    {
        $me = $this->authUser($request);
        $i = SquadInvite::find($inviteId);
        if (! $i || (int) $i->invitee_id !== $me->id) {
            return $this->fail('Invite not found', 404, 'not_found');
        }
        $n = SquadInvite::whereKey($i->id)->where('status', 'pending')->update(['status' => 'declined', 'responded_at' => now(), 'updated_at' => now()]);
        if (! $n) {
            return $this->fail('This invite is '.$i->status, 409, 'not_pending');
        }

        return $this->ok(['id' => (string) $i->id, 'status' => 'declined'], 200, 'Invite declined');
    }

    /** GET /api/v2/squads/{id}/join-preview?invite=<token> — what the deep link leads to (never joins). */
    public function joinPreview(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = ctype_digit($id) ? EngagementSquad::find((int) $id) : null;
        $token = (string) $request->query('invite', '');
        [$invite, $err] = $s ? SquadService::verifyToken((int) $s->id, $token) : [null, 'invalid'];
        if (! $s || ($err === 'invalid')) {
            return $this->fail('This invite link is not valid', 404, 'invalid');
        }
        if (($s->status ?? 'active') !== 'active') {
            return $this->fail('This squad no longer exists', 404, 'squad_gone');
        }
        $s = SquadService::normalize($s);
        $state = $err ?? 'ok';
        if ($state === 'ok') {
            $mine = SquadService::squadOf($me->id);
            if ($mine && (int) $mine->id === (int) $s->id) {
                $state = 'already_member';
            } elseif ($mine) {
                $state = 'in_other_squad';
            } elseif (count(SquadService::memberIds($s)) >= SquadService::maxSize($s)) {
                $state = 'full';
            } elseif (Lfg::isBlocked($me->id, (int) $s->owner_id)) {
                return $this->fail('This invite link is not valid', 404, 'invalid');
            }
        }
        $inviter = $invite ? (Lfg::userCards([(int) $invite->inviter_id])[(string) $invite->inviter_id] ?? null) : null;

        return $this->ok([
            'squad' => SquadService::serialize($s, $me->id, false),
            'state' => $state,
            'invite' => $invite ? ['expiresAt' => $invite->expires_at->toIso8601String(), 'inviter' => $inviter, 'usesLeft' => max(0, $invite->max_uses - $invite->uses)] : null,
        ]);
    }

    /** POST /api/v2/squads/{id}/join {invite} — explicit consent through a deep link. */
    public function join(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        if (! ctype_digit($id)) {
            return $this->fail('This invite link is not valid', 404, 'invalid');
        }
        $token = (string) $request->input('invite', '');
        try {
            $s = DB::transaction(function () use ($me, $id, $token) {
                [$invite, $err] = SquadService::verifyToken((int) $id, $token);
                if ($err) {
                    throw new SquadError(match ($err) {
                        'expired' => 'This invite link has expired — ask the captain for a new one',
                        'used' => 'This invite link has been used up',
                        'revoked' => 'This invite link was turned off by the captain',
                        default => 'This invite link is not valid',
                    }, $err === 'invalid' ? 404 : 410, $err);
                }
                $invite = SquadInvite::whereKey($invite->id)->lockForUpdate()->first();
                if ($invite->status !== 'pending' || $invite->uses >= $invite->max_uses) {
                    throw new SquadError('This invite link has been used up', 410, 'used');
                }
                $s = SquadService::addMember((int) $id, $me->id, null, 'invite_link');
                $invite->uses = $invite->uses + 1;
                if ($invite->uses >= $invite->max_uses) {
                    $invite->status = 'accepted';
                    $invite->responded_at = now();
                }
                $invite->save();

                return $s;
            });
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(SquadService::serialize($s->fresh(), $me->id, true), 200, 'Welcome to '.$s->name);
    }

    /** POST /api/v2/squads/{id}/apply {role?, message?} — request to join a public recruiting squad (captain decides). */
    public function apply(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->visibleSquad($me, $id);
        if (! $s || $s->privacy !== 'public') {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        if (! $s->recruiting) {
            return $this->fail('This squad is not recruiting right now', 409, 'not_recruiting');
        }
        if (SquadService::squadOf($me->id)) {
            return $this->fail(SquadService::isMember($s, $me->id) ? 'You are already in this squad' : 'Leave your current squad before joining another', 409, 'already_in_squad');
        }
        if (count(SquadService::memberIds($s)) >= SquadService::maxSize($s)) {
            return $this->fail('This squad is full', 409, 'squad_full');
        }
        $role = trim((string) $request->input('role', ''));
        if ($role !== '' && ! in_array($role, Lfg::rolesPerGame()[$s->game_key ?? ''] ?? [], true)) {
            return $this->fail('Unknown role', 422, 'validation', ['role' => 'Unknown role']);
        }
        [$okMsg, $msg, $err] = Lfg::clean((string) $request->input('message', ''), (int) Lfg::setting('application_message_max', 160));
        if (! $okMsg) {
            return $this->fail($err, 422, 'validation', ['message' => $err]);
        }
        $res = DB::transaction(function () use ($me, $s, $role, $msg) {
            User::whereKey($me->id)->lockForUpdate()->first();
            $prev = LfgApplication::where('squad_id', $s->id)->whereNull('post_id')->where('applicant_id', $me->id)->orderByDesc('id')->first();
            if ($prev && $prev->status === 'pending') {
                return $this->fail('You already asked to join — waiting for the captain', 409, 'already_applied');
            }
            if ($prev && $prev->status === 'declined' && $prev->decided_at && $prev->decided_at->gt(now()->subDay())) {
                return $this->fail('The captain declined your request — try again tomorrow', 409, 'declined_before');
            }
            $maxPending = (int) Lfg::setting('max_pending_applications', 10);
            if (LfgApplication::where('applicant_id', $me->id)->where('status', 'pending')->count() >= $maxPending) {
                return $this->fail("You have {$maxPending} pending requests — wait for answers or withdraw some", 429, 'pending_limit');
            }

            return LfgApplication::create(['post_id' => null, 'squad_id' => $s->id, 'applicant_id' => $me->id, 'role' => $role ?: null, 'message' => $msg ?: null, 'status' => 'pending']);
        });
        if ($res instanceof JsonResponse) {
            return $res;
        }
        Lfg::notify('lfg.application_received', (int) $s->owner_id, [
            'applicant' => (string) $me->username, 'game' => $s->name, 'role' => $role ?: 'any role', 'post_id' => '',
            'cta_url' => Lfg::SITE.'/user/squads/'.$s->id, 'entity_type' => 'squad', 'entity_id' => (string) $s->id,
        ], "squad:app:{$res->id}:received");

        return $this->ok(['id' => (string) $res->id, 'status' => 'pending'], 201, 'Request sent to the captain');
    }

    /** GET /api/v2/squads/{id}/requests — captain: pending join requests (not tied to a post). */
    public function requests(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        $apps = LfgApplication::where('squad_id', $s->id)->whereNull('post_id')->where('status', 'pending')->orderBy('id')->limit(100)->get();
        $cards = Lfg::userCards($apps->pluck('applicant_id')->all());

        return $this->ok(['results' => $apps->map(fn ($a) => [
            'id' => (string) $a->id, 'applicant' => $cards[(string) $a->applicant_id] ?? null, 'role' => $a->role,
            'message' => (string) ($a->message ?? ''), 'status' => $a->status, 'createdAt' => $a->created_at?->toIso8601String(),
        ])->values()->all()]);
    }

    /** POST /api/v2/squads/{id}/leave */
    public function leave(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = ctype_digit($id) ? EngagementSquad::find((int) $id) : null;
        if (! $s || ! SquadService::isMember($s, $me->id)) {
            return $this->fail('You are not in this squad', 404, 'not_member');
        }
        try {
            SquadService::removeMember(SquadService::normalize($s), $me->id, 'leave');
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(['left' => true], 200, 'You left '.$s->name);
    }

    /** POST /api/v2/squads/{id}/kick {userId} — captain. */
    public function kick(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        $uid = (int) $request->input('userId');
        try {
            SquadService::removeMember($s, $uid, 'kick', $me->id, mb_substr((string) $request->input('reason', ''), 0, 200) ?: null);
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(SquadService::serialize($s->fresh(), $me->id, true), 200, 'Member removed');
    }

    /** POST /api/v2/squads/{id}/transfer {userId} — captain hands over the role. */
    public function transfer(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        try {
            $s = SquadService::transferCaptain($s, $me->id, (int) $request->input('userId'));
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(SquadService::serialize($s->fresh(), $me->id, true), 200, 'Captain changed');
    }

    /** PUT /api/v2/squads/{id}/members/{userId} {gameRole} — the member themself or the captain. */
    public function memberRole(Request $request, string $id, string $userId): JsonResponse
    {
        $me = $this->authUser($request);
        $s = ctype_digit($id) ? EngagementSquad::find((int) $id) : null;
        if (! $s || ($s->status ?? 'active') !== 'active' || ! SquadService::isMember($s, $me->id)) {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        if ((int) $userId !== $me->id && ! SquadService::isCaptain($s, $me->id)) {
            return $this->fail('Only the captain can change other members', 403, 'not_captain');
        }
        $role = trim((string) $request->input('gameRole', ''));
        if ($role !== '' && ! in_array($role, Lfg::rolesPerGame()[$s->game_key ?? ''] ?? [], true)) {
            return $this->fail('Unknown role for this game', 422, 'validation', ['gameRole' => 'unknown']);
        }
        $n = UserEngagementSquad::where('squad_id', $s->id)->where('user_id', (int) $userId)->update(['game_role' => $role ?: null, 'updated_at' => now()]);
        if (! $n) {
            return $this->fail('Member not found', 404, 'not_member');
        }

        return $this->ok(SquadService::serialize($s, $me->id, true), 200, 'Role saved');
    }

    /** POST /api/v2/squads/{id}/disband — captain closes the squad (everyone is removed). */
    public function disband(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->captainSquad($me, $id);
        if ($s instanceof JsonResponse) {
            return $s;
        }
        try {
            SquadService::disband($s, $me->id, 'Closed by the captain', false);
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }

        return $this->ok(['disbanded' => true], 200, 'Squad closed');
    }

    /** GET /api/v2/squads/{id}/chat?after=<id> — members only (polling). */
    public function chat(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = ctype_digit($id) ? EngagementSquad::find((int) $id) : null;
        if (! $s || ($s->status ?? 'active') !== 'active' || ! SquadService::isMember($s, $me->id)) {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        $after = (int) $request->query('after', 0);
        $q = SquadChatMessage::where('squad_id', $s->id);
        $rows = $after > 0 ? $q->where('id', '>', $after)->orderBy('id')->limit(100)->get() : $q->orderByDesc('id')->limit(50)->get()->reverse()->values();

        return $this->ok(['results' => $rows->map(fn ($m) => $this->serializeMessage($m, $me->id))->values()->all(), 'serverTime' => now()->toIso8601String()]);
    }

    /** POST /api/v2/squads/{id}/chat {body} */
    public function chatSend(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = ctype_digit($id) ? EngagementSquad::find((int) $id) : null;
        if (! $s || ($s->status ?? 'active') !== 'active' || ! SquadService::isMember($s, $me->id)) {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        [$ok, $body, $err] = Lfg::clean((string) $request->input('body', ''), (int) Lfg::setting('chat_max_length', 500), true);
        if (! $ok) {
            return $this->fail($err, 422, 'validation', ['body' => $err]);
        }
        if ($body === '') {
            return $this->fail('Write a message', 422, 'validation', ['body' => 'required']);
        }
        $m = SquadChatMessage::create(['squad_id' => $s->id, 'user_id' => $me->id, 'username' => $me->username, 'body' => $body]);

        return $this->ok($this->serializeMessage($m, $me->id), 201);
    }

    /** POST /api/v2/squads/{id}/report {reason, details?} */
    public function report(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $s = $this->visibleSquad($me, $id);
        if (! $s) {
            return $this->fail('Squad not found', 404, 'not_found');
        }

        return app(LfgController::class)->fileReport($me, 'squad', (int) $s->id, $request);
    }

    // ------------------------------------------------------------------ helpers

    private function visibleSquad(User $me, string $id): ?EngagementSquad
    {
        if (! ctype_digit($id)) {
            return null;
        }
        $s = EngagementSquad::find((int) $id);
        if (! $s || ($s->status ?? 'active') !== 'active') {
            return null;
        }
        $s = SquadService::normalize($s);
        if (($s->status ?? 'active') !== 'active') {
            return null;
        }
        if (SquadService::isMember($s, $me->id)) {
            return $s;
        }
        if (Lfg::isBlocked($me->id, (int) $s->owner_id)) {
            return null;
        }
        if (($s->privacy ?: 'private') === 'public') {
            return $s;
        }
        $invited = SquadInvite::where('squad_id', $s->id)->where('invitee_id', $me->id)->where('status', 'pending')->where('expires_at', '>', now())->exists();
        $requested = LfgApplication::where('squad_id', $s->id)->where('applicant_id', $me->id)->whereIn('status', ['pending', 'accepted'])->exists();

        return $invited || $requested ? $s : null;
    }

    /** @return EngagementSquad|JsonResponse */
    private function captainSquad(User $me, string $id)
    {
        $s = ctype_digit($id) ? EngagementSquad::find((int) $id) : null;
        if (! $s || ($s->status ?? 'active') !== 'active') {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        $s = SquadService::normalize($s);
        if (! SquadService::isCaptain($s, $me->id)) {
            return SquadService::isMember($s, $me->id)
                ? $this->fail('Only the captain can do that', 403, 'not_captain')
                : $this->fail('Squad not found', 404, 'not_found');
        }

        return $s;
    }

    /** @return array{0: array<string,mixed>, 1: array<string,string>} */
    private function validateSquad(Request $request, ?EngagementSquad $existing): array
    {
        $partial = $existing !== null;
        $has = fn (string $k) => ! $partial || $request->has($k);
        $data = [];
        $errors = [];
        if ($has('name')) {
            [$ok, $name, $err] = Lfg::clean((string) $request->input('name', ''), (int) Lfg::setting('name_max', 24));
            $min = (int) Lfg::setting('name_min', 3);
            if (! $ok) {
                $errors['name'] = $err;
            } elseif (mb_strlen($name) < $min) {
                $errors['name'] = "Name needs at least {$min} characters";
            } elseif (EngagementSquad::where('status', 'active')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
                $errors['name'] = 'That squad name is taken';
            } else {
                $data['name'] = $name;
            }
        }
        if ($has('tag')) {
            $tag = strtoupper(trim((string) $request->input('tag', '')));
            $tagMax = (int) Lfg::setting('tag_max', 5);
            if ($tag !== '' && ! preg_match('/^[A-Z0-9]{2,'.$tagMax.'}$/', $tag)) {
                $errors['tag'] = "Tag: 2–{$tagMax} letters or digits";
            } elseif ($tag !== '' && ! Lfg::clean($tag, 10)[0]) {
                $errors['tag'] = 'That tag is not allowed';
            } else {
                $data['tag'] = $tag ?: null;
            }
        }
        if ($has('game')) {
            $game = (string) $request->input('game', '');
            if ($game !== '' && ! in_array($game, Lfg::games(), true)) {
                $errors['game'] = 'Pick a game';
            } else {
                $data['game_key'] = $game ?: null;
            }
        }
        if ($has('mode')) {
            $mode = (string) $request->input('mode', 'squad');
            if (! in_array($mode, ['duo', 'squad'], true)) {
                $errors['mode'] = 'Pick duo or squad';
            } else {
                $data['mode'] = $mode;
            }
        }
        $mode = $data['mode'] ?? ($existing->mode ?? 'squad');
        if ($has('maxSize') && $request->input('maxSize') !== null && $request->input('maxSize') !== '') {
            $size = (int) $request->input('maxSize');
            $cap = Lfg::maxSquadSize($mode);
            $members = $existing ? count(SquadService::memberIds($existing)) : 1;
            if ($size < max(2, $members) || $size > $cap) {
                $errors['maxSize'] = 'Size must be '.max(2, $members)."–{$cap}";
            } else {
                $data['max_size'] = $size;
            }
        } elseif (! $partial) {
            $data['max_size'] = null;
        }
        if ($has('privacy')) {
            $privacy = (string) $request->input('privacy', 'public');
            if (! in_array($privacy, ['public', 'private'], true)) {
                $errors['privacy'] = 'Pick public or private';
            } else {
                $data['privacy'] = $privacy;
            }
        }
        if ($has('recruiting')) {
            $data['recruiting'] = $request->boolean('recruiting');
        }
        if ($has('description')) {
            [$ok, $desc, $err] = Lfg::clean((string) $request->input('description', ''), 300, true);
            if (! $ok) {
                $errors['description'] = $err;
            } else {
                $data['description'] = $desc ?: null;
            }
        }
        if ($has('region')) {
            $region = trim((string) $request->input('region', ''));
            if ($region !== '' && ! in_array($region, Lfg::regions(), true)) {
                $errors['region'] = 'Pick a region from the list';
            } else {
                $data['region'] = $region ?: null;
            }
        }
        if ($has('language')) {
            $lang = trim((string) $request->input('language', ''));
            if ($lang !== '' && ! in_array($lang, array_column(Lfg::languages(), 'code'), true)) {
                $errors['language'] = 'Pick a language from the list';
            } else {
                $data['language'] = $lang ?: null;
            }
        }
        if (! $partial) {
            $role = trim((string) $request->input('captainRole', ''));
            if ($role !== '' && ! in_array($role, Lfg::rolesPerGame()[$data['game_key'] ?? ''] ?? [], true)) {
                $errors['captainRole'] = 'Unknown role';
            }
            $data['captain_role'] = $role ?: null;
            if (! isset($data['name']) && ! isset($errors['name'])) {
                $errors['name'] = 'Name your squad';
            }
        }

        return [$data, $errors];
    }

    private function serializeInvites($rows, int $viewerId): array
    {
        $cards = Lfg::userCards(array_merge($rows->pluck('inviter_id')->all(), $rows->pluck('invitee_id')->filter()->all()));
        $squads = SquadService::miniCards($rows->pluck('squad_id')->all());

        return $rows->map(fn (SquadInvite $i) => [
            'id' => (string) $i->id,
            'kind' => $i->kind,
            'status' => $i->status === 'pending' && $i->expires_at->isPast() ? 'expired' : $i->status,
            'squad' => $squads[(string) $i->squad_id] ?? null,
            'inviter' => $cards[(string) $i->inviter_id] ?? null,
            'invitee' => $i->invitee_id ? ($cards[(string) $i->invitee_id] ?? null) : null,
            'expiresAt' => $i->expires_at->toIso8601String(),
            'uses' => (int) $i->uses,
            'maxUses' => (int) $i->max_uses,
            'createdAt' => $i->created_at?->toIso8601String(),
        ])->values()->all();
    }

    private function serializeMessage(SquadChatMessage $m, int $viewerId): array
    {
        return [
            'id' => (string) $m->id, 'userId' => (string) $m->user_id, 'username' => (string) $m->username,
            'body' => (string) $m->body, 'isMine' => (int) $m->user_id === $viewerId, 'createdAt' => $m->created_at?->toIso8601String(),
        ];
    }
}
