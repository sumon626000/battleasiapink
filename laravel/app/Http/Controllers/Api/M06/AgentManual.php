<?php
namespace App\Http\Controllers\Api\M06;

use App\Models\{BalanceHistory, User};
use App\Support\{AdminAccess, Audit, Ledger};
use App\Support\M06\{AgentAccess, Rates};
use App\Support\M06\ManualChat;
use App\Support\M06\P2P;
use App\Support\M06\OrderPayout;
use App\Support\M16\WalletPin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AgentManual
{
    public function player(Request $r) { return $this->handle($r,false); }
    public function admin(Request $r) {
        if ($deny=AdminAccess::deny($r,'wallet.config')) return $deny;
        return $this->handle($r,true);
    }

    public static function expire(): void {
        DB::table('agent_identity_reviews')->where('status','pending')->where('created_at','<',now()->subDays(7))
            ->update(['status'=>'rejected','document'=>null,'updated_at'=>now()]);
        foreach (['requested'=>'cancelled','reserved'=>'disputed','paid'=>'disputed'] as $from=>$to) {
            DB::table('agent_manual_orders')->where('status',$from)->where('expires_at','<=',now())
                ->update(['status'=>$to,'updated_at'=>now(),'dispute_reason'=>$to==='disputed'?'Review required after timeout · '.$from:null]);
        }
    }

    private function handle(Request $r,bool $admin) {
        $u=$r->attributes->get('authUser');
        $uid=(int)$u->id;
        $action=$r->isMethod('post')?$r->validate(['action'=>'required|string'])['action']:'list';
        $identity=in_array($action,['upload','inspect','approve','reject'],true);
        if ($identity && $admin && ($deny=AdminAccess::deny($r,'fraud.act'))) return $deny;
        if (!$admin && !$identity && !in_array($action,['list','message','thread','attachment'],true)) {
            abort_unless(WalletPin::has($u->fresh()),403,'Set a wallet PIN first.');
            if ($deny=WalletPin::guard($r,$u)) return $deny;
        }
        $r->validate(['page'=>'sometimes|integer|min:1|max:100000']);
        $out=DB::transaction(function() use($r,$admin,$uid,$action,$identity,$u) {
            if ($action==='market') {
                abort_unless($admin,403);
                $d=$r->validate(['country'=>'required|string|size:2','enabled'=>'required|boolean']);
                $q=DB::table('bac_agent_markets')->where('country',$d['country']);
                $m=$q->lockForUpdate()->first();
                abort_unless($m,404);
                abort_if($d['enabled'] && (!$m->enabled || !config('agent.manual') || !Rates::currency($m->currency)?->enabled || !(Rates::current($m->currency)?->bac_per_unit>0)),422,'Enable server trading and configure this market rate first.');
                $q->update(['manual_trading'=>$d['enabled']]);
                Audit::log($uid,'agent.manual_market','agent_market',$m->country,['enabled'=>$m->manual_trading],$d);
                return ['saved'=>true];
            }
            if ($action==='list' && !$admin && !$r->integer('agent_id')) {
                $country=strtoupper((string)$u->country);
                $offers=config('agent.manual')?DB::table('bac_agents')->where('country',$country)
                    ->where('status','approved')->where('user_id','<>',$uid)->where('daily_limit','>',0)
                    ->whereIn('user_id',AgentAccess::eligible())
                    ->whereIn('user_id',User::whereRaw('UPPER(country)=?',[$country])->select('id'))
                    ->when($r->input('side')==='buy',fn($q)=>$q->whereIn('user_id',User::where('balance','>=',max(1,$r->integer('amount')))->select('id')))
                    ->whereIn('country',DB::table('bac_agent_markets')->where('manual_trading',1)->where('enabled',1)->select('country'))
                    ->tap(fn($q)=>P2P::listed($q))
                    ->select('id','business','language','methods','daily_limit',...P2P::fields())
                    ->selectSub(User::select('avatar')->whereColumn('users.id','bac_agents.user_id'),'avatar')
                    ->get()->each(fn($card)=>P2P::card($card)):[];
                $history=DB::table('agent_manual_orders')->where('customer_id',$uid)->distinct()->pluck('agent_id');
                $prefs=DB::table('bac_agent_preferences')->where('customer_id',$uid)->get()->keyBy('agent_id');
                $recent=DB::table('agent_manual_orders')->where('customer_id',$uid)->where('status','completed')->orderByDesc('id')->limit(30)->get(['agent_id','amount','side'])->unique('agent_id')->keyBy('agent_id');
                $usage=DB::table('agent_manual_orders')->whereIn('agent_id',collect($offers)->pluck('id'))->where('created_at','>=',now()->startOfDay())->where('status','<>','cancelled')
                    ->selectRaw('agent_id,sum(amount) as used,count(*) as volume')->groupBy('agent_id')->get()->keyBy('agent_id');
                $allowed = DB::table('bac_agent_markets')->where('country',$country)->value('payout_methods');
                foreach($offers as $offer) {
                    $offer->methods = implode(', ', OrderPayout::methods($offer,$allowed));
                    $row=$usage->get($offer->id);
                    $offer->order_cap=max(0,min(config('agent.order_max'),$offer->order_cap,$offer->daily_limit-($row->used??0)));
                    $offer->online=$offer->online && $offer->order_cap>0;
                }
                $offers=collect($offers)->filter(fn($x)=>$x->methods !== "")->sortBy(fn($x)=>[!$x->online,$usage->get($x->id)?->volume??0,$x->id])->values();
                P2P::reputation($offers,'agent_manual_orders');
                $preferred=$r->input('preferred')==='bn'?'Bangla':'English';
                $offers=$offers->sortBy(fn($x)=>[!$x->online,$x->language!==$preferred,-$x->rating,-$x->trades,$usage->get($x->id)?->volume??0,$x->id])->values();
                return compact('offers','history','prefs','recent');
            }
            $a=DB::table('bac_agents')->where('id',$r->integer('agent_id'))->lockForUpdate()->first();
            abort_unless($a,404);
            $owner=(int)$a->user_id===$uid;
            abort_if($admin && $owner,403);
            if ($identity) {
                $q=DB::table('agent_identity_reviews')->where('agent_id',$a->id);
                $dob=DB::table('kyc_records')->where('user_id',$a->user_id)->lockForUpdate()->value('date_of_birth');
                $doc=$q->lockForUpdate()->first();
                if ($action==='upload') {
                    abort_unless(!$admin && $owner && $dob && !in_array($a->status,['rejected','frozen','suspended','sandbox']),403);
                    abort_if($doc && $doc->status!=='rejected' && $doc->dob===$dob && $doc->country===$a->country,409);
                    $d=$r->validate(['kind'=>'required|in:passport,national_id','consent'=>'accepted']);
                    DB::table('agent_identity_reviews')->updateOrInsert(['agent_id'=>$a->id],[
                        'dob'=>$dob,'country'=>$a->country,'kind'=>$d['kind'],'status'=>'pending','revision'=>Str::uuid()->toString(),
                        'document'=>AgentDesk::image($r),'reviewer'=>null,'created_at'=>now(),'updated_at'=>now()]);
                } else {
                    abort_unless($admin && $doc && $doc->status==='pending',403);
                    if ($action==='inspect') {
                        Audit::log($uid,'agent.identity_view','bac_agent',(string)$a->id,[],[]);
                        return ['image'=>decrypt($doc->document),'revision'=>$doc->revision,'dob'=>$doc->dob,'kind'=>$doc->kind];
                    }
                    abort_unless($doc->revision===$r->input('revision') && $doc->dob===$dob && $doc->country===$a->country,409);
                    $q->update(['status'=>$action==='approve'?'approved':'rejected','reviewer'=>$uid,'document'=>null,'updated_at'=>now()]);
                }
                Audit::log($uid,'agent.identity_'.$action,'bac_agent',(string)$a->id,[],[]);
                return ['saved'=>true];
            }
            $role=$admin?'admin':($owner?'agent':'customer');
            $orders=DB::table('agent_manual_orders')->where('agent_id',$a->id);
            if (!$admin && !$owner) $orders->where('customer_id',$uid);
            if ($action==='list') {
                abort_unless($admin || $owner || (clone $orders)->exists() || (config('agent.manual') && $a->status==='approved' && strtoupper((string)$u->country)===$a->country),403);
                if ($admin && $r->input('queue')==='cases') $orders->where('status','disputed');
                if ($admin && $r->input('queue')==='overdue') $orders->whereIn('status',['requested','reserved','paid'])->where('expires_at','<=',now());
                if ($role==='customer' && $r->integer('focus')>0) $orders->where('id',$r->integer('focus'));
                $list=(clone $orders)->latest('id')->paginate(10,['id','payout_method','payout_snapshot','amount','price','currency','side','status','expires_at','seller_id','buyer_id','payment_ref','commission','settled_at','dispute_reason','resolution_note',...P2P::REVIEW_FIELDS]);
                ManualChat::counts($list,$role);
                foreach ($list as $row) {
                    $row->seller=(int)$row->seller_id===$uid;
                    if (!$admin && $row->payout_snapshot && in_array($row->status,['reserved','paid','disputed'],true)) {
                        $row->destination = decrypt($row->payout_snapshot);
                    }
                    unset($row->payout_snapshot);
                    unset($row->seller_id,$row->buyer_id);
                    if (!$admin && !$owner) unset($row->commission,$row->settled_at);
                    $row->expires_at=\Illuminate\Support\Carbon::parse($row->expires_at)->toIso8601String();
                    if ($row->payment_ref) $row->payment_ref=decrypt($row->payment_ref);
                }
                $currency=DB::table('bac_agent_markets')->where('country',$a->country)->value('currency');
                $rate=$currency && Rates::currency($currency)?->enabled ? Rates::current($currency)?->bac_per_unit : null;
                $earned=(clone $orders)->where('status','completed');
                $stats=($owner || $admin) && !($admin && in_array($r->input('queue'),['cases','overdue'],true)) ? ['volume'=>(clone $earned)->sum('amount'),'earned'=>(clone $earned)->sum('commission'),'unpaid'=>(clone $earned)->whereNull('settled_at')->sum('commission'),'paid'=>(clone $earned)->whereNotNull('settled_at')->sum('commission')]:null;
                return ['stats'=>$stats,'currency'=>$currency,'rate'=>$rate,'orders'=>$list,'business'=>$a->business,'payoutMethods'=>OrderPayout::methods($a,DB::table('bac_agent_markets')->where('country',$a->country)->value('payout_methods')),'canBuy'=>(bool)$a->can_sell,'canSell'=>!$admin && AgentDesk::seller($u) && (bool)$a->can_buy,'enabled'=>P2P::open($a) && config('agent.manual') && !$owner && !$admin && $a->status==='approved' && DB::table('bac_agent_markets')->where('country',$a->country)->where('enabled',1)->where('manual_trading',1)->exists()];
            }
            if ($action==='reserve') {
                abort_unless(config('agent.manual') && !$owner && !$admin && !$u->isAdminRole() && !in_array(config('agent.treasury'),[$uid,$a->user_id]) && $a->status==='approved',403);
                $d=$r->validate(['amount'=>'required|integer|min:1|max:400000','side'=>'required|in:buy,sell','request_id'=>'required|uuid','price'=>'required|numeric|min:0.01']);
                $qty=(int)$d['amount'];
                abort_if(DB::table('bac_agent_preferences')->where('customer_id',$uid)->where('agent_id',$a->id)->where('blocked',1)->exists(),403,'Unblock this agent first.');
                abort_if($d['side']==='sell' && !AgentDesk::seller($u),403,'Only agents can sell BAC.');
                P2P::guard($a,$d['side'],$qty);
                $market=DB::table('bac_agent_markets')->where('country',$a->country)->where('manual_trading',1)->where('enabled',1)->lockForUpdate()->first();
                abort_unless($market && Rates::currency($market->currency)?->enabled,422,'Market closed.');
                $rate=(float)Rates::current($market->currency)?->bac_per_unit;
                abort_unless($rate>0,422,'No current rate.');
                $price=round($qty/$rate,2);
                abort_unless($price>0 && $price===(float)$d['price'],422,'Rate changed. Refresh before reserving.');
                User::whereIn('id',[$uid,$a->user_id])->orderBy('id')->lockForUpdate()->get();
                abort_unless(AgentAccess::ready($a->user_id,$a->country) && AgentAccess::ready($uid,$a->country),403,'Account review required.');
                abort_if(DB::table('agent_manual_orders')->where('customer_id',$uid)
                    ->whereIn('status',['requested','reserved','paid','disputed'])->lockForUpdate()->limit(3)->pluck('id')->count()>=3,
                    429,'Resolve an existing order before opening another.');
                $daily=DB::table('agent_manual_orders')->where('status','<>','cancelled')->where('created_at','>=',now()->startOfDay());
                foreach (['agent_id'=>[$a->id,$a->daily_limit],'customer_id'=>[$uid,config('agent.daily_max')]] as $field=>[$id,$limit]) {
                    $used=(clone $daily)->where($field,$id)->lockForUpdate()->pluck('amount')->sum();
                    abort_if($qty>config('agent.order_max') || $used+$qty>$limit,422,'Transaction limit exceeded.');
                }
                abort_if(DB::table('agent_manual_orders')->where('request_id',$d['request_id'])->exists(),409);
                $buy=$d['side']==='buy';
                $method=$r->validate(['method'=>'required|string|max:40'])['method'];
                OrderPayout::check($a,$method);
                $snapshot=$buy ? null : OrderPayout::snapshot($uid,$a->country,$method,$r->integer('account_id'));
                $seller=$buy?$a->user_id:$uid;
                $commission=round(P2P::commissionUnits($market,$a,$qty)/10000,2);
                $id=DB::table('agent_manual_orders')->insertGetId([
                    'customer_id'=>$uid,'agent_id'=>$a->id,'seller_id'=>$seller,'buyer_id'=>$buy?$uid:$a->user_id,
                    'request_id'=>$d['request_id'],'side'=>$d['side'],'amount'=>$qty,'price'=>$price,'currency'=>$market->currency,
                    'commission'=>$commission,'payment_minutes'=>$market->payment_minutes,'review_minutes'=>$market->review_minutes,
                    'payout_method'=>$method,'payout_snapshot'=>$snapshot,
                    'status'=>$buy?'requested':'reserved','expires_at'=>now()->addMinutes($buy?(int)$market->accept_minutes:(int)$market->payment_minutes),'created_at'=>now(),'updated_at'=>now()]);
                if (!$buy) self::move($seller,-$qty,$id,'reserve');
                Audit::log($uid,'agent.request','agent_manual_order',(string)$id,[],['amount'=>$qty]);
                return ['id'=>$id];
            }
            $o=$orders->where('id',$r->integer('order_id'))->lockForUpdate()->first();
            abort_unless($o && (!$admin || $uid!==(int)$o->customer_id),403);
            if (in_array($action,['message','thread','attachment'],true)) {
                return ManualChat::handle($r,$o,$uid,$role,$action);
            }
            $seller=$uid===(int)$o->seller_id;
            $state=$o->status;
            $patch=['updated_at'=>now()];
            if (in_array($action,['accept','paid','release','settle'],true)) {
                User::whereIn('id',[$a->user_id,$o->customer_id])->orderBy('id')->lockForUpdate()->get();
                abort_unless($a->status==='approved' && AgentAccess::ready($a->user_id,$a->country)
                    && AgentAccess::ready($o->customer_id,$a->country),409,'Account review required.');
            }
            if (in_array($action,['rate','replyReview','publishReview'],true)) {
                $patch+=P2P::review($r,$o,$role,$action);
            } elseif ($action==='accept') {
                P2P::guard($a,$o->side,$o->amount);
                abort_if($o->amount>config('agent.order_max') || $o->amount>$a->daily_limit,422,'Limit reduced. Cancel and request again.');
                abort_unless(DB::table('bac_agent_markets')->where('country',$a->country)->value('currency')===$o->currency,409);
                abort_unless(config('agent.manual') && $owner && $state==='requested' && now()->lt($o->expires_at)
                    && DB::table('bac_agent_markets')->where('country',$a->country)->where('manual_trading',1)->where('enabled',1)->lockForUpdate()->first(),409);
                if ($o->payout_method) {
                    abort_unless($seller && $o->side==='buy',409);
                    OrderPayout::check($a,$o->payout_method);
                    $patch['payout_snapshot']=OrderPayout::snapshot($uid,$a->country,$o->payout_method,$r->integer('account_id'));
                }
                self::move($o->seller_id,-$o->amount,$o->id,'reserve');
                $patch['status']='reserved';
                $patch['expires_at']=now()->addMinutes((int)$o->payment_minutes);
            } elseif ($action==='paid') {
                abort_unless(!$admin && !$seller && $state==='reserved' && now()->lt($o->expires_at),409);
                $ref=$r->validate(['reference'=>'required|string|regex:/^[a-zA-Z0-9-]{6,64}$/D'])['reference'];
                abort_unless(preg_match('/[a-zA-Z0-9]{1}/',$ref),422,'Invalid reference.');
                $hash=hash('sha256',$o->currency.':'.strtoupper($ref));
                abort_if(DB::table('agent_manual_orders')->where('payment_hash',$hash)->exists(),409,'Reference already used.');
                $patch+=['payment_ref'=>encrypt($ref),'payment_hash'=>$hash,'status'=>'paid','expires_at'=>now()->addMinutes((int)$o->review_minutes)];
            } elseif ($action==='dispute') {
                abort_unless(!$admin && in_array($state,['reserved','paid'],true),409);
                $patch['dispute_reason']=$r->validate(['reason'=>'required|string|min:5|max:300'])['reason'];
                $patch['status']='disputed';
            } elseif ($action==='cancel' || $action==='release') {
                $release=$action==='release';
                if ($admin) {
                    abort_unless($state==='disputed',409);
                    $patch['reviewer']=$uid;
                    $patch['resolution_note']=$r->validate(['reason'=>'required|string|min:5|max:180'])['reason'];
                } elseif ($release) {
                    abort_unless($r->boolean('receipt_confirmed'),422,'Check your account and confirm receipt first.');
                    abort_unless($seller && $state==='paid' && now()->lt($o->expires_at),409);
                } else {
                    abort_unless($state==='requested' || ($state==='reserved' && !$seller && now()->lt($o->expires_at)),409);
                }
                if ($state!=='requested') self::move($release?$o->buyer_id:$o->seller_id,$o->amount,$o->id,$action);
                $patch['status']=$release?'completed':'cancelled';
            } elseif ($action==='settle') {
                abort_unless($admin && $uid!==(int)$o->reviewer && $state==='completed' && !$o->settled_at && $o->commission>0,409);
                $fund=config('agent.treasury');
                abort_unless($fund && !in_array($fund,[$a->user_id,$o->customer_id,$uid]) && !AgentAccess::restricted($fund),409,'Configure a funded commission wallet.');
                self::move($fund,-$o->commission,$o->id,'fund');
                self::move($a->user_id,$o->commission,$o->id,'commission');
                $patch['settled_at']=now();
            } else abort(422);
            DB::table('agent_manual_orders')->where('id',$o->id)->update($patch);
            Audit::log($uid,'agent.manual_'.$action,'agent_manual_order',(string)$o->id,['status'=>$state],isset($patch['status']) ? ['status'=>$patch['status']]:['settled'=>true],$admin?$r->input('reason'):null);
            return ['saved'=>true];
        },3);
        return response()->json(['status'=>true,'data'=>$out])->header('Cache-Control','private, no-store');
    }

    private static function move(int $user,float $amount,int $order,string $step): void {
        $u=User::whereKey($user)->lockForUpdate()->firstOrFail();
        $before=(float)$u->balance;
        abort_if($amount<0 && $before<-$amount,422,'Insufficient BAC.');
        $u->balance=round($before+$amount,2);
        $u->save();
        $wallet=Ledger::userWallet($user);
        $hold='platform:hold';
        Ledger::transfer($amount<0?$wallet:$hold,$amount<0?$hold:$wallet,abs($amount),$user,'agent_manual',(string)$order,"manual:$order:$step");
        BalanceHistory::create(['user_id'=>$user,'amount'=>$amount,'type'=>$amount<0?'transfer_out':'transfer_in',
            'balance_before'=>$before,'balance_after'=>$u->balance,'detail'=>['reference'=>"AG-$order",'agentAction'=>$step]]);
    }
}
