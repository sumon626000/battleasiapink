<?php

namespace App\Console\Commands;

use App\Models\LfgApplication;
use App\Models\LfgPost;
use App\Models\SquadInvite;
use App\Support\M07\Lfg;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Module 07 — every minute: expire LFG posts + squad invites, send "post expiring" notices (idempotent). */
class LfgSweep extends Command
{
    protected $signature = 'ba:lfg-sweep';

    protected $description = 'Expire Squad Finder posts and squad invites; notify authors before a post expires';

    public function handle(): int
    {
        $expired = 0;
        LfgPost::whereIn('status', ['open', 'filled'])->where('expires_at', '<=', now())->orderBy('id')
            ->chunkById(200, function ($posts) use (&$expired) {
                foreach ($posts as $p) {
                    DB::transaction(function () use ($p, &$expired) {
                        $n = LfgPost::whereKey($p->id)->whereIn('status', ['open', 'filled'])->update(['status' => 'expired', 'closed_at' => now(), 'updated_at' => now()]);
                        if ($n) {
                            $expired++;
                            Lfg::cancelPending($p, 'Post expired');
                        }
                    });
                }
            });

        $notified = 0;
        $minutes = (int) Lfg::setting('expiring_notice_minutes', 30);
        if ($minutes > 0 && Lfg::enabled()) {
            $posts = LfgPost::where('status', 'open')->whereNull('expiring_notified_at')
                ->where('expires_at', '>', now())->where('expires_at', '<=', now()->addMinutes($minutes))
                ->where('created_at', '<=', now()->subMinutes(min($minutes, 10)))->limit(500)->get();
            foreach ($posts as $p) {
                $p->expiring_notified_at = now();
                $p->save();
                $pending = LfgApplication::where('post_id', $p->id)->where('status', 'pending')->count();
                Lfg::notify('lfg.post_expiring', (int) $p->user_id, [
                    'game' => Lfg::gameLabel($p->game_key), 'minutes' => (string) max(1, (int) ceil(now()->diffInMinutes($p->expires_at))),
                    'pending' => (string) $pending, 'entity_type' => 'lfg_post', 'entity_id' => (string) $p->id,
                ], "lfg:post:{$p->id}:expiring");
                $notified++;
            }
        }

        $invites = SquadInvite::where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);

        $this->info("lfg-sweep: expired={$expired} notified={$notified} invites_expired={$invites}");

        return self::SUCCESS;
    }
}
