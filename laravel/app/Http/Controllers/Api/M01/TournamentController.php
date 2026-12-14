<?php

namespace App\Http\Controllers\Api\M01;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\MatchProof;
use App\Models\User;
use App\Models\UserGameIdentity;
use App\Support\Audit;
use App\Support\M01\Tournament;
use App\Support\UploadStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Module 01 — player endpoints: game identities, result proof, disputes, points table / bracket, config. */
class TournamentController extends Controller
{
    private const EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/webm' => 'webm'];

    private function fail(string $message, int $code = 400, array $errors = [], ?string $errCode = null): JsonResponse
    {
        $body = ['status' => false, 'message' => $message];
        if ($errors) {
            $body['errors'] = $errors;
        }
        if ($errCode) {
            $body['code'] = $errCode;
        }

        return response()->json($body, $code);
    }

    /** Per-user limiter (route `throttle:` middleware is keyed per IP and shared across routes). */
    private function limited(string $bucket, int $userId, int $perMinute): ?JsonResponse
    {
        $key = "m01:{$bucket}:{$userId}";
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            return response()->json(['status' => false, 'message' => 'Too many requests. Wait a minute and retry.'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 60);

        return null;
    }

    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    // ------------------------------------------------------------------ config

    /** GET /v2/m01/config — rules for identity forms, quick guide, deadlines and proof requirements. */
    public function config(): JsonResponse
    {
        return $this->ok([
            'games' => $this->gamesWithRules(),
            'quickGuide' => Tournament::cleanRules((array) Tournament::setting('quick_guide', [])),
            'reminderOffsets' => array_values(array_map('intval', (array) Tournament::setting('reminder_offsets', [15, 5, 1]))),
            'deadlines' => [
                'roomReleaseMinutes' => (int) Tournament::setting('room_release_minutes', 15),
                'joinCloseMinutes' => (int) Tournament::setting('join_close_minutes', 0),
                'leaveCutoffMinutes' => (int) Tournament::setting('leave_cutoff_minutes', 30),
                'proofWindowMinutes' => (int) Tournament::setting('proof_window_minutes', 120),
                'disputeWindowMinutes' => (int) Tournament::setting('dispute_window_minutes', 1440),
            ],
            'proof' => $this->proofRequirements(),
            'identity' => [
                'required' => (bool) Tournament::setting('identity_required', true),
                'cooldownDays' => (int) Tournament::setting('identity_edit_cooldown_days', 7),
            ],
        ]);
    }

    private function gamesWithRules(): array
    {
        $games = Game::orderBy('id')->get();
        $out = [];
        foreach (Tournament::GAME_KEYS as $key) {
            $g = $games->first(fn ($row) => Tournament::gameKey($row) === $key && $row->status !== 'inactive');
            $out[] = Tournament::identityRule($key) + ['gameId' => $g ? (string) $g->id : null, 'gameName' => $g?->name ?: Tournament::GAME_LABELS[$key]];
        }

        return $out;
    }

    private function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        if ($v === '' || $v === '0') {
            return PHP_INT_MAX;
        }
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
        };
    }

    private function proofRequirements(): array
    {
        $server = min($this->iniBytes('upload_max_filesize'), $this->iniBytes('post_max_size'));
        $img = (int) Tournament::setting('proof_max_image_mb', 5) * 1024 * 1024;
        $vid = (int) Tournament::setting('proof_max_video_mb', 50) * 1024 * 1024;

        return [
            'screenshotRequired' => (bool) Tournament::setting('proof_screenshot_required', true),
            'videoAllowed' => (bool) Tournament::setting('proof_video_allowed', true),
            'maxScreenshots' => (int) Tournament::setting('proof_max_screenshots', 4),
            'maxVideos' => (bool) Tournament::setting('proof_video_allowed', true) ? (int) Tournament::setting('proof_max_videos', 1) : 0,
            'maxImageBytes' => min($img, $server),
            'maxVideoBytes' => min($vid, $server),
            'imageTypes' => array_values((array) Tournament::setting('proof_image_types', ['image/jpeg', 'image/png', 'image/webp'])),
            'videoTypes' => array_values((array) Tournament::setting('proof_video_types', ['video/mp4', 'video/webm'])),
        ];
    }

    // ------------------------------------------------------------------ identities

    /** GET /v2/m01/identities */
    public function identities(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        Tournament::identityFor($user, 'pubg'); // materialise the legacy PUBG ID if any
        $rows = UserGameIdentity::where('user_id', $user->id)->orderBy('id')->get();

        return $this->ok([
            'identities' => $rows->map(fn ($r) => Tournament::serializeIdentity($r))->all(),
            'games' => $this->gamesWithRules(),
            'cooldownDays' => (int) Tournament::setting('identity_edit_cooldown_days', 7),
        ]);
    }

    /** POST /v2/m01/identities {gameKey, uid, ign} */
    public function storeIdentity(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        if ($limited = $this->limited('identity', (int) $user->id, 20)) {
            return $limited;
        }
        $key = strtolower(trim((string) $request->input('gameKey', $request->input('game_key', ''))));
        if (! in_array($key, Tournament::GAME_KEYS, true)) {
            return $this->fail('Unknown game', 422, ['gameKey' => 'Choose one of: '.implode(', ', Tournament::GAME_KEYS)]);
        }
        $uid = trim((string) $request->input('uid', ''));
        $ign = trim((string) $request->input('ign', ''));
        if ($errors = Tournament::validateIdentity($key, $uid, $ign)) {
            return $this->fail(reset($errors), 422, $errors);
        }
        if (UserGameIdentity::where('user_id', $user->id)->where('game_key', $key)->exists()) {
            return $this->fail('You already saved a '.Tournament::GAME_LABELS[$key].' identity — edit it instead', 409);
        }
        if (UserGameIdentity::where('game_key', $key)->where('uid', $uid)->exists()) {
            return $this->fail('This UID is already linked to another BattleAsia account. Contact support if it is yours.', 409, ['uid' => 'UID already in use']);
        }
        $gameId = Game::get()->first(fn ($g) => Tournament::gameKey($g) === $key)?->id;
        try {
            $row = UserGameIdentity::create([
                'user_id' => $user->id, 'game_id' => $gameId, 'game_key' => $key, 'uid' => $uid, 'ign' => $ign,
                'status' => 'active', 'source' => 'player',
            ]);
        } catch (Throwable) {
            return $this->fail('This UID is already linked to another account', 409);
        }
        Audit::log((int) $user->id, 'tournament.identity_added', 'user_game_identity', (string) $row->id, [], ['gameKey' => $key, 'uid' => $uid, 'ign' => $ign]);

        return $this->ok(Tournament::serializeIdentity($row), 201);
    }

    /** PUT /v2/m01/identities/{id} {uid?, ign?} — blocked while verified (setting) or in cooldown. */
    public function updateIdentity(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        if ($limited = $this->limited('identity', (int) $user->id, 20)) {
            return $limited;
        }
        $row = UserGameIdentity::where('user_id', $user->id)->whereKey($id)->first();
        if (! $row) {
            return $this->fail('Identity not found', 404);
        }
        $ser = Tournament::serializeIdentity($row);
        if (! $ser['editable']) {
            return $this->fail($ser['lockedReason'] === 'verified'
                ? 'Verified identities can only be changed by support'
                : 'You can change this identity again after '.$ser['editableAt'], 423, [], 'identity_locked');
        }
        $uid = trim((string) $request->input('uid', $row->uid));
        $ign = trim((string) $request->input('ign', $row->ign));
        if ($uid === $row->uid && $ign === $row->ign) {
            return $this->ok($ser);
        }
        if ($errors = Tournament::validateIdentity($row->game_key, $uid, $ign)) {
            return $this->fail(reset($errors), 422, $errors);
        }
        if ($uid !== $row->uid && UserGameIdentity::where('game_key', $row->game_key)->where('uid', $uid)->whereKeyNot($row->id)->exists()) {
            return $this->fail('This UID is already linked to another BattleAsia account', 409, ['uid' => 'UID already in use']);
        }
        $before = ['uid' => $row->uid, 'ign' => $row->ign, 'status' => $row->status];
        $row->fill([
            'uid' => $uid, 'ign' => $ign, 'status' => 'active', 'verified_at' => null, 'verified_by' => null, 'rejection_reason' => null,
            'change_count' => $row->change_count + 1, 'last_changed_at' => now(),
        ])->save();
        Audit::log((int) $user->id, 'tournament.identity_changed', 'user_game_identity', (string) $row->id, $before, ['uid' => $uid, 'ign' => $ign, 'status' => 'active']);

        return $this->ok(Tournament::serializeIdentity($row));
    }

    // ------------------------------------------------------------------ standings / bracket

    /** GET /v2/m01/matches/{id}/standings (public) */
    public function standings(string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        $data = Tournament::standings($m);
        $data['series'] = $m->series_key ? Tournament::series($m->series_key) : null;
        $data['roundNo'] = $m->round_no;
        $data['roundLabel'] = $m->round_label;

        return $this->ok($data);
    }

    /** GET /v2/m01/series/{key} (public) */
    public function series(string $key): JsonResponse
    {
        $data = Tournament::series($key);
        if (! $data['matchCount']) {
            return $this->fail('Tournament not found', 404);
        }

        return $this->ok($data);
    }

    // ------------------------------------------------------------------ proof

    private function participant(GameMatch $m, User $user): ?MatchParticipant
    {
        return MatchParticipant::where('match_id', $m->id)->where('user_id', $user->id)->first();
    }

    private function windowInfo(GameMatch $m): array
    {
        $t = Tournament::times($m);
        $proofBlock = Tournament::proofWindowOpen($m);
        $disputeBlock = Tournament::disputeWindowOpen($m);

        return [
            'proofOpensAt' => $t['proofOpensAt']?->toIso8601String(),
            'proofClosesAt' => $t['proofClosesAt']?->toIso8601String(),
            'proofOpen' => $proofBlock === null,
            'proofBlockedReason' => $proofBlock,
            'disputeClosesAt' => $t['disputeClosesAt']?->toIso8601String(),
            'disputeOpen' => $disputeBlock === null,
            'disputeBlockedReason' => $disputeBlock,
            'serverTime' => now()->toIso8601String(),
        ];
    }

    private function disputeFor(GameMatch $m, int $userId): ?array
    {
        $d = Dispute::where('match_id', $m->id)->where('user_id', $userId)->orderByDesc('id')->first();

        return $d ? [
            'id' => (string) $d->id, 'reference' => 'D-'.$d->id, 'status' => $d->status, 'subject' => $d->subject,
            'description' => $d->description ?: '', 'createdAt' => $d->created_at?->toIso8601String(),
        ] : null;
    }

    /** GET /v2/m01/matches/{id}/proof */
    public function myProof(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        $p = $this->participant($m, $user);
        $proof = MatchProof::where('match_id', $m->id)->where('user_id', $user->id)->first();

        return $this->ok([
            'isParticipant' => (bool) $p,
            'proof' => $proof ? Tournament::serializeProof($proof) : null,
            'window' => $this->windowInfo($m),
            'requirements' => $this->proofRequirements(),
            'dispute' => $this->disputeFor($m, (int) $user->id),
        ]);
    }

    /** POST /v2/m01/matches/{id}/proof (multipart files[] + note) */
    public function submitProof(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        if ($limited = $this->limited('proof', (int) $user->id, 10)) {
            return $limited;
        }
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        $p = $this->participant($m, $user);
        if (! $p) {
            return $this->fail('Only players who joined this match can upload proof', 403);
        }
        if ($block = Tournament::proofWindowOpen($m)) {
            return $this->fail($block, 422, [], 'proof_window');
        }
        $existing = MatchProof::where('match_id', $m->id)->where('user_id', $user->id)->first();
        if ($existing && in_array($existing->status, ['verified', 'credited'], true)) {
            return $this->fail('Your proof is already '.$existing->status.' — open a dispute if something is wrong', 409);
        }

        $req = $this->proofRequirements();
        $files = $request->file('files') ?? [];
        $files = array_values(array_filter(is_array($files) ? $files : [$files], fn ($f) => $f instanceof UploadedFile));
        if (! $files) {
            return $this->fail('Attach at least one screenshot', 422, ['files' => 'No files uploaded (check the size limit)']);
        }
        $shots = [];
        $videos = [];
        foreach ($files as $i => $f) {
            $label = 'File '.($i + 1).' ('.mb_substr((string) $f->getClientOriginalName(), 0, 60).')';
            if (! $f->isValid()) {
                return $this->fail($label.': '.UploadStorage::uploadErrorMessage($f), 422, ['files' => 'upload error']);
            }
            $mime = UploadStorage::detectMime($f->getRealPath()); // real type from file header, never the client claim
            if ($mime && in_array($mime, $req['imageTypes'], true)) {
                if ($f->getSize() > $req['maxImageBytes']) {
                    return $this->fail($label.': screenshot larger than '.round($req['maxImageBytes'] / 1048576, 1).' MB', 422, ['files' => 'too large']);
                }
                // Module 13: evidence is kept byte-for-byte, but polyglots / corrupt images are refused.
                if (\App\Support\Media::hasScriptPayload($f->getRealPath()) || ! @getimagesize($f->getRealPath())) {
                    \App\Support\M13\MediaPipeline::fail('proofs', (int) $user->id, 'validate', 'blocked screenshot (corrupt or embedded code)', $mime, (int) $f->getSize());

                    return $this->fail($label.': image is corrupt or contains embedded code', 422, ['files' => 'invalid image']);
                }
                $shots[] = [$f, $mime];
            } elseif ($mime && $req['videoAllowed'] && in_array($mime, $req['videoTypes'], true)) {
                if ($f->getSize() > $req['maxVideoBytes']) {
                    return $this->fail($label.': video larger than '.round($req['maxVideoBytes'] / 1048576, 1).' MB', 422, ['files' => 'too large']);
                }
                $videos[] = [$f, $mime];
            } else {
                return $this->fail($label.': unsupported file type', 422, ['files' => 'Allowed: '.implode(', ', array_merge($req['imageTypes'], $req['videoAllowed'] ? $req['videoTypes'] : []))]);
            }
        }
        if ($req['screenshotRequired'] && ! $shots) {
            return $this->fail('A result screenshot is required', 422, ['files' => 'screenshot required']);
        }
        if (count($shots) > $req['maxScreenshots']) {
            return $this->fail("Up to {$req['maxScreenshots']} screenshots", 422, ['files' => 'too many screenshots']);
        }
        if (count($videos) > $req['maxVideos']) {
            return $this->fail($req['maxVideos'] ? "Up to {$req['maxVideos']} video(s)" : 'Video proof is disabled', 422, ['files' => 'too many videos']);
        }

        $stored = [];
        $dir = UploadStorage::folderDir('proofs');
        foreach ([...array_map(fn ($x) => [...$x, 'screenshot'], $shots), ...array_map(fn ($x) => [...$x, 'video'], $videos)] as [$f, $mime, $kind]) {
            $name = (int) floor(microtime(true) * 1000).'-'.bin2hex(random_bytes(6)).'.'.self::EXT[$mime];
            $size = (int) $f->getSize();
            try {
                $f->move($dir, $name);
            } catch (Throwable) {
                foreach ($stored as $s) {
                    @unlink($dir.'/'.basename($s['url']));
                }

                return $this->fail('Upload failed, try again', 500);
            }
            \App\Support\M13\MediaPipeline::record('proofs/'.$name, ['folder' => 'proofs', 'owner_id' => (int) $user->id, 'mime' => $mime, 'kind' => $kind === 'video' ? 'video' : 'image',
                'profile' => 'evidence', 'bytes' => $size, 'original_bytes' => $size, 'protected' => true, 'source' => 'upload']); // M13 bookkeeping
            $stored[] = ['url' => UploadStorage::publicUrl('proofs', $name), 'kind' => $kind, 'mime' => $mime, 'size' => $size,
                'name' => mb_substr((string) $f->getClientOriginalName(), 0, 80)];
        }
        $note = mb_substr(trim((string) $request->input('note', '')), 0, 1000);

        $proof = DB::transaction(function () use ($existing, $m, $p, $user, $stored, $note) {
            if ($existing) {
                $row = MatchProof::whereKey($existing->id)->lockForUpdate()->first();

                return Tournament::transitionProof($row, 'pending_review', (int) $user->id, 'player',
                    $row->status === 'rejected' ? 'Resubmitted after rejection' : 'Proof replaced', [
                        'files' => $stored, 'note' => $note, 'submitted_at' => now(), 'submit_count' => $row->submit_count + 1,
                        'rejection_reason' => null, 'reviewer_id' => null, 'reviewed_at' => null, 'review_note' => null,
                    ]);
            }
            $row = MatchProof::create([
                'match_id' => $m->id, 'participant_id' => $p->id, 'user_id' => $user->id, 'files' => $stored, 'note' => $note,
                'status' => 'pending_review', 'submitted_at' => now(),
            ]);
            \App\Models\MatchProofEvent::create(['proof_id' => $row->id, 'from_status' => null, 'to_status' => 'pending_review',
                'actor_id' => $user->id, 'actor_type' => 'player', 'note' => 'Proof submitted', 'created_at' => now()]);

            return $row;
        });

        return $this->ok(Tournament::serializeProof($proof->fresh()), $existing ? 200 : 201);
    }

    /** POST /v2/m01/matches/{id}/dispute {reason, description?} — creates/links a minimal Dispute (Module 18 builds the desk). */
    public function openDispute(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        if ($limited = $this->limited('dispute', (int) $user->id, 10)) {
            return $limited;
        }
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        if (! $this->participant($m, $user)) {
            return $this->fail('Only players in this match can open a dispute', 403);
        }
        $open = Dispute::where('match_id', $m->id)->where('user_id', $user->id)->whereIn('status', ['open', 'reviewing', 'awaiting_info', 'appealed'])->first(); // M18 active statuses
        if ($open) {
            return response()->json(['status' => true, 'message' => 'You already have an open dispute for this match', 'data' => $this->disputeFor($m, (int) $user->id)]);
        }
        if ($block = Tournament::disputeWindowOpen($m)) {
            return $this->fail($block, 422, [], 'dispute_window');
        }
        $reason = trim((string) $request->input('reason', ''));
        $desc = trim((string) $request->input('description', ''));
        if (mb_strlen($reason) < 3) {
            return $this->fail('Tell us what is wrong', 422, ['reason' => 'Reason is required (min 3 characters)']);
        }
        $proof = MatchProof::where('match_id', $m->id)->where('user_id', $user->id)->first();
        $d = DB::transaction(function () use ($m, $user, $reason, $desc, $proof) {
            $d = Dispute::create([
                'user_id' => $user->id, 'match_id' => $m->id, 'status' => 'open', 'category' => 'match_result',
                'subject' => mb_substr('Match result: '.$m->match_name.' — '.$reason, 0, 250),
                'description' => mb_substr($desc !== '' ? $desc : $reason, 0, 4000),
                'proof_id' => $proof?->id,
            ]);
            if ($proof) {
                $proof->dispute_id = $d->id;
                $proof->save();
                \App\Models\MatchProofEvent::create(['proof_id' => $proof->id, 'from_status' => $proof->status, 'to_status' => $proof->status,
                    'actor_id' => $user->id, 'actor_type' => 'player', 'note' => 'Dispute D-'.$d->id.' opened', 'created_at' => now()]);
            }

            return $d;
        });
        Audit::log((int) $user->id, 'tournament.dispute_opened', 'dispute', (string) $d->id, [], ['matchId' => $m->id, 'proofId' => $proof?->id], $reason);
        Tournament::emit('tournament.dispute_opened', (int) $user->id, $m, ['reference' => 'D-'.$d->id], "dispute:{$d->id}:opened");

        return $this->ok($this->disputeFor($m, (int) $user->id), 201);
    }

    /** GET /v2/m01/proofs/mine — proof status per match (My Matches). */
    public function myProofs(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $rows = MatchProof::where('user_id', $user->id)->orderByDesc('id')->limit(200)->get();

        return $this->ok($rows->map(fn (MatchProof $p) => [
            'id' => (string) $p->id, 'matchId' => (string) $p->match_id, 'status' => $p->status,
            'submittedAt' => $p->submitted_at?->toIso8601String(), 'disputeId' => $p->dispute_id ? (string) $p->dispute_id : null,
        ])->all());
    }
}
