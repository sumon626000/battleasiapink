<?php

namespace App\Console\Commands;

use Database\Seeders\M20CommandCenterDemoSeeder;
use Illuminate\Console\Command;

/** Module 20: delete ONLY demo fraud cases/holds/scores and the demo players' activity days. */
class M20DemoClean extends Command
{
    protected $signature = 'ba:m20-demo-clean';

    protected $description = 'Delete Module 20 demo fraud cases, demo holds, demo risk scores and demo activity days';

    public function handle(): int
    {
        $this->info('M20 demo cleaned: '.json_encode(M20CommandCenterDemoSeeder::clean()));

        return self::SUCCESS;
    }
}
