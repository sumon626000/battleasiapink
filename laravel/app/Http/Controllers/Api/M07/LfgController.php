<?php

namespace App\Http\Controllers\Api\M07;

use App\Http\Controllers\Controller;
use App\Models\EngagementSquad;
use App\Models\LfgApplication;
use App\Models\LfgPost;
use App\Models\SocialReport;
use App\Models\User;
use App\Support\M07\Lfg;
use App\Support\M07\SquadError;
use App\Support\M07\SquadService;
use App\Support\Settings;
use App\Support\Xp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Module 07 — Squad Finder (LFG) player endpoints: posts, filters, applications with consent, reports. */
class LfgController extends Controller
{
    use RespondsM07;

    public const REPORT_REASONS = ['spam', 'harassment', 'inappropriate', 'fake', 'other'];

    /** GET /api/v2/lfg/config */
    public function config(): JsonResponse
    {
        return $this->ok(Lfg::clientConfig());
    }

    /**
     * GET /api/v2/lfg/posts?game&mode&role&rank&levelFit=1&region&language&when=now|today|later&voice=1&sort=new|soon|slots&page&perPage
     */
    public function index(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        if (! Lfg::enabled()) {
            return $this->ok(['results' => [], 'total' => 0, 'page' => 1, 'perPage' => 20, 'enabled' => false]);
        }
        [$page, $per] = $this->pageParams($request);
        $q = LfgPost::query()->where('status', 'open')->where('expires_at', '>', now())
            ->whereIn('game_key', Lfg::games());
        if ($blocked = Lfg::blockedIds($me->id)) {
            $q->whereNotIn('user_id', $blocked);
        }
        $game = (string) $request->query('game', '');
        if ($game !== '' && in_array($game, Lfg::games(), true)) {
            $q->where('game_key', $game);
        }
        $mode = (string) $request->query('mode', '');
        if (in_array($mode, LfgPost::MODES, true)) {
            $q->where('mode', $mode);
        }
        $role = trim((string) $request->query('role', ''));
        if ($role !== '' && mb_strlen($role) <= 30) {
            $q->whereJsonContains('roles_needed', $role);
        }
        $range = null;
        $rankKey = (string) $request->query('rank', '');
        if ($rankKey !== '') {
            $ranks = Xp::ranks();
            foreach ($ranks as $i => $r) {
                if ($r['key'] === $rankKey) {
                    $range = [(int) $r['minLevel'], isset($ranks[$i + 1]) ? (int) $ranks[$i + 1]['minLevel'] - 1 : 9999];
                }
            }
        }
        if ($request->boolean('levelFit')) {
            $lv = Lfg::userLevel($me->id);
            $range = [$lv, $lv];
        }
        if ($range) {
            [$lo, $hi] = $range;
            $q->where(fn ($w) => $w->whereNull('level_min')->orWhere('level_min', '<=', $hi))
                ->where(fn ($w) => $w->whereNull('level_max')->orWhere('level_max', '>=', $lo));
        }
        $region = trim((string) $request->query('region', ''));
        if ($region !== '') {
            $q->where('region', mb_substr($region, 0, 20));
        }
        $lang = trim((string) $request->query('language', ''));
        if ($lang !== '') {
            $q->where('language', mb_substr($lang, 0, 10));
        }
        $soon = now()->addMinutes(30);
        switch ((string) $request->query('when', '')) {
            case 'now':
                $q->where(fn ($w) => $w->whereNull('play_at')->orWhere('play_at', '<=', $soon));
                break;
            case 'today':
                $tz = (string) Settings::get('core.default_timezone', 'Asia/Dhaka');
                $end = now($tz)->endOfDay()->utc();
                $q->where(fn ($w) => $w->whereNull('play_at')->orWhere('play_at', '<=', $end));
                break;
            case 'later':
                $q->where('play_at', '>', $soon);
                break;
        }
        if ($request->query('voice') !== null && $request->query('voice') !== '') {
            $q->where('voice_chat', $request->boolean('voice'));
        }
        if ($request->boolean('squadOnly')) {
            $q->whereNotNull('squad_id');
        }
        switch ((string) $request->query('sort', 'new')) {
            case 'soon':
                $q->orderByRaw('COALESCE(play_at, created_at) ASC')->orderByDesc('id');
                break;
            case 'slots':
                $q->orderByRaw('(slots - slots_filled) DESC')->orderByDesc('id');
                break;
            default:
                $q->orderByDesc('created_at')->orderByDesc('id');
        }
        $total = (clone $q)->count();
        $rows = $q->forPage($page, $per)->get();

        return $this->ok([
            'results' => Lfg::serializePosts($rows, $me->id),
            'total' => $total, 'page' => $page, 'perPage' => $per, 'enabled' => true,
        ]);
    }

    /** GET /api/v2/lfg/posts/{id} */
    public function show(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $p = $this->visiblePost($me, $id);
        if (! $p) {
            return $this->fail('Post not found', 404, 'not_found');
        }

        return $this->ok(Lfg::serializePosts([$p], $me->id)[0]);
    }

    /** POST /api/v2/lfg/posts */
    public function store(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        if (! Lfg::enabled()) {
            return $this->fail('Squad Finder is currently turned off', 403, 'disabled');
        }
        $errors = [];
        $game = (string) $request->input('game', '');
        if (! in_array($game, Lfg::games(), true)) {
            $errors['game'] = 'Pick a game';
        }
        $mode = (string) $request->input('mode', 'squad');
        if (! in_array($mode, LfgPost::MODES, true)) {
            $errors['mode'] = 'Pick solo, duo or squad';
        }
        $allowedRoles = Lfg::rolesPerGame()[$game] ?? [];
        $roles = $request->input('roles', []);
        $roles = is_array($roles) ? array_values(array_unique(array_map(fn ($r) => trim((string) $r), $roles))) : [];
        foreach ($roles as $r) {
            if (! in_array($r, $allowedRoles, true)) {
                $errors['roles'] = 'Unknown role: '.mb_substr($r, 0, 30);
            }
        }
        if (count($roles) > 6) {
            $errors['roles'] = 'Pick up to 6 roles';
        }
        $maxSlots = (int) Lfg::setting('max_slots', 4);
        $slotCap = in_array($mode, ['solo', 'duo'], true) ? 1 : $maxSlots;
        $slots = (int) $request->input('slots', 1);
        if ($slots < 1 || $slots > $slotCap) {
            $errors['slots'] = "Teammates needed must be 1–{$slotCap}";
        }
        $lmin = $request->input('levelMin');
        $lmax = $request->input('levelMax');
        $lmin = $lmin === null || $lmin === '' ? null : (int) $lmin;
        $lmax = $lmax === null || $lmax === '' ? null : (int) $lmax;
        if (($lmin !== null && ($lmin < 1 || $lmin > 999)) || ($lmax !== null && ($lmax < 1 || $lmax > 999)) || ($lmin !== null && $lmax !== null && $lmin > $lmax)) {
            $errors['levelMin'] = 'Level range is invalid';
        }
        $region = trim((string) $request->input('region', ''));
        if ($region !== '' && ! in_array($region, Lfg::regions(), true)) {
            $errors['region'] = 'Pick a region from the list';
        }
        $language = trim((string) $request->input('language', ''));
        if ($language !== '' && ! in_array($language, array_column(Lfg::languages(), 'code'), true)) {
            $errors['language'] = 'Pick a language from the list';
        }
        $playAt = null;
        $rawPlay = $request->input('playAt');
        if ($rawPlay !== null && $rawPlay !== '' && $rawPlay !== 'now') {
            try {
                $playAt = Carbon::parse((string) $rawPlay)->utc();
            } catch (\Throwable) {
                $errors['playAt'] = 'Invalid time';
            }
            $maxDays = (int) Lfg::setting('max_schedule_days', 7);
            if ($playAt && ($playAt->lt(now()->subMinutes(5)) || $playAt->gt(now()->addDays($maxDays)->addMinute()))) {
                $errors['playAt'] = $maxDays > 0 ? "Pick a time within the next {$maxDays} days" : 'Scheduling ahead is turned off';
            }
        }
        $maxExp = (int) Lfg::setting('max_expiry_hours', 48);
        $expiryHours = (int) $request->input('expiryHours', Lfg::setting('default_expiry_hours', 6));
        if ($expiryHours < 1 || $expiryHours > $maxExp) {
            $errors['expiryHours'] = "Post lifetime must be 1–{$maxExp} hours";
        }
        [$okNote, $note, $noteErr] = Lfg::clean((string) $request->input('note', ''), (int) Lfg::setting('note_max_length', 280), true);
        if (! $okNote) {
            $errors['note'] = $noteErr;
        }
        $squad = null;
        if ($request->boolean('forSquad')) {
            $squad = SquadService::squadOf($me->id);
            if (! $squad || ! SquadService::isCaptain($squad, $me->id)) {
                $errors['forSquad'] = 'Only a squad captain can recruit for a squad';
            } else {
                if ($squad->game_key && $squad->game_key !== $game) {
                    $errors['game'] = 'Your squad plays '.Lfg::gameLabel($squad->game_key);
                }
                $open = SquadService::maxSize($squad) - count(SquadService::memberIds($squad));
                if ($open < 1) {
                    $errors['forSquad'] = 'Your squad is full';
                } elseif ($slots > $open) {
                    $errors['slots'] = "Your squad has only {$open} open spot(s)";
                }
            }
        }
        if ($errors) {
            return $this->fail(reset($errors), 422, 'validation', $errors);
        }

        $result = DB::transaction(function () use ($me, $game, $mode, $roles, $slots, $lmin, $lmax, $region, $language, $playAt, $expiryHours, $note, $squad, $request) {
            User::whereKey($me->id)->lockForUpdate()->first(); // serialise limit checks per player
            $openCount = LfgPost::where('user_id', $me->id)->whereIn('status', ['open', 'filled'])->where('expires_at', '>', now())->count();
            $maxOpen = (int) Lfg::setting('max_open_posts', 2);
            if ($openCount >= $maxOpen) {
                return $this->fail("You can have {$maxOpen} active post(s) at a time — close one first", 409, 'post_limit');
            }
            $cool = (int) Lfg::setting('post_cooldown_seconds', 300);
            $last = LfgPost::where('user_id', $me->id)->max('created_at');
            if ($cool > 0 && $last) {
                $wait = Carbon::parse($last)->addSeconds($cool)->diffInSeconds(now(), false);
                if ($wait < 0) {
                    $secs = (int) ceil(abs($wait));

                    return $this->fail("Wait {$secs}s before posting again", 429, 'cooldown', [], ['Retry-After' => (string) $secs]);
                }
            }
            $maxDay = (int) Lfg::setting('max_posts_per_day', 10);
            if (LfgPost::where('user_id', $me->id)->where('created_at', '>', now()->subDay())->count() >= $maxDay) {
                return $this->fail("Daily limit reached ({$maxDay} posts per 24 h)", 429, 'daily_limit');
            }
            $p = LfgPost::create([
                'user_id' => $me->id, 'squad_id' => $squad?->id, 'game_key' => $game, 'mode' => $mode, 'roles_needed' => $roles,
                'level_min' => $lmin, 'level_max' => $lmax, 'region' => $region ?: null, 'language' => $language ?: null,
                'play_at' => $playAt, 'voice_chat' => $request->boolean('voiceChat'), 'note' => $note ?: null,
                'slots' => $slots, 'slots_filled' => 0, 'status' => 'open',
                'expires_at' => ($playAt && $playAt->isFuture() ? $playAt->copy() : now())->addHours($expiryHours),
            ]);

            return $p;
        });
        if ($result instanceof JsonResponse) {
            return $result;
        }

        return $this->ok(Lfg::serializePosts([$result], $me->id)[0], 201, 'Post is live');
    }

    /** POST /api/v2/lfg/posts/{id}/close */
    public function close(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $p = LfgPost::find($id);
        if (! $p || (int) $p->user_id !== $me->id) {
            return $this->fail('Post not found', 404, 'not_found');
        }
        if (! in_array($p->status, ['open', 'filled'], true)) {
            return $this->ok(Lfg::serializePosts([$p], $me->id)[0], 200, 'Already closed');
        }
        DB::transaction(function () use ($p) {
            $p->status = 'closed';
            $p->closed_at = now();
            $p->save();
            Lfg::cancelPending($p, 'Post closed by the author');
        });

        return $this->ok(Lfg::serializePosts([$p->fresh()], $me->id)[0], 200, 'Post closed');
    }

    /** GET /api/v2/lfg/mine — my posts (newest 50) with pending counts. */
    public function mine(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        $posts = LfgPost::where('user_id', $me->id)->orderByDesc('id')->limit(50)->get();
        $pending = LfgApplication::whereIn('post_id', $posts->pluck('id'))->where('status', 'pending')
            ->select('post_id', DB::raw('COUNT(*) as n'))->groupBy('post_id')->pluck('n', 'post_id');
        $rows = Lfg::serializePosts($posts, $me->id);
        foreach ($rows as &$r) {
            $r['pendingCount'] = (int) ($pending[(int) $r['id']] ?? 0);
            $p = $posts->firstWhere('id', (int) $r['id']);
            $r['removedReason'] = $p?->status === 'removed' ? $p->removed_reason : null;
        }
        unset($r);
        $squad = SquadService::squadOf($me->id);
        $squadPending = $squad && SquadService::isCaptain($squad, $me->id)
            ? LfgApplication::where('squad_id', $squad->id)->whereNull('post_id')->where('status', 'pending')->count() : 0;

        return $this->ok([
            'posts' => $rows,
            'pendingTotal' => (int) array_sum(array_map(fn ($r) => in_array($r['status'], ['open', 'filled'], true) ? $r['pendingCount'] : 0, $rows)) + $squadPending,
            'squadRequests' => $squadPending,
        ]);
    }

    /** GET /api/v2/lfg/posts/{id}/applications — author only. */
    public function applications(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $p = LfgPost::find($id);
        if (! $p || (int) $p->user_id !== $me->id) {
            return $this->fail('Post not found', 404, 'not_found');
        }
        $apps = LfgApplication::where('post_id', $p->id)->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'accepted' THEN 1 ELSE 2 END")->orderByDesc('id')->limit(100)->get();

        return $this->ok(['post' => Lfg::serializePosts([$p], $me->id)[0], 'results' => $this->serializeApps($apps, $me->id)]);
    }

    /** POST /api/v2/lfg/posts/{id}/apply {role?, message?} */
    public function apply(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        if (! Lfg::enabled()) {
            return $this->fail('Squad Finder is currently turned off', 403, 'disabled');
        }
        $p = $this->visiblePost($me, $id);
        if (! $p) {
            return $this->fail('Post not found', 404, 'not_found');
        }
        if ((int) $p->user_id === $me->id) {
            return $this->fail("You can't apply to your own post", 422, 'own_post');
        }
        if (Lfg::effectiveStatus($p) !== 'open' || $p->slots_filled >= $p->slots) {
            return $this->fail('This post is no longer open', 409, 'post_closed');
        }
        $prev = LfgApplication::where('post_id', $p->id)->where('applicant_id', $me->id)->orderByDesc('id')->first();
        if ($prev && in_array($prev->status, ['pending', 'accepted'], true)) {
            return $this->fail($prev->status === 'pending' ? 'You already applied — waiting for an answer' : 'You are already on this team', 409, 'already_applied');
        }
        if ($prev && $prev->status === 'declined') {
            return $this->fail('The author already declined your request for this post', 409, 'declined_before');
        }
        $errors = [];
        $role = trim((string) $request->input('role', ''));
        $postRoles = array_values($p->roles_needed ?? []);
        if ($postRoles && ! in_array($role, $postRoles, true)) {
            $errors['role'] = 'Pick one of the roles this post needs';
        } elseif (! $postRoles && $role !== '' && ! in_array($role, Lfg::rolesPerGame()[$p->game_key] ?? [], true)) {
            $errors['role'] = 'Unknown role';
        }
        [$okMsg, $msg, $msgErr] = Lfg::clean((string) $request->input('message', ''), (int) Lfg::setting('application_message_max', 160));
        if (! $okMsg) {
            $errors['message'] = $msgErr;
        }
        if ($errors) {
            return $this->fail(reset($errors), 422, 'validation', $errors);
        }
        if (Lfg::setting('enforce_level_range', true) && ($p->level_min || $p->level_max)) {
            $lv = Lfg::userLevel($me->id);
            if (($p->level_min && $lv < $p->level_min) || ($p->level_max && $lv > $p->level_max)) {
                return $this->fail("This post is for levels {$p->level_min}–".($p->level_max ?: '∞')." (you are level {$lv})", 422, 'level_out_of_range');
            }
        }
        if ($p->squad_id) {
            $mine = SquadService::squadOf($me->id);
            if ($mine) {
                return $this->fail((int) $mine->id === (int) $p->squad_id ? 'You are already in this squad' : 'Leave your current squad before applying to join another', 409, 'already_in_squad');
            }
        }

        $res = DB::transaction(function () use ($me, $p, $role, $msg) {
            User::whereKey($me->id)->lockForUpdate()->first();
            $maxPending = (int) Lfg::setting('max_pending_applications', 10);
            if (LfgApplication::where('applicant_id', $me->id)->where('status', 'pending')->count() >= $maxPending) {
                return $this->fail("You have {$maxPending} pending requests — wait for answers or withdraw some", 429, 'pending_limit');
            }
            $maxDay = (int) Lfg::setting('max_applications_per_day', 30);
            if (LfgApplication::where('applicant_id', $me->id)->where('created_at', '>', now()->subDay())->count() >= $maxDay) {
                return $this->fail("Daily limit reached ({$maxDay} requests per 24 h)", 429, 'daily_limit');
            }
            if (LfgApplication::where('post_id', $p->id)->where('applicant_id', $me->id)->whereIn('status', ['pending', 'accepted'])->exists()) {
                return $this->fail('You already applied — waiting for an answer', 409, 'already_applied');
            }

            return LfgApplication::create([
                'post_id' => $p->id, 'squad_id' => $p->squad_id, 'applicant_id' => $me->id,
                'role' => $role ?: null, 'message' => $msg ?: null, 'status' => 'pending',
            ]);
        });
        if ($res instanceof JsonResponse) {
            return $res;
        }
        Lfg::notify('lfg.application_received', (int) $p->user_id, [
            'applicant' => (string) $me->username, 'game' => Lfg::gameLabel($p->game_key), 'role' => $role ?: 'any role', 'post_id' => (string) $p->id,
            'entity_type' => 'lfg_post', 'entity_id' => (string) $p->id,
        ], "lfg:app:{$res->id}:received");

        return $this->ok($this->serializeApps(collect([$res]), $me->id)[0], 201, 'Request sent');
    }

    /** POST /api/v2/lfg/applications/{id}/accept — post author (or squad captain for squad join requests). */
    public function accept(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        try {
            $res = DB::transaction(function () use ($me, $id) {
                $a = LfgApplication::whereKey($id)->lockForUpdate()->first();
                [$post, $squad] = $this->decisionTarget($a, $me->id);
                if ($a->status !== 'pending') {
                    throw new SquadError('This request was already '.$a->status, 409, 'not_pending');
                }
                if (Lfg::isBlocked($me->id, (int) $a->applicant_id)) {
                    throw new SquadError('You cannot team up with this player', 409, 'blocked');
                }
                if ($post) {
                    $post = LfgPost::whereKey($post->id)->lockForUpdate()->first();
                    if (Lfg::effectiveStatus($post) !== 'open' || $post->slots_filled >= $post->slots) {
                        throw new SquadError('This post is no longer open', 409, 'post_closed');
                    }
                }
                if ($squad) {
                    SquadService::addMember((int) $squad->id, (int) $a->applicant_id, $a->role, $post ? 'lfg_post' : 'join_request', $me->id);
                }
                $a->status = 'accepted';
                $a->decided_by = $me->id;
                $a->decided_at = now();
                $a->save();
                if ($post) {
                    $post->slots_filled = (int) $post->slots_filled + 1;
                    if ($post->slots_filled >= $post->slots) {
                        $post->status = 'filled';
                        $post->save();
                        Lfg::cancelPending($post, 'Post filled');
                    } else {
                        $post->save();
                    }
                }

                return [$a, $post, $squad];
            });
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }
        [$a, $post, $squad] = $res;
        Lfg::notify('lfg.application_accepted', (int) $a->applicant_id, [
            'author' => (string) $me->username, 'game' => Lfg::gameLabel($post?->game_key ?? $squad?->game_key),
            'squad' => $squad ? 'You are now a member of '.$squad->name.'.' : 'Message them to set up the match.',
            'cta_url' => $squad ? Lfg::SITE.'/user/squads/'.$squad->id : Lfg::SITE.'/user/lfg?tab=applications',
            'entity_type' => $squad ? 'squad' : 'lfg_post', 'entity_id' => (string) ($squad?->id ?? $post?->id),
        ], "lfg:app:{$a->id}:accepted");

        return $this->ok(['application' => $this->serializeApps(collect([$a]), $me->id)[0], 'post' => $post ? Lfg::serializePosts([$post], $me->id)[0] : null,
            'squadId' => $squad ? (string) $squad->id : null], 200, 'Accepted');
    }

    /** POST /api/v2/lfg/applications/{id}/decline */
    public function decline(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        try {
            $a = DB::transaction(function () use ($me, $id) {
                $a = LfgApplication::whereKey($id)->lockForUpdate()->first();
                $this->decisionTarget($a, $me->id);
                if ($a->status !== 'pending') {
                    throw new SquadError('This request was already '.$a->status, 409, 'not_pending');
                }
                $a->status = 'declined';
                $a->decided_by = $me->id;
                $a->decided_at = now();
                $a->save();

                return $a;
            });
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }
        $game = $a->post_id ? LfgPost::find($a->post_id)?->game_key : EngagementSquad::find($a->squad_id)?->game_key;
        Lfg::notify('lfg.application_declined', (int) $a->applicant_id, [
            'author' => (string) $me->username, 'game' => Lfg::gameLabel($game), 'entity_type' => 'lfg_application', 'entity_id' => (string) $a->id,
        ], "lfg:app:{$a->id}:declined");

        return $this->ok($this->serializeApps(collect([$a]), $me->id)[0], 200, 'Declined');
    }

    /** POST /api/v2/lfg/applications/{id}/withdraw — applicant only. */
    public function withdraw(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $a = LfgApplication::find($id);
        if (! $a || (int) $a->applicant_id !== $me->id) {
            return $this->fail('Request not found', 404, 'not_found');
        }
        $n = LfgApplication::whereKey($a->id)->where('status', 'pending')->update(['status' => 'withdrawn', 'decided_at' => now(), 'updated_at' => now()]);
        if (! $n) {
            return $this->fail('This request was already '.$a->status, 409, 'not_pending');
        }

        return $this->ok($this->serializeApps(collect([$a->fresh()]), $me->id)[0], 200, 'Request withdrawn');
    }

    /** GET /api/v2/lfg/applications/mine?status= */
    public function myApplications(Request $request): JsonResponse
    {
        $me = $this->authUser($request);
        $q = LfgApplication::where('applicant_id', $me->id);
        $st = (string) $request->query('status', '');
        if (in_array($st, LfgApplication::STATUSES, true)) {
            $q->where('status', $st);
        }
        $apps = $q->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(60)->get();
        $posts = LfgPost::whereIn('id', $apps->pluck('post_id')->filter())->get();
        $postRows = collect(Lfg::serializePosts($posts, $me->id))->keyBy('id');
        $squads = SquadService::miniCards($apps->pluck('squad_id')->filter()->all());
        $rows = $this->serializeApps($apps, $me->id);
        foreach ($rows as &$r) {
            $r['post'] = $r['postId'] ? ($postRows[$r['postId']] ?? null) : null;
            $r['squad'] = $r['squadId'] ? ($squads[$r['squadId']] ?? null) : null;
        }
        unset($r);

        return $this->ok(['results' => $rows]);
    }

    /** POST /api/v2/lfg/posts/{id}/report {reason, details?} */
    public function report(Request $request, string $id): JsonResponse
    {
        $me = $this->authUser($request);
        $p = $this->visiblePost($me, $id);
        if (! $p) {
            return $this->fail('Post not found', 404, 'not_found');
        }
        if ((int) $p->user_id === $me->id) {
            return $this->fail("You can't report your own post", 422, 'own_post');
        }

        return $this->fileReport($me, 'lfg_post', (int) $p->id, $request);
    }

    // ------------------------------------------------------------------ helpers

    private function visiblePost(User $me, string $id): ?LfgPost
    {
        if (! ctype_digit($id)) {
            return null;
        }
        $p = LfgPost::find((int) $id);
        if (! $p || ($p->status === 'removed' && (int) $p->user_id !== $me->id) || Lfg::isBlocked($me->id, (int) $p->user_id)) {
            return null;
        }

        return $p;
    }

    /**
     * Who may decide on an application + what it targets. @return array{0:?LfgPost,1:?EngagementSquad}
     *
     * @throws SquadError
     */
    private function decisionTarget(?LfgApplication $a, int $actorId): array
    {
        if (! $a) {
            throw new SquadError('Request not found', 404, 'not_found');
        }
        $post = $a->post_id ? LfgPost::find($a->post_id) : null;
        $squad = $a->squad_id ? EngagementSquad::find($a->squad_id) : null;
        if ($post) {
            if ((int) $post->user_id !== $actorId) {
                throw new SquadError('Request not found', 404, 'not_found');
            }
            if ($squad && ! SquadService::isCaptain(SquadService::normalize($squad), $actorId)) {
                throw new SquadError('Only the squad captain can accept new members', 403, 'not_captain');
            }

            return [$post, $squad];
        }
        if (! $squad || ! SquadService::isCaptain(SquadService::normalize($squad), $actorId)) {
            throw new SquadError('Request not found', 404, 'not_found');
        }

        return [null, $squad];
    }

    /** @return array<int, array<string,mixed>> */
    private function serializeApps($apps, int $viewerId): array
    {
        $cards = Lfg::userCards($apps->pluck('applicant_id')->all());

        return $apps->map(fn (LfgApplication $a) => [
            'id' => (string) $a->id,
            'postId' => $a->post_id ? (string) $a->post_id : null,
            'squadId' => $a->squad_id ? (string) $a->squad_id : null,
            'applicant' => $cards[(string) $a->applicant_id] ?? null,
            'isMine' => (int) $a->applicant_id === $viewerId,
            'role' => $a->role,
            'message' => (string) ($a->message ?? ''),
            'status' => $a->status,
            'statusReason' => $a->status_reason,
            'createdAt' => $a->created_at?->toIso8601String(),
            'decidedAt' => $a->decided_at?->toIso8601String(),
        ])->values()->all();
    }

    /** Shared with SquadController: write a social_reports row (admin moderation queue). */
    public function fileReport(User $me, string $type, int $targetId, Request $request): JsonResponse
    {
        $reason = strtolower((string) ($request->input('reason') ?: 'other'));
        if (! in_array($reason, self::REPORT_REASONS, true)) {
            return $this->fail('Pick a reason', 422, 'validation', ['reason' => 'Invalid reason']);
        }
        $details = mb_substr(trim(strip_tags((string) $request->input('details', ''))), 0, 500);
        $r = SocialReport::updateOrCreate(
            ['reporter_id' => $me->id, 'target_type' => $type, 'target_id' => $targetId],
            ['reason' => $reason, 'details' => $details, 'status' => 'open'],
        );

        return $this->ok(['id' => (string) $r->id, 'status' => $r->status], 201, 'Report sent to moderators');
    }
}
