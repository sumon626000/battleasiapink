<?php

namespace Database\Seeders;

use App\Models\Game;
use Illuminate\Database\Seeder;

/**
 * Platform games — same 5 titles as the original Node seed (api/src/constants/games.ts).
 * Cover images point at files that exist in battleasia.gg/public/covers/.
 */
class GamesSeeder extends Seeder
{
    /** @return array<int, array<string, mixed>> */
    public static function games(): array
    {
        return [
            [
                'name' => 'PUBG Mobile',
                'package_name' => 'com.tencent.ig',
                'id_prefix' => 'PUBG',
                'image' => '/covers/pubg.webp',
                'logo' => '/covers/pubg.webp',
                'rules' => 'Standard PUBG Mobile tournament rules apply.',
                'coming_soon' => false,
            ],
            [
                'name' => 'Free Fire',
                'package_name' => 'com.dts.freefireth',
                'id_prefix' => 'FF',
                'image' => '/covers/freefire.webp',
                'logo' => '/covers/freefire.webp',
                'rules' => 'Free Fire tournament rules — same match flow as PUBG (room ID, entry fee, results).',
                'coming_soon' => false,
            ],
            [
                'name' => 'Call of Duty Mobile',
                'package_name' => 'com.activision.callofduty.shooter',
                'id_prefix' => 'COD',
                'image' => '/covers/cod.webp',
                'logo' => '/covers/cod.webp',
                'rules' => 'COD Mobile tournament rules — same match create / join system as PUBG.',
                'coming_soon' => false,
            ],
            [
                'name' => 'Valorant Mobile',
                'package_name' => 'com.riotgames.valorant',
                'id_prefix' => 'VAL',
                'image' => '/covers/valorant.webp',
                'logo' => '/covers/valorant.webp',
                'rules' => 'Valorant tournament rules — same match create / join system as PUBG.',
                'coming_soon' => false,
            ],
            [
                'name' => 'Mobile Legends',
                'package_name' => 'com.mobile.legends',
                'id_prefix' => 'ML',
                'image' => '/covers/mlbb.webp',
                'logo' => '/covers/mlbb.webp',
                'rules' => 'Mobile Legends tournament rules — same match create / join system as PUBG.',
                'coming_soon' => false,
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::games() as $g) {
            // Match an existing row by package name OR name so older seeds
            // ("Call of Duty", id_prefix MLBB, com.mobilelegends) are updated, not duplicated.
            $game = Game::where('package_name', $g['package_name'])
                ->orWhere('name', $g['name'])
                ->orWhere('id_prefix', $g['id_prefix'])
                ->orderBy('id')
                ->first() ?? new Game;

            $game->fill($g + [
                'status' => 'active',
                'can_create_challenge' => true,
            ]);
            $game->save();
        }
    }
}
