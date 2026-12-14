<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    // ---- public ----
    public function liveChatSettings(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => ['enabled' => (bool) AppSettings::get('liveChat.enabled', true)],
        ]);
    }

    // ---- authed ----
    public function conversation(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $conv = SupportConversation::where('user_id', $user->id)
            ->where('status', '!=', 'closed')
            ->orderByDesc('id')
            ->first();

        return response()->json(['status' => true, 'data' => $conv ? $this->conv($conv) : null]);
    }

    public function createConversation(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $subject = trim((string) $request->input('subject', 'Support request'));
        $category = trim((string) $request->input('category', 'general'));
        // web + app send `body` (Node contract); `message` kept as an alias
        $message = trim((string) ($request->input('body') ?? $request->input('message', '')));
        $attachments = $this->attachmentUrls($request->input('attachments', []));

        $conv = SupportConversation::create([
            'user_id' => $user->id,
            'subject' => $subject ?: 'Support request',
            'category' => $category ?: 'general',
            'status' => 'open',
            'last_message_at' => now(),
            'user_read_at' => now(),
        ]);

        if ($message !== '' || $attachments) {
            SupportMessage::create([
                'conversation_id' => $conv->id,
                'sender_id' => $user->id,
                'is_staff' => false,
                'body' => $message,
                'attachments' => $attachments,
            ]);
        }

        return response()->json(['status' => true, 'data' => $this->conv($conv)]);
    }

    public function myConversations(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $status = trim((string) $request->query('status', ''));
        $rows = SupportConversation::where('user_id', $user->id)
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->limit(max(1, min(100, (int) $request->query('limit', 50))))->get();

        return response()->json(['status' => true, 'data' => $rows->map(fn ($c) => $this->conv($c))->all()]);
    }

    public function playerUnreadCount(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $count = 0;
        $convs = SupportConversation::where('user_id', $user->id)->get();
        foreach ($convs as $c) {
            $q = SupportMessage::where('conversation_id', $c->id)->where('is_staff', true);
            if ($c->user_read_at) {
                $q->where('created_at', '>', $c->user_read_at);
            }
            $count += $q->count();
        }

        return response()->json(['status' => true, 'data' => ['count' => $count]]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        SupportConversation::where('user_id', $user->id)->update(['user_read_at' => now()]);

        return response()->json(['status' => true]);
    }

    public function markReadConversation(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        SupportConversation::where('id', (int) $conversationId)->where('user_id', $user->id)
            ->update(['user_read_at' => now()]);

        return response()->json(['status' => true]);
    }

    public function messages(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $conv = SupportConversation::where('id', (int) $conversationId)->where('user_id', $user->id)->first();
        if (! $conv) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $msgs = SupportMessage::where('conversation_id', $conv->id)->orderBy('id')->get();

        return response()->json(['status' => true, 'data' => $msgs->map(fn ($m) => $this->msg($m, $user->username))->all()]);
    }

    public function postMessage(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $conversationId = (int) $request->input('conversationId', 0);
        $body = trim((string) $request->input('body', ''));
        $attachments = $this->attachmentUrls($request->input('attachments', []));
        if (! $conversationId || ($body === '' && ! $attachments)) {
            return response()->json(['status' => false, 'message' => 'Conversation and message are required'], 400);
        }
        $conv = SupportConversation::where('id', $conversationId)->where('user_id', $user->id)->first();
        if (! $conv) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        $msg = SupportMessage::create([
            'conversation_id' => $conv->id,
            'sender_id' => $user->id,
            'is_staff' => false,
            'body' => $body,
            'attachments' => $attachments,
        ]);
        $conv->update(['last_message_at' => now(), 'user_read_at' => now(), 'status' => 'open']);
        \App\Support\M18\Tickets::mirrorFromChat($msg); // M18 bridge (never throws)

        $out = $this->msg($msg, $user->username);

        // flat message (Node/web shape) + `message` kept for older clients
        return response()->json(['status' => true, 'data' => $out + ['message' => $out]]);
    }

    public function closeConversation(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        SupportConversation::where('id', (int) $conversationId)->where('user_id', $user->id)
            ->update(['status' => 'closed']);

        return response()->json(['status' => true]);
    }

    // ---- serializers ----
    /** Accepts ["url", ...] or [{url}, ...] and stores plain URL strings. */
    private function attachmentUrls(mixed $raw): array
    {
        $out = [];
        foreach ((array) $raw as $a) {
            $url = is_array($a) ? ($a['url'] ?? '') : $a;
            $url = trim((string) $url);
            if ($url !== '') {
                $out[] = mb_substr($url, 0, 500);
            }
        }

        return array_slice($out, 0, 8);
    }

    private function conv(SupportConversation $c): array
    {
        $last = SupportMessage::where('conversation_id', $c->id)->orderByDesc('id')->first();
        $unread = SupportMessage::where('conversation_id', $c->id)->where('is_staff', true)
            ->when($c->user_read_at, fn ($q) => $q->where('created_at', '>', $c->user_read_at))
            ->count();
        $lastAttachments = $last ? array_values((array) ($last->attachments ?: [])) : [];

        return [
            '_id' => (string) $c->id,
            'id' => (string) $c->id,
            'userId' => (string) $c->user_id,
            'subject' => $c->subject,
            'category' => $c->category,
            'status' => $c->status,
            'lastMessageAt' => $c->last_message_at?->toIso8601String(),
            'createdAt' => $c->created_at?->toIso8601String(),
            'updatedAt' => $c->updated_at?->toIso8601String(),
            'previewBody' => $last ? mb_substr((string) $last->body, 0, 140) : '',
            'previewAttachments' => $lastAttachments,
            'attachmentCount' => count($lastAttachments),
            'unreadCount' => $unread,
            'lastFrom' => $last ? ($last->is_staff ? 'admin' : 'user') : '',
        ];
    }

    private function msg(SupportMessage $m, ?string $playerName = null): array
    {
        return [
            '_id' => (string) $m->id,
            'id' => (string) $m->id,
            'conversationId' => (string) $m->conversation_id,
            'senderId' => $m->sender_id ? (string) $m->sender_id : null,
            'isStaff' => (bool) $m->is_staff,
            'isAdmin' => (bool) $m->is_staff,
            'senderName' => $m->is_staff ? 'Support' : ($playerName ?? 'You'),
            'body' => $m->body,
            'attachments' => $m->attachments ?: [],
            'createdAt' => $m->created_at?->toIso8601String(),
        ];
    }
}
