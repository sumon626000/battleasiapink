<?php

namespace App\Support;

use App\Models\AppSettings;
use App\Models\Notice;
use Illuminate\Http\Request;

/**
 * Module 08 — bridge for the legacy single "site notice" popup (admin System -> Site notice, app_settings.siteNotice).
 * The old endpoints keep working; every save is mirrored into a `notices` row (modal, audience all) so the new
 * NoticeHost renders it with server-side dismiss state. A version bump creates a fresh row (key site_notice:v<N>) so
 * players who dismissed the previous version see the new one, while the old row's read/dismiss log is preserved.
 */
class LegacySiteNotice
{
    public static function save(Request $request): array
    {
        $prev = (array) AppSettings::get('siteNotice', []);
        $version = max(1, (int) ($prev['version'] ?? 1));
        if (filter_var($request->input('bumpVersion', false), FILTER_VALIDATE_BOOL)) {
            $version++;
        }
        $url = trim((string) $request->input('ctaUrl', $prev['ctaUrl'] ?? ''));
        $data = [
            'enabled' => filter_var($request->input('enabled', $prev['enabled'] ?? false), FILTER_VALIDATE_BOOL),
            'title' => mb_substr(trim(strip_tags((string) $request->input('title', $prev['title'] ?? ''))), 0, 160),
            'message' => NoticeEngine::sanitizeBody((string) $request->input('message', $prev['message'] ?? '')),
            'kind' => (string) $request->input('kind', $prev['kind'] ?? 'info'),
            'imageUrl' => trim((string) $request->input('imageUrl', $prev['imageUrl'] ?? '')),
            'ctaLabel' => mb_substr(trim(strip_tags((string) $request->input('ctaLabel', $prev['ctaLabel'] ?? ''))), 0, 60),
            'ctaUrl' => NoticeEngine::actionUrlError($url) === null ? $url : '',
            'dismissible' => filter_var($request->input('dismissible', $prev['dismissible'] ?? true), FILTER_VALIDATE_BOOL),
            'version' => $version,
            'updatedAt' => now()->toIso8601String(),
        ];

        $actor = $request->attributes->get('userId') ? (int) $request->attributes->get('userId') : null;
        self::sync($data, $actor);
        Audit::log($actor, 'site_notice.updated', 'site_notice', 'v'.$version, $prev, $data, null, ['bridge' => 'notices']);

        return $data;
    }

    public static function sync(array $data, ?int $actor = null): void
    {
        $version = (int) ($data['version'] ?? 1);
        $key = 'site_notice:v'.$version;
        // older versions stop showing
        Notice::where('legacy_key', 'like', 'site_notice:v%')->where('legacy_key', '!=', $key)->where('active', true)->update(['active' => false]);

        $hasContent = trim((string) ($data['title'] ?? '')) !== '' || trim((string) ($data['message'] ?? '')) !== '';
        $label = $data['ctaLabel'] ?? '';
        $url = $data['ctaUrl'] ?? '';
        $kind = in_array($data['kind'] ?? '', Notice::TYPES, true) ? $data['kind'] : 'info';
        $notice = Notice::firstOrNew(['legacy_key' => $key]);
        $notice->fill([
            'title' => ($data['title'] ?? '') !== '' ? $data['title'] : 'Notice',
            'body' => $data['message'] ?? '',
            'display_mode' => 'modal',
            'type' => $kind,
            'colour' => 'violet',
            'icon' => 'megaphone',
            'image_url' => ($data['imageUrl'] ?? '') !== '' ? $data['imageUrl'] : null,
            'action_label' => $label !== '' && $url !== '' ? $label : null,
            'action_url' => $label !== '' && $url !== '' ? $url : null,
            'audience' => 'all',
            'criteria' => null,
            'priority' => $notice->exists ? $notice->priority : 50,
            'frequency' => 'until_dismissed',
            'dismissible' => (bool) ($data['dismissible'] ?? true) || ! ($label !== '' && $url !== ''),
            'active' => (bool) ($data['enabled'] ?? false) && $hasContent,
            'updated_by' => $actor,
        ]);
        if (! $notice->exists) {
            $notice->created_by = $actor;
        }
        $notice->save();
    }
}
