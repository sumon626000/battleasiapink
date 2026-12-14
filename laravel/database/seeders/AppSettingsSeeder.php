<?php

namespace Database\Seeders;

use App\Models\AppSettings;
use Illuminate\Database\Seeder;

class AppSettingsSeeder extends Seeder
{
    public function run(): void
    {
        AppSettings::updateOrCreate(
            ['key' => 'global'],
            ['data' => [
                'appDownload' => [
                    'enabled' => true,
                    'downloadUrl' => '/api/uploads/app/BattleAsia.apk',
                    'fileName' => 'BattleAsia.apk',
                    'fileSize' => 0,
                    'version' => '1.0.0',
                ],
                'siteNotice' => ['enabled' => false, 'message' => ''],
                'liveChat' => ['enabled' => true],
                'oauth' => [
                    'google' => ['enabled' => false],
                    'discord' => ['enabled' => false],
                ],
                'p1' => (object) [],
                'p2' => (object) [],
                'premiumPrice' => 500,
                'commissionRate' => 10,
            ]]
        );
    }
}
