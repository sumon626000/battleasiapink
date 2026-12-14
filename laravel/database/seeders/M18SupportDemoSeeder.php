<?php

namespace Database\Seeders;

use App\Models\Dispute;
use App\Models\DisputeOutcome;
use App\Models\SupportCannedReply;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\M18\Attachments;
use App\Support\M18\Disputes;
use App\Support\M18\SupportConfig;
use App\Support\M18\Tickets;
use Illuminate\Database\Seeder;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 18 sample data — every row is flagged is_demo:
 *  - one ticket in EVERY lifecycle status (new … reopened) for the demo players, with replies, internal notes,
 *    generated placeholder evidence (PNG), escalation, SLA breach, tags, ratings (incl. a low one)
 *  - disputes: open, reviewing, awaiting_info, resolved (result correction recorded, no money), rejected + pending appeal
 *  - demo canned replies
 * No notifications/emails are sent and NO money moves (no ledger rows). Requires DemoPlayersSeeder. Idempotent
 * (skips when demo tickets exist).
 *
 *   SEED_DEMO=true php artisan db:seed --class=M18SupportDemoSeeder
 *   php artisan ba:m18-demo-clean      # deletes ONLY these rows + files
 */
class M18SupportDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->info('M18 demo skipped (set SEED_DEMO=true).');

            return;
        }
        if (SupportTicket::where('is_demo', true)->exists()) {
            $this->command?->info('M18 demo already seeded.');

            return;
        }
        $players = User::where('email', 'like', 'demo-player-%@battleasia.demo')->orderBy('email')->limit(12)->get();
        if ($players->count() < 6) {
            $this->command?->warn('M18 demo needs DemoPlayersSeeder first (demo-player-NN@battleasia.demo).');

            return;
        }
        $staff = User::where('role_type', 'admin')->orderBy('id')->first();
        $staffId = $staff?->id;

        $png = $this->placeholderPng();
        $now = now();
        $specs = [
            // [status, category, priority, subject, user msg, staff reply?, note?, hoursAgo, extra]
            ['new', 'technical', 'normal', 'App freezes on the match list', 'The match list freezes for 5 seconds when I scroll on Android 13.', null, null, 1, []],
            ['open', 'account', 'normal', 'Cannot change my display name', 'It says the name is taken but nobody uses it.', null, 'Check username history table for a soft-deleted account.', 5, []],
            ['assigned', 'referral', 'low', 'Referral reward missing', 'My friend joined with my code 3 days ago but I got nothing.', null, null, 20, ['tags' => ['follow-up']]],
            ['in_progress', 'tournament', 'normal', 'Wrong kills counted in Erangel Classic', 'I had 7 kills, the result shows 4.', 'Thanks — we are checking the room recording now.', 'Recording requested from room host.', 30, ['evidence' => true]],
            ['waiting_user', 'wallet', 'high', 'bKash deposit pending', 'Paid 500 BDT via bKash 2 hours ago, still pending.', 'Please upload the bKash screenshot showing the transaction ID.', null, 26, []],
            ['escalated', 'wallet', 'urgent', 'Withdrawal stuck for 2 days', 'My withdrawal request is still processing after 48 hours.', null, 'Escalated to finance — payout provider ticket opened.', 52, ['breach' => true, 'tags' => ['vip', 'payment-proof']]],
            ['resolved', 'shop', 'normal', 'Cover purchase did not unlock', 'Bought the Neon cover but it is still locked.', 'Fixed — the cover is unlocked on your profile now.', null, 80, ['rating' => null]],
            ['closed', 'technical', 'low', 'Notifications not arriving', 'I do not get match reminders.', 'Notification permission was off on the device; turning it on fixed it.', null, 240, ['rating' => 5, 'comment' => 'Super fast, thanks!']],
            ['closed', 'tournament', 'normal', 'Room password did not work', 'Password was wrong for the 9 PM room.', 'The host changed it; we refunded nothing because the match was rescheduled.', null, 300, ['rating' => 2, 'comment' => 'Took too long to answer.']],
            ['reopened', 'account', 'high', 'Two-factor code not accepted', 'My authenticator codes are rejected.', 'Please make sure your phone time is set automatically.', null, 60, ['reopenReason' => 'Time is automatic and it still fails.']],
        ];

        foreach ($specs as $i => [$status, $cat, $prio, $subject, $userMsg, $reply, $note, $hoursAgo, $extra]) {
            $u = $players[$i % $players->count()];
            $created = $now->copy()->subHours($hoursAgo);
            $t = new SupportTicket([
                'user_id' => $u->id, 'category' => $cat, 'subject' => $subject, 'priority' => $prio, 'status' => 'new', 'channel' => $i % 3 === 0 ? 'apk' : 'web',
                'tags' => $extra['tags'] ?? [], 'sla_due_at' => SupportConfig::addSlaMinutes($created, SupportConfig::targetMinutes('first', $prio)),
                'resolution_due_at' => SupportConfig::addSlaMinutes($created, SupportConfig::targetMinutes('resolution', $prio)),
                'last_user_reply_at' => $created, 'user_read_at' => $created, 'is_demo' => true,
            ]);
            $t->created_at = $created;
            $t->updated_at = $created;
            $t->save();
            $t->number = 'T-'.str_pad((string) $t->id, 6, '0', STR_PAD_LEFT);
            $t->save();
            $m = $this->msg($t, $u->id, 'user', $userMsg, $created);
            Tickets::event($t, 'created', null, 'new', $u->id, 'user', null, false, ['channel' => $t->channel]);
            if (! empty($extra['evidence'])) {
                $a = Attachments::storeBytes($png, 'image/png', $u->id, 'demo-scoreboard.png');
                $a->forceFill(['owner_type' => 'ticket', 'owner_id' => $t->id, 'message_id' => $m->id])->save();
                $m->attachments = [$a->id];
                $m->save();
            }
            if ($status === 'new') {
                continue;
            }
            if ($staffId && $status !== 'open') {
                $t->assignee_id = $staffId;
                Tickets::event($t, 'assigned', null, (string) $staffId, $staffId, 'staff', 'Demo assignment', true);
            }
            if ($note && $staffId) {
                $this->msg($t, $staffId, 'staff', $note, $created->copy()->addMinutes(20), true);
            }
            if ($reply && $staffId) {
                $this->msg($t, $staffId, 'staff', $reply, $created->copy()->addMinutes(45));
                $t->first_response_at = $created->copy()->addMinutes(45);
                $t->last_staff_reply_at = $t->first_response_at;
            }
            if (! empty($extra['breach'])) {
                $t->sla_breached_at = $t->sla_due_at;
                $t->escalated_at = $t->sla_due_at;
                $t->escalation_level = 1;
                Tickets::event($t, 'sla_breach', null, 'first_response', null, 'system', 'First-response target missed', true);
            }
            $path = match ($status) {
                'open' => ['open'], 'assigned' => ['assigned'], 'in_progress' => ['assigned', 'in_progress'],
                'waiting_user' => ['in_progress', 'waiting_user'], 'escalated' => ['escalated'], 'resolved' => ['in_progress', 'resolved'],
                'closed' => ['in_progress', 'resolved', 'closed'], 'reopened' => ['in_progress', 'resolved', 'reopened'], default => [],
            };
            foreach ($path as $step) {
                $isUser = $step === 'reopened';
                Tickets::applyStatus($t, $step, $isUser ? $u->id : $staffId, $isUser ? 'user' : ($step === 'closed' ? 'system' : 'staff'),
                    match ($step) { 'escalated' => 'First-response SLA missed', 'closed' => 'Auto-closed 7 days after resolve',
                        'reopened' => $extra['reopenReason'] ?? null, 'waiting_user' => 'Need the payment screenshot', default => null });
            }
            if ($status === 'reopened') {
                $this->msg($t, $u->id, 'user', (string) $extra['reopenReason'], $now->copy()->subHours(2));
            }
            if (in_array($status, ['resolved', 'closed'], true) && $t->resolved_at) {
                $t->resolved_at = $created->copy()->addHours(3);
                if ($status === 'closed') {
                    $t->closed_at = $created->copy()->addDays(7);
                }
            }
            if (! empty($extra['rating'])) {
                $t->rating = $extra['rating'];
                $t->rating_comment = $extra['comment'] ?? null;
                $t->rated_at = $created->copy()->addHours(5);
                Tickets::event($t, 'rated', null, (string) $extra['rating'], $u->id, 'user');
            }
            $t->save();
        }

        // ---- disputes (no money: result correction recorded with amount 0; refund left pending) ----
        $d = function (User $u, string $status, string $reason, string $desc, string $linkedType, string $linkedId, array $set = []) {
            $row = Dispute::create(['user_id' => $u->id, 'status' => 'open', 'category' => $linkedType === 'match' ? 'match_result' : 'wallet',
                'linked_type' => $linkedType, 'linked_id' => $linkedId, 'subject' => '[DEMO] '.$reason, 'description' => $desc, 'is_demo' => true]);
            $row->forceFill($set + ['status' => $status])->save();

            return $row;
        };
        $p = $players;
        $d($p[0], 'open', 'Placement recorded wrong', 'I finished 2nd but was listed 6th.', 'match', 'demo-1');
        $rev = $d($p[1], 'reviewing', 'Kills not counted', 'Two kills in the final circle are missing.', 'match', 'demo-2', ['reviewer_id' => $staffId]);
        Disputes::event($rev, 'note', null, null, $staffId, 'staff', 'Asked room host for the replay.', true);
        $ai = $d($p[2], 'awaiting_info', 'Deposit credited twice then removed', 'Balance went up then down.', 'transaction', 'demo-3',
            ['reviewer_id' => $staffId, 'deadline_at' => now()->addHours(30)]);
        Disputes::event($ai, 'status', 'reviewing', 'awaiting_info', $staffId, 'staff', 'Please upload the bKash statement for that day.');
        $res = $d($p[3], 'resolved', 'Wrong placement on scoreboard', 'Scoreboard shows 5th; I was 3rd.', 'match', 'demo-4', [
            'reviewer_id' => $staffId, 'decision' => 'upheld', 'decision_reason' => 'Replay confirms 3rd place.', 'decided_by' => $staffId, 'decided_at' => now()->subDay(),
            'appeal_deadline_at' => now()->addDays(2), 'outcome_action' => 'result_correction', 'outcome_status' => 'executed']);
        Disputes::event($res, 'decision', 'reviewing', 'upheld', $staffId, 'staff', 'Replay confirms 3rd place.');
        $a = Attachments::storeBytes($png, 'image/png', $p[3]->id, 'demo-endscreen.png');
        $a->forceFill(['owner_type' => 'dispute', 'owner_id' => $res->id])->save();
        DisputeOutcome::create(['dispute_id' => $res->id, 'round' => 1, 'action' => 'result_correction', 'amount' => 0, 'user_id' => $p[3]->id,
            'status' => 'executed', 'idempotency_key' => "demo:dispute:{$res->id}:r1:result_correction", 'payload' => ['placement' => 3, 'kills' => 4, 'note' => 'Demo correction record — original result untouched'],
            'requested_by' => $staffId, 'executed_by' => $staffId, 'executed_at' => now()->subDay(), 'is_demo' => true]);
        $rej = $d($p[4], 'appealed', 'Entry fee refund for disconnect', 'Game crashed so I want my entry fee back.', 'match', 'demo-5', [
            'reviewer_id' => $staffId, 'decision' => 'rejected', 'decision_reason' => 'Disconnects on the player side are not refundable (rule 4.2).',
            'decided_by' => $staffId, 'decided_at' => now()->subDays(2), 'appeal_deadline_at' => now()->addDay(), 'appeal_status' => 'pending',
            'appeal_reason' => 'The server crashed for the whole lobby, not only me.', 'appealed_at' => now()->subHours(6), 'outcome_status' => 'not_required']);
        Disputes::event($rej, 'decision', 'reviewing', 'rejected', $staffId, 'staff', 'Disconnects on the player side are not refundable (rule 4.2).');
        Disputes::event($rej, 'appeal', 'rejected', 'appealed', $p[4]->id, 'user', 'The server crashed for the whole lobby, not only me.');

        foreach ([['[Demo] Escalated to finance', 'wallet', 'We escalated your case to our finance team. You will get an update within 24 hours.'],
            ['[Demo] Ask for replay', 'tournament', 'Could you share the replay code from the match so we can verify the kills?']] as [$title, $cat, $body]) {
            SupportCannedReply::firstOrCreate(['title' => $title], ['category' => $cat, 'body' => $body, 'locale' => 'en', 'is_demo' => true]);
        }
        $this->command?->info('M18 demo seeded: '.count($specs).' tickets, 5 disputes.');
    }

    private function msg(SupportTicket $t, ?int $author, string $type, string $body, $at, bool $internal = false): SupportTicketMessage
    {
        $m = new SupportTicketMessage(['ticket_id' => $t->id, 'author_id' => $author, 'author_type' => $type, 'body' => $body,
            'is_internal' => $internal, 'attachments' => [], 'is_demo' => true]);
        $m->created_at = $at;
        $m->updated_at = $at;
        $m->save();

        return $m;
    }

    /** 160x90 violet PNG "evidence placeholder" generated in memory (no real data). */
    private function placeholderPng(): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(160, 90);
            imagefill($im, 0, 0, imagecolorallocate($im, 122, 43, 245));
            imagestring($im, 3, 28, 38, 'DEMO EVIDENCE', imagecolorallocate($im, 255, 255, 255));
            ob_start();
            imagepng($im);
            imagedestroy($im);

            return (string) ob_get_clean();
        }

        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }
}
