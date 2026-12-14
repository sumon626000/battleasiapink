<?php

namespace Database\Seeders;

use App\Models\Dispute;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\MatchProof;
use App\Models\MatchProofEvent;
use App\Models\User;
use App\Models\UserGameIdentity;
use App\Support\UploadStorage;
use Illuminate\Database\Seeder;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 01 demo data — every row is flagged:
 *  - user_game_identities.is_demo (PUBG + Free Fire UID/IGN for the demo players; some verified, one rejected)
 *  - 2-round demo squad cup (matches room_id DEMO-M01-CUP-R1/R2, series_key DEMO-M01-CUP) with teams + results
 *  - match_proofs.is_demo in every status (pending_review / verified / rejected / credited) + status history
 *  - one demo dispute (disputes.is_demo) linked to the rejected proof
 *  - one upcoming free demo match (room_id DEMO-M01-SOON, starts in ~16 min) so `ba:match-reminders` fires for demo players
 * Requires DemoPlayersSeeder (demo-player-NN@battleasia.demo). Idempotent. No money moves (entry fee 0, no ledger rows).
 *
 *   SEED_DEMO=true php artisan db:seed --class=M01TournamentDemoSeeder
 *   php artisan ba:m01-demo-clean     # deletes ONLY the rows above
 */
class M01TournamentDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->info('M01 demo skipped (set SEED_DEMO=true).');

            return;
        }
        $players = User::where('email', 'like', 'demo-player-%@battleasia.demo')->orderBy('email')->get();
        if ($players->count() < 8) {
            $this->command?->warn('M01 demo needs DemoPlayersSeeder first (demo-player-NN@battleasia.demo).');

            return;
        }
        $pubg = Game::where('package_name', 'com.tencent.ig')->first() ?? Game::orderBy('id')->first();
        $ff = Game::where('package_name', 'com.dts.freefireth')->first() ?? $pubg;

        // ---- identities ----
        foreach ($players as $i => $u) {
            foreach ([['pubg', $pubg, '51'], ['freefire', $ff, '72']] as [$key, $game, $prefix]) {
                $status = $i % 3 === 0 ? 'verified' : ($i === 7 && $key === 'freefire' ? 'rejected' : 'active');
                UserGameIdentity::updateOrCreate(['user_id' => $u->id, 'game_key' => $key], [
                    'game_id' => $game?->id, 'uid' => $prefix.str_pad((string) (40000 + $i * 137), 8, '0', STR_PAD_LEFT),
                    'ign' => mb_substr(preg_replace('/[^A-Za-z0-9_]/', '', $u->username) ?: 'Player'.$i, 0, 16),
                    'status' => $status, 'verified_at' => $status === 'verified' ? now()->subDays(3) : null,
                    'rejection_reason' => $status === 'rejected' ? 'UID does not match the screenshot' : null,
                    'source' => 'demo', 'is_demo' => true,
                ]);
            }
        }

        // ---- demo proof image (real PNG so the real-type check would accept it) ----
        $img = $this->demoImage();

        // ---- 2-round squad cup ----
        $cupPlayers = $players->take(16)->values();
        $cup = [];
        foreach ([1, 2] as $round) {
            $m = GameMatch::updateOrCreate(['room_id' => 'DEMO-M01-CUP-R'.$round], [
                'game_id' => $pubg->id, 'game_mode' => 'classic', 'password' => 'demo',
                'match_name' => 'DEMO Asia Squad Cup · Round '.$round, 'match_schedule' => now()->subDays(3 - $round)->setTime(20, 0),
                'kill_rate_type' => 'automatic', 'entry_fee' => 0, 'total_player' => 16, 'team_type' => 'squad', 'per_kill' => 0,
                'match_type' => 'free', 'map' => $round === 1 ? 'Erangel' : 'Miramar', 'status' => 'complete',
                'series_key' => 'DEMO-M01-CUP', 'round_no' => $round, 'round_label' => $round === 1 ? 'Group stage' : 'Grand final',
                'prize_description' => 'Demo cup — no real prize', 'winnings_distributed' => $round === 1,
                'ended_at' => now()->subDays(3 - $round)->setTime(20, 30), 'results_published_at' => now()->subDays(3 - $round)->setTime(20, 45),
            ]);
            MatchParticipant::where('match_id', $m->id)->delete();
            $results = [];
            foreach ($cupPlayers as $j => $u) {
                $team = intdiv($j, 4) + 1;
                // round 1: team order 1..4, round 2: reversed-ish
                $place = $round === 1 ? $team : [1 => 3, 2 => 1, 3 => 4, 4 => 2][$team];
                $kills = ($j * 7 + $round * 3) % 6;
                $ident = UserGameIdentity::where('user_id', $u->id)->where('game_key', 'pubg')->first();
                $p = MatchParticipant::create([
                    'match_id' => $m->id, 'user_id' => $u->id, 'username' => $u->username, 'email' => $u->email, 'avatar' => $u->avatar ?: '',
                    'pubg_id' => $ident?->uid ?: '', 'entry_fee' => 0, 'placement' => $place, 'kills' => $kills, 'joined_at' => now()->subDays(4),
                    'team_no' => $team, 'identity_id' => $ident?->id, 'game_uid' => $ident?->uid, 'game_ign' => $ident?->ign, 'identity_confirmed_at' => now()->subDays(4),
                ]);
                $results[] = ['participantId' => (string) $p->id, 'userId' => (string) $u->id, 'pubgId' => (string) $ident?->uid, 'playerName' => $u->username,
                    'avatar' => $u->avatar ?: '', 'status' => $place === 1 ? 'winner' : 'lose', 'placement' => $place, 'kills' => $kills,
                    'points' => 0, 'placePoint' => 0, 'winPrize' => 0, 'bonus' => 0, 'refund' => 0];
            }
            $m->results = $results;
            $m->save();
            $cup[$round] = $m;
        }

        // ---- proofs in every status (one per team captain per round) ----
        MatchProof::where('is_demo', true)->get()->each(function ($p) {
            MatchProofEvent::where('proof_id', $p->id)->delete();
            $p->delete();
        });
        Dispute::where('is_demo', true)->delete();
        $plan = [
            [1, 0, ['pending_review', 'verified', 'credited']],
            [1, 4, ['pending_review', 'verified', 'credited']],
            [2, 0, ['pending_review', 'verified']],
            [2, 4, ['pending_review']],
            [2, 8, ['pending_review', 'rejected']],
            [2, 12, ['pending_review']],
        ];
        $rejected = null;
        foreach ($plan as [$round, $idx, $flow]) {
            $m = $cup[$round];
            $u = $cupPlayers[$idx];
            $p = MatchParticipant::where('match_id', $m->id)->where('user_id', $u->id)->first();
            $at = now()->subDays(3 - $round)->setTime(20, 40);
            $proof = MatchProof::create([
                'match_id' => $m->id, 'participant_id' => $p?->id, 'user_id' => $u->id, 'is_demo' => true,
                'files' => [['url' => $img, 'kind' => 'screenshot', 'mime' => 'image/png', 'size' => 2048, 'name' => 'final-standings.png']],
                'note' => 'DEMO proof — squad standings screenshot', 'status' => end($flow), 'submitted_at' => $at,
                'reviewed_at' => count($flow) > 1 ? $at->copy()->addMinutes(25) : null,
                'rejection_reason' => end($flow) === 'rejected' ? 'Screenshot is cropped — the kill column is missing' : null,
                'credited_at' => end($flow) === 'credited' ? $at->copy()->addHour() : null,
            ]);
            $prev = null;
            foreach ($flow as $k => $st) {
                MatchProofEvent::create(['proof_id' => $proof->id, 'from_status' => $prev, 'to_status' => $st,
                    'actor_type' => $k === 0 ? 'player' : ($st === 'credited' ? 'system' : 'admin'), 'actor_id' => $k === 0 ? $u->id : null,
                    'note' => match ($st) { 'pending_review' => 'Proof submitted', 'verified' => 'Matches the lobby screenshot', 'rejected' => 'Screenshot is cropped', default => 'Results settled' },
                    'created_at' => $at->copy()->addMinutes($k * 25)]);
                $prev = $st;
            }
            if ($st === 'rejected') {
                $rejected = $proof;
            }
        }
        if ($rejected) {
            $d = Dispute::create(['user_id' => $rejected->user_id, 'match_id' => $rejected->match_id, 'status' => 'open', 'category' => 'match_result',
                'subject' => 'DEMO Match result: placement recorded wrong', 'description' => 'DEMO — we finished 3rd, not 4th.', 'proof_id' => $rejected->id, 'is_demo' => true]);
            $rejected->update(['dispute_id' => $d->id]);
        }

        // ---- upcoming demo match (reminders) ----
        $soon = GameMatch::updateOrCreate(['room_id' => 'DEMO-M01-SOON'], [
            'game_id' => $ff->id, 'game_mode' => 'classic', 'password' => 'demo123', 'match_name' => 'DEMO Free Fire Solo Rush',
            'match_schedule' => now()->addMinutes(16)->startOfMinute(), 'kill_rate_type' => 'automatic', 'entry_fee' => 0, 'total_player' => 12,
            'team_type' => 'solo', 'per_kill' => 0, 'match_type' => 'free', 'map' => 'Bermuda', 'status' => 'active',
            'prize_description' => 'Demo match — reminders preview', 'room_release_minutes' => 10,
        ]);
        foreach ($players->take(4) as $u) {
            $ident = UserGameIdentity::where('user_id', $u->id)->where('game_key', 'freefire')->first();
            MatchParticipant::updateOrCreate(['match_id' => $soon->id, 'user_id' => $u->id], [
                'username' => $u->username, 'email' => $u->email, 'avatar' => $u->avatar ?: '', 'pubg_id' => $ident?->uid ?: '',
                'entry_fee' => 0, 'joined_at' => now(), 'identity_id' => $ident?->id, 'game_uid' => $ident?->uid, 'game_ign' => $ident?->ign,
                'identity_confirmed_at' => now(),
            ]);
        }

        $this->command?->info('M01 demo: identities '.UserGameIdentity::where('is_demo', true)->count().', proofs '.MatchProof::where('is_demo', true)->count()
            .', cup matches 2, upcoming match '.$soon->id.' (run php artisan ba:match-reminders).');
    }

    private function demoImage(): string
    {
        $dir = UploadStorage::folderDir('proofs');
        $name = 'DEMO-proof-standings.png';
        if (! is_file($dir.'/'.$name) && function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(640, 360);
            $bg = imagecolorallocate($im, 27, 15, 59);
            $vio = imagecolorallocate($im, 122, 43, 245);
            $white = imagecolorallocate($im, 255, 255, 255);
            imagefill($im, 0, 0, $bg);
            imagefilledrectangle($im, 0, 0, 640, 56, $vio);
            imagestring($im, 5, 20, 20, 'DEMO - FINAL STANDINGS (sample proof)', $white);
            foreach (range(0, 5) as $r) {
                imagestring($im, 4, 30, 80 + $r * 42, sprintf('#%d   Team %d   Kills %d   Pts %d', $r + 1, $r + 1, 12 - $r, 30 - $r * 4), $white);
            }
            imagepng($im, $dir.'/'.$name);
            imagedestroy($im);
        }

        return UploadStorage::publicUrl('proofs', $name);
    }

    /** Delete ONLY Module 01 demo rows. */
    public static function clean(): array
    {
        $proofIds = MatchProof::where('is_demo', true)->pluck('id');
        MatchProofEvent::whereIn('proof_id', $proofIds)->delete();
        $n = ['proofs' => MatchProof::whereIn('id', $proofIds)->delete()];
        $n['disputes'] = Dispute::where('is_demo', true)->delete();
        $matchIds = GameMatch::whereIn('room_id', ['DEMO-M01-CUP-R1', 'DEMO-M01-CUP-R2', 'DEMO-M01-SOON'])->pluck('id');
        $n['participants'] = MatchParticipant::whereIn('match_id', $matchIds)->delete();
        $n['matches'] = GameMatch::whereIn('id', $matchIds)->delete();
        $n['identities'] = UserGameIdentity::where('is_demo', true)->delete();

        return $n;
    }
}
