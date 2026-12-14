<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Module 20 — global demo seeder. Builds one coherent demo world by calling every module's demo seeder in dependency
 * order (players → matches → module data → command-center layer). Wave-3+ modules are picked up automatically when
 * they ship a `database/seeders/M<NN>*DemoSeeder.php`.
 *
 * Safety: runs ONLY with SEED_DEMO=true, refuses APP_ENV=production unless --force-staging (+ confirmation), and every
 * module seeder flags its rows (is_demo / DEMO- keys / @battleasia.demo players) and moves no real money.
 *
 *   SEED_DEMO=true php artisan ba:demo-seed            # seed / refresh (idempotent)
 *   SEED_DEMO=true php artisan ba:demo-seed --fresh    # demo-clean first, then seed (reset)
 *   SEED_DEMO=true php artisan ba:demo-seed --only=M07,M20
 */
class DemoSeed extends Command
{
    protected $signature = 'ba:demo-seed
        {--fresh : Run ba:demo-clean first (reset the demo world)}
        {--only= : Comma list of steps to run (e.g. core,M03,M20)}
        {--force-staging : Allow on APP_ENV=production (a staging box misconfigured as production) — still needs SEED_DEMO=true}
        {--yes : Do not ask for confirmation}';

    protected $description = 'Module 20: seed demo data for every module (SEED_DEMO=true only; never in production)';

    /** step key => [seeder class, label]. Order matters (dependencies first). */
    public const STEPS = [
        'core-players' => ['Database\\Seeders\\DemoPlayersSeeder', 'Demo players + completed matches'],
        'core-social' => ['Database\\Seeders\\SocialDemoSeeder', 'Feed posts, stories, reels, follows'],
        'core-matches' => ['Database\\Seeders\\MatchesDemoSeeder', 'Upcoming + live sample matches'],
        'M01' => ['Database\\Seeders\\M01TournamentDemoSeeder', 'Tournaments: identities, proofs, disputes'],
        'M04' => ['Database\\Seeders\\M04XpDemoSeeder', 'XP histories'],
        'M16' => ['Database\\Seeders\\M16DemoSeeder', 'Account security: sessions, logins, events'],
        'M03' => ['Database\\Seeders\\M03MissionsDemoSeeder', 'Missions, claims, spins'],
        'M06' => ['Database\\Seeders\\M06WalletDemoSeeder', 'Wallet history (no money moves)'],
        'M07' => ['Database\\Seeders\\M07LfgDemoSeeder', 'Squads + LFG posts'],
        'M08' => ['Database\\Seeders\\M08NoticesSeeder', 'Notices'],
        'M10' => ['Database\\Seeders\\M10ReferralDemoSeeder', 'Referral journeys + rewards (display only)'],
        'M12' => ['Database\\Seeders\\M12CoversDemoSeeder', 'Profile covers catalog + ownership'],
        'M18' => ['Database\\Seeders\\M18SupportDemoSeeder', 'Support tickets + disputes'],
        // auto-discovered Wave-3 seeders are inserted here (M11, M13, M17, M19, …)
        'M20' => ['Database\\Seeders\\M20CommandCenterDemoSeeder', 'Analytics activity + fraud cases'],
    ];

    public static function enabled(): bool
    {
        return filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN);
    }

    /** Known steps + discovered `M<NN>*DemoSeeder` classes not listed yet, in module order before M20. */
    public static function plan(): array
    {
        $steps = self::STEPS;
        $known = array_map(fn ($s) => $s[0], $steps);
        $extra = [];
        foreach (glob(database_path('seeders/M*DemoSeeder.php')) ?: [] as $file) {
            $cls = 'Database\\Seeders\\'.basename($file, '.php');
            if (in_array($cls, $known, true) || ! preg_match('/^M(\d{2})/', basename($file), $m)) {
                continue;
            }
            $extra['M'.$m[1].':'.basename($file, '.php')] = [$cls, 'Auto-discovered module demo seeder'];
        }
        ksort($extra);
        $m20 = $steps['M20'];
        unset($steps['M20']);

        return $steps + $extra + ['M20' => $m20];
    }

    public function handle(): int
    {
        if (! self::enabled()) {
            $this->error('Refusing: set SEED_DEMO=true to seed demo data.');

            return self::FAILURE;
        }
        if (app()->environment('production')) {
            if (! $this->option('force-staging')) {
                $this->error('Refusing: APP_ENV=production. Demo data must never be mixed with production. Use a staging database (or --force-staging on a staging box).');

                return self::FAILURE;
            }
            $this->warn('APP_ENV=production with --force-staging: make sure this is NOT the live database ('.config('database.connections.'.config('database.default').'.database').').');
            if (! $this->option('yes') && ! $this->confirm('Seed demo data into this database?')) {
                return self::FAILURE;
            }
        }
        if ($this->option('fresh')) {
            $this->call('ba:demo-clean', ['--yes' => true] + ($this->option('force-staging') ? ['--force-staging' => true] : []));
        }
        $only = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));
        $failed = 0;
        $start = microtime(true);
        foreach (self::plan() as $key => [$class, $label]) {
            $want = in_array($key, $only, true) || in_array(explode(':', $key)[0], $only, true) || (str_starts_with($key, 'core-') && in_array('core', $only, true));
            if ($only && ! $want) {
                continue;
            }
            if (! class_exists($class)) {
                $this->line("<comment>skip</comment>  {$key} ({$class} not installed)");
                continue;
            }
            $t = microtime(true);
            $this->line("<info>seed</info>  {$key} — {$label}");
            try {
                $this->call('db:seed', ['--class' => $class, '--force' => true]) === 0
                    ? $this->line(sprintf('      done in %.1fs', microtime(true) - $t))
                    : throw new \RuntimeException('seeder exited non-zero');
            } catch (Throwable $e) {
                $failed++;
                $this->error("      failed: {$e->getMessage()}");
            }
        }
        foreach (['m20:cc:demo', 'm20:cc:real', 'm20:an:options'] as $k) {
            Cache::forget($k);
        }
        $this->info(sprintf('Demo world ready in %.1fs (%d step(s) failed). Remove it with: php artisan ba:demo-clean', microtime(true) - $start, $failed));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
