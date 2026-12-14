<?php

namespace App\Console\Commands;

use Database\Seeders\M01TournamentDemoSeeder;
use Illuminate\Console\Command;

/** Module 01: delete ONLY the demo rows created by M01TournamentDemoSeeder (is_demo / DEMO-M01-* room ids). */
class M01DemoClean extends Command
{
    protected $signature = 'ba:m01-demo-clean';

    protected $description = 'Delete Module 01 demo identities, proofs, disputes and DEMO-M01 matches';

    public function handle(): int
    {
        $n = M01TournamentDemoSeeder::clean();
        $this->info('M01 demo cleaned: '.json_encode($n));

        return self::SUCCESS;
    }
}
