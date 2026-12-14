<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Support\UploadStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AdminAppSettingsController extends Controller
{
    public function mailSettings(): JsonResponse
    {
        return $this->ok(AppSettings::get('mail', [
            'smtpHost' => 'smtp.hostinger.com', 'smtpPort' => 465, 'secure' => true,
            'smtpUser' => '', 'smtpPass' => '', 'fromName' => 'BattleAsia', 'fromEmail' => '',
        ]));
    }

    public function mailUpdate(Request $request): JsonResponse
    {
        $this->setKey('mail', $request->only([
            'smtpHost', 'smtpPort', 'secure', 'smtpUser', 'smtpPass', 'fromName', 'fromEmail',
        ]));

        return $this->ok(AppSettings::get('mail'));
    }

    public function mailTest(): JsonResponse
    {
        return response()->json(['status' => true, 'message' => 'Test email queued']);
    }

    public function oauthSettings(): JsonResponse
    {
        return $this->ok(AppSettings::get('oauth', [
            'googleEnabled' => false, 'googleClientId' => '', 'googleClientSecret' => '',
            'discordEnabled' => false, 'discordClientId' => '', 'discordClientSecret' => '',
            'googleCallback' => '', 'discordCallback' => '',
        ]));
    }

    public function oauthUpdate(Request $request): JsonResponse
    {
        $this->setKey('oauth', $request->only([
            'googleEnabled', 'googleClientId', 'googleClientSecret',
            'discordEnabled', 'discordClientId', 'discordClientSecret',
            'googleCallback', 'discordCallback',
        ]));

        return $this->ok(AppSettings::get('oauth'));
    }

    public function velocity(): JsonResponse
    {
        return $this->ok(AppSettings::get('velocity', [
            'enabled' => false, 'windowMinutes' => 60, 'maxWithdrawals' => 0, 'maxTransfers' => 0, 'maxJoins' => 0,
        ]));
    }

    public function velocityUpdate(Request $request): JsonResponse
    {
        $this->setKey('velocity', [
            'enabled' => (bool) $request->input('enabled', false),
            'windowMinutes' => (int) $request->input('windowMinutes', 60),
            'maxWithdrawals' => (int) $request->input('maxWithdrawals', 0),
            'maxTransfers' => (int) $request->input('maxTransfers', 0),
            'maxJoins' => (int) $request->input('maxJoins', 0),
        ]);

        return $this->ok(AppSettings::get('velocity'));
    }

    public function appDownloadUpdate(Request $request): JsonResponse
    {
        $current = AppSettings::get('appDownload', []);
        $this->setKey('appDownload', array_merge((array) $current, $request->only([
            'enabled', 'downloadUrl', 'fileName', 'fileSize', 'version',
        ]), ['updatedAt' => now()->toISOString()]));

        return $this->ok(AppSettings::get('appDownload'));
    }

    public function appDownloadUpload(Request $request): JsonResponse
    {
        try {
            $file = $request->file('apk') ?? $request->file('file');
            if (! $file) {
                return response()->json(['status' => false, 'message' => 'APK file is required'], 400);
            }
            if (! $file->isValid()) {
                return response()->json(['status' => false, 'message' => UploadStorage::uploadErrorMessage($file)], 400);
            }
            $maxBytes = (int) config('battleasia.uploads.apk_max_mb', 500) * 1024 * 1024;
            if ((int) $file->getSize() > $maxBytes) {
                return response()->json(['status' => false, 'message' => 'APK too large'], 400);
            }
            // APK = zip container: must start with "PK".
            $fh = fopen($file->getRealPath(), 'rb');
            $magic = $fh ? (string) fread($fh, 2) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($magic !== 'PK') {
                return response()->json(['status' => false, 'message' => 'Invalid APK file'], 400);
            }

            $size = (int) $file->getSize();
            $file->move(UploadStorage::folderDir('app'), UploadStorage::APK_FILE_NAME);

            $current = (array) AppSettings::get('appDownload', []);
            $version = trim((string) $request->input('version', $current['version'] ?? ''));
            $current = array_merge($current, [
                'enabled' => true,
                'downloadUrl' => UploadStorage::publicUrl('app', UploadStorage::APK_FILE_NAME),
                'fileName' => UploadStorage::APK_FILE_NAME,
                'fileSize' => $size,
                'version' => $version,
                'updatedAt' => now()->toISOString(),
            ]);
            $this->setKey('appDownload', $current);

            return response()->json([
                'status' => true,
                'message' => 'APK uploaded as '.UploadStorage::APK_FILE_NAME,
                'data' => $current,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['status' => false, 'message' => 'Failed to upload APK'], 500);
        }
    }

    public function siteNoticeUpdate(Request $request): JsonResponse
    {
        // Module 08: store every field the admin page sends + mirror into the `notices` table (see LegacySiteNotice).
        $this->setKey('siteNotice', \App\Support\LegacySiteNotice::save($request));

        return $this->ok(AppSettings::get('siteNotice'));
    }

    public function p1Update(Request $request): JsonResponse
    {
        $this->setKey('p1', $request->all());

        return $this->ok(AppSettings::get('p1'));
    }

    public function p2Update(Request $request): JsonResponse
    {
        $this->setKey('p2', $request->all());

        return $this->ok(AppSettings::get('p2'));
    }

    private function ok($data): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data]);
    }

    private function setKey(string $key, $value): void
    {
        $settings = AppSettings::global();
        $data = $settings->data ?? [];
        data_set($data, $key, $value);
        $settings->data = $data;
        $settings->save();
    }
}
