<?php

namespace App\Support;

use App\Mail\EventMail;
use App\Models\Notification;
use App\Models\NotificationOutbox;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Foundation (M00) — unified notification events (Module 14 core).
 *
 *   Events::emit('wallet.deposit_approved', $userId, ['amount' => '1,000 BAC', 'reference' => 'BA-1001'], "deposit:{$id}:approved");
 *
 * - Event catalog: every `config/events/<module>.php` (auto-discovered) or Events::register().
 * - In-app: written immediately to `notifications` (target=selected, recipient_id) — the player inbox.
 * - Email: queued in `notification_outbox`, sent by the scheduled `php artisan ba:outbox` (retries + backoff).
 * - Idempotency: one outbox row per (event, user, channel, idempotency key) — re-emitting is a no-op.
 * - Essential events (security / transactions) ignore user opt-outs, disabled templates and channel switches.
 * - Safe to call inside a DB::transaction (insert-or-ignore, no unique-violation aborts on Postgres).
 */
class Events
{
    public const CHANNELS = ['in_app', 'email', 'push'];

    // Wave 2: + rewards (missions, spin, XP, cover unlocks) and community (squads / LFG).
    public const CATEGORIES = ['account', 'wallet', 'tournament', 'rewards', 'community', 'shop', 'referral', 'support', 'system', 'marketing'];

    public const CATEGORY_LABELS = [
        'account' => 'Account & security',
        'wallet' => 'BAC & payments',
        'tournament' => 'Tournaments',
        'shop' => 'Gaming shop',
        'rewards' => 'Missions, spins & rewards',
        'community' => 'Squads & community',
        'referral' => 'Referral program',
        'support' => 'Support & announcements',
        'system' => 'System',
        'marketing' => 'Offers & marketing',
    ];

    /** Keys never stored in outbox payloads nor rendered into messages. */
    private const FORBIDDEN_DATA = '/(password|passcode|secret|^pin$|_pin$|wallet_pin|room_pass|card_number|cvv|refresh_token|access_token)/i';

    /** @var array<string,array<string,mixed>> */
    private static array $registered = [];

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $catalog = null;

    // ------------------------------------------------------------------ catalog

    public static function register(string $event, array $definition): void
    {
        self::assertEventKey($event);
        self::$registered[$event] = $definition;
        self::$catalog = null;
    }

    /** @return array<string,array<string,mixed>> event => normalized definition */
    public static function catalog(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }
        $out = [];
        foreach (glob(config_path('events/*.php')) ?: [] as $file) {
            $module = basename($file, '.php');
            try {
                $defs = require $file;
            } catch (Throwable $e) {
                Log::error("Events: failed to load {$file}", ['error' => $e->getMessage()]);

                continue;
            }
            foreach ((array) $defs as $event => $def) {
                if (is_string($event) && is_array($def) && preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $event)) {
                    $out[$event] = self::normalize($event, $def, $module);
                }
            }
        }
        foreach (self::$registered as $event => $def) {
            $out[$event] = self::normalize($event, $def, $def['module'] ?? 'code');
        }
        ksort($out);

        return self::$catalog = $out;
    }

    public static function definition(string $event): ?array
    {
        return self::catalog()[$event] ?? null;
    }

    // ------------------------------------------------------------------ emit

    /**
     * Emit an event to one user. Returns per-channel status:
     *   ['event' => ..., 'channels' => ['in_app' => 'sent|suppressed|duplicate', 'email' => 'queued|suppressed|duplicate']]
     * Throws InvalidArgumentException for an event that is not in the catalog (developer error).
     */
    public static function emit(string $event, int $userId, array $data = [], ?string $idempotencyKey = null): array
    {
        $def = self::definition($event);
        if (! $def) {
            throw new InvalidArgumentException("Unknown notification event '{$event}'. Declare it in config/events/<module>.php.");
        }
        $result = ['event' => $event, 'channels' => []];
        $user = User::find($userId);
        if (! $user) {
            Log::warning('Events::emit for missing user', ['event' => $event, 'user' => $userId]);
            $result['skipped'] = 'user_not_found';

            return $result;
        }
        $key = $idempotencyKey !== null && $idempotencyKey !== '' ? Str::limit($idempotencyKey, 150, '') : (string) Str::uuid();
        $data = self::sanitize($data);
        $locale = self::localeFor($user);
        $settings = Settings::module('notifications');

        foreach ($def['channels'] as $channel) {
            if ($channel === 'in_app') {
                $result['channels']['in_app'] = self::emitInApp($def, $user, $data, $key, $locale, $settings);
            } elseif ($channel === 'email') {
                $result['channels']['email'] = self::emitEmail($def, $user, $data, $key, $locale, $settings);
            }
            // push: reserved for the APK push module (FCM); preferences are already stored per channel.
        }

        return $result;
    }

    private static function emitInApp(array $def, User $user, array $data, string $key, string $locale, array $settings): string
    {
        $tpl = self::template($def['event'], 'in_app', $locale);
        $reason = null;
        if (! $def['essential']) {
            if (! ($settings['in_app_enabled'] ?? true)) {
                $reason = 'channel_disabled';
            } elseif (! $tpl['enabled']) {
                $reason = 'template_disabled';
            } elseif (! self::allows($user->id, $def['category'], 'in_app')) {
                $reason = 'user_opt_out';
            }
        }
        $id = self::insertOutbox($def, $user->id, 'in_app', $key, $locale, null, $data, $reason ? 'suppressed' : 'sending', $reason);
        if ($id === null) {
            return 'duplicate';
        }
        if ($reason) {
            return 'suppressed';
        }
        $vars = self::variables($user, $data);
        try {
            $n = Notification::create([
                'title' => Str::limit(self::render($tpl['subject'], $vars), 250, ''),
                'message' => self::render($tpl['body'], $vars),
                'subject' => Str::limit(self::render($tpl['subject'], $vars), 250, ''),
                'category' => $def['category'],
                'type' => $def['event'],
                'target' => 'selected',
                'recipient_id' => $user->id,
                'entity_type' => isset($data['entity_type']) ? (string) $data['entity_type'] : null,
                'entity_id' => isset($data['entity_id']) ? (string) $data['entity_id'] : null,
            ]);
            NotificationOutbox::whereKey($id)->update([
                'status' => 'sent', 'sent_at' => now(), 'attempts' => 1,
                'provider_message_id' => 'notification:'.$n->id, 'template_version' => $tpl['version'],
                'subject' => Str::limit((string) $n->title, 250, ''),
            ]);

            return 'sent';
        } catch (Throwable $e) {
            NotificationOutbox::whereKey($id)->update(['status' => 'failed', 'attempts' => 1, 'last_error' => Str::limit($e->getMessage(), 1000)]);
            Log::error('Events in-app delivery failed', ['event' => $def['event'], 'error' => $e->getMessage()]);

            return 'failed';
        }
    }

    private static function emitEmail(array $def, User $user, array $data, string $key, string $locale, array $settings): string
    {
        $reason = null;
        if (! $user->email) {
            $reason = 'no_email';
        } elseif (! $def['essential']) {
            $tpl = self::template($def['event'], 'email', $locale);
            if (! ($settings['email_enabled'] ?? true)) {
                $reason = 'channel_disabled';
            } elseif ($def['category'] === 'marketing' && ! ($settings['marketing_email_enabled'] ?? false)) {
                $reason = 'marketing_disabled';
            } elseif (! $tpl['enabled']) {
                $reason = 'template_disabled';
            } elseif (! self::allows($user->id, $def['category'], 'email')) {
                $reason = 'user_opt_out';
            }
        }
        $next = now();
        if (! $reason && ! $def['essential'] && ($settings['respect_quiet_hours'] ?? true)) {
            $next = self::quietHoursRelease($user->id) ?? $next;
        }
        $id = self::insertOutbox($def, $user->id, 'email', $key, $locale, $user->email, $data, $reason ? 'suppressed' : 'queued', $reason, $next);
        if ($id === null) {
            return 'duplicate';
        }

        return $reason ? 'suppressed' : 'queued';
    }

    private static function insertOutbox(array $def, int $userId, string $channel, string $key, string $locale, ?string $to, array $data, string $status, ?string $reason, $next = null): ?int
    {
        $now = now();
        $inserted = DB::table('notification_outbox')->insertOrIgnore([
            'event' => $def['event'],
            'user_id' => $userId,
            'channel' => $channel,
            'locale' => $locale,
            'category' => $def['category'],
            'essential' => $def['essential'],
            'idempotency_key' => $key,
            'to_address' => $to,
            'payload' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'status' => $status,
            'attempts' => 0,
            'next_attempt_at' => $status === 'queued' ? ($next ?? $now) : null,
            'suppressed_reason' => $reason,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if (! $inserted) {
            return null;
        }

        return (int) DB::table('notification_outbox')
            ->where('event', $def['event'])->where('user_id', $userId)->where('channel', $channel)->where('idempotency_key', $key)
            ->value('id');
    }

    // ------------------------------------------------------------------ outbox drain

    /**
     * Send due queued emails (called by `php artisan ba:outbox`). Never marks anything "delivered": a successful
     * hand-off to the mail transport is recorded as `sent` (+ provider message id).
     *
     * @return array{sent:int,failed:int,retried:int,suppressed:int}
     */
    public static function drain(?int $limit = null): array
    {
        $settings = Settings::module('notifications');
        $limit ??= (int) ($settings['batch_size'] ?? 50);
        $stats = ['sent' => 0, 'failed' => 0, 'retried' => 0, 'suppressed' => 0];

        // Rows stuck in "sending" (process died mid-send) go back to the queue.
        NotificationOutbox::where('channel', 'email')->where('status', 'sending')
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'queued', 'next_attempt_at' => now(), 'updated_at' => now()]);

        $ids = NotificationOutbox::where('channel', 'email')->where('status', 'queued')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit(max(1, $limit))->pluck('id');

        foreach ($ids as $id) {
            $claimed = NotificationOutbox::whereKey($id)->where('status', 'queued')
                ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
            if (! $claimed) {
                continue; // another runner took it
            }
            $row = NotificationOutbox::find($id);
            $stats[self::deliverEmail($row, $settings)]++;
        }

        return $stats;
    }

    /** @return 'sent'|'failed'|'retried'|'suppressed' */
    private static function deliverEmail(NotificationOutbox $row, array $settings): string
    {
        $def = self::definition($row->event);
        $user = $row->user_id ? User::find($row->user_id) : null;
        $reason = null;
        if (! $def) {
            $reason = 'event_removed';
        } elseif ($row->user_id && (! $user || ! $user->status)) {
            $reason = 'user_inactive';
        } elseif (! $row->essential && ! self::allows((int) $row->user_id, (string) $row->category, 'email')) {
            $reason = 'user_opt_out';
        }
        if ($reason) {
            $row->update(['status' => 'suppressed', 'suppressed_reason' => $reason]);

            return 'suppressed';
        }
        try {
            $vars = $user ? self::variables($user, (array) $row->payload) : self::variables(null, (array) $row->payload);
            $mail = self::buildEmail($def, (string) $row->locale, $vars, $settings);
            $sent = Mail::to($row->to_address)->send($mail['mailable']);
            $row->update([
                'status' => 'sent',
                'sent_at' => now(),
                'provider_message_id' => $sent?->getMessageId() ? Str::limit($sent->getMessageId(), 250, '') : null,
                'template_version' => $mail['version'],
                'subject' => Str::limit($mail['subject'], 250, ''),
                'last_error' => null,
            ]);

            return 'sent';
        } catch (Throwable $e) {
            $max = max(1, (int) ($settings['max_attempts'] ?? 5));
            $attempts = (int) $row->attempts;
            $backoff = array_values(array_filter((array) ($settings['retry_backoff_minutes'] ?? [1, 5, 15, 60]), 'is_numeric'));
            $wait = (int) ($backoff[min($attempts - 1, max(0, count($backoff) - 1))] ?? 5);
            $final = $attempts >= $max;
            $row->update([
                'status' => $final ? 'failed' : 'queued',
                'next_attempt_at' => $final ? null : now()->addMinutes(max(1, $wait)),
                'last_error' => Str::limit($e->getMessage(), 1000),
            ]);
            Log::warning('Outbox email attempt failed', ['id' => $row->id, 'attempt' => $attempts, 'final' => $final, 'error' => $e->getMessage()]);

            return $final ? 'failed' : 'retried';
        }
    }

    // ------------------------------------------------------------------ templates & rendering

    /**
     * Effective template for (event, channel, locale): DB override for the locale, else DB override for "en",
     * else the config default. Returns subject, body, enabled, version, source (db|default), id, locale.
     */
    public static function template(string $event, string $channel, string $locale = 'en'): array
    {
        $def = self::definition($event);
        $rows = [];
        try {
            $rows = NotificationTemplate::where('event', $event)->where('channel', $channel)
                ->whereIn('locale', array_unique([$locale, 'en']))->get()->keyBy('locale');
        } catch (Throwable) {
            // table missing — fall back to defaults
        }
        $row = $rows[$locale] ?? $rows['en'] ?? null;
        if ($row) {
            return [
                'id' => (string) $row->id, 'event' => $event, 'channel' => $channel, 'locale' => $row->locale,
                'subject' => (string) $row->subject, 'body' => (string) $row->body,
                'enabled' => (bool) $row->enabled || (bool) ($def['essential'] ?? false),
                'version' => (int) $row->version, 'source' => 'db',
                'updatedAt' => $row->updated_at?->toIso8601String(),
            ];
        }
        [$subject, $body] = self::defaultContent($def ?? [], $channel);

        return [
            'id' => null, 'event' => $event, 'channel' => $channel, 'locale' => 'en',
            'subject' => $subject, 'body' => $body, 'enabled' => true, 'version' => 0, 'source' => 'default', 'updatedAt' => null,
        ];
    }

    /** @return array{0:string,1:string} default [subject, body] from the catalog for a channel */
    public static function defaultContent(array $def, string $channel): array
    {
        if ($channel === 'email') {
            return [(string) ($def['default_subject'] ?? ''), (string) ($def['default_body'] ?? '')];
        }

        return [
            (string) ($def['in_app_title'] ?? $def['default_subject'] ?? ''),
            (string) ($def['in_app_body'] ?? trim(strip_tags((string) ($def['default_body'] ?? '')))),
        ];
    }

    /** Replace {{var}} placeholders. With $escape the values are HTML-escaped. Unknown variables render empty. */
    public static function render(string $template, array $vars, bool $escape = false): string
    {
        return (string) preg_replace_callback('/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/', function ($m) use ($vars, $escape) {
            $v = data_get($vars, $m[1], '');
            $v = is_scalar($v) ? (string) $v : (is_null($v) ? '' : json_encode($v));

            return $escape ? e($v) : $v;
        }, $template);
    }

    /**
     * Render an email (subject, html, text) for an event. $override = ['subject' => ..., 'body' => ...] previews
     * unsaved drafts.
     *
     * @return array{subject:string,html:string,text:string,version:int,mailable:EventMail}
     */
    public static function buildEmail(array $def, string $locale, array $vars, ?array $settings = null, ?array $override = null): array
    {
        $settings ??= Settings::module('notifications');
        $tpl = self::template($def['event'], 'email', $locale);
        $subjectTpl = $override['subject'] ?? $tpl['subject'];
        $bodyTpl = $override['body'] ?? $tpl['body'];
        $subject = trim(preg_replace('/\s+/', ' ', self::render($subjectTpl, $vars)) ?? '');
        $isHtml = $bodyTpl !== strip_tags($bodyTpl);
        if ($isHtml) {
            $html = self::render($bodyTpl, $vars, true);
        } else {
            $paras = preg_split('/\R{2,}/', trim($bodyTpl)) ?: [];
            $html = implode('', array_map(
                fn ($p) => '<p style="margin:0 0 14px 0;">'.nl2br(self::render(e(trim($p)), $vars, true)).'</p>',
                $paras
            ));
        }
        $text = $isHtml
            ? trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", self::render($bodyTpl, $vars)) ?? ''), ENT_QUOTES))
            : self::render($bodyTpl, $vars);
        $ctaUrl = isset($vars['cta_url']) && is_string($vars['cta_url']) && preg_match('#^https://#', $vars['cta_url']) ? $vars['cta_url'] : ($def['cta_url'] ?? null);
        $mailable = new EventMail(
            title: $subject !== '' ? $subject : 'Battle Asia',
            body: $html,
            text: $text,
            name: null,
            label: self::CATEGORY_LABELS[$def['category']] ?? 'Battle Asia',
            ctaUrl: $ctaUrl,
            ctaLabel: $def['cta_label'] ?? null,
            replyToAddress: ($settings['reply_to'] ?? '') ?: null,
        );

        return ['subject' => $subject, 'html' => $html, 'text' => $text, 'version' => (int) $tpl['version'], 'mailable' => $mailable];
    }

    /** Built-in variables (always available) merged with event data. */
    public static function variables(?User $user, array $data): array
    {
        $base = [
            'app_name' => 'Battle Asia',
            'support_email' => (string) Settings::get('core.support_email', 'support@battleasia.gg'),
            'year' => date('Y'),
        ];
        if ($user) {
            $base['name'] = $user->display_name ?: $user->username;
            $base['username'] = $user->username;
        }

        return array_merge($base, $data);
    }

    // ------------------------------------------------------------------ preferences

    /** Whether a user's preferences allow a (non-essential) category on a channel. Defaults: on, marketing off. */
    public static function allows(int $userId, string $category, string $channel): bool
    {
        try {
            $pref = NotificationPreference::where('user_id', $userId)->where('category', $category)->where('channel', $channel)->first();
        } catch (Throwable) {
            $pref = null;
        }
        if ($pref) {
            return (bool) $pref->enabled;
        }

        return self::defaultEnabled($category);
    }

    public static function defaultEnabled(string $category): bool
    {
        return $category !== 'marketing';
    }

    /** User's preferred locale (_global preference) or the platform default. */
    public static function localeFor(User $user): string
    {
        try {
            $loc = NotificationPreference::where('user_id', $user->id)->where('category', '_global')->value('locale');
        } catch (Throwable) {
            $loc = null;
        }

        return (string) ($loc ?: Settings::get('core.default_locale', 'en'));
    }

    /** When the user is inside quiet hours now, the moment they end (UTC); otherwise null. */
    public static function quietHoursRelease(int $userId): ?CarbonImmutable
    {
        try {
            $g = NotificationPreference::where('user_id', $userId)->where('category', '_global')->first();
        } catch (Throwable) {
            return null;
        }
        if (! $g || ! $g->quiet_hours_start || ! $g->quiet_hours_end || $g->quiet_hours_start === $g->quiet_hours_end) {
            return null;
        }
        $tz = $g->timezone ?: (string) Settings::get('core.default_timezone', 'UTC');
        try {
            $now = CarbonImmutable::now($tz);
        } catch (Throwable) {
            $now = CarbonImmutable::now('UTC');
        }
        [$sh, $sm] = array_map('intval', explode(':', $g->quiet_hours_start));
        [$eh, $em] = array_map('intval', explode(':', $g->quiet_hours_end));
        $cur = $now->hour * 60 + $now->minute;
        $start = $sh * 60 + $sm;
        $end = $eh * 60 + $em;
        $inside = $start < $end ? ($cur >= $start && $cur < $end) : ($cur >= $start || $cur < $end);
        if (! $inside) {
            return null;
        }
        $release = $now->setTime($eh, $em);
        if ($release->lessThanOrEqualTo($now)) {
            $release = $release->addDay();
        }

        return $release->utc();
    }

    // ------------------------------------------------------------------ internals

    private static function sanitize(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match(self::FORBIDDEN_DATA, $k)) {
                continue;
            }
            $out[$k] = is_array($v) ? self::sanitize($v) : $v;
        }

        return $out;
    }

    private static function assertEventKey(string $event): void
    {
        if (! preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $event)) {
            throw new InvalidArgumentException("Invalid event key '{$event}' (use module.event_name)");
        }
    }

    private static function normalize(string $event, array $def, string $module): array
    {
        $category = in_array($def['category'] ?? 'system', self::CATEGORIES, true) ? ($def['category'] ?? 'system') : 'system';
        $channels = array_values(array_intersect(self::CHANNELS, (array) ($def['channels'] ?? ['in_app', 'email'])));

        return [
            'event' => $event,
            'module' => $module,
            'label' => (string) ($def['label'] ?? Str::headline(str_replace('.', ' ', $event))),
            'category' => $category,
            'essential' => (bool) ($def['essential'] ?? false),
            'variables' => array_values(array_map('strval', (array) ($def['variables'] ?? []))),
            'samples' => (array) ($def['samples'] ?? []),
            'channels' => $channels ?: ['in_app', 'email'],
            'default_subject' => (string) ($def['default_subject'] ?? Str::headline(str_replace('.', ' ', $event))),
            'default_body' => (string) ($def['default_body'] ?? ''),
            'in_app_title' => $def['in_app_title'] ?? null,
            'in_app_body' => $def['in_app_body'] ?? null,
            'cta_url' => $def['cta_url'] ?? null,
            'cta_label' => $def['cta_label'] ?? null,
        ];
    }
}
