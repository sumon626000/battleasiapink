<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use Illuminate\Http\JsonResponse;

class AppSettingsController extends Controller
{
    public function oauthPublic(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'google' => ['enabled' => (bool) AppSettings::get('oauth.google.enabled', false)],
            'discord' => ['enabled' => (bool) AppSettings::get('oauth.discord.enabled', false)],
        ]]);
    }

    public function appDownload(): JsonResponse
    {
        $d = AppSettings::get('appDownload', [
            'enabled' => true,
            'downloadUrl' => '/api/uploads/app/BattleAsia.apk',
            'fileName' => 'BattleAsia.apk',
            'fileSize' => 0,
            'version' => '1.0.0',
        ]);

        return response()->json(['status' => true, 'data' => $d]);
    }

    public function siteNotice(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => AppSettings::get('siteNotice', ['enabled' => false, 'message' => ''])]);
    }

    public function p1(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => AppSettings::get('p1', (object) [])]);
    }

    public function p2(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => AppSettings::get('p2', (object) [])]);
    }
}
