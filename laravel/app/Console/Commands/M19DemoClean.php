<?php

namespace App\Console\Commands;

use App\Support\M19\Maintenance;
use Database\Seeders\M19SystemDemoSeeder;
use Illuminate\Console\Command;

/** Module 19 — removes only is_demo rows from the System tables (no files are touched; demo rows have none). */
class M19DemoClean extends Command
{
    protected $signature = 'ba:m19-demo-clean';

    protected $description = 'Module 19: delete demo health/backup/maintenance/release history (is_demo rows only)';

    public function handle(): int
    {
        foreach (M19SystemDemoSeeder::clean() as $table => $n) {
            $this->line(str_pad($table, 26).' '.$n.' demo rows removed');
        }
        Maintenance::forget();

        return self::SUCCESS;
    }
}
