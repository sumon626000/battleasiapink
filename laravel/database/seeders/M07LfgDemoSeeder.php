<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 07 — Squad Finder: a few squads, LFG posts and pending requests among the demo
 * players (`demo-player-*@battleasia.demo`, from DemoPlayersSeeder). Every row is `is_demo = true`; demo squads use
 * `DEMO7…` invite codes. Re-running is idempotent: squads/posts are matched on their natural keys and posts get a fresh
 * expiry so the board is never empty. Players already in a (real) squad are skipped. No notifications are sent.
 *
 *   SEED_DEMO=true php artisan db:seed --class=M07LfgDemoSeeder
 *   php artisan ba:m07-demo-clean        (deletes ONLY is_demo Module 07 rows)
 */
class M07LfgDemoSeeder extends Seeder
{
    private const SQUADS = [
        // code, name, tag, game, mode, privacy, recruiting, max, region, lang, description, [captain, ...members] (demo player numbers)
        ['DEMO7A', 'Monsoon Raiders', 'MNSN', 'pubg', 'squad', 'public', true, 5, 'Bangladesh', 'bn', 'Evening scrims, ranked pushes and weekend cups.', [3, 6, 7]],
        ['DEMO7B', 'Dhaka Blaze', 'DBLZ', 'freefire', 'squad', 'public', true, 6, 'Bangladesh', 'bn', 'Chill but competitive. Mic preferred.', [8, 9, 10, 11]],
        ['DEMO7C', 'Lanka Lions', 'LION', 'mlbb', 'squad', 'public', false, 5, 'Asia', 'en', 'Full roster — watch our matches!', [16, 17, 18, 19, 20]],
        ['DEMO7D', 'Valor Ghosts', 'VGST', 'valorant', 'duo', 'private', false, 3, 'India', 'hi', 'Invite only duo.', [13, 14]],
    ];

    private const CHAT = ['gg last night 🔥', 'scrim at 9 tonight?', 'I am in, mic ready', 'who is IGL today?'];

    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M07LfgDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $ids = DB::table('users')->where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->pluck('id', 'email');
        if ($ids->isEmpty()) {
            $this->command?->warn('No demo players found — run DemoPlayersSeeder first.');

            return;
        }
        $uid = fn (int $n) => $ids[sprintf('demo-player-%02d@%s', $n, DemoPlayersSeeder::EMAIL_DOMAIN)] ?? null;
        $now = now();
        $squadIds = [];
        $stats = ['squads' => 0, 'members' => 0, 'posts' => 0, 'applications' => 0];

        foreach (self::SQUADS as [$code, $name, $tag, $game, $mode, $privacy, $recruiting, $max, $region, $lang, $desc, $nums]) {
            $users = array_values(array_filter(array_map($uid, $nums)));
            if (! $users) {
                continue;
            }
            $squad = DB::table('engagement_squads')->where('invite_code', $code)->first();
            if (! $squad) {
                // Skip squads whose captain already belongs to a non-demo squad (one squad per user).
                if (DB::table('user_engagement_squads')->where('user_id', $users[0])->exists()) {
                    continue;
                }
                if (DB::table('engagement_squads')->where('status', 'active')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                    continue;
                }
                $id = DB::table('engagement_squads')->insertGetId([
                    'name' => $name, 'invite_code' => $code, 'owner_id' => $users[0], 'win_count' => count($users) - 1,
                    'tag' => $tag, 'game_key' => $game, 'mode' => $mode, 'description' => $desc, 'recruiting' => $recruiting,
                    'privacy' => $privacy, 'max_size' => $max, 'region' => $region, 'language' => $lang, 'status' => 'active',
                    'is_demo' => true, 'created_at' => $now->copy()->subDays(10), 'updated_at' => $now,
                ]);
                $stats['squads']++;
            } else {
                $id = $squad->id;
            }
            $squadIds[$code] = $id;
            foreach ($users as $i => $u) {
                if (DB::table('user_engagement_squads')->where('user_id', $u)->exists()) {
                    continue;
                }
                DB::table('user_engagement_squads')->insert([
                    'squad_id' => $id, 'user_id' => $u, 'role' => $i === 0 ? 'captain' : 'member', 'is_demo' => true,
                    'created_at' => $now->copy()->subDays(9 - $i), 'updated_at' => $now,
                ]);
                $stats['members']++;
            }
            if (! DB::table('squad_chat_messages')->where('squad_id', $id)->exists()) {
                $members = DB::table('user_engagement_squads')->join('users', 'users.id', '=', 'user_engagement_squads.user_id')
                    ->where('squad_id', $id)->get(['users.id', 'users.username']);
                foreach (self::CHAT as $i => $body) {
                    $m = $members[$i % max(1, $members->count())] ?? null;
                    if ($m) {
                        DB::table('squad_chat_messages')->insert(['squad_id' => $id, 'user_id' => $m->id, 'username' => $m->username, 'body' => $body,
                            'created_at' => $now->copy()->subHours(6 - $i), 'updated_at' => $now->copy()->subHours(6 - $i)]);
                    }
                }
            }
        }

        // LFG posts: [player, squadCode|null, game, mode, roles, levelMin, levelMax, region, lang, playInHours|null, voice, slots, note]
        $posts = [
            [1, null, 'pubg', 'squad', ['Fragger', 'Support'], null, null, 'Bangladesh', 'bn', null, true, 2, 'Ranked push to Ace tonight, chill vibes.'],
            [12, null, 'freefire', 'duo', ['Rusher'], 5, null, 'Bangladesh', 'bn', null, true, 1, 'Need a rusher for CS ranked.'],
            [15, null, 'cod', 'squad', ['IGL', 'Sniper'], null, 20, 'India', 'hi', 3, false, 2, 'Scrims at 9 PM IST, looking for calm IGL.'],
            [21, null, 'mlbb', 'squad', ['Tank', 'Support'], null, null, 'Asia', 'en', 20, true, 2, 'Weekend tournament team — need tank + roam.'],
            [22, null, 'valorant', 'duo', [], null, null, 'Pakistan', 'ur', null, true, 1, 'Any role, just good comms.'],
            [23, null, 'pubg', 'squad', ['Sniper'], 10, null, 'Asia', 'en', 6, false, 1, 'Sniper wanted for Erangel custom rooms.'],
            [3, 'DEMO7A', 'pubg', 'squad', ['IGL', 'Scout'], null, null, 'Bangladesh', 'bn', null, true, 2, 'Monsoon Raiders recruiting for weekend cups.'],
            [8, 'DEMO7B', 'freefire', 'squad', ['Sniper'], null, null, 'Bangladesh', 'bn', 2, true, 1, 'Dhaka Blaze needs a sniper.'],
        ];
        $postIds = [];
        foreach ($posts as $i => [$n, $sq, $game, $mode, $roles, $lmin, $lmax, $region, $lang, $inH, $voice, $slots, $note]) {
            $u = $uid($n);
            if (! $u || ($sq && ! isset($squadIds[$sq]))) {
                continue;
            }
            $playAt = $inH === null ? null : $now->copy()->addHours($inH);
            $row = [
                'squad_id' => $sq ? $squadIds[$sq] : null, 'game_key' => $game, 'mode' => $mode, 'roles_needed' => json_encode($roles),
                'level_min' => $lmin, 'level_max' => $lmax, 'region' => $region, 'language' => $lang, 'play_at' => $playAt,
                'voice_chat' => $voice, 'slots' => $slots, 'slots_filled' => 0, 'status' => 'open',
                'expires_at' => ($playAt ?? $now)->copy()->addHours(6), 'expiring_notified_at' => null, 'closed_at' => null, 'updated_at' => $now,
            ];
            $existing = DB::table('lfg_posts')->where('is_demo', true)->where('user_id', $u)->where('note', $note)->value('id');
            if ($existing) {
                DB::table('lfg_posts')->where('id', $existing)->update($row);
                $postIds[$i] = $existing;
            } else {
                $postIds[$i] = DB::table('lfg_posts')->insertGetId($row + ['user_id' => $u, 'note' => $note, 'is_demo' => true, 'created_at' => $now->copy()->subMinutes(10 + $i * 17)]);
                $stats['posts']++;
            }
        }

        // Pending requests: [postIndex, applicant player, role, message]
        $apps = [[0, 24, 'Fragger', 'Ace tier, mic on.'], [0, 4, 'Support', null], [6, 12, 'Scout', 'Can play every weekend.'], [3, 5, 'Tank', null]];
        foreach ($apps as [$pi, $n, $role, $msg]) {
            $u = $uid($n);
            if (! $u || ! isset($postIds[$pi])) {
                continue;
            }
            if (DB::table('lfg_applications')->where('post_id', $postIds[$pi])->where('applicant_id', $u)->exists()) {
                continue;
            }
            DB::table('lfg_applications')->insert(['post_id' => $postIds[$pi], 'applicant_id' => $u, 'role' => $role, 'message' => $msg,
                'status' => 'pending', 'is_demo' => true, 'created_at' => $now->copy()->subMinutes(5), 'updated_at' => $now]);
            $stats['applications']++;
        }

        $this->command?->info('M07LfgDemoSeeder: '.json_encode($stats));
    }

    /** Delete ONLY Module 07 demo rows. Returns counts per table. */
    public static function clean(): array
    {
        return DB::transaction(function () {
            $squadIds = DB::table('engagement_squads')->where('is_demo', true)->pluck('id');
            $postIds = DB::table('lfg_posts')->where('is_demo', true)->pluck('id');
            $n = [];
            $n['applications'] = DB::table('lfg_applications')->where(fn ($q) => $q->where('is_demo', true)->orWhereIn('post_id', $postIds)->orWhereIn('squad_id', $squadIds))->delete();
            $n['invites'] = DB::table('squad_invites')->where(fn ($q) => $q->where('is_demo', true)->orWhereIn('squad_id', $squadIds))->delete();
            $n['squad_matches'] = DB::table('squad_matches')->where(fn ($q) => $q->where('is_demo', true)->orWhereIn('squad_id', $squadIds))->delete();
            $n['reports'] = DB::table('social_reports')->where(fn ($q) => $q->where('target_type', 'lfg_post')->whereIn('target_id', $postIds))
                ->orWhere(fn ($q) => $q->where('target_type', 'squad')->whereIn('target_id', $squadIds))->delete();
            $n['posts'] = DB::table('lfg_posts')->whereIn('id', $postIds)->delete();
            $n['chat'] = DB::table('squad_chat_messages')->whereIn('squad_id', $squadIds)->delete();
            $n['members'] = DB::table('user_engagement_squads')->where(fn ($q) => $q->where('is_demo', true)->orWhereIn('squad_id', $squadIds))->delete();
            $n['squads'] = DB::table('engagement_squads')->whereIn('id', $squadIds)->delete();

            return $n;
        });
    }
}
