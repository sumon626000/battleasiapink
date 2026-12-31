<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;

/**
 * Mirrors Node utils/match-history.ts buildMyMatchHistory: one row per
 * participation in a completed match, with rank / kills / winnings and a
 * nested `match` summary. Used by /v2/users/match-history and
 * /v2/games/matches/history/* so web + app read the same shape.
 */
class MatchHistory
{
    public static function forUser($userId, int $limit = 100): array
    {
        $rows = MatchParticipant::where('user_id', $userId)
            ->orderByDesc('joined_at')->orderByDesc('id')->limit($limit)->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $matches = GameMatch::whereIn('id', $rows->pluck('match_id')->unique())
            ->where('status', 'complete')->get()->keyBy('id');
        $names = Game::whereIn('id', $matches->pluck('game_id')->unique())->pluck('name', 'id');

        $out = [];
        foreach ($rows as $p) {
            $m = $matches->get($p->match_id);
            if (! $m) {
                continue;
            }
            $entry = null;
            foreach ((array) $m->results as $r) {
                if (is_array($r) && (string) ($r['participantId'] ?? '') === (string) $p->id) {
                    $entry = $r;
                    break;
                }
            }
            if ($entry === null) {
                foreach ((array) $m->results as $r) {
                    if (is_array($r) && (string) ($r['userId'] ?? '') === (string) $p->user_id) {
                        $entry = $r;
                        break;
                    }
                }
            }
            if (($entry['status'] ?? '') === 'no_show') continue;
            $winnings = (float) ($entry['winPrize'] ?? 0) + (float) ($entry['bonus'] ?? 0) + (float) ($entry['placePoint'] ?? 0);
            $gameName = (string) ($names[$m->game_id] ?? '');
            $schedule = $m->match_schedule?->toIso8601String();
            $joinedAt = $p->joined_at?->toIso8601String();
            $matchSummary = [
                'id' => (string) $m->id,
                'matchName' => $m->match_name,
                'matchType' => $m->match_type,
                'teamType' => $m->team_type,
                'map' => $m->map,
                'matchSchedule' => $schedule,
                'entryFee' => (float) $m->entry_fee,
                'banner' => $m->banner ?: '',
                'gameName' => $gameName,
                'status' => $m->status,
            ];

            $out[] = [
                '_id' => (string) $p->id,
                'id' => (string) $p->id,
                'matchId' => (string) $m->id,
                'matchName' => $m->match_name,
                'matchType' => $m->match_type,
                'teamType' => $m->team_type,
                'map' => $m->map,
                'matchSchedule' => $schedule,
                'entryFee' => (float) $p->entry_fee,
                'banner' => $m->banner ?: '',
                'gameName' => $gameName,
                'status' => $m->status,
                'kills' => (int) ($p->kills ?: ($entry['kills'] ?? 0)),
                'rank' => $p->placement ?? ($entry['placement'] ?? null),
                'placement' => $p->placement ?? ($entry['placement'] ?? null),
                'points' => (int) $p->points,
                'isWinner' => ($entry['status'] ?? '') === 'winner',
                'amountWon' => $winnings,
                'winnings' => $winnings,
                'createdAt' => $joinedAt,
                'joinedAt' => $joinedAt,
                'match' => $matchSummary,
            ];
        }

        return $out;
    }
}
