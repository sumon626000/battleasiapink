<?php
namespace App\Support\M06;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;

final class AgentAccess
{
    public static function eligible(): Builder
    {
        return DB::table('users as principal')
            ->join('kyc_records as identity','identity.user_id','=','principal.id')
            ->where('principal.status',1)->whereNull('principal.locked_at')
            ->whereNotIn('principal.role_type',['admin','official','agent'])
            ->where('principal.email_verified',1)->whereNotNull('principal.phone_verified_at')
            ->whereNotNull('principal.two_factor_enabled_at')
            ->whereNotNull('principal.wallet_pin_hash')->where('principal.wallet_pin_hash','<>','')
            ->where(fn($q)=>$q->whereNull('principal.wallet_pin_locked_until')->orWhere('principal.wallet_pin_locked_until','<=',now()))
            ->where('principal.kyc_status','approved')->where('identity.status','approved')
            ->whereNotNull('identity.reviewer')->whereColumn('identity.reviewer','<>','principal.id')
            ->where('identity.date_of_birth','<=',now()->subYearsNoOverflow(18)->toDateString())
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('fraud_holds as hold')
                ->whereColumn('hold.user_id','principal.id')->where('hold.status','open'))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('bac_agents as applicant')
                ->whereColumn('applicant.user_id','principal.id')
                ->whereIn('applicant.status',['verification','approved','suspended','frozen'])
                ->whereNotExists(fn($docs)=>$docs->selectRaw('1')->from('agent_identity_reviews as doc')
                    ->whereColumn('doc.agent_id','applicant.id')->whereColumn('doc.dob','identity.date_of_birth')
                    ->whereColumn('doc.country','applicant.country')->where('doc.status','approved')
                    ->whereColumn('doc.reviewer','<>','principal.id')))
            ->select('principal.id');
    }

    public static function ready(int $id,string $country): bool
    {
        return self::eligible()->where('principal.id',$id)->whereRaw('UPPER(principal.country)=?',[$country])->exists();
    }

    public static function restricted(int $id): bool
    {
        return DB::table('fraud_holds')->where('user_id',$id)->where('status','open')->exists()
            || !DB::table('users')->where('id',$id)->where('status',1)->whereNull('locked_at')->exists();
    }
}
