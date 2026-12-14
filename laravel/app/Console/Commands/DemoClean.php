<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Module 20 — global demo cleanup. Calls every module's demo cleanup (reverse dependency order; Wave-3+ `ba:*demo-clean*`
 * commands are discovered automatically), then removes the core demo layer: DEMO- matches without real participants and
 * the demo players' feed/social content. With --players the demo player accounts themselves are deleted (skipped for any
 * demo account that has ledger rows). Only demo rows are touched; real users, balances and ledger are never changed.
 */
class DemoClean extends Command
{
    protected $signature = 'ba:demo-clean
        {--players : Also delete the demo player accounts (@battleasia.demo) when they have no ledger rows}
        {--dry-run : Only list what would run}
        {--force-staging : Allow on APP_ENV=production}
        {--yes : Do not ask for confirmation}';

    protected $description = 'Module 20: remove demo data from every module (demo rows only)';

    /** command => extra options. Reverse of the seeding order. */
    public const STEPS = [
        'ba:m20-demo-clean' => [],
        // auto-discovered Wave-3 cleanups run here
        'ba:m18-demo-clean' => [],
        'ba:covers-demo-clean' => [],
        'ba:referral-demo-clean' => [],
        'ba:notices-demo-cleanup' => [],
        'ba:m07-demo-clean' => [],
        'ba:m06-demo-cleanup' => [],
        'ba:m03-demo-clean' => ['--force' => true],
        'ba:m16-demo-cleanup' => [],
        'ba:xp-backfill' => ['--demo-clean' => true],
        'ba:m01-demo-clean' => [],
    ];

    public static function plan(): array
    {
        $all = array_keys(Artisan::all());
        $extra = [];
        foreach ($all as $name) {
            if (preg_match('/^ba:.*demo-clean(up)?$/', $name) && ! isset(self::STEPS[$name]) && $name !== 'ba:demo-clean') {
                $def = Artisan::all()[$name]->getDefinition();
                $extra[$name] = array_filter(['--force' => $def->hasOption('force') ? true : null, '--yes' => $def->hasOption('yes') ? true : null]);
            }
        }
        ksort($extra);
        $first = ['ba:m20-demo-clean' => []];

        return $first + $extra + array_diff_key(self::STEPS, $first);
    }

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force-staging')) {
            $this->error('Refusing on APP_ENV=production without --force-staging (cleanup only deletes demo rows, but production must never have them — investigate first).');

            return self::FAILURE;
        }
        $plan = self::plan();
        if ($this->option('dry-run')) {
            foreach ($plan as $cmd => $opts) {
                $this->line($cmd.' '.implode(' ', array_keys($opts)));
            }
            $this->line('core: DEMO- matches without real players, demo players\' social content'.($this->option('players') ? ', demo player accounts' : ''));

            return self::SUCCESS;
        }
        if (! $this->option('yes') && $this->input->isInteractive() && ! $this->confirm('Delete demo data from every module?', true)) {
            return self::FAILURE;
        }
        $all = Artisan::all();
        $failed = 0;
        foreach ($plan as $cmd => $opts) {
            if (! isset($all[$cmd])) {
                $this->line("<comment>skip</comment>  {$cmd} (not installed)");
                continue;
            }
            $this->line("<info>clean</info> {$cmd}");
            try {
                if ($this->call($cmd, $opts) !== 0) {
                    $failed++;
                }
            } catch (Throwable $e) {
                $failed++;
                $this->error('      failed: '.$e->getMessage());
            }
        }
        $this->info('core: '.json_encode(self::cleanCore((bool) $this->option('players'))));
        foreach (['m20:cc:demo', 'm20:cc:real', 'm20:an:options'] as $k) {
            Cache::forget($k);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Core demo layer (no module owns it): DEMO- matches, social content, optionally the demo players. */
    public static function cleanCore(bool $players): array
    {
        $demo = DB::table('users')->where('email', 'like', '%@battleasia.demo')->pluck('id');
        $out = ['matches' => 0, 'matches_kept' => 0];
        foreach (DB::table('matches')->where('room_id', 'like', 'DEMO-%')->pluck('id') as $mid) {
            $real = DB::table('match_participants')->where('match_id', $mid)->whereNotIn('user_id', $demo)->exists();
            if ($real) {
                $out['matches_kept']++; // a real player joined: keep the match and its history

                continue;
            }
            DB::transaction(function () use ($mid) {
                DB::table('match_participants')->where('match_id', $mid)->delete();
                DB::table('match_chat_messages')->where('match_id', $mid)->delete();
                DB::table('matches')->where('id', $mid)->delete();
            });
            $out['matches']++;
        }
        if ($demo->isEmpty()) {
            return $out;
        }
        $feedIds = DB::table('feeds')->whereIn('author_id', $demo)->pluck('id');
        $out['feed_comments'] = DB::table('feed_comments')->where(fn ($w) => $w->whereIn('feed_id', $feedIds)->orWhereIn('user_id', $demo))->delete();
        $out['feed_likes'] = DB::table('feed_likes')->where(fn ($w) => $w->whereIn('feed_id', $feedIds)->orWhereIn('user_id', $demo))->delete();
        $out['saved_posts'] = DB::table('saved_posts')->where(fn ($w) => $w->whereIn('feed_id', $feedIds)->orWhereIn('user_id', $demo))->delete();
        $out['feeds'] = DB::table('feeds')->whereIn('id', $feedIds)->delete();
        $out['story_highlights'] = DB::table('story_highlights')->whereIn('user_id', $demo)->delete();
        $out['stories'] = DB::table('stories')->whereIn('user_id', $demo)->delete();
        $out['reels'] = DB::table('reels')->whereIn('user_id', $demo)->delete();
        $out['follows'] = DB::table('follows')->where(fn ($w) => $w->whereIn('follower_id', $demo)->orWhereIn('following_id', $demo))->delete();

        if ($players) {
            $withLedger = DB::table('ledger_entries')->whereIn('user_id', $demo)->distinct()->pluck('user_id');
            $del = $demo->diff($withLedger)->values();
            $out['players_kept_ledger'] = $withLedger->count();
            $out['notifications'] = DB::table('notifications')->whereIn('recipient_id', $del)->delete();
            foreach (['user_levels', 'user_engagement_state', 'analytics_user_days', 'fraud_risk_scores', 'balance_histories', 'match_participants'] as $t) {
                try {
                    $out[$t] = DB::table($t)->whereIn('user_id', $del)->delete();
                } catch (Throwable) {
                    // table may not exist in older installs
                }
            }
            $out['players'] = DB::table('users')->whereIn('id', $del)->where('email', 'like', '%@battleasia.demo')->delete();
        }

        return $out;
    }
}
