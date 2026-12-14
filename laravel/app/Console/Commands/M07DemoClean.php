<?php

namespace App\Console\Commands;

use Database\Seeders\M07LfgDemoSeeder;
use Illuminate\Console\Command;

/** Module 07: delete ONLY the demo Squad Finder rows (is_demo posts, applications, invites, squads + their chat). */
class M07DemoClean extends Command
{
    protected $signature = 'ba:m07-demo-clean';

    protected $description = 'Delete Module 07 demo LFG posts, applications, invites and demo squads';

    public function handle(): int
    {
        $this->info('M07 demo cleaned: '.json_encode(M07LfgDemoSeeder::clean()));

        return self::SUCCESS;
    }
}
