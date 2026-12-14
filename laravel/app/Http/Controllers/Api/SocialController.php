<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Models\DirectConversation;
use App\Models\DirectMessage;
use App\Models\Feed;
use App\Models\Reel;
use App\Models\SocialReport;
use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocialController extends Controller
{
    private function userMini(?User $u): array
    {
        return [
            'id' => $u ? (string) $u->id : null,
            '_id' => $u ? (string) $u->id : null,
            'username' => $u?->username,
            'avatar' => $u?->avatar ?? '',
            'displayName' => $u?->display_name ?? '',
        ];
    }

    private const REACTIONS = ['🔥', '👏', '❤', '♥', 'GG'];

    private function p1(string $flag): bool
    {
        return (bool) data_get(AppSettings::get('p1', []), $flag, false);
    }

    // ---------- Stories ----------
    /** Node shape: one group per author { userId, username, avatar, stories: [...] }. */
    public function stories(Request $request): JsonResponse
    {
        $viewer = $request->attributes->get('authUser');
        $viewerId = (string) $viewer->id;
        $rows = Story::where(function ($q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        })->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();

        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->get()->keyBy('id');
        $groups = [];
        foreach ($rows as $s) {
            $uid = (string) $s->user_id;
            if (! isset($groups[$uid])) {
                $u = $users[$s->user_id] ?? null;
                $groups[$uid] = [
                    'userId' => $uid, 'id' => $uid,
                    'username' => $u?->username ?? '', 'avatar' => $u?->avatar ?? '',
                    'user' => $this->userMini($u),
                    'stories' => [],
                ];
            }
            $groups[$uid]['stories'][] = $this->serializeStory($s, $viewerId);
        }

        return response()->json(['status' => true, 'data' => array_values($groups)]);
    }

    private function serializeStory(Story $s, string $viewerId): array
    {
        $viewers = array_map('strval', (array) ($s->viewers ?? []));
        $mine = collect((array) ($s->reactions ?? []))->first(fn ($r) => (string) ($r['userId'] ?? '') === $viewerId);

        return [
            'id' => (string) $s->id, '_id' => (string) $s->id,
            'mediaType' => $s->media_type, 'mediaUrl' => $s->media_url,
            'caption' => $s->caption ?? '', 'overlayText' => $s->overlay_text ?? '',
            'stickers' => $s->stickers ?? [],
            'poll' => $this->mapPoll($s, $viewerId),
            'totalViews' => (int) $s->total_views,
            'reactions' => count((array) ($s->reactions ?? [])),
            'myReaction' => $mine['emoji'] ?? null,
            'expiresAt' => $s->expires_at?->toIso8601String(),
            'createdAt' => $s->created_at?->toIso8601String(),
            'viewed' => in_array($viewerId, $viewers, true),
        ];
    }

    private function mapPoll(Story $s, ?string $viewerId, bool $reveal = false): ?array
    {
        $poll = $s->poll;
        if (! is_array($poll) || empty($poll['question'])) {
            return null;
        }
        $options = array_values((array) ($poll['options'] ?? []));
        $voted = false;
        foreach ($options as $o) {
            if ($viewerId && in_array($viewerId, array_map('strval', (array) ($o['votes'] ?? [])), true)) {
                $voted = true;
            }
        }
        $isQuiz = ($poll['kind'] ?? 'poll') === 'quiz';
        $correct = (int) ($poll['correctIndex'] ?? -1);

        return [
            'question' => (string) $poll['question'],
            'kind' => $isQuiz ? 'quiz' : 'poll',
            'correct' => $isQuiz && ($reveal || $voted) && $correct >= 0 ? $correct : null,
            'options' => array_map(fn ($o) => [
                'text' => (string) ($o['text'] ?? ''),
                'votes' => count((array) ($o['votes'] ?? [])),
                'chosen' => (bool) ($viewerId && in_array($viewerId, array_map('strval', (array) ($o['votes'] ?? [])), true)),
            ], $options),
        ];
    }

    public function createStory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $mediaUrl = trim((string) $request->input('mediaUrl', ''));
        if ($mediaUrl === '') {
            return response()->json(['status' => false, 'message' => 'mediaUrl is required'], 400);
        }

        $poll = null;
        $rawPoll = $request->input('poll');
        if (is_array($rawPoll) && trim((string) ($rawPoll['question'] ?? '')) !== '') {
            $options = array_values(array_filter(array_map(fn ($t) => trim((string) (is_array($t) ? ($t['text'] ?? '') : $t)), (array) ($rawPoll['options'] ?? [])), fn ($t) => $t !== ''));
            if (count($options) >= 2) {
                $poll = [
                    'question' => mb_substr(trim((string) $rawPoll['question']), 0, 120),
                    'kind' => ($rawPoll['kind'] ?? 'poll') === 'quiz' ? 'quiz' : 'poll',
                    'correctIndex' => isset($rawPoll['correctIndex']) ? (int) $rawPoll['correctIndex'] : -1,
                    'options' => array_map(fn ($t) => ['text' => mb_substr($t, 0, 60), 'votes' => []], array_slice($options, 0, 4)),
                ];
            }
        }
        $stickers = collect((array) $request->input('stickers', []))->filter(fn ($st) => is_array($st))->map(fn ($st) => [
            'emoji' => mb_substr((string) ($st['emoji'] ?? ''), 0, 8),
            'x' => (float) ($st['x'] ?? 50), 'y' => (float) ($st['y'] ?? 50),
        ])->values()->take(10)->all();

        $s = Story::create([
            'user_id' => $user->id,
            'media_type' => $request->input('mediaType') === 'video' ? 'video' : 'image',
            'media_url' => $mediaUrl,
            'caption' => mb_substr((string) $request->input('caption', ''), 0, 300),
            'overlay_text' => mb_substr((string) $request->input('overlayText', ''), 0, 120),
            'stickers' => $stickers,
            'poll' => $poll,
            'reactions' => [],
            'viewers' => [],
            'expires_at' => now()->addDay(),
        ]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $s->id]], 201);
    }

    // POST /stories/{id}/react
    public function reactStory(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $emoji = mb_substr((string) $request->input('emoji', ''), 0, 8);
        if (! in_array($emoji, self::REACTIONS, true)) {
            return response()->json(['status' => false, 'message' => 'Unsupported reaction'], 400);
        }
        $s = Story::find($id);
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Story not found'], 404);
        }
        $uid = (string) $user->id;
        $reactions = array_values(array_filter((array) ($s->reactions ?? []), fn ($r) => (string) ($r['userId'] ?? '') !== $uid));
        $reactions[] = ['userId' => $uid, 'emoji' => $emoji];
        $s->reactions = $reactions;
        $s->save();
        if ((string) $s->user_id !== $uid) {
            Realtime::toUser($s->user_id, 'story-reaction', ['storyId' => (string) $s->id, 'from' => $user->username, 'emoji' => $emoji]);
        }

        return response()->json(['status' => true, 'data' => ['emoji' => $emoji]]);
    }

    // POST /stories/{id}/poll  { option: index }
    public function voteStoryPoll(Request $request, string $id): JsonResponse
    {
        if (! $this->p1('igHighlights')) {
            return response()->json(['status' => false, 'message' => 'Story polls are off'], 403);
        }
        $user = $request->attributes->get('authUser');
        $s = Story::find($id);
        $poll = $s?->poll;
        if (! $s || ! is_array($poll) || empty($poll['question'])) {
            return response()->json(['status' => false, 'message' => 'Poll not found'], 404);
        }
        $idx = $request->input('option');
        $options = array_values((array) ($poll['options'] ?? []));
        if (! is_numeric($idx) || (int) $idx < 0 || (int) $idx >= count($options)) {
            return response()->json(['status' => false, 'message' => 'Invalid option'], 400);
        }
        $uid = (string) $user->id;
        foreach ($options as $i => $o) {
            $votes = array_values(array_filter(array_map('strval', (array) ($o['votes'] ?? [])), fn ($v) => $v !== $uid));
            if ($i === (int) $idx) {
                $votes[] = $uid;
            }
            $options[$i]['votes'] = $votes;
        }
        $poll['options'] = $options;
        $s->poll = $poll;
        $s->save();

        return response()->json(['status' => true, 'data' => $this->mapPoll($s, $uid)]);
    }

    // POST /stories/{id}/highlight  (own story only)
    public function highlightStory(Request $request, string $id): JsonResponse
    {
        if (! $this->p1('igHighlights')) {
            return response()->json(['status' => false, 'message' => 'Highlights are off'], 403);
        }
        $user = $request->attributes->get('authUser');
        $s = Story::find($id);
        if (! $s || (int) $s->user_id !== (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Story not found'], 404);
        }
        $row = StoryHighlight::create([
            'user_id' => $s->user_id,
            'media_url' => $s->media_url,
            'media_type' => $s->media_type,
            'overlay_text' => $s->overlay_text ?? '',
            'caption' => $s->caption ?? '',
            'source_story_id' => $s->id,
        ]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $row->id]], 201);
    }

    // GET /highlights/{userId}
    public function highlights(string $userId): JsonResponse
    {
        $rows = StoryHighlight::where('user_id', $userId)->orderByDesc('id')->limit(24)->get();

        return response()->json(['status' => true, 'data' => $rows->map(fn ($r) => [
            'id' => (string) $r->id,
            'mediaUrl' => $r->media_url,
            'mediaType' => $r->media_type,
            'overlayText' => $r->overlay_text ?? '',
            'caption' => $r->caption ?? '',
        ])->all()]);
    }

    // ---------- Reports ----------
    // POST /reports  { targetType: user|feed|reel, targetId, reason, details }
    public function createReport(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $targetType = (string) $request->input('targetType', $request->input('target_type', ''));
        $targetId = trim((string) $request->input('targetId', $request->input('target_id', '')));
        if (! in_array($targetType, ['user', 'feed', 'reel', 'comment'], true)) {
            return response()->json(['status' => false, 'message' => 'Invalid target type'], 400);
        }
        if ($targetId === '' || ! ctype_digit($targetId)) {
            return response()->json(['status' => false, 'message' => 'targetId is required'], 400);
        }
        $reason = strtolower((string) ($request->input('reason') ?: 'other'));
        if (! in_array($reason, ['spam', 'harassment', 'inappropriate', 'fake', 'other'], true)) {
            return response()->json(['status' => false, 'message' => 'Invalid reason'], 400);
        }
        if ($targetType === 'user' && (int) $targetId === (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Cannot report yourself'], 400);
        }

        $report = SocialReport::updateOrCreate(
            ['reporter_id' => $user->id, 'target_type' => $targetType, 'target_id' => (int) $targetId],
            ['reason' => $reason, 'details' => mb_substr((string) $request->input('details', ''), 0, 500), 'status' => 'open'],
        );

        return response()->json([
            'status' => true,
            'data' => ['id' => (string) $report->id, 'status' => $report->status],
            'message' => 'Report submitted',
        ], 201);
    }

    public function viewStory(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $s = Story::find($id);
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Story not found'], 404);
        }
        $viewers = $s->viewers ?? [];
        if (! in_array((string) $user->id, array_map('strval', $viewers), true)) {
            $viewers[] = (string) $user->id;
            $s->viewers = $viewers;
            $s->total_views = count($viewers);
            $s->save();
        }

        return response()->json(['status' => true]);
    }

    public function storyViewers(string $id): JsonResponse
    {
        $s = Story::find($id);
        $ids = $s?->viewers ?? [];
        $users = User::whereIn('id', $ids)->get()->map(fn ($u) => $this->userMini($u))->all();

        return response()->json(['status' => true, 'data' => $users]);
    }

    // ---------- Reels ----------
    public function reels(Request $request): JsonResponse
    {
        $rows = Reel::where('status', 'published')->orderByDesc('id')->limit(50)->get();

        return response()->json(['status' => true, 'data' => $rows->map(function ($r) {
            return [
                'id' => (string) $r->id, '_id' => (string) $r->id,
                'user' => $this->userMini(User::find($r->user_id)),
                'videoUrl' => $r->video_url, 'caption' => $r->caption, 'musicTitle' => $r->music_title,
                'totalViews' => (int) $r->total_views, 'totalLikes' => (int) $r->total_likes,
                'totalComments' => (int) $r->total_comments,
                'createdAt' => $r->created_at?->toIso8601String(),
            ];
        })->all()]);
    }

    public function createReel(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $r = Reel::create([
            'user_id' => $user->id,
            'video_url' => $request->input('videoUrl'),
            'caption' => $request->input('caption'),
            'music_title' => $request->input('musicTitle'),
            'status' => 'published',
        ]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $r->id]]);
    }

    public function viewReel(string $id): JsonResponse
    {
        Reel::where('id', $id)->increment('total_views');

        return response()->json(['status' => true]);
    }

    // ---------- Direct messages ----------
    private function convoFor(int $a, int $b): DirectConversation
    {
        [$lo, $hi] = $a < $b ? [$a, $b] : [$b, $a];
        $c = DirectConversation::where('participant_a', $lo)->where('participant_b', $hi)->first();
        if (! $c) {
            $c = DirectConversation::create([
                'participant_a' => $lo, 'participant_b' => $hi,
                'initiated_by' => $a, 'request_status' => 'accepted',
            ]);
        }

        return $c;
    }

    private function serializeConvo(DirectConversation $c, int $meId): array
    {
        $otherId = (int) $c->participant_a === $meId ? $c->participant_b : $c->participant_a;

        return [
            'id' => (string) $c->id, '_id' => (string) $c->id,
            'participant' => $this->userMini(User::find($otherId)),
            'lastMessageAt' => $c->last_message_at?->toIso8601String(),
            'lastMessagePreview' => $c->last_message_preview,
            'requestStatus' => $c->request_status,
        ];
    }

    public function conversations(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $rows = DirectConversation::where('participant_a', $user->id)
            ->orWhere('participant_b', $user->id)
            ->orderByDesc('last_message_at')->get();

        return response()->json(['status' => true, 'data' => $rows->map(fn ($c) => $this->serializeConvo($c, (int) $user->id))->all()]);
    }

    public function startConversation(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        // web + app send `participantId` (Node contract)
        $recipientId = (int) ($request->input('recipientId') ?? $request->input('participantId'));
        if (! $recipientId || $recipientId === (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Invalid recipient'], 400);
        }
        $c = $this->convoFor((int) $user->id, $recipientId);

        return response()->json(['status' => true, 'data' => $this->serializeConvo($c, (int) $user->id)]);
    }

    public function messages(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $c = DirectConversation::find($conversationId);
        if (! $c || ! in_array((int) $user->id, [(int) $c->participant_a, (int) $c->participant_b], true)) {
            return response()->json(['status' => false, 'message' => 'Not allowed'], 403);
        }
        $rows = DirectMessage::where('conversation_id', $c->id)->orderBy('id')->limit(200)->get();

        return response()->json(['status' => true, 'data' => $rows->map(fn ($m) => [
            'id' => (string) $m->id, '_id' => (string) $m->id,
            'senderId' => (string) $m->sender_id,
            'body' => $m->body, 'attachments' => $m->attachments ?? [],
            'reactions' => array_values((array) ($m->reactions ?? [])),
            'readBy' => array_map('strval', (array) ($m->read_by ?? [])),
            'createdAt' => $m->created_at?->toIso8601String(),
        ])->all()]);
    }

    // POST /messages/conversations/{id}/accept — recipient accepts a DM request
    public function acceptConversation(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $c = DirectConversation::find($id);
        if (! $c || ! in_array((int) $user->id, [(int) $c->participant_a, (int) $c->participant_b], true)) {
            return response()->json(['status' => false, 'message' => 'Conversation not found'], 404);
        }
        if ((int) $c->initiated_by === (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Waiting for the other player'], 400);
        }
        $c->request_status = 'accepted';
        $c->save();

        return response()->json(['status' => true, 'data' => ['id' => (string) $c->id, 'requestStatus' => 'accepted']]);
    }

    // POST /messages/{conversationId}/{messageId}/react  { emoji }
    public function reactMessage(Request $request, string $conversationId, string $messageId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $c = DirectConversation::find($conversationId);
        if (! $c || ! in_array((int) $user->id, [(int) $c->participant_a, (int) $c->participant_b], true)) {
            return response()->json(['status' => false, 'message' => 'Conversation not found'], 404);
        }
        $emoji = mb_substr((string) $request->input('emoji', ''), 0, 8);
        if (! in_array($emoji, self::REACTIONS, true)) {
            return response()->json(['status' => false, 'message' => 'Unsupported reaction'], 400);
        }
        $m = DirectMessage::where('conversation_id', $c->id)->whereKey($messageId)->first();
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Message not found'], 404);
        }
        $uid = (string) $user->id;
        $reactions = array_values(array_filter((array) ($m->reactions ?? []), fn ($r) => (string) ($r['userId'] ?? '') !== $uid));
        $reactions[] = ['userId' => $uid, 'emoji' => $emoji];
        $m->reactions = $reactions;
        $m->save();
        Realtime::toRoom('dm:'.$c->id, 'message-reaction', ['conversationId' => (string) $c->id, 'messageId' => (string) $m->id, 'reactions' => $reactions]);

        return response()->json(['status' => true, 'data' => $reactions]);
    }

    public function sendMessage(Request $request, string $conversationId): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $c = DirectConversation::find($conversationId);
        if (! $c || ! in_array((int) $user->id, [(int) $c->participant_a, (int) $c->participant_b], true)) {
            return response()->json(['status' => false, 'message' => 'Not allowed'], 403);
        }
        $body = trim((string) $request->input('body', ''));
        if (! $body) {
            return response()->json(['status' => false, 'message' => 'Message is required'], 400);
        }
        $m = DirectMessage::create([
            'conversation_id' => $c->id, 'sender_id' => $user->id, 'body' => $body,
            'attachments' => $request->input('attachments', []), 'read_by' => [(string) $user->id],
        ]);
        $c->last_message_at = now();
        $c->last_message_preview = mb_substr($body, 0, 120);
        $c->save();

        return response()->json(['status' => true, 'data' => [
            'id' => (string) $m->id, 'senderId' => (string) $user->id, 'body' => $body,
            'createdAt' => $m->created_at?->toIso8601String(),
        ]]);
    }

    public function markRead(Request $request, string $conversationId): JsonResponse
    {
        return response()->json(['status' => true]);
    }

    // ---------- Search ----------
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json(['status' => true, 'data' => ['users' => [], 'posts' => []]]);
        }
        // `like` (not Postgres-only `ilike`): production is MySQL, whose default collation is case-insensitive
        $users = User::where('username', 'like', "%{$q}%")->limit(10)->get()->map(fn ($u) => $this->userMini($u))->all();
        $posts = Feed::where('status', 'published')
            ->where(function ($w) use ($q) {
                $w->where('title', 'like', "%{$q}%")->orWhere('description', 'like', "%{$q}%");
            })->limit(10)->get()->map(fn ($f) => ['id' => (string) $f->id, 'title' => $f->title, 'description' => $f->description])->all();

        return response()->json(['status' => true, 'data' => ['users' => $users, 'posts' => $posts]]);
    }

    // ---------- Settings ----------
    public function messagingSettings(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => ['allowFrom' => 'everyone', 'readReceipts' => true]]);
    }

    public function updateMessagingSettings(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $request->only(['allowFrom', 'readReceipts'])]);
    }

    public function profileSocialSettings(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => ['showActivity' => true, 'showStats' => true]]);
    }

    public function updateProfileSocialSettings(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $request->all()]);
    }
}
