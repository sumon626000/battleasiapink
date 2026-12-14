<?php

namespace App\Console\Commands;

use App\Support\M06\Fx;
use Illuminate\Console\Command;

/** Module 06: optional automatic FX refresh (no-op unless enabled + configured in Settings Hub `wallet`). */
class M06WalletFx extends Command
{
    protected $signature = 'ba:wallet-fx {--force}';

    protected $description = 'Module 06 — refresh auto-rate currencies from the configured FX source (off by default)';

    public function handle(): int
    {
        $r = Fx::refresh((bool) $this->option('force'));
        $this->info('wallet-fx: ran='.($r['ran'] ? 'yes' : 'no').' applied='.count($r['applied']).' skipped='.count($r['skipped']).(isset($r['error']) ? ' note='.$r['error'] : ''));

        return self::SUCCESS;
    }
}
