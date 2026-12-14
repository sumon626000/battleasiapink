<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin-side customer support (staff inbox + thread) and the disabled Coingo gateway stubs.
 * The thread view/reply/close routes are registered at the SAME paths the player uses but with
 * admin-or-owner branching, so staff can act on any ticket while players keep their own behaviour.
 */
class AdminSupportController extends Controller
{
    // ---- admin inbox ----
    public function conversations(Request $request): JsonResponse
    {
        $limit = min(200, max(1, (int) $request->query('limit', 80)));
        $convs = SupportConversation::orderByDesc('last_message_at')->orderByDesc('id')->limit($limit)->get();

        $userIds = $convs->pluck('user_id')->filter()->unique()->all();
        $users = User::whereIn('id', $userIds)->get(['id', 'username', 'email', 'avatar'])->keyBy('id');

        $rows = $convs->map(function (SupportConversation $c) use ($users) {
            $u = $users->get($c->user_id);
            $last = SupportMessage::where('conversation_id', $c->id)->orderByDesc('id')->first();
            $lastStaffId = (int) (SupportMessage::where('conversation_id', $c->id)->where('is_staff', true)->max('id') ?? 0);
            $unread = SupportMessage::where('conversation_id', $c->id)->where('is_staff', false)->where('id', '>', $lastStaffId)->count();

            return [
                '_id' => (string) $c->id,
                'id' => (string) $c->id,
                'subject' => $c->subject,
                'category' => $c->category ?: 'general',
                'status' => $c->status,
                'username' => $u?->username,
                'email' => $u?->email,
                'avatar' => $u?->avatar,
                'previewBody' => $last?->body,
                'lastFrom' => $last ? ($last->is_staff ? 'admin' : 'player') : null,
                'unreadCount' => $unread,
                'lastMessageAt' => $c->last_message_at?->toIso8601String(),
                'createdAt' => $c->created_at?->toIso8601String(),
            ];
        })->all();

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function unreadCount(): JsonResponse
    {
        $total = 0;
        foreach (SupportConversation::get(['id']) as $c) {
            $lastStaffId = (int) (SupportMessage::where('conversation_id', $c->id)->where('is_staff', true)->max('id') ?? 0);
            $total += SupportMessage::where('conversation_id', $c->id)->where('is_staff', false)->where('id', '>', $lastStaffId)->count();
        }

        return response()->json(['status' => true, 'data' => ['count' => $total]]);
    }

    public function updateLiveChatSettings(Request $request): JsonResponse
    {
        $enabled = filter_var($request->input('enabled', true), FILTER_VALIDATE_BOOL);
        $settings = AppSettings::global();
        $data = $settings->data ?: [];
        data_set($data, 'liveChat.enabled', $enabled);
        $settings->data = $data;
        $settings->save();

        return response()->json(['status' => true, 'data' => ['enabled' => $enabled]]);
    }

    // ---- shared thread routes (admin-or-owner) ----
    public function messages(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $conv = $this->findConversation((int) $conversationId, $user);
        if (! $conv) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $msgs = SupportMessage::where('conversation_id', $conv->id)->orderBy('id')->get();
        $senderIds = $msgs->pluck('sender_id')->filter()->unique()->all();
        $names = User::whereIn('id', $senderIds)->pluck('username', 'id');

        $data = $msgs->map(fn (SupportMessage $m) => $this->msg($m, $names->get($m->sender_id)))->all();

        return response()->json(['status' => true, 'data' => $data]);
    }

    public function postMessage(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $conversationId = (int) $request->input('conversationId', 0);
        $body = trim((string) $request->input('body', ''));
        $attachments = $request->input('attachments', []);
        if (! $conversationId || ($body === '' && empty($attachments))) {
            return response()->json(['status' => false, 'message' => 'Conversation and message are required'], 400);
        }
        $conv = $this->findConversation($conversationId, $user);
        if (! $conv) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        $isStaff = (bool) $user->isAdminRole();
        $msg = SupportMessage::create([
            'conversation_id' => $conv->id,
            'sender_id' => $user->id,
            'is_staff' => $isStaff,
            'body' => $body,
            'attachments' => is_array($attachments) ? $attachments : [],
        ]);
        \App\Support\M18\Tickets::mirrorFromChat($msg); // M18: chat wrapped as a ticket -> mirror (never throws)
        $update = ['last_message_at' => now(), 'status' => 'open'];
        // the reader who just wrote has seen the thread
        if (! $isStaff) {
            $update['user_read_at'] = now();
        }
        $conv->update($update);

        return response()->json(['status' => true, 'data' => ['message' => $this->msg($msg, $user->username)]]);
    }

    public function close(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $conv = $this->findConversation((int) $conversationId, $user);
        if (! $conv) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $conv->update(['status' => 'closed']);

        return response()->json(['status' => true]);
    }

    // ---- Coingo (automated gateway intentionally disabled) ----
    public function coingoCapabilities(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'enabled' => false, 'collection' => false, 'payout' => false,
            'message' => 'Automated gateway disabled; manual review only',
        ]]);
    }

    public function coingoPayout(): JsonResponse
    {
        return response()->json([
            'status' => false,
            'message' => 'Automated payouts are disabled; withdrawals are reviewed manually',
        ], 200);
    }

    public function coingoPayoutStatus(string $merchantSerialNo): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'merchantSerialNo' => $merchantSerialNo, 'status' => 'manual', 'available' => false,
        ]]);
    }

    private function findConversation(int $id, User $user): ?SupportConversation
    {
        $q = SupportConversation::where('id', $id);
        if (! $user->isAdminRole()) {
            $q->where('user_id', $user->id);
        }

        return $q->first();
    }

    private function msg(SupportMessage $m, ?string $senderName = null): array
    {
        return [
            '_id' => (string) $m->id,
            'id' => (string) $m->id,
            'conversationId' => (string) $m->conversation_id,
            'senderId' => $m->sender_id ? (string) $m->sender_id : null,
            'senderName' => $m->is_staff ? 'Support' : ($senderName ?: null),
            'isStaff' => (bool) $m->is_staff,
            'isAdmin' => (bool) $m->is_staff,
            'body' => $m->body,
            'attachments' => $m->attachments ?: [],
            'createdAt' => $m->created_at?->toIso8601String(),
        ];
    }
}
