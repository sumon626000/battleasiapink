<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Production-safe bootstrap for a fresh database.
 *
 * `php artisan db:seed --force` runs everything a usable site needs:
 * admin user, roles, games, shop packages, app settings, engagement content and
 * (disabled) payment channels. All seeders are idempotent (updateOrCreate) so the
 * command can be re-run after every deploy.
 *
 * Demo content (feed posts, sample matches) is only seeded when SEED_DEMO=true.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedAdminUser();

        $this->call([
            RolesSeeder::class,
            GamesSeeder::class,
            ShopSeeder::class,
            AppSettingsSeeder::class,
            EngagementSeeder::class,
            WalletSeeder::class,
        ]);

        // getenv() fallback: env() returns the default once config is cached in production.
        $seedDemo = filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN);

        if ($seedDemo) {
            $this->command?->warn('SEED_DEMO=true: seeding demo feed posts, demo players (with completed matches), social content and sample matches.');
            $this->call([
                FeedSeeder::class,
                DemoPlayersSeeder::class,
                SocialDemoSeeder::class, // needs the demo players as authors
                MatchesDemoSeeder::class,
                M04XpDemoSeeder::class, // M04: demo XP histories (needs demo players)
                M03MissionsDemoSeeder::class, // M03/M05: demo missions, claims in every state, spin history (needs demo players)
                M12CoversDemoSeeder::class, // M12: procedural cover catalog + demo ownership/uploads (needs demo players)
                M10ReferralDemoSeeder::class, // M10: referral journeys/rewards (display-only), campaign, ambassador (needs demo players)
            ]);
        } else {
            $this->command?->info('Demo content skipped (set SEED_DEMO=true to seed sample matches/posts).');
        }
    }

    private function seedAdminUser(): void
    {
        $admin = config('battleasia.admin');

        User::updateOrCreate(
            ['email' => strtolower($admin['email'])],
            [
                'username' => $admin['username'],
                'password' => Hash::make($admin['password']),
                'status' => true,
                'email_verified' => true,
                'balance' => 0,
                'role_type' => 'admin',
                'role_name' => 'Admin',
                'role_permissions' => [],
                'referral_code' => 'ADMIN0',
                'privacy' => [
                    'profile' => 'public',
                    'hideActivity' => false,
                    'hideOnline' => false,
                    'hideStats' => false,
                    'hideStories' => false,
                    'hideFollowers' => false,
                ],
            ]
        );
    }
}
