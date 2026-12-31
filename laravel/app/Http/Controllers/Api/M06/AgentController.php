<?php

namespace App\Http\Controllers\Api\M06;

use App\Models\DepositHistory;
use App\Models\User;
use App\Support\M06\AgentAccess;
use App\Support\AdminAccess;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgentController
{
    public function profile(Request $r)
    {
        $u = $r->attributes->get('authUser');
        $a = DB::table('bac_agents')->where('user_id', $u->id)
            ->first(['id', 'business', 'country', 'status', 'code']);

        $result = ['manual'=>config('agent.manual') || DB::table('agent_manual_orders')->where('customer_id',$u->id)->orWhere('agent_id',$a?->id)->exists(),'markets'=>DB::table('bac_agent_markets')->where('enabled',true)->get(),'country'=>strtoupper((string)$u->country),'sandbox'=>app()->environment(['local','testing']) || AgentDesk::preview($u),'agent'=>null, 'application'=>$a ? ['id'=>$a->id,'status'=>$a->status] : null];
        if (AgentDesk::buyerPreview($u)) {
            $result['sandbox']=true;
            if (!$result['country']) $result['previewCountry']='BD';
        }
        $result['sellerAllowed']=AgentDesk::seller($u,$result['sandbox']);
        if (!$a || $a->status==='rejected') {
            $result['applicationCountries']=array_diff_key(\App\Support\M16\PersonalInfo::countries(),array_flip(DB::table('bac_agent_markets')->where('enabled',false)->pluck('country')->all()));
        }
        if (app()->environment('local') && !$result['country'] && $a?->status==='sandbox') $result['country']=$a->country;
        if ($a && ($a->status==='approved' || ((app()->environment('local') || AgentDesk::preview($u)) && $a->status==='sandbox'))) {
            $result['profile']=DB::table('bac_agents')->where('id',$a->id)->first(array_merge(['id','business','version','daily_limit'],\App\Support\M06\P2P::fields()));
            $result['profile']->stock=$a->status==='sandbox'?DB::table('bac_agents')->where('id',$a->id)->value('stock'):$u->balance;
            $result['profile']->trial=$a->status==='sandbox';
            \App\Support\M06\P2P::reputation([$result['profile']],$result['profile']->trial?'bac_agent_orders':'agent_manual_orders');
        }
        if (!$u->isAdminRole() && $a && $a->status === 'approved' && $u->email_verified && $u->phone_verified_at
            && $u->two_factor_enabled_at && AgentAccess::ready($u->id,$a->country)) {
            $result['agent'] = $a;
            if ($r->boolean('report')) {
                $r->validate(['page'=>'sometimes|integer|min:1|max:100000']);
                $rows = DepositHistory::where('client_meta->agentId', $a->id)
                    ->where('is_demo', false)->whereIn('status',['completed','pending','rejected']);
                $result['sales'] = (clone $rows)->selectRaw('status, COUNT(*) AS orders, SUM(coin_amount) AS bac')
                    ->groupBy('status')->get()->keyBy('status');
                $result['history'] = $rows->orderByDesc('id')->paginate(10,['id','created_at','coin_amount','status']);
            }
        }
        return response()->json(['status'=>true,'data'=>$result])->header('Cache-Control','private, no-store');
    }

    public function assign(Request $r)
    {
        if ($deny = AdminAccess::deny($r,'wallet.config')) return $deny;
        $actor = AdminAccess::actorId($r);
        $data = $r->validate(['user_id'=>'required|integer|min:1','business'=>'required|string|min:3|max:100']);
        abort_if(!$actor || (int)$data['user_id'] === $actor,403);
        $id = DB::transaction(function () use ($data,$actor) {
            $u = User::whereKey($data['user_id'])->lockForUpdate()->firstOrFail();
            abort_if($u->isAdminRole(),403,'Choose a player account.');
            $country = strtoupper((string)$u->country);
            abort_unless(DB::table('bac_agent_markets')->where('country',$country)->where('enabled',true)->exists(),422,'Market closed.');
            abort_unless(isset(\App\Support\M16\PersonalInfo::countries()[$country]),422,'Set the player country first.');
            $old = DB::table('bac_agents')->where('user_id',$u->id)->lockForUpdate()->first();
            abort_if($old && $old->status !== 'rejected',409,'Agent record already exists.');
            DB::table('bac_agents')->updateOrInsert(['user_id'=>$u->id],[
                'business'=>trim($data['business']),'country'=>$country,'status'=>'pending',
                'application'=>null,'language'=>null,'version'=>($old->version ?? 0)+1,'reason'=>null,'reviewed_by'=>null,'verification_ref'=>null,
                'created_at'=>$old->created_at ?? now(),'updated_at'=>now(),
            ]);
            $id = DB::table('bac_agents')->where('user_id',$u->id)->value('id');
            Audit::log($actor,'wallet.agent_assign','bac_agent',(string)$id,[],['user_id'=>$u->id,'status'=>'pending'],'Admin nomination');
            return $id;
        });
        return response()->json(['status'=>true,'data'=>['id'=>$id]],201);
    }

    public function index(Request $r)
    {
        if ($deny = AdminAccess::deny($r,'wallet.config')) return $deny;
        $r->validate(['page'=>'sometimes|integer|min:1|max:10000','country'=>'nullable|string|size:2',
            'status'=>'nullable|string|max:16','agent'=>'nullable|integer|min:1',
            'queue'=>'nullable|in:disputed,settlement,holds,review,cases,overdue']);
        $trial=app()->environment(['local','testing']);
        $summary=[
            'applications'=>DB::table('bac_agents')->whereIn('status',['pending','review','contacted','verification'])->count(),
            'approved'=>DB::table('bac_agents')->where('status','approved')->count(),
            'holds'=>DB::table('bac_agents as a')->whereExists(fn($q)=>$q->selectRaw('1')->from('fraud_holds')->whereColumn('user_id','a.user_id')->where('status','open'))->count(),
        ];
        if ($trial) {
            $summary['orders']=DB::table('bac_agent_orders')->selectRaw("COUNT(*) as total,
                COALESCE(SUM(status='disputed'),0) as disputes,
                COALESCE(SUM(IF(status='completed',amount,0)),0) as volume,
                COALESCE(SUM(IF(status='completed' AND requested_at IS NOT NULL AND settled_at IS NULL,commission_units,0)),0) as requested,
                COALESCE(SUM(IF(status='completed' AND settled_at IS NOT NULL,commission_units,0)),0) as paid")->first();
        }
        $markets=DB::table('bac_agent_markets')->get();
        foreach ($markets as $market) {
            $market->rate=\App\Support\M06\Rates::currency($market->currency)?->enabled
                ? \App\Support\M06\Rates::current($market->currency)?->bac_per_unit : null;
            $market->manual=\App\Support\M06\Channels::list('deposit',$market->country,false)
                ->filter(fn($ch)=>!$ch->currency_code || strtoupper($ch->currency_code)===$market->currency)
                ->filter(fn($ch)=>filled(\App\Support\M06\Channels::destination($ch)?->wallet_address))
                ->pluck('channel_name')->values();
        }
        $summary['manual']=DB::table('agent_manual_orders')->selectRaw("COUNT(*) as total,
            COUNT(CASE WHEN status='disputed' THEN 1 END) as cases,
            COUNT(CASE WHEN status in ('paid','reserved','requested') AND expires_at<=? THEN 1 END) as overdue,
            COALESCE(SUM(CASE WHEN status in ('paid','reserved','disputed') THEN amount ELSE 0 END),0) as held,
            COALESCE(SUM(CASE WHEN status='completed' AND settled_at is null THEN commission ELSE 0 END),0) as due",[now()])->first();
        $summary['exposure']=DB::table('agent_manual_orders')
            ->whereIn('status',['requested','reserved','paid','disputed','completed'])
            ->groupBy('currency')->orderBy('currency')
            ->selectRaw("currency,
                SUM(CASE WHEN status IN ('reserved','paid','disputed') THEN amount ELSE 0 END) AS held,
                SUM(CASE WHEN status='completed' AND settled_at IS NULL THEN commission ELSE 0 END) AS due,
                SUM(CASE WHEN status='disputed' THEN 1 ELSE 0 END) AS disputes,
                SUM(CASE WHEN status IN ('requested','reserved','paid') AND expires_at<=? THEN 1 ELSE 0 END) AS overdue",[now()])->get();
        $summary['late_orders']=DB::table('agent_manual_orders')
            ->whereIn('status',['requested','reserved','paid'])->where('expires_at','<=',now())
            ->orderBy('expires_at')->orderBy('id')->limit(10)
            ->get(['id','agent_id','currency','status','expires_at']);
        $summary['audit']=DB::table('audit_logs')->whereIn('entity_type',['bac_agent','agent_market','bac_agent_order','agent_manual_order','agent'])
            ->latest('id')->limit(12)->get(['id','actor_id','action','entity_type','entity_id','created_at']);
        $rows = DB::table('bac_agents as a')->join('users as u','u.id','=','a.user_id')
            ->when($r->filled('agent'),fn($q)=>$q->where('a.id',$r->integer('agent')))
            ->when($r->input('queue')==='review',fn($q)=>$q->whereIn('a.status',['pending','review','contacted','verification']))
            ->when($r->input('queue')==='holds',fn($q)=>$q->whereIn('a.user_id',DB::table('fraud_holds')->where('status','open')->select('user_id')))
            ->when($r->input('queue')==='cases',fn($q)=>$q->whereIn('a.id',DB::table('agent_manual_orders')->where('status','disputed')->select('agent_id')))
            ->when($r->input('queue')==='overdue',fn($q)=>$q->whereIn('a.id',DB::table('agent_manual_orders')->whereIn('status',['requested','reserved','paid'])->where('expires_at','<=',now())->select('agent_id')))
            ->when($trial && $r->input('queue')==='disputed',fn($q)=>$q->whereIn('a.id',DB::table('bac_agent_orders')->where('status','disputed')->select('agent_id')))
            ->when($trial && $r->input('queue')==='settlement',fn($q)=>$q->whereIn('a.id',DB::table('bac_agent_orders')->whereNotNull('requested_at')->whereNull('settled_at')->select('agent_id')))
            ->when($r->filled('status'),fn($q)=>$q->where('a.status',$r->string('status')->toString()))
            ->when($r->filled('country'),fn($q)=>$q->where('a.country',strtoupper($r->string('country')->toString())))
            ->select('a.*')
            ->selectSub(DB::table('bac_agent_messages')->whereColumn('agent_id','a.id')->where('role','agent')
                ->whereNull('order_id')->whereNull('seen_at')->selectRaw('COUNT(*)'),'unread')
            ->selectSub(DB::table('bac_agent_orders')->whereColumn('agent_id','a.id')->where('status','disputed')
                ->selectRaw('COUNT(*)'),'disputes')
            ->addSelect('u.kyc_status')
            ->selectSub(DB::table('login_attempts')->whereColumn('user_id','a.user_id')->where('success',false)
                ->whereIn('reason',['bad_password','2fa_failed'])->where('created_at','>=',now()->subMinutes(15))
                ->selectRaw('COUNT(*)'),'failed_logins')
            ->selectSub(AgentAccess::eligible()->whereColumn('principal.id','a.user_id')->whereRaw('UPPER(principal.country)=a.country'),'ready')
            ->selectSub(DB::table('fraud_holds')->whereColumn('user_id','a.user_id')->where('status','open')->selectRaw('COUNT(*)'),'holds')
            ->orderByDesc('a.updated_at')->orderByDesc('a.id')->paginate(15);
        $canReviewKyc=AdminAccess::allows($r->attributes->get('authUser'),'fraud.act');
        $reviews=$canReviewKyc ? DB::table('kyc_records')->whereIn('user_id',$rows->getCollection()->pluck('user_id'))
            ->get(['id','user_id','date_of_birth','status','updated_at'])->keyBy('user_id') : collect();
        foreach ($rows as $row) {
            $row->identity=$canReviewKyc?DB::table('agent_identity_reviews')->where('agent_id',$row->id)->value('status'):null;
            $row->kyc=$reviews->get($row->user_id);
            $row->ready = (bool)$row->ready;
            $row->application = $row->application ? decrypt($row->application) : null;
        }
        return response()->json(['status'=>true,'data'=>array_merge($rows->toArray(),['summary'=>$summary,'trialEnabled'=>$trial,'markets'=>$markets,
            'countryOptions'=>\App\Support\M16\PersonalInfo::countries(),
            'currencyOptions'=>DB::table('wallet_currencies')->where('enabled',1)->orderBy('code')->pluck('code'),
            'manualEnabled'=>(bool)config('agent.manual')])])->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $r, int $id)
    {
        if ($deny = AdminAccess::deny($r,'wallet.config')) return $deny;
        $data = $r->validate(['version'=>'sometimes|integer|min:1','status'=>'required|in:review,contacted,verification,approved,rejected,suspended,frozen',
            'reason'=>'required|string|min:4|max:250',
            'verification_ref'=>'required_if:status,approved|nullable|string|max:80']);
        $actor = AdminAccess::actorId($r);
        DB::transaction(function () use ($id,$data,$actor) {
            $a = DB::table('bac_agents')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$a,404);
            abort_if(isset($data['version']) && (int)$data['version']!==(int)$a->version,409,'This record changed. Refresh first.');
            abort_if(!$actor,403);
            abort_if((int)$a->user_id === (int)$actor,403,'Self-review is not allowed.');
            $to = $data['status'];
            if ($to==='contacted') {
                abort_unless(DB::table('bac_agent_messages')->where('agent_id',$id)->whereNull('order_id')
                    ->where('created_at','>=',$a->created_at)->where('role','admin')->where('private',false)->exists(),422,'Send an applicant message first.');
            }
            $allowed = ['sandbox'=>['suspended'],'pending'=>['review','rejected'],'review'=>['contacted','rejected'],
                'contacted'=>['verification','rejected'],'verification'=>['approved','rejected'],
                'approved'=>['suspended','frozen'],'suspended'=>['approved','frozen'],'frozen'=>['suspended']];
            abort_unless(in_array($to,$allowed[$a->status] ?? [],true),409,'Refresh the application status.');
            $patch = ['version'=>$a->version+1,'status'=>$to,'reason'=>$data['reason'],'reviewed_by'=>$actor,'updated_at'=>now()];
            if ($to!=='approved') {
                $patch['p2p_enabled']=false;
                $patch['available']=false;
                $active=DB::table('agent_manual_orders')->where('agent_id',$id);
                (clone $active)->where('status','requested')->update(['status'=>'cancelled','updated_at'=>now()]);
                (clone $active)->whereIn('status',['paid','reserved'])->update([
                    'status'=>'disputed','dispute_reason'=>'Agent access paused. Staff review required.','updated_at'=>now()
                ]);
            }
            if ($to === 'approved') {
                $u = User::findOrFail($a->user_id);
                abort_unless(DB::table('bac_agent_markets')->where('country',$a->country)->where('enabled',true)->exists(),422,'Market closed.');
                abort_unless(AgentAccess::ready($u->id,$a->country),422,'Verify identity, country, account security and open holds before approval.');
                $patch['code'] = $a->code ?: strtoupper(Str::random(12));
                $patch['verification_ref'] = $data['verification_ref'];
            }
            DB::table('bac_agents')->where('id',$id)->update($patch);
            Audit::log($actor,'wallet.agent_review','bac_agent',(string)$id,['status'=>$a->status],['status'=>$to],$data['reason']);
        });
        return response()->json(['status'=>true,'data'=>['id'=>$id]]);
    }
}
