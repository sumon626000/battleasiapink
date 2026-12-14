<?php

namespace App\Console\Commands;

use App\Models\Dispute;
use App\Models\DisputeOutcome;
use App\Models\SupportAttachment;
use App\Models\SupportCannedReply;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Support\M18\Attachments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes ONLY Module 18 demo rows (is_demo = true) and their private files. History rows of demo cases go with them. */
class M18DemoClean extends Command
{
    protected $signature = 'ba:m18-demo-clean';

    protected $description = 'Remove Module 18 demo tickets, disputes, attachments and canned replies (is_demo only)';

    public function handle(): int
    {
        $ticketIds = SupportTicket::where('is_demo', true)->pluck('id');
        $disputeIds = Dispute::where('is_demo', true)->where('subject', 'like', '[DEMO]%')->pluck('id'); // M01's demo dispute is cleaned by ba:m01-demo-clean
        $atts = SupportAttachment::where('is_demo', true)->get();
        foreach ($atts as $a) {
            if ($a->path && is_file(Attachments::absPath($a))) {
                @unlink(Attachments::absPath($a));
            }
        }
        DB::transaction(function () use ($ticketIds, $disputeIds) {
            SupportAttachment::where('is_demo', true)->delete();
            SupportTicketMessage::whereIn('ticket_id', $ticketIds)->delete();
            DB::table('support_ticket_events')->whereIn('ticket_id', $ticketIds)->delete(); // demo history only
            SupportTicket::whereIn('id', $ticketIds)->delete();
            DisputeOutcome::where('is_demo', true)->delete();
            DB::table('dispute_events')->whereIn('dispute_id', $disputeIds)->delete();
            Dispute::whereIn('id', $disputeIds)->delete();
            SupportCannedReply::where('is_demo', true)->delete();
        });
        $this->info("Removed {$ticketIds->count()} demo tickets, {$disputeIds->count()} demo disputes, {$atts->count()} demo files.");

        return self::SUCCESS;
    }
}
