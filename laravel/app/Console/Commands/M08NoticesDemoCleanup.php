<?php

namespace App\Console\Commands;

use App\Models\Notice;
use App\Models\NoticeUserState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Module 08 — delete ONLY demo notices (is_demo = true) and their per-user states. */
class M08NoticesDemoCleanup extends Command
{
    protected $signature = 'ba:notices-demo-cleanup';

    protected $description = 'Delete demo notices (is_demo = true) and their read/dismiss states';

    public function handle(): int
    {
        $ids = Notice::where('is_demo', true)->pluck('id')->all();
        DB::transaction(function () use ($ids) {
            NoticeUserState::whereIn('notice_id', $ids)->delete();
            Notice::whereIn('id', $ids)->where('is_demo', true)->delete();
        });
        $this->info('Deleted '.count($ids).' demo notices.');

        return self::SUCCESS;
    }
}
