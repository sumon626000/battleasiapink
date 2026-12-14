<?php

namespace App\Console\Commands;

use App\Models\AppSettings;
use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * Wave 2 integration — carry admin values that lived on the legacy global AppSettings row into the Settings Hub, so
 * the Wave 2 deploy does not silently fall back to code defaults:
 *  - transferSettings {enabled, feePercent, minAmount, maxAmount}  → wallet.transfers_enabled / transfer_fee_percent /
 *    transfer_min_bac / transfer_max_bac   (Module 06 now reads these from the hub)
 *  - referralSettings.commissionRate → referral.commission_rate (the RATE only; referral.commission_enabled stays as it
 *    is — default OFF — because Laravel never paid deposit commission before Wave 2)
 * Only keys that are NOT already saved in the hub are imported (never overwrites an admin edit). Safe to re-run.
 * Versioned + audited through Settings::update. `--dry-run` prints what would change.
 */
class W2ImportLegacySettings extends Command
{
    protected $signature = 'ba:w2-import-legacy-settings {--dry-run : Show what would be imported}';

    protected $description = 'Import legacy AppSettings transfer/referral values into the Settings Hub (only unsaved keys)';

    public function handle(): int
    {
        $plan = [];

        $t = AppSettings::get('transferSettings');
        if (is_array($t)) {
            $map = ['enabled' => 'transfers_enabled', 'feePercent' => 'transfer_fee_percent', 'minAmount' => 'transfer_min_bac', 'maxAmount' => 'transfer_max_bac'];
            $saved = Settings::saved('wallet')['data'];
            $current = Settings::module('wallet');
            foreach ($map as $legacy => $key) {
                if (array_key_exists($legacy, $t) && $t[$legacy] !== null && $t[$legacy] !== '' && ! array_key_exists($key, $saved)) {
                    $v = $legacy === 'enabled' ? filter_var($t[$legacy], FILTER_VALIDATE_BOOLEAN) : (float) $t[$legacy];
                    if ($v != ($current[$key] ?? null)) { // already the effective value → nothing to import
                        $plan['wallet'][$key] = $v;
                    }
                }
            }
        }

        $rate = AppSettings::get('referralSettings.commissionRate');
        if ($rate !== null && $rate !== '' && is_numeric($rate) && ! array_key_exists('commission_rate', Settings::saved('referral')['data'])
            && (float) $rate != (float) (Settings::module('referral')['commission_rate'] ?? 0)) {
            $plan['referral']['commission_rate'] = max(0.0, min(100.0, (float) $rate));
        }

        if (! $plan) {
            $this->info('Nothing to import (no legacy values, or the hub already has them).');

            return self::SUCCESS;
        }
        foreach ($plan as $module => $values) {
            $this->line($module.': '.json_encode($values));
            if (! $this->option('dry-run')) {
                Settings::update($module, $values, 'Wave 2 deploy: imported from legacy AppSettings (ba:w2-import-legacy-settings)', null, 'settings.legacy_imported');
            }
        }
        $this->info($this->option('dry-run') ? 'Dry run — nothing written.' : 'Imported.');

        return self::SUCCESS;
    }
}
