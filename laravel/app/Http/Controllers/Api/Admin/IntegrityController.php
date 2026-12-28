<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\FraudHold;
use App\Models\KycRecord;
use App\Models\LedgerEntry;
use App\Models\MatchReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrityController extends Controller
{
    private function limit(Request $r): int
    {
        return max(1, min(200, (int) $r->query('limit', 50)));
    }

    private function list(array $rows): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function ledger(Request $r): JsonResponse
    {
        $reserve = (float) (AppSettings::get('reserveBac', 0));
        $rows = LedgerEntry::orderByDesc('id')->limit($this->limit($r))->get()->map(fn ($e) => [
            'id' => (string) $e->id,
            '_id' => (string) $e->id,
            'debitAccount' => $e->debit_account,
            'creditAccount' => $e->credit_account,
            'amount' => (float) $e->amount,
            'userId' => $e->user_id ? (string) $e->user_id : null,
            'refType' => $e->ref_type,
            'refId' => $e->ref_id ? (string) $e->ref_id : null,
            'reserve' => $reserve,
            'createdAt' => optional($e->created_at)->toIso8601String(),
        ])->all();

        return $this->list($rows);
    }

    public function kyc(Request $r): JsonResponse
    {
        $rows = KycRecord::orderByDesc('id')->limit($this->limit($r))->get()->map(fn ($k) => [
            'id' => (string) $k->id,
            '_id' => (string) $k->id,
            'userId' => (string) $k->user_id,
            'dateOfBirth' => optional($k->date_of_birth)->toDateString(),
            'status' => $k->status,
            'reviewer' => $k->reviewer ? (string) $k->reviewer : null,
            'createdAt' => optional($k->created_at)->toIso8601String(),
        ])->all();

        return $this->list($rows);
    }

    public function fraudHolds(Request $r): JsonResponse
    {
        $rows = FraudHold::orderByDesc('id')->limit($this->limit($r))->get()->map(fn ($h) => [
            'id' => (string) $h->id,
            '_id' => (string) $h->id,
            'userId' => (string) $h->user_id,
            'kind' => $h->kind,
            'status' => $h->status,
            'reason' => $h->reason,
            // Wave 2: holds owned by a module are decided in that module's queue (pays / rejects through its own logic)
            'manageUrl' => self::holdOwnerUrl($h),
            'createdAt' => optional($h->created_at)->toIso8601String(),
        ])->all();

        return $this->list($rows);
    }

    public function disputes(Request $r): JsonResponse
    {
        $rows = Dispute::orderByDesc('id')->limit($this->limit($r))->get()->map(fn ($d) => [
            'id' => (string) $d->id,
            '_id' => (string) $d->id,
            'userId' => (string) $d->user_id,
            'matchId' => $d->match_id ? (string) $d->match_id : null,
            'subject' => $d->subject,
            'status' => $d->status,
            'manageUrl' => '/support/disputes/'.$d->id, // Module 18 dispute desk owns decisions
            'createdAt' => optional($d->created_at)->toIso8601String(),
        ])->all();

        return $this->list($rows);
    }

    public function matchReports(Request $r): JsonResponse
    {
        $rows = MatchReport::orderByDesc('id')->limit($this->limit($r))->get()->map(fn ($m) => [
            'id' => (string) $m->id,
            '_id' => (string) $m->id,
            'matchId' => (string) $m->match_id,
            'reporterId' => $m->reporter_id ? (string) $m->reporter_id : null,
            'targetUserId' => $m->target_user_id ? (string) $m->target_user_id : null,
            'reason' => $m->reason,
            'detail' => $m->detail ?? '',
            'status' => $m->status,
            'createdAt' => optional($m->created_at)->toIso8601String(),
        ])->all();

        return $this->list($rows);
    }

    public function audit(Request $r): JsonResponse
    {
        $rows = AuditLog::orderByDesc('id')->limit($this->limit($r))->get()->map(fn ($a) => [
            'id' => (string) $a->id,
            '_id' => (string) $a->id,
            'actorId' => $a->actor_id ? (string) $a->actor_id : null,
            'action' => $a->action,
            'entityType' => $a->entity_type,
            'entityId' => $a->entity_id,
            'createdAt' => optional($a->created_at)->toIso8601String(),
        ])->all();

        return $this->list($rows);
    }

    public function fingerprints(Request $r): JsonResponse
    {
        return $this->list([]);
    }

    public function ocr(Request $r): JsonResponse
    {
        return $this->list([]);
    }

    public function ops(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'reserveBac' => (float) AppSettings::get('reserveBac', 0),
            'highValueWithdrawBac' => (float) AppSettings::get('highValueWithdrawBac', 1000),
            'pendingKyc' => KycRecord::where('status', 'pending')->count(),
            'openFraudHolds' => FraudHold::where('status', 'open')->count(),
            'openDisputes' => Dispute::whereIn('status', ['open', 'reviewing'])->count(),
            'openMatchReports' => MatchReport::whereIn('status', ['open', 'reviewing'])->count(),
        ]]);
    }

    public function patchKyc(Request $r, string $id): JsonResponse
    {
        if ($deny = \App\Support\AdminAccess::deny($r, 'fraud.act')) return $deny;
        $data = $r->validate(['status'=>'required|in:pending,approved,rejected','expected_dob'=>'sometimes|date_format:Y-m-d']);
        $actor = \App\Support\AdminAccess::actorId($r);
        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $actor, $data) {
            $row = KycRecord::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if(!$actor || (int)$row->user_id === $actor,403);
            $user = \App\Models\User::whereKey($row->user_id)->lockForUpdate()->firstOrFail();
            if ($data['status']==='approved') {
                abort_unless($row->date_of_birth && $row->date_of_birth->lte(now()->subYearsNoOverflow(18)),422,'Check date of birth.');
            }
            if (isset($data['expected_dob'])) {
                abort_unless($row->status==='pending' && $row->date_of_birth?->toDateString()===$data['expected_dob'],409,'Refresh the review queue.');
            }
            $before = $row->status;
            $row->status = $data['status'];
            $row->reviewer = $actor;
            $row->save();
            $user->kyc_status = $row->status;
            $user->save();
            \App\Support\Audit::log($actor,'integrity.kyc_review','kyc_record',(string)$row->id,['status'=>$before],['status'=>$row->status]);
        });

        return response()->json(['status' => true]);
    }

    public function patchFraudHold(Request $r, string $id): JsonResponse
    {
        if ($deny = \App\Support\AdminAccess::deny($r,'fraud.act')) return $deny;
        $row = FraudHold::find($id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        // Wave 2: a hold that belongs to a module (e.g. a held mission claim) must be approved / rejected in that module's
        // queue so the claim row, the reward payment and the player notification stay consistent — never flipped here.
        if ($url = self::holdOwnerUrl($row)) {
            return response()->json(['status' => false, 'code' => 'owned_by_module', 'manageUrl' => $url,
                'message' => $row->kind === 'mission_claim' ? 'This hold belongs to a mission claim. Approve or reject it in the Missions Center review queue.' : 'This hold belongs to a fraud case. Release it from the case in the Fraud center.'], 409);
        }
        $status = (string) $r->input('status', 'released');
        if (! in_array($status, ['open', 'released', 'rejected'], true)) {
            return response()->json(['status' => false, 'message' => 'Invalid status'], 422);
        }
        $before = $row->status;
        $row->status = $status;
        $row->save();
        \App\Support\Audit::log(\App\Support\AdminAccess::actorId($r), 'integrity.fraud_hold_'.$status, 'fraud_hold', (string) $row->id, ['status' => $before], ['status' => $status], $r->input('reason') ? (string) $r->input('reason') : null);

        return response()->json(['status' => true]);
    }

    /** Admin URL of the module queue that owns a fraud hold (null = generic hold, decided on the Integrity page). */
    private static function holdOwnerUrl(FraudHold $h): ?string
    {
        return match ((string) $h->kind) {
            'mission_claim' => '/engagement/missions-center?tab=review',
            'wallet', 'verification' => '/fraud?tab=cases&user='.$h->user_id, // Module 20 fraud center
            default => null,
        };
    }

    public function patchMatchReport(Request $r, string $id): JsonResponse
    {
        $row = MatchReport::find($id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $row->status = (string) $r->input('status', $row->status);
        $row->save();

        return response()->json(['status' => true]);
    }

    public function patchDispute(Request $r, string $id): JsonResponse
    {
        $row = Dispute::find($id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        // Wave 2: disputes are decided in the Module 18 dispute desk (immutable decisions, outcomes, appeals, audit).
        return response()->json(['status' => false, 'code' => 'owned_by_module', 'manageUrl' => '/support/disputes/'.$row->id,
            'message' => 'Disputes are decided in the Support → Disputes desk.'], 409);
    }

    public function patchOcr(Request $r, string $id): JsonResponse
    {
        // No OCR records persisted yet; accept the action as a no-op so the UI succeeds.
        return response()->json(['status' => true]);
    }

    public function putReserve(Request $r): JsonResponse
    {
        $n = (float) $r->input('reserveBac', 0);
        $this->setSetting('reserveBac', $n);

        return response()->json(['status' => true, 'data' => ['reserveBac' => $n]]);
    }

    public function putHighValue(Request $r): JsonResponse
    {
        $n = (float) $r->input('highValueWithdrawBac', 0);
        $this->setSetting('highValueWithdrawBac', $n);

        return response()->json(['status' => true, 'data' => ['highValueWithdrawBac' => $n]]);
    }

    private function setSetting(string $key, $value): void
    {
        $s = AppSettings::global();
        $data = $s->data ?? [];
        $data[$key] = $value;
        $s->data = $data;
        $s->save();
    }
}
