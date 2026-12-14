<?php

namespace App\Console\Commands;

use App\Support\M19\Alerts;
use App\Support\M19\Health;
use Illuminate\Console\Command;

/** Module 19: run health checks, store a snapshot (uptime history) and raise/resolve alerts. Scheduled every 5 minutes. */
class M19HealthCheck extends Command
{
    protected $signature = 'ba:health-check {--no-notify : Evaluate alerts without sending notifications} {--json : Print the full report}';

    protected $description = 'Run system health checks, record a snapshot and notify admins about problems (with cooldown)';

    public function handle(): int
    {
        Health::forget();
        $report = Health::run(true);
        Alerts::snapshot($report);
        $res = Alerts::evaluate($report, ! $this->option('no-notify'));
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
        foreach ($report['checks'] as $c) {
            $this->line(sprintf('%-5s %-22s %s', strtoupper($c['status']), $c['key'], $c['value']));
        }
        $this->info(sprintf('health: %s · alerts opened=%d notified=%d resolved=%d', $report['status'], $res['opened'], $res['notified'], $res['resolved']));

        return self::SUCCESS;
    }
}
