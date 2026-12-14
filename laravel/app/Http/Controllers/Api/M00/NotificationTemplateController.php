<?php

namespace App\Http\Controllers\Api\M00;

use App\Http\Controllers\Controller;
use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;
use App\Models\NotificationTemplateVersion;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Foundation (M00) — notification template admin (permission notifications.templates).
 * Templates are addressed by event / channel / locale. A template without a DB row uses the catalog default
 * (config/events/*.php) and gets its first DB version on first save.
 */
class NotificationTemplateController extends Controller
{
    public const LOCALES = ['en', 'bn', 'hi', 'ur', 'zh'];

    private const PERM = 'notifications.templates';

    public function catalog(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }

        return response()->json(['status' => true, 'data' => [
            'events' => array_values(Events::catalog()),
            'categories' => Events::CATEGORY_LABELS,
            'channels' => ['in_app', 'email'],
            'locales' => self::LOCALES,
            'builtinVariables' => ['name', 'username', 'app_name', 'support_email', 'year'],
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        $fEvent = (string) $request->query('event', '');
        $fChannel = (string) $request->query('channel', '');
        $fLocale = (string) $request->query('locale', '');
        $fCategory = (string) $request->query('category', '');
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $rows = NotificationTemplate::all()->groupBy(fn ($t) => $t->event.'|'.$t->channel);
        $out = [];
        foreach (Events::catalog() as $event => $def) {
            if ($fEvent !== '' && $fEvent !== $event) {
                continue;
            }
            if ($fCategory !== '' && $fCategory !== $def['category']) {
                continue;
            }
            foreach (array_intersect($def['channels'], ['in_app', 'email']) as $channel) {
                if ($fChannel !== '' && $fChannel !== $channel) {
                    continue;
                }
                $db = ($rows[$event.'|'.$channel] ?? collect())->keyBy('locale');
                $locales = array_values(array_unique(array_merge(['en'], $db->keys()->all())));
                foreach ($locales as $locale) {
                    if ($fLocale !== '' && $fLocale !== $locale) {
                        continue;
                    }
                    $t = $db[$locale] ?? null;
                    [$ds, $db2] = Events::defaultContent($def, $channel);
                    $item = [
                        'event' => $event, 'label' => $def['label'], 'module' => $def['module'], 'category' => $def['category'],
                        'essential' => $def['essential'], 'channel' => $channel, 'locale' => $locale,
                        'subject' => $t ? (string) $t->subject : $ds,
                        'enabled' => $t ? ((bool) $t->enabled || $def['essential']) : true,
                        'version' => $t ? (int) $t->version : 0,
                        'source' => $t ? 'db' : 'default',
                        'updatedAt' => $t?->updated_at?->toIso8601String(),
                    ];
                    if ($q !== '' && ! str_contains(mb_strtolower($event.' '.$def['label'].' '.$item['subject']), $q)) {
                        continue;
                    }
                    $out[] = $item;
                }
            }
        }

        return response()->json(['status' => true, 'data' => ['results' => $out, 'total' => count($out)]]);
    }

    public function show(Request $request, string $event, string $channel, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        if ($bad = $this->checkKey($event, $channel, $locale)) {
            return $bad;
        }

        return response()->json(['status' => true, 'data' => $this->detail($event, $channel, $locale)]);
    }

    public function update(Request $request, string $event, string $channel, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        if ($bad = $this->checkKey($event, $channel, $locale)) {
            return $bad;
        }
        $def = Events::definition($event);
        $reason = trim((string) $request->input('reason', ''));
        $errors = [];
        if (mb_strlen($reason) < 3) {
            $errors['reason'] = 'A change reason (at least 3 characters) is required';
        }
        $current = $this->current($event, $channel, $locale);
        $subject = $request->has('subject') ? trim((string) $request->input('subject')) : $current['subject'];
        $body = $request->has('body') ? (string) $request->input('body') : $current['body'];
        $enabled = $request->has('enabled') ? filter_var($request->input('enabled'), FILTER_VALIDATE_BOOLEAN) : $current['enabled'];
        if ($subject === '' || mb_strlen($subject) > 255) {
            $errors['subject'] = 'Subject / title is required (max 255 characters)';
        }
        if (trim($body) === '' || mb_strlen($body) > 20000) {
            $errors['body'] = 'Body is required (max 20000 characters)';
        }
        if (! $enabled && $def['essential']) {
            $errors['enabled'] = 'Essential security / transaction notices cannot be disabled';
        }
        if ($unknown = $this->unknownVariables($def, $subject.' '.$body)) {
            $errors['body'] = 'Unknown variable(s): '.implode(', ', $unknown);
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        $actor = AdminAccess::actorId($request);
        $res = $this->saveVersion($event, $channel, $locale, $subject, $body, (bool) $enabled, $reason, $actor, 'notification_template.updated');

        return response()->json(['status' => true, 'message' => $res ? 'Template saved' : 'No changes', 'data' => $this->detail($event, $channel, $locale)]);
    }

    public function versions(Request $request, string $event, string $channel, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        if ($bad = $this->checkKey($event, $channel, $locale)) {
            return $bad;
        }
        $t = NotificationTemplate::where(compact('event', 'channel', 'locale'))->first();
        $rows = $t ? NotificationTemplateVersion::where('template_id', $t->id)->orderByDesc('version')->limit(100)->get() : collect();
        $names = User::whereIn('id', $rows->pluck('actor_id')->filter()->unique())->get(['id', 'username', 'display_name'])
            ->mapWithKeys(fn ($u) => [$u->id => $u->display_name ?: $u->username]);

        return response()->json(['status' => true, 'data' => ['current' => (int) ($t?->version ?? 0), 'results' => $rows->map(fn ($v) => [
            'version' => (int) $v->version,
            'subject' => $v->subject,
            'body' => $v->body,
            'enabled' => (bool) $v->enabled,
            'reason' => $v->reason,
            'actorId' => $v->actor_id ? (string) $v->actor_id : null,
            'actorName' => $names[$v->actor_id] ?? null,
            'createdAt' => $v->created_at?->toIso8601String(),
        ])->all()]]);
    }

    public function rollback(Request $request, string $event, string $channel, string $locale, string $version): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        if ($bad = $this->checkKey($event, $channel, $locale)) {
            return $bad;
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->invalid(['reason' => 'A rollback reason (at least 3 characters) is required']);
        }
        $def = Events::definition($event);
        if ((int) $version === 0) {
            [$subject, $body] = Events::defaultContent($def, $channel);
            $enabled = true;
        } else {
            $t = NotificationTemplate::where(compact('event', 'channel', 'locale'))->first();
            $v = $t ? NotificationTemplateVersion::where('template_id', $t->id)->where('version', (int) $version)->first() : null;
            if (! $v) {
                return response()->json(['status' => false, 'message' => 'Version not found'], 404);
            }
            [$subject, $body, $enabled] = [(string) $v->subject, (string) $v->body, (bool) $v->enabled || $def['essential']];
        }
        $this->saveVersion($event, $channel, $locale, $subject, $body, $enabled, "Rollback to v{$version}: {$reason}", AdminAccess::actorId($request), 'notification_template.rolled_back');

        return response()->json(['status' => true, 'message' => "Rolled back to v{$version}", 'data' => $this->detail($event, $channel, $locale)]);
    }

    public function preview(Request $request, string $event, string $channel, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        if ($bad = $this->checkKey($event, $channel, $locale)) {
            return $bad;
        }

        return response()->json(['status' => true, 'data' => $this->renderPreview($request, $event, $channel, $locale)]);
    }

    public function testSend(Request $request, string $event, string $channel, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        if ($bad = $this->checkKey($event, $channel, $locale)) {
            return $bad;
        }
        $to = strtolower(trim((string) $request->input('to', '')));
        $allow = array_map('strtolower', (array) Settings::get('notifications.test_allowlist', []));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->invalid(['to' => 'Enter a valid email address']);
        }
        if (! in_array($to, $allow, true)) {
            return $this->invalid(['to' => 'This address is not on the test-send allowlist (Settings Hub → Email & notifications)']);
        }
        $def = Events::definition($event);
        $vars = $this->sampleVars($def, (array) $request->input('vars', []));
        $override = $this->override($request);
        $mail = Events::buildEmail($def, $locale, $vars, null, $override);
        $mail['mailable']->title = '[TEST] '.$mail['subject'];
        $now = now();
        $row = NotificationOutbox::create([
            'event' => $event, 'user_id' => null, 'channel' => 'email', 'locale' => $locale, 'category' => $def['category'],
            'essential' => false, 'idempotency_key' => 'test:'.Str::uuid(), 'to_address' => $to, 'payload' => $vars,
            'status' => 'sending', 'attempts' => 1, 'subject' => Str::limit('[TEST] '.$mail['subject'], 250, ''),
            'template_version' => $mail['version'], 'created_at' => $now, 'updated_at' => $now,
        ]);
        try {
            $sent = Mail::to($to)->send($mail['mailable']);
            $row->update(['status' => 'sent', 'sent_at' => now(), 'provider_message_id' => $sent?->getMessageId()]);
        } catch (Throwable $e) {
            $row->update(['status' => 'failed', 'last_error' => Str::limit($e->getMessage(), 1000)]);
            Audit::log(AdminAccess::actorId($request), 'notification_template.test_failed', 'notification_template', "{$event}/{$channel}/{$locale}", [], [], null, ['to' => $to]);

            return response()->json(['status' => false, 'message' => 'Test send failed: '.Str::limit($e->getMessage(), 200)], 502);
        }
        Audit::log(AdminAccess::actorId($request), 'notification_template.test_sent', 'notification_template', "{$event}/{$channel}/{$locale}", [], [], null, ['to' => $to, 'outboxId' => $row->id]);

        return response()->json(['status' => true, 'message' => 'Test email handed to the mail transport (sent, not confirmed delivered)', 'data' => ['outboxId' => (string) $row->id]]);
    }

    // ------------------------------------------------------------------ helpers

    private function detail(string $event, string $channel, string $locale): array
    {
        $def = Events::definition($event);
        $cur = $this->current($event, $channel, $locale);
        [$ds, $dbody] = Events::defaultContent($def, $channel);

        return $cur + [
            'event' => $event, 'channel' => $channel, 'locale' => $locale, 'label' => $def['label'], 'module' => $def['module'],
            'category' => $def['category'], 'essential' => $def['essential'],
            'variables' => array_values(array_unique(array_merge($def['variables'], ['name', 'username', 'app_name', 'support_email', 'year']))),
            'eventVariables' => $def['variables'],
            'defaultSubject' => $ds, 'defaultBody' => $dbody,
            'ctaUrl' => $def['cta_url'], 'ctaLabel' => $def['cta_label'],
        ];
    }

    /** Exact (event, channel, locale) row, or the catalog default. */
    private function current(string $event, string $channel, string $locale): array
    {
        $t = NotificationTemplate::where(compact('event', 'channel', 'locale'))->first();
        if ($t) {
            return ['subject' => (string) $t->subject, 'body' => (string) $t->body, 'enabled' => (bool) $t->enabled, 'version' => (int) $t->version, 'source' => 'db', 'updatedAt' => $t->updated_at?->toIso8601String()];
        }
        [$s, $b] = Events::defaultContent(Events::definition($event), $channel);
        if ($locale !== 'en' && ($en = NotificationTemplate::where(['event' => $event, 'channel' => $channel, 'locale' => 'en'])->first())) {
            [$s, $b] = [(string) $en->subject, (string) $en->body];
        }

        return ['subject' => $s, 'body' => $b, 'enabled' => true, 'version' => 0, 'source' => 'default', 'updatedAt' => null];
    }

    private function saveVersion(string $event, string $channel, string $locale, string $subject, string $body, bool $enabled, string $reason, ?int $actor, string $action): bool
    {
        return DB::transaction(function () use ($event, $channel, $locale, $subject, $body, $enabled, $reason, $actor, $action) {
            $t = NotificationTemplate::where(compact('event', 'channel', 'locale'))->lockForUpdate()->first();
            $before = $t ? ['subject' => $t->subject, 'body' => $t->body, 'enabled' => (bool) $t->enabled, 'version' => (int) $t->version] : ['source' => 'default'];
            if ($t && $t->subject === $subject && $t->body === $body && (bool) $t->enabled === $enabled) {
                return false;
            }
            $t ??= new NotificationTemplate(compact('event', 'channel', 'locale') + ['version' => 0]);
            $t->fill(['subject' => $subject, 'body' => $body, 'enabled' => $enabled, 'updated_by' => $actor]);
            $t->version = (int) $t->version + 1;
            $t->save();
            NotificationTemplateVersion::create([
                'template_id' => $t->id, 'version' => $t->version, 'subject' => $subject, 'body' => $body, 'enabled' => $enabled,
                'reason' => Str::limit($reason, 500, ''), 'actor_id' => $actor,
            ]);
            Audit::log($actor, $action, 'notification_template', "{$event}/{$channel}/{$locale}", $before,
                ['subject' => $subject, 'body' => $body, 'enabled' => $enabled, 'version' => $t->version], $reason);

            return true;
        });
    }

    private function renderPreview(Request $request, string $event, string $channel, string $locale): array
    {
        $def = Events::definition($event);
        $vars = $this->sampleVars($def, (array) $request->input('vars', []));
        $override = $this->override($request);
        if ($channel === 'email') {
            $mail = Events::buildEmail($def, $locale, $vars, null, $override);

            return ['channel' => 'email', 'subject' => $mail['subject'], 'html' => $mail['mailable']->render(), 'text' => $mail['text'], 'vars' => $vars];
        }
        $cur = $this->current($event, $channel, $locale);
        $subject = $override['subject'] ?? $cur['subject'];
        $body = $override['body'] ?? $cur['body'];

        return ['channel' => $channel, 'subject' => Events::render($subject, $vars), 'text' => Events::render($body, $vars), 'html' => null, 'vars' => $vars];
    }

    private function override(Request $request): ?array
    {
        $o = [];
        if ($request->filled('subject')) {
            $o['subject'] = (string) $request->input('subject');
        }
        if ($request->filled('body')) {
            $o['body'] = (string) $request->input('body');
        }

        return $o ?: null;
    }

    private function sampleVars(array $def, array $given): array
    {
        $vars = ['name' => 'Rahim', 'username' => 'rahim_ff', 'app_name' => 'Battle Asia',
            'support_email' => (string) Settings::get('core.support_email', 'support@battleasia.gg'), 'year' => date('Y')];
        foreach ($def['variables'] as $v) {
            $vars[$v] ??= $def['samples'][$v] ?? match ($v) {
                'time' => now()->format('d M Y, H:i').' UTC',
                'ip' => '203.0.113.10',
                'device' => 'Chrome on Android',
                'location' => 'Dhaka, BD',
                'amount' => '1,000 BAC',
                'reference' => 'BA-DEMO-1001',
                default => '['.$v.']',
            };
        }
        foreach ($given as $k => $v) {
            if (is_string($k) && preg_match('/^[A-Za-z0-9_]{1,64}$/', $k) && is_scalar($v)) {
                $vars[$k] = (string) $v;
            }
        }

        return $vars;
    }

    /** @return array<int,string> */
    private function unknownVariables(array $def, string $text): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/', $text, $m);
        $known = array_merge($def['variables'], ['name', 'username', 'app_name', 'support_email', 'year', 'cta_url']);

        return array_values(array_unique(array_diff($m[1] ?? [], $known)));
    }

    private function checkKey(string $event, string $channel, string $locale): ?JsonResponse
    {
        $def = Events::definition($event);
        if (! $def) {
            return response()->json(['status' => false, 'message' => 'Unknown event'], 404);
        }
        if (! in_array($channel, ['in_app', 'email'], true) || ! in_array($channel, $def['channels'], true)) {
            return response()->json(['status' => false, 'message' => 'Unsupported channel for this event'], 404);
        }
        if (! in_array($locale, self::LOCALES, true)) {
            return response()->json(['status' => false, 'message' => 'Unsupported locale'], 404);
        }

        return null;
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => (string) reset($errors), 'errors' => $errors], 422);
    }
}
