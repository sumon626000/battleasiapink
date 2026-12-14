<?php

namespace Database\Seeders;

use App\Models\Feed;
use App\Models\FeedCategory;
use App\Models\FeedComment;
use App\Models\FeedLike;
use App\Models\Follow;
use App\Models\Reel;
use App\Models\Story;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * DEMO ONLY (SEED_DEMO=true). Port of the old Node `seed-social-content.ts`:
 * bot posts, stories, reels, comments, likes and follow links authored by the
 * 24 demo players from DemoPlayersSeeder (demo-player-NN@battleasia.demo), so
 * the player feed (home, explore, reels, stories strip, hashtags, suggested
 * follows) is populated during a client preview.
 *
 * Idempotent: posts are keyed on (author_id, description), stories on
 * (user_id, media_url, caption), reels on (user_id, video_url, caption);
 * demo comments / likes on demo posts are wiped and re-inserted per run;
 * follows use firstOrCreate. The schema has no demo-marker column (and
 * `title`/`caption` are displayed), so the SOCIAL-DEMO marker is only the
 * constant below; rows are identified by demo author + fixed text.
 *
 * Cleanup:
 *   $ids = Feed::whereIn('author_id', demoIds)->pluck('id');
 *   FeedComment::whereIn('feed_id', $ids)->delete(); FeedLike::whereIn('feed_id', $ids)->delete();
 *   Feed::whereIn('id', $ids)->delete(); Story/Reel::whereIn('user_id', demoIds)->delete();
 *   Follow::whereIn('follower_id', demoIds)->delete();
 */
class SocialDemoSeeder extends Seeder
{
    public const DEMO_MARKER = 'SOCIAL-DEMO';

    /** Same paths as battleasia.gg/public (all verified to exist). */
    private const POST_IMAGES = [
        '/covers/maps/Erangel.webp',   // 0
        '/covers/maps/Miramar.webp',   // 1
        '/covers/maps/Sanhok.webp',    // 2
        '/covers/maps/Livik.webp',     // 3
        '/covers/maps/Vikendi.webp',   // 4
        '/covers/maps/Nusa.webp',      // 5
        '/covers/maps/Karakin.webp',   // 6
        '/covers/maps/Rondo.webp',     // 7
        '/covers/maps/Warehouse.webp', // 8
        '/covers/maps/Hanger.webp',    // 9
        '/covers/maps/Gun.webp',       // 10
        '/covers/pubg.webp',           // 11
        '/covers/freefire.webp',       // 12
        '/covers/mlbb.webp',           // 13
        '/covers/valorant.webp',       // 14
        '/covers/modes/solo.webp',     // 15
        '/covers/modes/duo.webp',      // 16
        '/covers/modes/squad.webp',    // 17
        '/covers/modes/tdm.webp',      // 18
    ];

    private const DEMO_REEL_VIDEOS = [
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerFun.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerJoyrides.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerMeltdowns.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/SubaruOutbackOnStreetAndDirt.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/TearsOfSteel.mp4',
        'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/VolkswagenGTIReview.mp4',
    ];

    /** Markers of the posts that get pinned_at so they float to the top of the home feed. */
    private const PINNED = ['POST-001', 'POST-003', 'POST-011'];

    /** Hashtag -> game_tag (used by the "games" feed filter chips). */
    private const GAME_TAGS = [
        'pubgmobile' => 'PUBG Mobile', 'erangel' => 'PUBG Mobile', 'sanhok' => 'PUBG Mobile', 'miramar' => 'PUBG Mobile',
        'livik' => 'PUBG Mobile', 'vikendi' => 'PUBG Mobile', 'nusa' => 'PUBG Mobile', 'tdm' => 'PUBG Mobile',
        'chickendinner' => 'PUBG Mobile', 'warehouse' => 'PUBG Mobile',
        'freefire' => 'Free Fire',
        'mlbb' => 'Mobile Legends', 'mobilelegends' => 'Mobile Legends',
        'valorant' => 'Valorant',
    ];

    private const COMMENT_POOL = [
        'GG! That final circle was insane.',
        'Teach me that rotation please.',
        'Room ID when? I want in.',
        'Clean shots. Which sensitivity do you use?',
        'Bangladesh server represent!',
        'This is why I never land there.',
        'Carry me next match bro.',
        'Replay or it did not happen.',
        'Squad up this weekend?',
        'Sniper diff honestly.',
        'That is a W. Respect.',
        'Which loadout is this?',
        'BAC coins well earned.',
        'Zone discipline on point.',
        'I was in that lobby, you wiped us.',
        'Nice clutch, saw it live.',
    ];

    /**
     * @return array<int, array{marker:string, playerIndex:int, description:string, hashtags:array<int,string>, postType:string, cover:int, media:array<int,int>, totalViews:int, totalLikes:int, totalComments:int, daysAgo:int}>
     */
    private static function posts(): array
    {
        return [
            ['marker' => 'POST-001', 'playerIndex' => 0, 'description' => '16-kill chicken dinner on Erangel! Final circle clutch was insane.', 'hashtags' => ['pubgmobile', 'chickendinner', 'battleasia'], 'postType' => 'image', 'cover' => 0, 'media' => [0], 'totalViews' => 1840, 'totalLikes' => 96, 'totalComments' => 14, 'daysAgo' => 0],
            ['marker' => 'POST-002', 'playerIndex' => 1, 'description' => 'Squad wipe in Sanhok — one mag, four knocks. Who wants the next room?', 'hashtags' => ['squad', 'sanhok', 'gaming'], 'postType' => 'image', 'cover' => 9, 'media' => [9], 'totalViews' => 920, 'totalLikes' => 58, 'totalComments' => 9, 'daysAgo' => 1],
            ['marker' => 'POST-003', 'playerIndex' => 2, 'description' => 'Just hit Diamond tier. Grind never stops on BattleAsia.', 'hashtags' => ['ranked', 'pubgmobile', 'grind'], 'postType' => 'gallery', 'cover' => 1, 'media' => [1, 10, 13], 'totalViews' => 1320, 'totalLikes' => 112, 'totalComments' => 21, 'daysAgo' => 1],
            ['marker' => 'POST-004', 'playerIndex' => 3, 'description' => 'Miramar long-range snipes only. Tag your duo partner below.', 'hashtags' => ['miramar', 'sniper', 'duo'], 'postType' => 'image', 'cover' => 14, 'media' => [14], 'totalViews' => 760, 'totalLikes' => 44, 'totalComments' => 6, 'daysAgo' => 2],
            ['marker' => 'POST-005', 'playerIndex' => 4, 'description' => 'TDM Warehouse clutch — 1v4 and we still took the win.', 'hashtags' => ['tdm', 'clutch', 'battleasia'], 'postType' => 'image', 'cover' => 17, 'media' => [17], 'totalViews' => 540, 'totalLikes' => 37, 'totalComments' => 5, 'daysAgo' => 2],
            ['marker' => 'POST-006', 'playerIndex' => 5, 'description' => 'Free Fire squad scrim highlights from last night.', 'hashtags' => ['freefire', 'squad', 'esports'], 'postType' => 'image', 'cover' => 10, 'media' => [10], 'totalViews' => 680, 'totalLikes' => 49, 'totalComments' => 8, 'daysAgo' => 3],
            ['marker' => 'POST-007', 'playerIndex' => 6, 'description' => 'New loadout drop. SMG rush meta is back.', 'hashtags' => ['loadout', 'meta', 'pubgmobile'], 'postType' => 'gallery', 'cover' => 2, 'media' => [2, 3], 'totalViews' => 410, 'totalLikes' => 28, 'totalComments' => 4, 'daysAgo' => 3],
            ['marker' => 'POST-008', 'playerIndex' => 7, 'description' => 'Bangladesh server ping finally stable — time to push leaderboard.', 'hashtags' => ['bangladesh', 'leaderboard', 'battleasia'], 'postType' => 'image', 'cover' => 13, 'media' => [13], 'totalViews' => 890, 'totalLikes' => 71, 'totalComments' => 11, 'daysAgo' => 4],
            ['marker' => 'POST-009', 'playerIndex' => 8, 'description' => 'Valorant warm-up before PUBG rooms. Aim feeling sharp today.', 'hashtags' => ['valorant', 'aim', 'gaming'], 'postType' => 'image', 'cover' => 12, 'media' => [12], 'totalViews' => 620, 'totalLikes' => 41, 'totalComments' => 7, 'daysAgo' => 4],
            ['marker' => 'POST-010', 'playerIndex' => 9, 'description' => 'Mobile Legends mythic rank push — support diff.', 'hashtags' => ['mobilelegends', 'mythic', 'support'], 'postType' => 'image', 'cover' => 11, 'media' => [11], 'totalViews' => 510, 'totalLikes' => 33, 'totalComments' => 5, 'daysAgo' => 5],
            ['marker' => 'POST-011', 'playerIndex' => 10, 'description' => 'Weekend tournament prep with the squad. Room ID drops soon.', 'hashtags' => ['tournament', 'weekend', 'battleasia'], 'postType' => 'gallery', 'cover' => 15, 'media' => [15, 16, 4], 'totalViews' => 1150, 'totalLikes' => 88, 'totalComments' => 16, 'daysAgo' => 5],
            ['marker' => 'POST-012', 'playerIndex' => 11, 'description' => 'First BAC coin win of the month. Who is joining the next paid match?', 'hashtags' => ['baccoins', 'win', 'battleasia'], 'postType' => 'image', 'cover' => 5, 'media' => [5], 'totalViews' => 970, 'totalLikes' => 64, 'totalComments' => 10, 'daysAgo' => 6],
            ['marker' => 'POST-013', 'playerIndex' => 0, 'description' => 'Erangel hot drop survival — third win this week.', 'hashtags' => ['erangel', 'pubgmobile', 'battleasia'], 'postType' => 'image', 'cover' => 0, 'media' => [0], 'totalViews' => 640, 'totalLikes' => 42, 'totalComments' => 6, 'daysAgo' => 0],
            ['marker' => 'POST-014', 'playerIndex' => 2, 'description' => 'Sanhok rotation meta — where are you landing?', 'hashtags' => ['sanhok', 'drops', 'battleasia'], 'postType' => 'image', 'cover' => 2, 'media' => [2], 'totalViews' => 520, 'totalLikes' => 35, 'totalComments' => 8, 'daysAgo' => 1],
            ['marker' => 'POST-015', 'playerIndex' => 4, 'description' => 'Solo vs Squad — which mode pays more BAC for you?', 'hashtags' => ['solo', 'squad', 'earn'], 'postType' => 'gallery', 'cover' => 15, 'media' => [15, 17, 16], 'totalViews' => 780, 'totalLikes' => 51, 'totalComments' => 12, 'daysAgo' => 2],
            ['marker' => 'POST-016', 'playerIndex' => 6, 'description' => 'Livik fast pace rooms — join link in bio.', 'hashtags' => ['livik', 'rooms', 'battleasia'], 'postType' => 'image', 'cover' => 3, 'media' => [3], 'totalViews' => 430, 'totalLikes' => 29, 'totalComments' => 4, 'daysAgo' => 3],
            ['marker' => 'POST-017', 'playerIndex' => 8, 'description' => 'Warehouse TDM ace — replay uploaded.', 'hashtags' => ['tdm', 'warehouse', 'clutch'], 'postType' => 'image', 'cover' => 8, 'media' => [8], 'totalViews' => 590, 'totalLikes' => 38, 'totalComments' => 7, 'daysAgo' => 4],
            ['marker' => 'POST-018', 'playerIndex' => 10, 'description' => 'Cross-game grind: PUBG rooms then MLBB ranked.', 'hashtags' => ['mlbb', 'pubgmobile', 'grind'], 'postType' => 'gallery', 'cover' => 12, 'media' => [12, 11, 14], 'totalViews' => 710, 'totalLikes' => 46, 'totalComments' => 9, 'daysAgo' => 5],
            ['marker' => 'POST-019', 'playerIndex' => 12, 'description' => 'Vikendi snowball fight turned into a win.', 'hashtags' => ['vikendi', 'winter', 'battleasia'], 'postType' => 'image', 'cover' => 4, 'media' => [4], 'totalViews' => 480, 'totalLikes' => 31, 'totalComments' => 5, 'daysAgo' => 6],
            ['marker' => 'POST-020', 'playerIndex' => 14, 'description' => 'Nusa island rush — shortest match of the night.', 'hashtags' => ['nusa', 'fastgame', 'battleasia'], 'postType' => 'image', 'cover' => 5, 'media' => [5], 'totalViews' => 550, 'totalLikes' => 36, 'totalComments' => 6, 'daysAgo' => 7],
        ];
    }

    /** @return array<int, array{marker:string, playerIndex:int, caption:string, imageIndex:int, hoursAgo:int}> */
    private static function stories(): array
    {
        return [
            ['marker' => 'STORY-001', 'playerIndex' => 0, 'caption' => 'Warm-up lobby — see you in Erangel', 'imageIndex' => 0, 'hoursAgo' => 2],
            ['marker' => 'STORY-002', 'playerIndex' => 1, 'caption' => 'Squad locked in for tonight', 'imageIndex' => 9, 'hoursAgo' => 3],
            ['marker' => 'STORY-003', 'playerIndex' => 2, 'caption' => 'Rank push starts now', 'imageIndex' => 1, 'hoursAgo' => 4],
            ['marker' => 'STORY-004', 'playerIndex' => 3, 'caption' => 'Miramar drops only', 'imageIndex' => 14, 'hoursAgo' => 5],
            ['marker' => 'STORY-005', 'playerIndex' => 4, 'caption' => 'TDM warehouse grind', 'imageIndex' => 17, 'hoursAgo' => 6],
            ['marker' => 'STORY-006', 'playerIndex' => 5, 'caption' => 'Scrim night with the boys', 'imageIndex' => 10, 'hoursAgo' => 7],
            ['marker' => 'STORY-007', 'playerIndex' => 6, 'caption' => 'New loadout who dis?', 'imageIndex' => 2, 'hoursAgo' => 8],
            ['marker' => 'STORY-008', 'playerIndex' => 7, 'caption' => 'Climbing leaderboard tonight', 'imageIndex' => 13, 'hoursAgo' => 9],
            ['marker' => 'STORY-009', 'playerIndex' => 8, 'caption' => 'Aim training before rooms', 'imageIndex' => 12, 'hoursAgo' => 10],
            ['marker' => 'STORY-010', 'playerIndex' => 9, 'caption' => 'MLBB mythic queue', 'imageIndex' => 11, 'hoursAgo' => 11],
            ['marker' => 'STORY-011', 'playerIndex' => 10, 'caption' => 'Tournament day energy', 'imageIndex' => 15, 'hoursAgo' => 12],
            ['marker' => 'STORY-012', 'playerIndex' => 11, 'caption' => 'BAC coin win streak', 'imageIndex' => 5, 'hoursAgo' => 13],
            ['marker' => 'STORY-013', 'playerIndex' => 12, 'caption' => 'Late night custom rooms', 'imageIndex' => 6, 'hoursAgo' => 14],
            ['marker' => 'STORY-014', 'playerIndex' => 13, 'caption' => 'Duo queue only tonight', 'imageIndex' => 16, 'hoursAgo' => 15],
            ['marker' => 'STORY-015', 'playerIndex' => 14, 'caption' => 'Final circle clutch incoming', 'imageIndex' => 8, 'hoursAgo' => 16],
        ];
    }

    /** @return array<int, array{marker:string, playerIndex:int, caption:string, musicTitle:string, videoIndex:int, totalViews:int, totalLikes:int, daysAgo:int}> */
    private static function reels(): array
    {
        return [
            ['marker' => 'REEL-001', 'playerIndex' => 0, 'caption' => "Ace clip from yesterday's room #pubgmobile", 'musicTitle' => 'Battle Beat — ShadowHunter', 'videoIndex' => 0, 'totalViews' => 2400, 'totalLikes' => 186, 'daysAgo' => 0],
            ['marker' => 'REEL-002', 'playerIndex' => 1, 'caption' => 'Squad wipe montage #squad #battleasia', 'musicTitle' => 'Dragon Fire', 'videoIndex' => 1, 'totalViews' => 1820, 'totalLikes' => 142, 'daysAgo' => 1],
            ['marker' => 'REEL-003', 'playerIndex' => 2, 'caption' => 'Rank push highlights — Diamond soon', 'musicTitle' => 'PUBG King Anthem', 'videoIndex' => 2, 'totalViews' => 1560, 'totalLikes' => 119, 'daysAgo' => 1],
            ['marker' => 'REEL-004', 'playerIndex' => 3, 'caption' => 'Ninja movement only', 'musicTitle' => 'Stealth Run', 'videoIndex' => 3, 'totalViews' => 980, 'totalLikes' => 77, 'daysAgo' => 2],
            ['marker' => 'REEL-005', 'playerIndex' => 4, 'caption' => 'Long-range one taps compilation', 'musicTitle' => 'Scope Down', 'videoIndex' => 4, 'totalViews' => 870, 'totalLikes' => 68, 'daysAgo' => 2],
            ['marker' => 'REEL-006', 'playerIndex' => 5, 'caption' => 'Bangla squad comms gone wrong', 'musicTitle' => 'Desi Drop', 'videoIndex' => 5, 'totalViews' => 1340, 'totalLikes' => 101, 'daysAgo' => 3],
            ['marker' => 'REEL-007', 'playerIndex' => 6, 'caption' => 'Loadout tour 2026', 'musicTitle' => 'Meta Shift', 'videoIndex' => 6, 'totalViews' => 720, 'totalLikes' => 54, 'daysAgo' => 3],
            ['marker' => 'REEL-008', 'playerIndex' => 7, 'caption' => 'Asia server domination', 'musicTitle' => 'Champion Loop', 'videoIndex' => 7, 'totalViews' => 1090, 'totalLikes' => 92, 'daysAgo' => 4],
        ];
    }

    public function run(): void
    {
        $players = $this->demoPlayers();
        if (count($players) < 2) {
            $this->command?->warn('SocialDemoSeeder: demo players missing — run DemoPlayersSeeder first.');

            return;
        }

        $category = FeedCategory::updateOrCreate(['slug' => 'community'], ['name' => 'Community', 'icon' => 'users']);

        $feeds = $this->seedPosts($players, (int) $category->id);
        $comments = $this->seedComments($players, $feeds);
        $likes = $this->seedLikes($players, $feeds);
        $stories = $this->seedStories($players);
        $reels = $this->seedReels($players);
        $follows = $this->seedFollows($players);

        $this->command?->info(sprintf(
            'SocialDemoSeeder: %d posts, %d comments, %d likes, %d stories, %d reels upserted; %d follow links total between demo players.',
            count($feeds), $comments, $likes, $stories, $reels, $follows
        ));
    }

    /** @return array<int, User> indexed 0..23 (same order as DemoPlayersSeeder) */
    private function demoPlayers(): array
    {
        $rows = User::where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->get()->keyBy('email');
        $players = [];
        $i = 0;
        for ($n = 1; $n <= 99; $n++) {
            $email = sprintf('demo-player-%02d@%s', $n, DemoPlayersSeeder::EMAIL_DOMAIN);
            if (! isset($rows[$email])) {
                break;
            }
            $players[$i++] = $rows[$email];
        }

        return $players;
    }

    private function player(array $players, int $index): User
    {
        return $players[$index % count($players)];
    }

    private function gameTag(array $hashtags): string
    {
        foreach ($hashtags as $tag) {
            if (isset(self::GAME_TAGS[$tag])) {
                return self::GAME_TAGS[$tag];
            }
        }

        return '';
    }

    /**
     * @param array<int, User> $players
     * @return array<string, Feed> keyed by marker
     */
    private function seedPosts(array $players, int $categoryId): array
    {
        $feeds = [];
        foreach (self::posts() as $post) {
            $author = $this->player($players, $post['playerIndex']);
            $media = array_map(fn (int $i) => self::POST_IMAGES[$i % count(self::POST_IMAGES)], $post['media']);
            $cover = self::POST_IMAGES[$post['cover'] % count(self::POST_IMAGES)];
            $hashtags = array_values(array_unique(array_map(fn ($t) => strtolower(ltrim($t, '#')), $post['hashtags'])));
            // Back-dated and spread through the day so posts with the same daysAgo don't share a timestamp.
            $createdAt = Carbon::now()->subDays($post['daysAgo'])->subMinutes(37 * (int) substr($post['marker'], -2));
            $title = mb_strlen($post['description']) > 90 ? mb_substr($post['description'], 0, 87).'...' : $post['description'];

            $feed = Feed::updateOrCreate(
                ['author_id' => $author->id, 'description' => $post['description']],
                [
                    'author_name' => $author->username,
                    'author_avatar' => $author->avatar ?? '',
                    'category_id' => $categoryId,
                    'title' => $title,
                    'cover_url' => $cover,
                    'post_type' => $post['postType'],
                    'media_urls' => $media,
                    'hashtags' => $hashtags,
                    'game_tag' => $this->gameTag($hashtags),
                    'visibility' => 'public',
                    'status' => 'published',
                    'premium_only' => false,
                    'total_views' => $post['totalViews'],
                    'total_likes' => $post['totalLikes'],
                    'total_shares' => intdiv($post['totalLikes'], 8),
                    'pinned_at' => in_array($post['marker'], self::PINNED, true) ? $createdAt : null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]
            );
            $feeds[$post['marker']] = $feed;
        }

        return $feeds;
    }

    /**
     * 2–4 comments per post from other demo players. Demo-player comments on
     * demo posts are wiped and re-inserted, then total_comments is set to the
     * real row count so the counter and the comment list stay in sync.
     *
     * @param array<int, User> $players
     * @param array<string, Feed> $feeds
     */
    private function seedComments(array $players, array $feeds): int
    {
        $playerIds = array_map(fn (User $u) => $u->id, $players);
        $feedIds = array_map(fn (Feed $f) => $f->id, $feeds);
        FeedComment::whereIn('feed_id', $feedIds)->whereIn('user_id', $playerIds)->delete();

        $created = 0;
        $pool = count(self::COMMENT_POOL);
        $n = count($players);
        foreach (array_values($feeds) as $k => $feed) {
            $count = 2 + ($k % 3); // 2..4
            for ($c = 0; $c < $count; $c++) {
                $commenter = $this->player($players, $k * 5 + $c * 7 + 1);
                if ((int) $commenter->id === (int) $feed->author_id) {
                    $commenter = $this->player($players, $k * 5 + $c * 7 + 2);
                }
                $at = $feed->created_at->copy()->addMinutes(12 + $c * 41 + ($k % 7) * 9);
                FeedComment::create([
                    'feed_id' => $feed->id,
                    'user_id' => $commenter->id,
                    'body' => self::COMMENT_POOL[($k * 3 + $c * 5) % $pool],
                    'parent_id' => null,
                    'likes' => ($k + $c) % 6,
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
                $created++;
            }
            Feed::whereKey($feed->id)->update(['total_comments' => FeedComment::where('feed_id', $feed->id)->count()]);
        }

        return $created;
    }

    /**
     * Real feed_likes rows from demo players (up to min(totalLikes, players-1) per
     * post); the total_likes counter keeps the larger demo number from the seed.
     *
     * @param array<int, User> $players
     * @param array<string, Feed> $feeds
     */
    private function seedLikes(array $players, array $feeds): int
    {
        $playerIds = array_map(fn (User $u) => $u->id, $players);
        $feedIds = array_map(fn (Feed $f) => $f->id, $feeds);
        FeedLike::whereIn('feed_id', $feedIds)->whereIn('user_id', $playerIds)->delete();

        $created = 0;
        $n = count($players);
        foreach (array_values($feeds) as $k => $feed) {
            $want = min((int) $feed->total_likes, $n - 1, 4 + (($k * 5) % 13)); // 4..16 rows per post
            $rows = [];
            for ($i = 0; $i < $n && count($rows) < $want; $i++) {
                $liker = $this->player($players, $k * 3 + $i);
                if ((int) $liker->id === (int) $feed->author_id) {
                    continue;
                }
                $rows[$liker->id] = [
                    'feed_id' => $feed->id,
                    'user_id' => $liker->id,
                    'created_at' => $feed->created_at->copy()->addMinutes(5 + $i * 23),
                    'updated_at' => $feed->created_at->copy()->addMinutes(5 + $i * 23),
                ];
            }
            if ($rows) {
                FeedLike::insert(array_values($rows));
                $created += count($rows);
            }
            // Never let the counter drop below the real rows.
            if ((int) $feed->total_likes < count($rows)) {
                Feed::whereKey($feed->id)->update(['total_likes' => count($rows)]);
            }
        }

        return $created;
    }

    /** @param array<int, User> $players */
    private function seedStories(array $players): int
    {
        $count = 0;
        foreach (self::stories() as $story) {
            $owner = $this->player($players, $story['playerIndex']);
            $mediaUrl = self::POST_IMAGES[$story['imageIndex'] % count(self::POST_IMAGES)];
            $createdAt = Carbon::now()->subHours($story['hoursAgo']);

            Story::updateOrCreate(
                ['user_id' => $owner->id, 'media_url' => $mediaUrl, 'caption' => $story['caption']],
                [
                    'media_type' => 'image',
                    'overlay_text' => '',
                    'stickers' => [],
                    'poll' => null,
                    'reactions' => [],
                    'viewers' => [],
                    'total_views' => 20 + $story['playerIndex'] * 7,
                    'expires_at' => Carbon::now()->addDays(7), // refreshed on every run so the strip never empties
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]
            );
            $count++;
        }

        return $count;
    }

    /** @param array<int, User> $players */
    private function seedReels(array $players): int
    {
        $count = 0;
        foreach (self::reels() as $reel) {
            $owner = $this->player($players, $reel['playerIndex']);
            $videoUrl = self::DEMO_REEL_VIDEOS[$reel['videoIndex'] % count(self::DEMO_REEL_VIDEOS)];
            $createdAt = Carbon::now()->subDays($reel['daysAgo'])->subMinutes(53 * (int) substr($reel['marker'], -2));

            Reel::updateOrCreate(
                ['user_id' => $owner->id, 'video_url' => $videoUrl, 'caption' => $reel['caption']],
                [
                    'music_title' => $reel['musicTitle'],
                    'status' => 'published',
                    'total_views' => $reel['totalViews'],
                    'total_likes' => $reel['totalLikes'],
                    'total_comments' => intdiv($reel['totalLikes'], 12),
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * Each demo player follows 3–6 others (deterministic offsets), so follower
     * counts and the "suggested follows" rail are populated.
     *
     * @param array<int, User> $players
     * @return int total follow links between demo players after this run
     */
    private function seedFollows(array $players): int
    {
        $n = count($players);
        foreach ($players as $i => $follower) {
            $offsets = [1, 3, 7];
            if ($i % 2 === 0) {
                $offsets[] = 5;
            }
            if ($i % 3 === 0) {
                $offsets[] = 11;
            }
            if ($i % 4 === 1) {
                $offsets[] = 13;
            }
            foreach ($offsets as $off) {
                $target = $players[($i + $off) % $n];
                if ((int) $target->id === (int) $follower->id) {
                    continue;
                }
                Follow::firstOrCreate(['follower_id' => $follower->id, 'following_id' => $target->id]);
            }
        }

        $ids = array_map(fn (User $u) => $u->id, $players);

        return Follow::whereIn('follower_id', $ids)->whereIn('following_id', $ids)->count();
    }
}
