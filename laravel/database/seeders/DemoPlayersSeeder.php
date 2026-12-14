<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * DEMO ONLY (SEED_DEMO=true). 24 demo players + 14 completed matches with
 * results so the leaderboard, public dashboard rails and match history are
 * populated during a client preview. Fully deterministic and idempotent:
 * re-running refreshes the same rows (users keyed on email, matches on room_id,
 * participants are wiped and re-inserted per DEMO-DONE match).
 *
 * Cleanup (run in order):
 *   DELETE FROM match_participants WHERE match_id IN (SELECT id FROM matches WHERE room_id LIKE 'DEMO-DONE-%');
 *   DELETE FROM matches WHERE room_id LIKE 'DEMO-DONE-%';
 *   DELETE FROM users WHERE email LIKE 'demo-player-%@battleasia.demo';
 *
 * All demo players sign in with password: Demo@2026!
 */
class DemoPlayersSeeder extends Seeder
{
    public const EMAIL_DOMAIN = 'battleasia.demo';

    public const PASSWORD = 'Demo@2026!';

    private const MAP_BANNERS = ['Erangel', 'Miramar', 'Sanhok', 'Vikendi', 'Livik', 'Karakin', 'Nusa', 'Rondo', 'Warehouse', 'Hanger', 'Gun'];

    private const AVATAR_COUNT = 15;

    /**
     * [username, display_name, country_code, bio]
     *
     * @return array<int, array{0:string,1:string,2:string,3:string}>
     */
    private static function players(): array
    {
        return [
            ['ShadowStrikeBD', 'Shadow Strike', 'BD', 'Erangel sniper. Rotations win games.'],
            ['NoScopeNayeem', 'Nayeem Hossain', 'BD', 'No scope, no problem.'],
            ['RafiRush', 'Rafi Ahmed', 'BD', 'Hot drop every time.'],
            ['MiraFrost', 'Mira Frost', 'IN', 'Calm aim, cold finishes.'],
            ['AkashOP', 'Akash Verma', 'IN', 'TDM grinder from Delhi.'],
            ['ZeroCool_Lanka', 'Zero Cool', 'LK', 'Colombo clutch king.'],
            ['TashiVPN', 'Tashi Sherpa', 'NP', 'High ground is my home.'],
            ['KhanClutch', 'Bilal Khan', 'PK', 'Last man standing, always.'],
            ['SniperSumaiya', 'Sumaiya Islam', 'BD', 'AWM or nothing.'],
            ['FarhanFlick', 'Farhan Kabir', 'BD', 'Flick shots and fast cars.'],
            ['PriyaHeadshot', 'Priya Nair', 'IN', 'Headshots only, thank you.'],
            ['DevRaidX', 'Dev Raid', 'IN', 'Raiding compounds since 2019.'],
            ['ArjunAce', 'Arjun Pillai', 'IN', 'Ace or go home.'],
            ['HamzaGhost', 'Hamza Tariq', 'PK', 'You never saw me coming.'],
            ['ZainZoned', 'Zain Malik', 'PK', 'Zone discipline over everything.'],
            ['NimalNova', 'Nimal Perera', 'LK', 'Squad IGL, Kandy born.'],
            ['SurajSmoke', 'Suraj Thapa', 'NP', 'Smoke, flank, repeat.'],
            ['BikramBlitz', 'Bikram Gurung', 'NP', 'Fast hands from Pokhara.'],
            ['FaizFury', 'Faiz Rahman', 'MY', 'KL rusher, never camps.'],
            ['AimanAimbot', 'Aiman Zulkifli', 'MY', 'Legit aim, I promise.'],
            ['RizkyReload', 'Rizky Pratama', 'ID', 'Reload before you peek.'],
            ['DimasDrop', 'Dimas Saputra', 'ID', 'Pochinki drops only.'],
            ['JuanJuggler', 'Juan Dela Cruz', 'PH', 'Juggling grenades since day one.'],
            ['MikoMedkit', 'Miko Reyes', 'PH', 'Support main, medkit ready.'],
        ];
    }

    /**
     * Completed demo matches. days_ago in 1..28 (first 5 within the last week so
     * weekly/monthly boards differ). participants 8..16.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function matches(): array
    {
        return [
            ['prefix' => 'PUBG', 'match_name' => 'Erangel Night Classic', 'map' => 'Erangel', 'days_ago' => 1, 'entry_fee' => 30, 'per_kill' => 4, 'total_player' => 16, 'team_type' => 'solo', 'game_mode' => 'classic', 'participants' => 16],
            ['prefix' => 'FF', 'match_name' => 'Bermuda Clash Squad Cup', 'map' => 'Bermuda', 'days_ago' => 2, 'entry_fee' => 15, 'per_kill' => 3, 'total_player' => 12, 'team_type' => 'squad', 'game_mode' => 'classic', 'participants' => 12],
            ['prefix' => 'COD', 'match_name' => 'Summit Domination', 'map' => 'Summit', 'days_ago' => 3, 'entry_fee' => 25, 'per_kill' => 2, 'total_player' => 10, 'team_type' => 'squad', 'game_mode' => 'tdm', 'participants' => 10],
            ['prefix' => 'VAL', 'match_name' => 'Ascent Spike Rush', 'map' => 'Ascent', 'days_ago' => 5, 'entry_fee' => 20, 'per_kill' => 2, 'total_player' => 10, 'team_type' => 'squad', 'game_mode' => 'tdm', 'participants' => 10],
            ['prefix' => 'PUBG', 'match_name' => 'Sanhok Duo Rush', 'map' => 'Sanhok', 'days_ago' => 6, 'entry_fee' => 50, 'per_kill' => 5, 'total_player' => 14, 'team_type' => 'duo', 'game_mode' => 'classic', 'participants' => 14],
            ['prefix' => 'ML', 'match_name' => 'Land of Dawn Ranked 5v5', 'map' => 'Land of Dawn', 'days_ago' => 8, 'entry_fee' => 10, 'per_kill' => 2, 'total_player' => 10, 'team_type' => 'squad', 'game_mode' => 'classic', 'participants' => 10],
            ['prefix' => 'PUBG', 'match_name' => 'Miramar Desert Showdown', 'map' => 'Miramar', 'days_ago' => 10, 'entry_fee' => 40, 'per_kill' => 4, 'total_player' => 16, 'team_type' => 'solo', 'game_mode' => 'classic', 'participants' => 15],
            ['prefix' => 'FF', 'match_name' => 'Purgatory Solo Cup', 'map' => 'Purgatory', 'days_ago' => 12, 'entry_fee' => 10, 'per_kill' => 2, 'total_player' => 12, 'team_type' => 'solo', 'game_mode' => 'classic', 'participants' => 11],
            ['prefix' => 'COD', 'match_name' => 'Isolated Battle Royale', 'map' => 'Isolated', 'days_ago' => 14, 'entry_fee' => 30, 'per_kill' => 3, 'total_player' => 16, 'team_type' => 'squad', 'game_mode' => 'classic', 'participants' => 13],
            ['prefix' => 'PUBG', 'match_name' => 'Warehouse TDM Clash', 'map' => 'Warehouse', 'days_ago' => 17, 'entry_fee' => 20, 'per_kill' => 3, 'total_player' => 8, 'team_type' => 'squad', 'game_mode' => 'tdm', 'participants' => 8],
            ['prefix' => 'VAL', 'match_name' => 'Haven Team Deathmatch', 'map' => 'Haven', 'days_ago' => 20, 'entry_fee' => 15, 'per_kill' => 2, 'total_player' => 10, 'team_type' => 'squad', 'game_mode' => 'tdm', 'participants' => 9],
            ['prefix' => 'ML', 'match_name' => 'MLBB Brawl Night', 'map' => 'Land of Dawn', 'days_ago' => 23, 'entry_fee' => 10, 'per_kill' => 2, 'total_player' => 10, 'team_type' => 'squad', 'game_mode' => 'classic', 'participants' => 10],
            ['prefix' => 'FF', 'match_name' => 'Kalahari Squad Royale', 'map' => 'Kalahari', 'days_ago' => 26, 'entry_fee' => 25, 'per_kill' => 3, 'total_player' => 16, 'team_type' => 'squad', 'game_mode' => 'classic', 'participants' => 14],
            ['prefix' => 'PUBG', 'match_name' => 'Vikendi Snow Classic', 'map' => 'Vikendi', 'days_ago' => 28, 'entry_fee' => 35, 'per_kill' => 4, 'total_player' => 16, 'team_type' => 'solo', 'game_mode' => 'classic', 'participants' => 16],
        ];
    }

    public function run(): void
    {
        $users = $this->seedPlayers();
        $this->seedCompletedMatches($users);
    }

    /** @return array<int, User> indexed 0..23 */
    private function seedPlayers(): array
    {
        $users = [];
        foreach (self::players() as $i => [$username, $displayName, $country, $bio]) {
            $n = $i + 1;
            $user = User::updateOrCreate(
                ['email' => sprintf('demo-player-%02d@%s', $n, self::EMAIL_DOMAIN)],
                [
                    'username' => $username,
                    'display_name' => $displayName,
                    'password' => Hash::make(self::PASSWORD),
                    'status' => true,
                    'email_verified' => true,
                    'role_type' => 'player',
                    'role_name' => 'Player',
                    'role_permissions' => [],
                    'country_code' => $country,
                    'game_server' => 'asia',
                    'pubg_id' => (string) (512345670 + $n * 37591), // 9 digits, deterministic
                    'avatar' => sprintf('/assets/images/mock/avatar/avatar-%d.jpg', ($i % self::AVATAR_COUNT) + 1),
                    'bio' => $bio,
                    'referral_code' => 'D'.strtoupper(substr(md5('demo-player-'.$n), 0, 5)),
                    'balance' => 120 + (($n * 937) % 4681), // 120..4800, stable per index
                    'is_premium' => $n % 7 === 1,
                    'kyc_status' => 'none',
                    'privacy' => [
                        'profile' => 'public',
                        'hideActivity' => false,
                        'hideOnline' => false,
                        'hideStats' => false,
                        'hideStories' => false,
                        'hideFollowers' => false,
                    ],
                    'created_at' => now()->subDays(30 + ($n * 3) % 60),
                ]
            );
            $users[$i] = $user;
        }

        $this->command?->info('DemoPlayersSeeder: '.count($users).' demo players upserted (demo-player-NN@'.self::EMAIL_DOMAIN.').');

        return $users;
    }

    /** @param array<int, User> $users */
    private function seedCompletedMatches(array $users): void
    {
        $games = Game::whereIn('id_prefix', ['PUBG', 'FF', 'COD', 'VAL', 'ML'])->get()->keyBy('id_prefix');
        if ($games->isEmpty()) {
            $this->command?->warn('DemoPlayersSeeder: no games found — run GamesSeeder first.');

            return;
        }

        $count = 0;
        foreach (self::matches() as $j => $cfg) {
            $game = $games->get($cfg['prefix']);
            if (! $game) {
                continue;
            }
            $roomId = sprintf('DEMO-DONE-%02d', $j + 1);
            $schedule = now()->subDays($cfg['days_ago'])->setTime(20, 0)->addMinutes(($j * 17) % 60);

            $match = GameMatch::updateOrCreate(
                ['room_id' => $roomId],
                [
                    'game_id' => $game->id,
                    'game_mode' => $cfg['game_mode'],
                    'password' => 'demo99',
                    'match_name' => $cfg['match_name'],
                    'match_url' => '',
                    'match_schedule' => $schedule,
                    'kill_rate_type' => 'automatic',
                    'entry_fee' => $cfg['entry_fee'],
                    'total_player' => $cfg['total_player'],
                    'team_type' => $cfg['team_type'],
                    'per_kill' => $cfg['per_kill'],
                    'match_type' => 'paid',
                    'map' => $cfg['map'],
                    'banner' => in_array($cfg['map'], self::MAP_BANNERS, true) ? "/covers/maps/{$cfg['map']}.webp" : (string) $game->image,
                    'prize_description' => sprintf('%s — %s %s match', $game->name, $cfg['map'], $cfg['team_type']),
                    'match_sponsor' => 'Battle Asia',
                    'match_description' => sprintf('%s %s on %s. Completed demo match with published results.', $game->name, ucfirst($cfg['team_type']), $cfg['map']),
                    'match_private_description' => 'Demo match — room ID and password are placeholders.',
                    'result_description' => 'Results published by Battle Asia admin.',
                    'result_screenshots' => [],
                    'premium_only' => false,
                    'platform_fee_percent' => 5,
                    'status' => 'complete',
                    'winnings_distributed' => true,
                    'entries_refunded' => false,
                    'created_at' => $schedule->copy()->subDays(2),
                ]
            );

            // Re-runs: wipe stale participants so the roster + results stay in sync.
            MatchParticipant::where('match_id', $match->id)->delete();

            $roster = $this->roster($j, (int) $cfg['participants'], count($users));
            $pool = (float) $cfg['entry_fee'] * (int) $cfg['total_player'];
            $results = [];

            foreach ($roster as $placement0 => $playerIdx) {
                $placement = $placement0 + 1;
                $user = $users[$playerIdx];
                $kills = $this->kills($j, $placement, $playerIdx);
                $placePoint = match ($placement) {
                    1 => 15.0, 2 => 10.0, 3 => 5.0, default => 0.0
                };
                $winPrize = match ($placement) {
                    1 => round($pool * 0.60),
                    2 => round($pool * 0.25),
                    3 => round($pool * 0.10),
                    default => 0.0,
                };
                $bonus = (float) ($kills * $cfg['per_kill']);
                $points = $kills * 10 + max(0, 20 - $placement);

                $participant = MatchParticipant::create([
                    'match_id' => $match->id,
                    'user_id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'avatar' => $user->avatar,
                    'pubg_id' => $user->pubg_id,
                    'entry_fee' => $cfg['entry_fee'],
                    'placement' => $placement,
                    'kills' => $kills,
                    'points' => $points,
                    'ready' => true,
                    'joined_at' => $schedule->copy()->subHours(1 + ($placement0 % 5)),
                ]);

                // Exact shape of Admin\MatchController::normalizeResults().
                $results[] = [
                    'participantId' => (string) $participant->id,
                    'userId' => (string) $user->id,
                    'pubgId' => (string) $user->pubg_id,
                    'playerName' => $user->username,
                    'avatar' => (string) $user->avatar,
                    'status' => $placement <= 3 ? 'winner' : 'lose',
                    'placement' => $placement,
                    'kills' => $kills,
                    'points' => (float) $points,
                    'placePoint' => $placePoint,
                    'winPrize' => (float) $winPrize,
                    'bonus' => $bonus,
                    'refund' => 0.0,
                ];
            }

            $match->results = $results;
            $match->save();
            $count++;
        }

        $this->command?->info("DemoPlayersSeeder: {$count} completed demo matches with results upserted (room_id DEMO-DONE-NN).");
    }

    /**
     * Deterministic roster for match $j, ordered by placement (index 0 = winner).
     * Players 0..2 are in every match and rotate through the podium so the top 3
     * of the leaderboard are clearly ahead; the rest rotate through the pool.
     *
     * @return array<int, int> player indexes
     */
    private function roster(int $j, int $size, int $poolSize): array
    {
        $podium = [$j % 3, ($j + 1) % 3, ($j + 2) % 3];
        $others = [];
        $k = 0;
        while (count($others) < $size - 3) {
            // 5 is coprime with 21 (pool - 3), so each step hits a distinct player.
            $idx = 3 + (($j * 7 + $k * 5) % ($poolSize - 3));
            if (! in_array($idx, $others, true)) {
                $others[] = $idx;
            }
            $k++;
        }

        // Every other match a pool player takes 2nd or 3rd place, so the chasing
        // pack also shows wins instead of a wall of zeros.
        if ($j % 2 === 1 && count($others) > 1) {
            $swap = $j % 4 === 1 ? 1 : 2;
            [$podium[$swap], $others[0]] = [$others[0], $podium[$swap]];
        }

        return array_merge($podium, $others);
    }

    private function kills(int $j, int $placement, int $playerIdx): int
    {
        return match (true) {
            $placement === 1 => 6 + ($j % 4),
            $placement === 2 => 4 + ($j % 3),
            $placement === 3 => 3 + ($j % 2),
            default => ($playerIdx * 3 + $j * 5 + $placement) % 5,
        };
    }
}
