<?php

namespace Database\Seeders;

use App\Models\Feed;
use App\Models\FeedCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

class FeedSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'General', 'slug' => 'general', 'icon' => 'hash'],
            ['name' => 'Highlights', 'slug' => 'highlights', 'icon' => 'star'],
            ['name' => 'Tournaments', 'slug' => 'tournaments', 'icon' => 'trophy'],
            ['name' => 'Tips', 'slug' => 'tips', 'icon' => 'lightbulb'],
        ] as $c) {
            FeedCategory::updateOrCreate(['slug' => $c['slug']], $c);
        }

        $admin = User::where('role_type', 'admin')->first() ?? User::first();
        if (! $admin) {
            return;
        }

        $general = FeedCategory::where('slug', 'general')->first();
        $samples = [
            ['title' => 'Welcome to Battle Asia!', 'description' => 'Join daily PUBG, Free Fire, COD & MLBB tournaments and earn BAC coins.', 'game_tag' => ''],
            ['title' => 'Friday Fire Cup is live', 'description' => 'Squad clash on Bermuda — 1,200 BAC prize pool. Grab your slot!', 'game_tag' => 'Free Fire'],
            ['title' => 'Pro tip: rotate early', 'description' => 'Zone discipline wins games. Rotate before the blue hits.', 'game_tag' => 'PUBG Mobile'],
        ];
        foreach ($samples as $i => $s) {
            Feed::updateOrCreate(
                ['author_id' => $admin->id, 'title' => $s['title']],
                [
                    'author_name' => $admin->username,
                    'author_avatar' => $admin->avatar,
                    'category_id' => $general?->id,
                    'description' => $s['description'],
                    'post_type' => 'text',
                    'media_urls' => [],
                    'hashtags' => [],
                    'game_tag' => $s['game_tag'],
                    'visibility' => 'public',
                    'status' => 'published',
                    'total_likes' => (3 - $i) * 4,
                    'total_views' => (3 - $i) * 30,
                    'pinned_at' => $i === 0 ? now() : null,
                ]
            );
        }
    }
}
