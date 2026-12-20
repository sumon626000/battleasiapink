<?php

namespace Database\Seeders;

use App\Models\SpinSegment;
use App\Support\M05\Spin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalSpinWheelDemoSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        if (! app()->environment('local')
            || ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $connection->getDatabaseName() !== 'battleasia_local') {
            throw new RuntimeException('This spin fixture requires the local battleasia_local database.');
        }

        $base = ['2 BAC', '+20 XP', '5 BAC', 'Try again', '10 BAC', 'Free spin', '20 BAC'];
        $extra = [
            [1, 'violet', 8],
            [3, 'violet-deep', 5],
            [8, 'violet', 3],
            [15, 'violet-deep', 2],
            [25, 'gold', 1],
        ];

        $connection->transaction(function () use ($base, $extra) {
            $allowed = array_merge($base, array_map(fn ($row) => $row[0].' BAC', $extra));
            $active = Spin::wheel()->pluck('label');
            if ($active->diff($allowed)->isNotEmpty() || collect($base)->diff($active)->isNotEmpty()) {
                throw new RuntimeException('The local wheel is customized. The default fixture was left alone.');
            }

            foreach ($extra as $index => [$amount, $color, $weight]) {
                $label = "$amount BAC";
                $segment = SpinSegment::firstOrNew(['label' => $label, 'reward_type' => 'bac', 'reward_amount' => $amount]);
                if ($segment->exists && ! $segment->is_demo) {
                    continue;
                }
                $segment->fill(Spin::normalizeSegment([
                    'label' => $label, 'color' => $color, 'rewardType' => 'bac',
                    'rewardAmount' => $amount, 'weight' => $weight,
                    'active' => true, 'sortOrder' => count($base) + $index + 1,
                ]) + ['is_demo' => true])->save();
            }

            if (Spin::wheel()->count() !== 12) {
                throw new RuntimeException('The local segment set could not be expanded to exactly 12.');
            }
        });

        $this->command?->info('12 active spin segments are ready on the local demo wheel.');
    }
}
