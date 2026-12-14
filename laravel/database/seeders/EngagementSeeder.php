<?php

namespace Database\Seeders;

use App\Models\EngagementBadge;
use App\Models\EngagementClaimOffer;
use App\Models\EngagementMission;
use Illuminate\Database\Seeder;

class EngagementSeeder extends Seeder
{
    public function run(): void
    {
        $missions = [
            ['title' => 'Play 3 matches', 'description' => 'Join and play 3 tournaments.', 'reward_bac' => 15, 'target' => 3, 'kind' => 'play'],
            ['title' => 'Get 10 kills', 'description' => 'Rack up 10 kills across matches.', 'reward_bac' => 20, 'target' => 10, 'kind' => 'kills'],
            ['title' => 'Win a match', 'description' => 'Finish #1 in any tournament.', 'reward_bac' => 50, 'target' => 1, 'kind' => 'win'],
            ['title' => 'Invite a friend', 'description' => 'Refer a new player who joins.', 'reward_bac' => 25, 'target' => 1, 'kind' => 'refer'],
        ];
        foreach ($missions as $m) {
            EngagementMission::updateOrCreate(['title' => $m['title']], $m + ['active' => true]);
        }

        $badges = [
            ['title' => 'Rookie', 'description' => 'Play your first match.', 'threshold' => 1, 'icon' => 'star'],
            ['title' => 'Sharpshooter', 'description' => 'Reach 50 total kills.', 'threshold' => 50, 'icon' => 'target'],
            ['title' => 'Champion', 'description' => 'Win 5 matches.', 'threshold' => 5, 'icon' => 'trophy'],
            ['title' => 'High roller', 'description' => 'Earn 1000 BAC.', 'threshold' => 1000, 'icon' => 'coin'],
        ];
        foreach ($badges as $b) {
            EngagementBadge::updateOrCreate(['title' => $b['title']], $b + ['active' => true]);
        }

        $offers = [
            ['title' => 'Daily login bonus', 'description' => 'Claim your daily bonus BAC.', 'bac_amount' => 5],
            ['title' => 'Weekend boost', 'description' => 'Extra BAC for the weekend.', 'bac_amount' => 15],
            ['title' => 'Welcome gift', 'description' => 'A little something to get started.', 'bac_amount' => 10],
        ];
        foreach ($offers as $o) {
            EngagementClaimOffer::updateOrCreate(['title' => $o['title']], $o + ['active' => true, 'starts_at' => now()]);
        }
    }
}
