<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NotificationController extends Controller
{
    /** Hard cap on synchronous mails per request (shared hosting, no queue worker). */
    public const EMAIL_CAP = 500;

    public function index(): JsonResponse
    {
        $rows = Notification::orderByDesc('id')->limit(200)->get()->map(fn ($n) => $this->serialize($n));

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function store(Request $request): JsonResponse
    {
        $target = (string) $request->input('target', 'all'); // all | selected | premium
        $recipients = (array) $request->input('recipients', []);

        $n = Notification::create([
            'title' => (string) $request->input('title', ''),
            'message' => (string) $request->input('message', ''),
            'subject' => (string) $request->input('subject', ''),
            'category' => (string) $request->input('category', 'general'),
            'type' => (string) $request->input('type', 'info'),
            'avatar_url' => (string) $request->input('avatarUrl', ''),
            'premium_only' => (bool) $request->input('premiumOnly', false),
            'target' => $target,
            'recipient_id' => $target === 'selected' && count($recipients) === 1 ? $recipients[0] : null,
            'created_by' => (int) $request->attributes->get('userId'),
        ]);

        $emailStats = null;
        if (filter_var($request->input('sendEmail', false), FILTER_VALIDATE_BOOL)) {
            $emailStats = $this->emailRecipients($n, $target, $recipients);
        }

        return response()->json([
            'status' => true,
            'data' => $this->serialize($n),
            'email' => $emailStats,
        ], 201);
    }

    /**
     * Synchronously email verified users matching the notification target.
     * No queue on shared hosting, so this loops Mail::send with a hard cap.
     *
     * @return array{sent: int, failed: int, skipped: int, capped: bool}
     */
    private function emailRecipients(Notification $n, string $target, array $recipients): array
    {
        $q = User::query()
            ->where('email_verified', true)
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if ($target === 'selected') {
            $ids = array_values(array_filter(array_map('intval', $recipients)));
            if (! $ids) {
                return ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'capped' => false];
            }
            $q->whereIn('id', $ids);
        } elseif ($target === 'premium' || $n->premium_only) {
            $q->where('is_premium', true);
        }

        $total = (clone $q)->count();
        $users = $q->orderBy('id')->limit(self::EMAIL_CAP)->get(['id', 'email', 'username', 'display_name']);

        $sent = 0;
        $failed = 0;
        $title = $n->subject ?: $n->title ?: 'Battle Asia announcement';
        foreach ($users as $u) {
            try {
                Mail::to($u->email)->send(new NoticeMail(
                    $title,
                    (string) $n->message,
                    $u->display_name ?: $u->username,
                    ucfirst((string) ($n->category ?: 'announcement')),
                    'https://battleasia.gg/user/notifications',
                    'View in Battle Asia',
                ));
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                Log::warning('notice mail failed for user '.$u->id.': '.$e->getMessage());
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => max(0, $total - $users->count()),
            'capped' => $total > self::EMAIL_CAP,
        ];
    }

    private function serialize(Notification $n): array
    {
        return [
            'id' => (string) $n->id, '_id' => (string) $n->id,
            'title' => $n->title, 'message' => $n->message, 'subject' => $n->subject,
            'category' => $n->category, 'type' => $n->type, 'avatarUrl' => $n->avatar_url,
            'premiumOnly' => (bool) $n->premium_only, 'target' => $n->target,
            'recipientId' => $n->recipient_id ? (string) $n->recipient_id : null,
            'createdAt' => $n->created_at?->toIso8601String(),
        ];
    }
}
