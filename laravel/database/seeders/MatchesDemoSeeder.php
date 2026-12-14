<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\GameMatch;
use Illuminate\Database\Seeder;

/**
 * DEMO ONLY (SEED_DEMO=true). Creates a few upcoming + live sample matches per
 * game so the landing / play pages are not empty during a client preview.
 * Idempotent: matches are keyed on room_id (DEMO-*) and refreshed on every run.
 * Remove with: GameMatch::where('room_id','like','DEMO-%')->delete().
 */
class MatchesDemoSeeder extends Seeder
{
    /** Maps that have a banner in battleasia.gg/public/covers/maps/. */
    private const MAP_BANNERS = ['Erangel', 'Miramar', 'Sanhok', 'Vikendi', 'Livik', 'Karakin', 'Nusa', 'Rondo', 'Warehouse', 'Hanger', 'Gun'];

    /**
     * Per game prefix: [room_id, match_name, map, status, entry_fee, team_type, game_mode, hours offset, total_player, per_kill]
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private static function configs(): array
    {
        return [
            'PUBG' => [
                ['room_id' => 'DEMO-PUBG-001', 'match_name' => 'Erangel Classic Solo', 'map' => 'Erangel', 'status' => 'active', 'entry_fee' => 20, 'team_type' => 'solo', 'game_mode' => 'classic', 'hours' => 2, 'total_player' => 100, 'per_kill' => 3],
                ['room_id' => 'DEMO-PUBG-002', 'match_name' => 'Sanhok Duo Rush', 'map' => 'Sanhok', 'status' => 'active', 'entry_fee' => 25, 'team_type' => 'duo', 'game_mode' => 'classic', 'hours' => 6, 'total_player' => 100, 'per_kill' => 4],
                ['room_id' => 'DEMO-PUBG-003', 'match_name' => 'Warehouse TDM Clash', 'map' => 'Warehouse', 'status' => 'active', 'entry_fee' => 0, 'team_type' => 'squad', 'game_mode' => 'tdm', 'hours' => 26, 'total_player' => 8, 'per_kill' => 0],
                ['room_id' => 'DEMO-LIVE-PUBG', 'match_name' => 'PUBG Premium Squad Live', 'map' => 'Erangel', 'status' => 'start', 'entry_fee' => 50, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => -0.5, 'total_player' => 100, 'per_kill' => 5],
            ],
            'FF' => [
                ['room_id' => 'DEMO-FF-001', 'match_name' => 'Free Fire Clash Squad', 'map' => 'Bermuda', 'status' => 'active', 'entry_fee' => 15, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => 3, 'total_player' => 48, 'per_kill' => 3],
                ['room_id' => 'DEMO-FF-002', 'match_name' => 'Purgatory Solo Cup', 'map' => 'Purgatory', 'status' => 'active', 'entry_fee' => 10, 'team_type' => 'solo', 'game_mode' => 'classic', 'hours' => 24, 'total_player' => 48, 'per_kill' => 2],
                ['room_id' => 'DEMO-LIVE-FF', 'match_name' => 'Free Fire Clash Live', 'map' => 'Bermuda', 'status' => 'start', 'entry_fee' => 25, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => -0.25, 'total_player' => 48, 'per_kill' => 3],
            ],
            'COD' => [
                ['room_id' => 'DEMO-COD-001', 'match_name' => 'COD Mobile Domination', 'map' => 'Summit', 'status' => 'active', 'entry_fee' => 25, 'team_type' => 'squad', 'game_mode' => 'tdm', 'hours' => 4, 'total_player' => 10, 'per_kill' => 2],
                ['room_id' => 'DEMO-COD-002', 'match_name' => 'Isolated Battle Royale', 'map' => 'Isolated', 'status' => 'active', 'entry_fee' => 30, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => 28, 'total_player' => 100, 'per_kill' => 4],
                ['room_id' => 'DEMO-LIVE-COD', 'match_name' => 'COD Domination Live', 'map' => 'Summit', 'status' => 'start', 'entry_fee' => 30, 'team_type' => 'squad', 'game_mode' => 'tdm', 'hours' => 0, 'total_player' => 10, 'per_kill' => 2],
            ],
            'VAL' => [
                ['room_id' => 'DEMO-VAL-001', 'match_name' => 'Valorant Team Deathmatch', 'map' => 'Ascent', 'status' => 'active', 'entry_fee' => 20, 'team_type' => 'squad', 'game_mode' => 'tdm', 'hours' => 5, 'total_player' => 10, 'per_kill' => 2],
                ['room_id' => 'DEMO-VAL-002', 'match_name' => 'Haven Spike Rush', 'map' => 'Haven', 'status' => 'active', 'entry_fee' => 15, 'team_type' => 'squad', 'game_mode' => 'tdm', 'hours' => 30, 'total_player' => 10, 'per_kill' => 2],
                ['room_id' => 'DEMO-LIVE-VAL', 'match_name' => 'Valorant Spike Rush Live', 'map' => 'Ascent', 'status' => 'start', 'entry_fee' => 35, 'team_type' => 'squad', 'game_mode' => 'tdm', 'hours' => 0.25, 'total_player' => 10, 'per_kill' => 2],
            ],
            'ML' => [
                ['room_id' => 'DEMO-ML-001', 'match_name' => 'Mobile Legends Ranked 5v5', 'map' => 'Land of Dawn', 'status' => 'active', 'entry_fee' => 10, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => 6, 'total_player' => 10, 'per_kill' => 1],
                ['room_id' => 'DEMO-ML-002', 'match_name' => 'MLBB Brawl Night', 'map' => 'Land of Dawn', 'status' => 'active', 'entry_fee' => 5, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => 32, 'total_player' => 10, 'per_kill' => 1],
                ['room_id' => 'DEMO-LIVE-ML', 'match_name' => 'MLBB Ranked Live', 'map' => 'Land of Dawn', 'status' => 'start', 'entry_fee' => 20, 'team_type' => 'squad', 'game_mode' => 'classic', 'hours' => 0.5, 'total_player' => 10, 'per_kill' => 1],
            ],
        ];
    }

    public function run(): void
    {
        $games = Game::whereIn('id_prefix', array_keys(self::configs()))->get()->keyBy('id_prefix');
        if ($games->isEmpty()) {
            $this->command?->warn('MatchesDemoSeeder: no games found — run GamesSeeder first.');

            return;
        }

        $count = 0;
        foreach (self::configs() as $prefix => $matches) {
            $game = $games->get($prefix);
            if (! $game) {
                continue;
            }

            foreach ($matches as $m) {
                GameMatch::updateOrCreate(
                    ['room_id' => $m['room_id']],
                    [
                        'game_id' => $game->id,
                        'game_mode' => $m['game_mode'],
                        'password' => 'demo99',
                        'match_name' => $m['match_name'],
                        'match_url' => '',
                        'match_schedule' => now()->addMinutes((int) round($m['hours'] * 60)),
                        'kill_rate_type' => 'automatic',
                        'entry_fee' => $m['entry_fee'],
                        'total_player' => $m['total_player'],
                        'team_type' => $m['team_type'],
                        'per_kill' => $m['per_kill'],
                        'match_type' => $m['entry_fee'] > 0 ? 'paid' : 'free',
                        'map' => $m['map'],
                        'banner' => $this->banner($m['map'], (string) $game->image),
                        'prize_description' => sprintf('%s — %s %s match', $game->name, $m['map'], $m['team_type']),
                        'match_sponsor' => 'Battle Asia',
                        'match_description' => sprintf('%s %s on %s. Room ID and password are shared after joining.', $game->name, ucfirst($m['team_type']), $m['map']),
                        'match_private_description' => 'Demo match — room ID and password are placeholders.',
                        'premium_only' => false,
                        'platform_fee_percent' => 5,
                        'status' => $m['status'],
                        'results' => [],
                        'winnings_distributed' => false,
                        'entries_refunded' => false,
                    ]
                );
                $count++;
            }
        }

        $this->command?->info("MatchesDemoSeeder: {$count} demo matches upserted (room_id DEMO-*).");
    }

    private function banner(string $map, string $fallback): string
    {
        return in_array($map, self::MAP_BANNERS, true) ? "/covers/maps/{$map}.webp" : $fallback;
    }
}
