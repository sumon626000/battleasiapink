<?php

namespace App\Console\Commands;

use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * Wave 3 integration — add new list options that Wave 3 introduced to Settings Hub lists that production may already
 * have SAVED (a saved list wins over the code default, so a new default option would never appear):
 *  - support.dispute_linked_types gains `market_order` (M11 gaming-marketplace orders can be disputed in M18).
 * Only touches a module that has a saved value for that key; never removes or reorders anything an admin chose.
 * Idempotent (second run: "Nothing to merge"). Versioned + audited through Settings::update. `--dry-run` prints the plan.
 */
class W3MergeSettings extends Command
{
    protected $signature = 'ba:w3-settings-merge {--dry-run : Show what would change}';

    protected $description = 'Wave 3: add new options (market_order) to saved Settings Hub lists without overwriting admin choices';

    /** module => [key => [values to add]] */
    private const ADD = [
        'support' => ['dispute_linked_types' => ['market_order']],
    ];

    public function handle(): int
    {
        $plan = [];
        foreach (self::ADD as $module => $keys) {
            if (! Settings::has($module)) {
                continue;
            }
            $saved = Settings::saved($module)['data'] ?? [];
            foreach ($keys as $key => $add) {
                if (! array_key_exists($key, $saved) || ! is_array($saved[$key])) {
                    continue; // not saved → the code default (which already includes the new option) applies
                }
                $missing = array_values(array_diff($add, $saved[$key]));
                if ($missing) {
                    $plan[$module][$key] = array_values(array_merge($saved[$key], $missing));
                }
            }
        }

        if (! $plan) {
            $this->info('Nothing to merge (no saved lists, or they already contain the Wave 3 options).');

            return self::SUCCESS;
        }
        foreach ($plan as $module => $values) {
            $this->line($module.': '.json_encode($values));
            if (! $this->option('dry-run')) {
                Settings::update($module, $values, 'Wave 3 deploy: added new options to saved lists (ba:w3-settings-merge)', null, 'settings.w3_merged');
            }
        }
        $this->info($this->option('dry-run') ? 'Dry run — nothing written.' : 'Merged.');

        return self::SUCCESS;
    }
}
