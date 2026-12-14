<?php

namespace App\Console\Commands;

use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Support\M01\Tournament;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Module 01: emit `tournament.reminder` (admin-set offsets, e.g. 15/5/1 min before start) and
 * `tournament.room_ready` (when the room ID unlocks) to joined players. Scheduled every minute.
 * Idempotent: Events::emit keys are per match/offset (and per room id), so re-runs never double-send.
 */
class MatchReminders extends Command
{
    protected $signature = 'ba:match-reminders {--grace=3 : Minutes after an offset during which a missed reminder is still sent}';

    protected $description = 'Send match start reminders and room-ready notices to joined players';

    public function handle(): int
    {
        $grace = max(1, (int) $this->option('grace'));
        $offsets = array_values(array_unique(array_filter(array_map('intval', (array) Tournament::setting('reminder_offsets', [15, 5, 1])), fn ($o) => $o > 0)));
        $lookahead = max([0, ...$offsets, (int) Tournament::setting('room_release_minutes', 15)]) + $grace + 1;
        $now = now();

        $matches = GameMatch::whereIn('status', ['active', 'start'])
            ->whereNotNull('match_schedule')
            ->whereBetween('match_schedule', [$now->copy()->subMinutes(5), $now->copy()->addMinutes(max($lookahead, 1440))])
            ->get();

        $sent = ['reminder' => 0, 'room_ready' => 0];
        foreach ($matches as $m) {
            $start = Carbon::parse($m->match_schedule);
            $userIds = null;
            $users = function () use (&$userIds, $m) {
                return $userIds ??= MatchParticipant::where('match_id', $m->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            };

            foreach ($offsets as $o) {
                $at = $start->copy()->subMinutes($o);
                if ($now->gte($at) && $now->lt($at->copy()->addMinutes($grace)) && $now->lt($start)) {
                    foreach ($users() as $uid) {
                        Tournament::emit('tournament.reminder', $uid, $m, [
                            'minutes' => (string) $o, 'start_time' => $start->format('M j, g:i A').' UTC',
                        ], "match:{$m->id}:reminder:{$o}");
                        $sent['reminder']++;
                    }
                }
            }

            if (Tournament::setting('room_ready_notify', true) && trim((string) $m->room_id) !== '' && Tournament::roomReleased($m)
                && $now->lt($start->copy()->addMinutes(30))) {
                $roomKey = substr(md5((string) $m->room_id), 0, 10);
                foreach ($users() as $uid) {
                    Tournament::emit('tournament.room_ready', $uid, $m, ['start_time' => $start->format('M j, g:i A').' UTC'], "match:{$m->id}:room_ready:{$roomKey}");
                    $sent['room_ready']++;
                }
            }
        }

        $this->info(sprintf('match-reminders: matches=%d reminder_emits=%d room_ready_emits=%d (duplicates are skipped by Events idempotency)', $matches->count(), $sent['reminder'], $sent['room_ready']));

        return self::SUCCESS;
    }
}
