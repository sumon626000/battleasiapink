<?php

namespace Database\Seeders;

use App\Models\AppSettings;
use App\Models\GameMatch;
use App\Models\Notice;
use App\Support\LegacySiteNotice;
use Illuminate\Database\Seeder;

/**
 * Module 08 seeder.
 * Always: migrates the legacy single site-notice popup (app_settings.siteNotice) into the notices table (idempotent).
 * Only with SEED_DEMO=true: a few demo notices of each display mode (is_demo = true, title prefix "DEMO-" free).
 * Cleanup: `php artisan ba:notices-demo-cleanup` deletes ONLY is_demo rows (+ their user states).
 */
class M08NoticesSeeder extends Seeder
{
    public function run(): void
    {
        $legacy = (array) AppSettings::get('siteNotice', []);
        if ($legacy) {
            LegacySiteNotice::sync($legacy + ['version' => 1]);
            $this->command?->info('Legacy site notice mirrored into notices (key site_notice:v'.max(1, (int) ($legacy['version'] ?? 1)).').');
        }

        $seedDemo = filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN);
        if (! $seedDemo) {
            $this->command?->info('M08 demo notices skipped (set SEED_DEMO=true).');

            return;
        }

        $match = GameMatch::whereIn('status', ['active', 'start'])->orderBy('id')->first() ?? GameMatch::orderByDesc('id')->first();
        $demo = [
            ['legacy_key' => 'demo:m08:banner-maintenance', 'title' => 'Scheduled maintenance tonight 02:00–02:30 (BST)',
                'body' => 'Wallet top-ups pause for **30 minutes**. Matches already in progress are not affected.',
                'display_mode' => 'banner', 'type' => 'warning', 'colour' => 'amber', 'icon' => 'wrench', 'audience' => 'all',
                'priority' => 80, 'frequency' => 'until_dismissed', 'dismissible' => true,
                'action_label' => 'Status page', 'action_url' => '/support'],
            ['legacy_key' => 'demo:m08:banner-weekend', 'title' => 'Weekend Cup: double XP on every squad match',
                'body' => 'Join any squad room Fri–Sun and earn 2× XP.',
                'display_mode' => 'banner', 'type' => 'promo', 'colour' => 'violet', 'icon' => 'sparkles', 'audience' => 'logged_in',
                'priority' => 40, 'frequency' => 'every_hours', 'frequency_hours' => 12, 'dismissible' => true,
                'action_label' => 'Find a match', 'action_url' => '/user/play', 'expire_at' => now()->addDays(14)],
            ['legacy_key' => 'demo:m08:modal-welcome', 'title' => 'Welcome to the new BattleAsia',
                'body' => "Fresh look, faster rooms and a new **notice center**.\n\n- Banners for live updates\n- Modals for important news\n- Your inbox keeps everything you missed",
                'display_mode' => 'modal', 'type' => 'info', 'colour' => 'violet', 'icon' => 'megaphone', 'audience' => 'all',
                'priority' => 60, 'frequency' => 'once', 'dismissible' => true, 'action_label' => 'Explore', 'action_url' => '/user/play'],
            ['legacy_key' => 'demo:m08:modal-premium', 'title' => 'Premium perk unlocked: priority room slots',
                'body' => 'As a premium player you now get first pick of room slots 10 minutes before public entry.',
                'display_mode' => 'modal', 'type' => 'success', 'colour' => 'green', 'icon' => 'trophy', 'audience' => 'tier',
                'criteria' => ['tiers' => ['premium']], 'priority' => 30, 'frequency' => 'until_dismissed', 'dismissible' => true],
            ['legacy_key' => 'demo:m08:inbox-rules', 'title' => 'Fair-play rules updated',
                'body' => 'We clarified emulator and teaming rules. Read the [full rules](/user/play) before your next match.',
                'display_mode' => 'inbox', 'type' => 'info', 'colour' => 'blue', 'icon' => 'shield', 'audience' => 'logged_in',
                'priority' => 10, 'frequency' => 'once', 'dismissible' => true],
            ['legacy_key' => 'demo:m08:inbox-shop', 'title' => 'New skins in the BAC shop',
                'body' => 'Fresh bundles just dropped — limited stock.', 'display_mode' => 'inbox', 'type' => 'promo', 'colour' => 'pink',
                'icon' => 'gift', 'audience' => 'all', 'criteria' => ['placements' => ['shop', 'shell']], 'priority' => 5, 'frequency' => 'once',
                'dismissible' => true, 'action_label' => 'Open shop', 'action_url' => '/user/shop'],
        ];
        if ($match) {
            $demo[] = ['legacy_key' => 'demo:m08:inbox-match', 'title' => 'Room details for '.($match->match_name ?: 'your match').' are ready',
                'body' => 'Open the match room 10 minutes before start to copy the room ID and password.', 'display_mode' => 'inbox',
                'type' => 'success', 'colour' => 'green', 'icon' => 'gamepad', 'audience' => 'match', 'criteria' => ['match_ids' => [$match->id]],
                'priority' => 20, 'frequency' => 'once', 'dismissible' => true];
        }

        foreach ($demo as $row) {
            $n = Notice::firstOrNew(['legacy_key' => $row['legacy_key']]);
            $n->fill($row + ['active' => true, 'is_demo' => true, 'criteria' => $row['criteria'] ?? null]);
            $n->is_demo = true;
            $n->save();
        }
        $this->command?->info('M08 demo notices seeded: '.count($demo));
    }
}
