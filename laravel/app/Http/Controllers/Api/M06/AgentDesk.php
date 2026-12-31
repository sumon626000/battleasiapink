<?php
namespace App\Http\Controllers\Api\M06;

use App\Models\User;
use App\Support\M06\P2P;
use App\Support\M06\OrderPayout;
use App\Support\M06\AgentAccess;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M16\PersonalInfo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgentDesk
{
    private function ok($data) {
        return response()->json(['status'=>true,'data'=>$data])->header('Cache-Control','private, no-store');
    }

    public function apply(Request $r) {
        $u = $r->attributes->get('authUser');
        abort_if($u->isAdminRole() || !$u->email_verified,403,'Verify your player email first.');
        $d=$r->validate([
            'name'=>'required|string|min:2|max:80','city'=>'required|string|max:70',
            'business'=>'nullable|string|min:3|max:100','language'=>'required|string|max:40',
            'country'=>'required|string|size:2|alpha:ascii',
            'whatsapp'=>['nullable','required_without:telegram','regex:/^\+[1-9][0-9]{7,14}$/D'],
            'telegram'=>['nullable','required_without:whatsapp','regex:/^@?[a-zA-Z0-9_]{5,32}$/D'],
            'methods'=>'required|string|max:150','volume'=>'required|integer|min:1|max:100000000',
            'experience'=>'nullable|string|max:500','consent'=>'accepted'
        ]);
        $country=strtoupper($d['country']);
        abort_unless(isset(PersonalInfo::countries()[$country]) && (!$u->country || strtoupper($u->country)===$country),422,'Check account country.');
        DB::transaction(function() use($u,$d,$country){
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $market=DB::table('bac_agent_markets')->where('country',$country)->lockForUpdate()->first();
            abort_if($market && !$market->enabled,422,'Applications paused for this market.');
            $old=DB::table('bac_agents')->where('user_id',$u->id)->lockForUpdate()->first();
            abort_if($old && $old->status!=='rejected',409,'Already registered.');
            DB::table('bac_agents')->updateOrInsert(['user_id'=>$u->id],[
                'business'=>$d['business'] ?? 'Agent '.$u->id,'country'=>$country,'language'=>$d['language'],
                'application'=>encrypt($d),'status'=>'pending','reviewed_by'=>null,'reason'=>null,
                'verification_ref'=>null,'created_at'=>now(),'updated_at'=>now(),'version'=>($old->version ?? 0)+1
            ]);
        });
        return $this->ok(['submitted'=>true]);
    }

    public function admin(Request $r) {
        if ($deny=AdminAccess::deny($r,'wallet.config')) return $deny;
        return $this->desk($r,true);
    }

    public function player(Request $r) {
        return $this->desk($r,false);
    }

    // Only pre-provisioned demo users may access the isolated trial ledger on a hosted preview.
    public static function previewUsers(): array {
        $path=storage_path('app/p2p-preview.json');
        return is_file($path) ? (json_decode(file_get_contents($path),true) ?: []) : [];
    }

    public static function preview(object $u): bool {
        return $u->role_type==='player' && $u->email_verified && $u->status==1 && !$u->locked_at
            && str_ends_with((string)$u->email,'@battleasia.demo')
            && (self::previewUsers()[$u->id] ?? null)===$u->email;
    }

    public static function buyerPreview(object $u): bool {
        return !config('agent.manual') && $u->role_type==='player' && $u->status==1 && !$u->locked_at
            && self::previewUsers() && !DB::table('agent_manual_orders')->where('customer_id',$u->id)->exists()
            && !DB::table('bac_agents')->where('user_id',$u->id)->whereIn('status',['approved','sandbox'])->exists();
    }

    public static function seller(object $u, bool $trial=false): bool {
        $country=strtoupper((string)$u->country);
        $agent=DB::table('bac_agents')->where('user_id',$u->id)->where('country',$country)->where('can_sell',1)->where('p2p_enabled',1)->first();
        if (!$agent) return false;
        if ($trial && $agent->status==='sandbox') return self::preview($u) || app()->environment(['local','testing']);
        return $agent->status==='approved' && AgentAccess::ready($u->id,$country);
    }

    private static function trialPlayers() {
        return DB::table('users')->where('role_type','player')->where('email','like','%@battleasia.demo')
            ->where('status',1)->whereNull('locked_at')->where('email_verified',1)
            ->whereNotIn('id',DB::table('fraud_holds')->where('status','open')->select('user_id'))->select('id');
    }

    private static function channel(int $id,int $oid): string {
        return hash_hmac('sha256',"agent-trial:$id:$oid",app('encrypter')->getKey());
    }

    private static function notify(int $id,int $oid): void {
        if (!app()->environment('local')) return;
        DB::afterCommit(function() use ($id,$oid) {
            $socket=@stream_socket_client('tcp://127.0.0.1:8146',$errno,$error,0.05);
            if (!$socket) return;
            $room=self::channel($id,$oid);
            @fwrite($socket,"POST / HTTP/1.1\r\nHost: localhost\r\nX-Trial-Channel: $room\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
            fclose($socket);
        });
    }

    private function desk(Request $r,bool $admin) {
        $u=$r->attributes->get('authUser');
        $uid=(int)$u->id;
        $r->validate(['agent_id'=>'nullable|integer|min:1','order_id'=>'nullable|integer|min:1',
            'page'=>'sometimes|integer|min:1|max:100000','language'=>'nullable|string|max:40']);
        $id=$r->integer('agent_id');
        $oid=$r->integer('order_id');
        $action=$r->isMethod('post') ? $r->validate(['action'=>'required|string'])['action'] : 'read';
        $buyerPreview=!$admin && self::buyerPreview($u);
        $preview=!$admin && (self::preview($u) || $buyerPreview);
        $sandbox=app()->environment(['local','testing']) || $preview;
        if (!$admin && $action==='read' && $r->has('inbox')) {
            $manual=$r->input('inbox')==='manual';
            abort_unless($manual || $sandbox,403);
            $q=DB::table(($manual?'agent_manual_orders':'bac_agent_orders').' as o')
                ->leftJoin('bac_agents as a','a.id','=','o.agent_id')->where('o.customer_id',$uid);
            $states=['requested','reserved','paid','disputed'];
            $active=(clone $q)->whereIn('o.status',$states)->count();
            if ($r->boolean('history')) $q->whereNotIn('o.status',$states);
            else $q->whereIn('o.status',$states);
            $orders=$q->orderByDesc('o.id')->paginate(8,['o.id','o.agent_id','o.side','o.amount','o.status','a.business']);
            if ($manual) \App\Support\M06\ManualChat::counts($orders,'customer');
            else {
                $counts=DB::table('bac_agent_messages')->whereIn('order_id',$orders->getCollection()->pluck('id'))
                    ->where('private',false)->whereNull('seen_at')->where('role','<>','customer')
                    ->groupBy('order_id')->selectRaw('order_id,count(*) as n')->pluck('n','order_id');
                foreach($orders as $order) $order->unread=(int)$counts->get($order->id,0);
            }
            return $this->ok(compact('active','orders'));
        }
        if (!$admin && $sandbox && in_array($action,['create','release','requestSettlement'],true)) {
            $r->validate(['walletPin'=>'nullable|string|max:16']);
            if ($deny=\App\Support\M16\WalletPin::guard($r,$u)) return $deny;
        }
        if ($action==='order_policy') {
            abort_unless($admin,403);
            $data=$r->validate([
                'country'=>'required|string|size:2','market_bps'=>'present|nullable|integer|min:0|max:10000',
                'accept_minutes'=>'required|integer|between:1,1440','payment_minutes'=>'required|integer|between:1,1440',
                'review_minutes'=>'required|integer|between:1,1440','trial_minutes'=>'required|integer|between:1,1440',
            ]);
            $country=$data['country'];
            unset($data['country']);
            return DB::transaction(function() use($data,$country,$uid) {
                $query=DB::table('bac_agent_markets')->where('country',$country);
                $before=$query->lockForUpdate()->first(array_keys($data));
                abort_unless($before,404);
                $query->update($data);
                abort_unless(Audit::log($uid,'wallet.order_policy','agent_market',$country,(array)$before,$data),503);
                return $this->ok(['saved'=>true]);
            });
        }
        if ($admin && $action==='add_market') {
            $d=$r->validate([
                'country'=>'required|string|size:2|alpha:ascii',
                'currency'=>'required|string|size:3|alpha:ascii',
                'languages'=>['required','string','max:255','regex:/^[\pL\pM][\pL\pM .()-]*(?:, *[\pL\pM][\pL\pM .()-]*)*$/u'],
            ]);
            $country=strtoupper($d['country']);
            $currency=strtoupper($d['currency']);
            $name=PersonalInfo::countries()[$country][0]??null;
            abort_unless($name && mb_strlen($name)<=50,422,'Select a supported country.');
            $languages=implode(',',array_unique(array_map('trim',explode(',',$d['languages']))));
            DB::transaction(function() use($uid,$country,$currency,$name,$languages){
                abort_unless(DB::table('wallet_currencies')->where('code',$currency)->where('enabled',1)->lockForUpdate()->first(),422,'Enable this wallet currency first.');
                $row=compact('country','name','currency','languages')+['enabled'=>false,'manual_trading'=>false];
                try {
                    DB::table('bac_agent_markets')->insert($row);
                } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                    abort(409,'Market already exists. Refresh the list.');
                }
                Audit::log($uid,'wallet.agent_market_added','agent_market',$country,[],$row);
            });
            return $this->ok(['saved'=>true]);
        }
        if ($admin && $action === 'payout_methods') {
            $data = $r->validate([
                'country' => 'required|string|size:2',
                'methods' => 'present|array|max:12',
                'methods.*' => ['required','string','max:40','distinct:ignore_case','regex:/^[\pL\pN][\pL\pM\pN .&()+_-]*$/u'],
            ]);
            DB::transaction(function () use ($uid, $data) {
                $query = DB::table('bac_agent_markets')->where('country', $data['country']);
                $before = $query->lockForUpdate()->first();
                abort_unless($before, 404);
                $next = ['payout_methods' => implode(',', $data['methods'])];
                $query->update($next);
                Audit::log($uid, 'wallet.payout_methods', 'agent_market', $before->country, ['payout_methods'=>$before->payout_methods], $next);
            });
            return $this->ok(['saved'=>true]);
        }
        if ($admin && $action==='pause_all') {
            DB::transaction(function() use($uid){
                $prior=DB::table('bac_agent_markets')->lockForUpdate()->get(['country','enabled','manual_trading'])->keyBy('country')->toArray();
                DB::table('bac_agent_markets')->update(['enabled'=>false,'manual_trading'=>false]);
                Audit::log($uid,'wallet.agent_pause','agent_market','all',$prior,['enabled'=>false]);
            });
            return $this->ok(['saved'=>true]);
        }
        if ($admin && $action==='market') {
            $d=$r->validate(['country'=>'required|string|size:2','enabled'=>'required|boolean']);
            DB::transaction(function() use ($uid,$d){
                $q=DB::table('bac_agent_markets')->where('country',$d['country']);
                $m=$q->lockForUpdate()->first();
                abort_unless($m,404);
                $q->update($d['enabled'] ? ['enabled'=>true] : ['enabled'=>false,'manual_trading'=>false]);
                Audit::log($uid,'wallet.agent_market','agent_market',$d['country'],['enabled'=>$m->enabled,'manual_trading'=>$m->manual_trading],$d+['manual_trading'=>$d['enabled']?$m->manual_trading:false]);
            });
            return $this->ok(['saved'=>true]);
        }
        $market=strtoupper((string)$u->country);
        if ($buyerPreview && !$market) $market='BD';
        if (!$market && app()->environment('local') && self::trialPlayers()->where('id',$uid)->exists()) {
            $market=DB::table('bac_agents')->where('user_id',$uid)->where('status','sandbox')->value('country');
        }
        if (!$admin && $action==='preference') {
            $v=$r->validate(['flag'=>'required|in:favorite,blocked,watch,report','value'=>'required|boolean','reason'=>'required_if:flag,report|nullable|string|max:300']);
            abort_unless(DB::table('bac_agents')->where('id',$id)->where('country',$market)->where('user_id','<>',$uid)
                ->whereIn('status',$sandbox?['approved','sandbox']:['approved'])->exists(),404);
            if ($v['flag']==='report') {
                abort_unless(Audit::log($uid,'wallet.agent_report','agent',(string)$id,[],['reason'=>$v['reason']]),503);
            } else {
                DB::table('bac_agent_preferences')->upsert([['customer_id'=>$uid,'agent_id'=>$id,$v['flag']=>$v['value']]],
                    ['customer_id','agent_id'],[$v['flag']]);
            }
            return $this->ok(['saved'=>true]);
        }
        if (!$id) {
            abort_unless(!$admin && $sandbox && $action==='read' && !$oid,403);
            $agents=DB::table('bac_agents as a')->join('users as u','u.id','=','a.user_id')
                ->whereIn('a.country',DB::table('bac_agent_markets')->where('enabled',true)->select('country'))
                ->where(function($q) use ($preview){
                    if ($preview) {
                        $q->where('a.status','sandbox')->whereIn('a.user_id',array_keys(self::previewUsers()))->whereIn('a.user_id',self::trialPlayers());
                        return;
                    }
                    $q->where(fn($active)=>$active->whereIn('a.user_id',AgentAccess::eligible())
                        ->where('a.status','approved')->whereRaw('UPPER(u.country)=a.country'));
                    if (app()->environment('local')) {
                        $q->orWhere(fn($demo)=>$demo->where('a.status','sandbox')->whereIn('a.user_id',self::trialPlayers()));
                    }
                })->where('a.daily_limit','>',0)->where('a.user_id','<>',$uid)
                ->where('a.country',$market)->tap(fn($q)=>P2P::listed($q,'a.'))
                ->when($r->boolean('watching'),fn($q)=>$q->whereIn('a.id',DB::table('bac_agent_preferences')->where('customer_id',$uid)->where('watch',1)->where('blocked',0)->select('agent_id')))
                ->when($r->filled('language'),fn($q)=>$q->where('a.language',$r->input('language')))
                ->when($r->filled('method'),fn($q)=>$q->where('a.methods','like','%'.mb_substr($r->string('method')->toString(),0,50).'%'))

                ->select('a.methods','a.id','a.business','a.language','a.country','a.stock','a.daily_limit')
                ->addSelect(P2P::fields('a.'))->addSelect('u.avatar')->selectSub(DB::table('bac_agent_orders')->selectRaw('AVG(rating)')->where('status','completed')->whereColumn('agent_id','a.id'),'rating')
                ->when($r->integer('minimum')>0,fn($q)=>$q->where('a.stock','>=',$r->integer('minimum')))
                ->when(in_array($r->input('side'),['buy','sell'],true),function($q) use ($r,$uid){
                    $buy=$r->input('side')==='buy';
                    $n=max(1,$r->integer('amount'));
                    $q->where($buy?'a.can_sell':'a.can_buy',1)->where('a.order_cap','>=',$n)
                        ->whereRaw('a.daily_limit >= ? + (select coalesce(sum(amount),0) from bac_agent_orders where agent_id=a.id and created_at>=? and status<>?)',[$n,now()->startOfDay(),'cancelled'])
                        ->when($buy,fn($q)=>$q->where('a.stock','>=',$n))
                        ->when($r->filled('search'),fn($q)=>$q->where('a.business','like','%'.mb_substr($r->string('search')->toString(),0,60).'%'))
                        ->when($r->boolean('favorites'),fn($q)=>$q->whereIn('a.id',DB::table('bac_agent_preferences')->where('customer_id',$uid)->where('favorite',1)->select('agent_id')))
                        ->orderByDesc('a.available')->orderByRaw('case when a.language=? then 0 else 1 end',[$r->input('preferred')==='bn'?'Bangla':'English'])
                        ->orderByRaw('(select count(*) from bac_agent_orders where agent_id=a.id and created_at>=? and status<>?)',[now()->startOfDay(),'cancelled']);
                })->orderByDesc('rating')->orderBy('a.id');
            $windows=(clone $agents)->reorder()->select('a.id','a.daily_limit',...P2P::fields('a.'))->get();
            $online=$windows->filter(fn($row)=>P2P::open($row))->pluck('id');
            if ($r->boolean('online')) $agents->whereIn('a.id',$online);
            elseif ($online->isNotEmpty()) {
                $ids=$online->map(fn($id)=>(int)$id)->implode(',');
                $agents->reorder()->orderByRaw("case when a.id in ($ids) then 0 else 1 end")
                    ->orderByRaw('case when a.language=? then 0 else 1 end',[$r->input('preferred')==='bn'?'Bangla':'English'])
                    ->orderByDesc('rating')->orderBy('a.id');
            }
            $leaders=(clone $agents)->reorder()->select('a.id','a.business')
                ->whereNotIn('a.id',DB::table('bac_agent_preferences')->where('customer_id',$uid)->where('blocked',1)->select('agent_id'))
                ->joinSub(DB::table('bac_agent_orders')->where('status','completed')->groupBy('agent_id')
                    ->selectRaw('agent_id,round(avg(rating),2) as rating,count(rating) as review_count,count(*) as trades')
                    ->havingRaw('count(rating)>0'),'scores','scores.agent_id','=','a.id')
                ->addSelect('scores.rating','scores.review_count','scores.trades')
                ->orderByDesc('scores.rating')->orderByDesc('scores.review_count')->orderByDesc('scores.trades')->orderBy('a.id')->limit(5)->get();
            $agents=$agents->paginate(20);
            foreach ($agents as $card) P2P::card($card);
            P2P::reputation($agents->getCollection(),'bac_agent_orders');
            $currency=DB::table('bac_agent_markets')->where('country',$market)->where('enabled',1)->value('currency');
            $rate=$currency && \App\Support\M06\Rates::currency($currency)?->enabled ? \App\Support\M06\Rates::current($currency)?->bac_per_unit : null;
            return $this->ok(['leaders'=>$leaders,'currency'=>$currency,'rate'=>$rate,
                'prefs'=>DB::table('bac_agent_preferences')->where('customer_id',$uid)->get()->keyBy('agent_id'),
                'recent'=>DB::table('bac_agent_orders')->where('customer_id',$uid)->where('status','completed')->orderByDesc('id')->limit(30)->get(['agent_id','side','amount'])->unique('agent_id')->keyBy('agent_id'),
                'agents'=>$agents,'previous'=>DB::table('bac_agent_orders')->where('customer_id',$uid)->groupBy('agent_id')->selectRaw('agent_id,MAX(id) as latest,COUNT(*) as order_count')->orderByDesc('latest')->get(),'balance'=>DB::table('bac_agent_trials')->where('user_id',$uid)->value('balance') ?? 1000]);
        }
        return DB::transaction(function() use($r,$uid,$id,$oid,$action,$admin,$sandbox,$u,$market,$preview){
            $agents=DB::table('bac_agents')->where('id',$id);
            $a=$agents->lockForUpdate()->first();
            abort_unless($a,404);
            $owner=(int)$a->user_id===$uid;
            abort_if($admin && $owner,403);
            $ready=$a->status==='approved' && AgentAccess::ready($a->user_id,$a->country);
            if ($preview && $action!=='preference') {
                abort_unless($a->status==='sandbox' && isset(self::previewUsers()[$a->user_id]),403);
            }
            if ($a->status==='sandbox' && ($preview || app()->environment('local'))) {
                $ready=self::trialPlayers()->where('id',$a->user_id)->exists();
            }
            $customer=!$admin && !$owner;
            $orders=DB::table('bac_agent_orders')->where('agent_id',$id);
            if ($customer) $orders->where('customer_id',$uid);
            $order=$oid ? (clone $orders)->where('id',$oid)->lockForUpdate()->first() : null;
            abort_if($oid && (!$order || !$sandbox || ($owner && !$ready)),403);
            if ($customer && !$oid && $action!=='create') {
                abort_unless($sandbox && $action==='read',403);
            }
            if ($order && in_array($action,['release','paid','settle','requestSettlement'],true)) {
                abort_unless($ready && !AgentAccess::restricted($order->customer_id),409,'Account review required.');
            }
            if ($action!=='read' && !in_array($action,['viewProof','viewImage'],true) && $action!=='create' && !$r->boolean('private')) {
                self::notify($id,$oid);
                if ($oid && $action!=='typing') self::notify($id,0);
            }
            if ($action==='presence') {
                abort_unless(!$admin && $owner && $ready && !$oid,403);
                $agents->update(['active_at'=>now()]);
                return $this->ok(['ok'=>true]);
            }
            if ($action==='p2p_access' || $action==='availability') {
                $access=$action==='p2p_access';
                abort_unless($access ? $admin : (!$admin && $owner && $ready),403);
                $patch=$r->validate(['version'=>'required|integer']+($access ? [
                    'p2p_enabled'=>'required|boolean','can_sell'=>'required|boolean','can_buy'=>'required|boolean',
                    'order_cap'=>'required|integer|min:1|max:400000','deposit_required'=>'required|integer|min:0|max:1000000',
                    'deposit_verified'=>'required|integer|min:0|max:1000000','deposit_reference'=>'nullable|string|max:80',
                    'reason'=>'required|string|min:4|max:200',
                ] : [
                    'available'=>'required|boolean','holiday'=>'required|boolean','public_bio'=>'nullable|string|max:180',
                    'work_days'=>['sometimes','required','regex:/^[1-7]{1,7}$/D'],
                    'opens'=>'required|date_format:H:i','closes'=>'required|date_format:H:i','work_zone'=>'required|timezone'
                ]));
                abort_if((int)$patch['version']!==(int)$a->version,409,'Refresh the profile before saving.');
                if ($access) {
                    abort_if($patch['p2p_enabled'] && (!$ready || (!$patch['can_buy'] && !$patch['can_sell'])),422,'Review eligibility and choose a trading direction.');
                    abort_if($patch['deposit_verified']>0 && blank($patch['deposit_reference']??null),422,'Enter a deposit verification reference.');
                }
                $reason=$patch['reason']??'Availability settings';
                unset($patch['reason']);
                $patch['version']=$a->version+1;
                $agents->update($patch+['updated_at'=>now()]);
                Audit::log($uid,'agent.'.$action,'bac_agent',(string)$id,array_intersect_key((array)$a,$patch),$patch,$reason);
                return $this->ok(['saved'=>true]);
            }
            if ($action==='settings') {
                abort_unless($admin,403);
                $d=$r->validate(['commission_bps'=>'required|integer|min:0|max:10000','daily_limit'=>'required|integer|min:0|max:1000000',
                    'language'=>'required|string|max:40','version'=>'required|integer','reason'=>'required|string|min:4|max:180',
                    'methods'=>'nullable|string|max:120','fixed_bac'=>'sometimes|integer|min:0|max:1000',
                    'tier_min'=>'sometimes|integer|min:0|max:400000','tier_bps'=>'sometimes|integer|min:0|max:10000',
                    'add_stock'=>'nullable|integer|min:0|max:1000000']);
                abort_if((int)$d['version']!==(int)$a->version,409,'Refresh first.');
                $patch=['language'=>$d['language'],'commission_bps'=>$d['commission_bps'],'daily_limit'=>$d['daily_limit'],'version'=>$a->version+1];
                $patch+=array_intersect_key($d,array_flip(['methods','fixed_bac','tier_min','tier_bps']));
                if (!empty($d['add_stock'])) {
                    abort_unless($sandbox && $ready,403);
                    $patch['stock']=$a->stock+$d['add_stock'];
                }
                $agents->update($patch+['updated_at'=>now()]);
                Audit::log($uid,'wallet.agent_settings','bac_agent',(string)$id,array_intersect_key((array)$a,$patch),$patch,$d['reason']);
                return $this->ok(['saved'=>true]);
            }
            if (!$customer || $oid) {
                $chat=DB::table('bac_agent_messages')->where('agent_id',$id)->where('order_id',$oid ?: null);
                if (!$admin) $chat->where('private',false);
                $role=$admin?'admin':($owner?'agent':'customer');
                $other=$oid ? ($customer?'agent':'customer') : ($admin?'agent':'admin');
                $typing="agent:typing:$id:$oid:";
                if ($action==='moderate') {
                    abort_unless($admin && $order,403);
                    $lock=$r->validate(['locked'=>'required|boolean'])['locked'];
                    DB::table('bac_agent_orders')->where('id',$oid)->update(['chat_locked'=>$lock]);
                    Audit::log($uid,'wallet.agent_chat_lock','bac_agent_order',(string)$oid,[],['locked'=>$lock]);
                    return $this->ok(['saved'=>true]);
                }
                if ($action==='typing') {
                    abort_unless($order && !$admin && !$order->chat_locked,403);
                    \Illuminate\Support\Facades\Cache::put($typing.$role,true,9);
                    return $this->ok(['saved'=>true]);
                }
                if ($action==='viewImage') {
                    abort_unless($order,403);
                    $mid=$r->validate(['message_id'=>'required|integer|min:1'])['message_id'];
                    $image=$chat->where('id',$mid)->value('image');
                    abort_unless($image,404);
                    return $this->ok(['image'=>decrypt($image)]);
                }
                if ($action==='message') {
                    $image=null;
                    if ($r->filled('image')) {
                        abort_unless($order && ($admin || !$order->chat_locked),403);
                        abort_if((clone $chat)->whereNotNull('image')->where('sender_id',$uid)->count()>=5,422,'Five images per sender per order.');
                        $image=self::image($r);
                    }
                    abort_if(!$admin && $order && $order->chat_locked,403,'Messaging paused by support.');
                    if ($oid) \Illuminate\Support\Facades\Cache::forget($typing.$role);
                    $body=$r->validate(['body'=>'required|string|min:1|max:1000'])['body'];
                    DB::table('bac_agent_messages')->insert(['agent_id'=>$id,'order_id'=>$oid ?: null,
                        'sender_id'=>$uid,'role'=>$admin?'admin':($owner?'agent':'customer'),
                        'private'=>$admin && $r->boolean('private'),'image'=>$image,'body'=>encrypt($body),'created_at'=>now(),'updated_at'=>now()]);
                    return $this->ok(['sent'=>true]);
                }
            }
            if ($action==='read') {
                $out=['sandbox'=>$sandbox,'pinRequired'=>!$admin && \App\Support\M16\WalletPin::has($u)];
                if ($customer && !$oid) {
                    $out['payoutMethods']=OrderPayout::methods($a,DB::table('bac_agent_markets')->where('country',$a->country)->value('payout_methods'));
                    $out['canBuy']=P2P::open($a) && $a->can_sell && $a->stock>0;
                    $out['canSell']=self::seller($u,true) && P2P::open($a) && $a->can_buy;
                    $out['cap']=min($a->daily_limit,$a->order_cap);
                }
                if (app()->environment('local') && ($oid || !$customer)) $out['channel']=self::channel($id,$oid);
                if ($owner && !$oid) {
                    $out['accessReady']=$ready;
                    $out['security']=['identity'=>DB::table('agent_identity_reviews')->where('agent_id',$id)->where('country',$a->country)->where('dob',DB::table('kyc_records')->where('user_id',$uid)->value('date_of_birth'))->value('status'),'email'=>(bool)$u->email_verified,'phone'=>(bool)$u->phone_verified_at,
                        'twoFactor'=>(bool)$u->two_factor_enabled_at,'walletPin'=>\App\Support\M16\WalletPin::has($u) && !$u->wallet_pin_locked_until?->isFuture(),
                        'kyc'=>$u->kyc_status ?: 'none','country'=>strtoupper((string)$u->country)===$a->country];
                    $out['logins']=DB::table('login_attempts')->where('user_id',$uid)->latest('id')->limit(5)
                        ->get(['success','browser','os','country','created_at']);
                }
                if ($sandbox && $ready && $owner) $agents->update(['active_at'=>now()]);
                if ($order) {
                    $out['selected']=array_intersect_key((array)$order,array_flip(['id','trial_method','chat_locked','amount','side','status',...P2P::REVIEW_FIELDS,'resolution','requested_at','created_at','settled_at']));
                    $out['selected']['expires_at']=\Illuminate\Support\Carbon::parse($order->expires_at)->toIso8601String();
                    if (!$customer) $out['selected']['commission_units']=(int)$order->commission_units;
                    $out['selected']['hasProof']=(bool)$order->proof;
                }
                if (isset($chat)) {
                    if ($oid && !$admin) $out['typing']=!$order->chat_locked && \Illuminate\Support\Facades\Cache::has($typing.$other);
                    if ((!$oid || !$admin) && $r->boolean('viewing') && $r->integer('through')>0) {
                        (clone $chat)->where('id','<=',$r->integer('through'))->where('role',$other)->where('private',false)->whereNull('seen_at')->update(['seen_at'=>now()]);
                    }
                    if ((!$oid || !$admin) && $r->integer('delivered')>0) {
                        (clone $chat)->where('id','<=',$r->integer('delivered'))->where('role',$other)
                            ->where('private',false)->whereNull('delivered_at')->update(['delivered_at'=>now()]);
                    }
                    $messages=$chat->select('id','delivered_at','role','body','private','created_at','seen_at')->selectRaw('image IS NOT NULL AS attached')->orderByDesc('id')->limit(100)->get()->reverse()->values();
                    foreach ($messages as $msg) $msg->body=decrypt($msg->body);
                    $out['messages']=$messages;
                }
                if ($sandbox && ($admin || $ready && $owner || $customer)) {
                    if (!$customer) {
                        $out['stock']=$a->stock;
                        $out['business']=$a->business;
                        $out['country']=$a->country;
                        $out['dailyLimit']=$a->daily_limit;
                        $out['commissionPaid']=DB::table('bac_agent_trial_credits')->where('agent_id',$id)->sum('units');
                        $out['requested']=(clone $orders)->whereNotNull('requested_at')->whereNull('settled_at')->sum('commission_units');
                        $out['reserved']=(clone $orders)->where('side','buy')->whereIn('status',['reserved','paid','disputed'])->sum('amount');
                        $out['disputes']=(clone $orders)->where('status','disputed')->count();
                        $out['periods']=[];
                        foreach (['Today'=>now()->startOfDay(),'Week'=>now()->startOfWeek(),'Month'=>now()->startOfMonth(),'Year'=>now()->startOfYear()] as $label=>$start) {
                            $out['periods'][$label]=(clone $orders)->where('status','completed')->where('completed_at','>=',$start)->sum('commission_units');
                        }
                        $out['daily']=(clone $orders)->where('status','completed')->where('completed_at','>=',now()->startOfDay()->subDays(6))
                            ->selectRaw('DATE(completed_at) as day,SUM(commission_units) as units')->groupBy('day')->pluck('units','day');
                        $out['today']=now()->toDateString();
                        $out['income']=(clone $orders)->where('status','completed')->selectRaw('COUNT(*) as total, SUM(amount) as volume, SUM(commission_units) as units, SUM(IF(settled_at IS NULL,commission_units,0)) as unpaid')->first();
                    }
                    $columns=['id','trial_method','side','amount','status','rating','expires_at','resolution','created_at'];
                    if (!$customer) $columns=array_merge($columns,['commission_units','settled_at','requested_at']);
                    if ($admin && $r->input('queue')==='disputed') $orders->where('status','disputed');
                    if ($admin && $r->input('queue')==='settlement') $orders->whereNotNull('requested_at')->whereNull('settled_at');
                    if ($r->input('tab')==='income') $orders->where('status','completed');
                    $out['orders']=$orders->select($columns)
                        ->selectSub(DB::table('bac_agent_messages')->whereColumn('order_id','bac_agent_orders.id')
                            ->where('private',false)->selectRaw('MAX(created_at)'),'last_chat')
                        ->when($r->input('tab')==='chat',fn($q)=>$q->orderByDesc('last_chat'))
                        ->selectSub(DB::table('bac_agent_messages')->whereColumn('order_id','bac_agent_orders.id')
                            ->where('private',false)->whereNull('seen_at')->where('role',$customer?'agent':'customer')->selectRaw('COUNT(*)'),'unread')
                        ->orderByDesc('id')->paginate(15);
                }
                return $this->ok($out);
            }
            abort_unless($sandbox,403);
            if ($action==='create') {
                abort_unless($customer && !$u->isAdminRole() && $ready && $u->email_verified && $a->country===$market,403);
                $d=$r->validate(['amount'=>'required|integer|min:1|max:400000','side'=>'required|in:buy,sell','request_id'=>'required|uuid']);
                $policy=DB::table('bac_agent_markets')->where('country',$a->country)->where('enabled',true)->lockForUpdate()->first();
                abort_unless($policy,403);
                abort_if(AgentAccess::restricted($uid),403,'Account review required.');
                $qty=(int)$d['amount'];
                abort_if(DB::table('bac_agent_preferences')->where('customer_id',$uid)->where('agent_id',$id)->where('blocked',1)->exists(),403,'Unblock this agent first.');
                abort_if($d['side']==='sell' && !self::seller($u,true),403,'Only agents can sell BAC.');
                P2P::guard($a,$d['side'],$qty);
                abort_if((clone $orders)->where('request_id',$d['request_id'])->exists(),409);
                $used=DB::table('bac_agent_orders')->where('agent_id',$id)->where('created_at','>=',now()->startOfDay())->where('status','<>','cancelled')->sum('amount');
                abort_if($used+$qty>$a->daily_limit,422,'Daily limit exceeded.');
                DB::table('bac_agent_trials')->insertOrIgnore(['user_id'=>$uid]);
                DB::table('bac_agent_trials')->where('user_id',$uid)->lockForUpdate()->first();
                $recent=DB::table('bac_agent_orders')->where('customer_id',$uid);
                abort_if((clone $recent)->whereIn('status',['reserved','paid','disputed'])->count()>=3,429,'Resolve existing orders first.');
                abort_if($recent->where('created_at','>=',now()->subMinutes(10))->count()>=6,429,'Please wait before opening another trial order.');
                $source=$d['side']==='buy'?$agents:DB::table('bac_agent_trials')->where('user_id',$uid);
                $field=$d['side']==='buy'?'stock':'balance';
                abort_unless($source->where($field,'>=',$qty)->decrement($field,$qty),422,'Insufficient test balance.');
                $commission=P2P::commissionUnits($policy,$a,$qty);
                $method=$r->validate(['method'=>'required|string|max:40'])['method'];
                OrderPayout::check($a,$method);
                if ($d['side']==='sell') OrderPayout::snapshot($uid,$a->country,$method,$r->integer('account_id'));
                $new=DB::table('bac_agent_orders')->insertGetId(['trial_method'=>$method,'agent_id'=>$id,'customer_id'=>$uid,'side'=>$d['side'],
                    'request_id'=>$d['request_id'],'amount'=>$qty,'commission_units'=>$commission,
                    'status'=>'reserved','expires_at'=>now()->addMinutes((int)$policy->trial_minutes),'created_at'=>now(),'updated_at'=>now()]);
                self::notify($id,0);
                return $this->ok(['id'=>$new]);
            }
            abort_unless($order,404);
            abort_if($admin && $action==='publishReview' && (int)$order->customer_id===$uid,403);
            if ($action==='viewProof') {
                abort_unless($order->proof,404);
                return $this->ok(['image'=>decrypt($order->proof)]);
            }
            if ($action==='proof') {
                abort_unless(!$admin && $customer===($order->side==='buy') && in_array($order->status,['reserved','paid','disputed'],true) && !$order->proof,409);
                DB::table('bac_agent_orders')->where('id',$oid)->update(['proof'=>self::image($r)]);
                return $this->ok(['saved'=>true]);
            }
            $this->transition($order,$action,$r,$customer,$admin,$ready,$uid);
            return $this->ok(['saved'=>true]);
        },3);
    }

    public static function image(Request $r): string {
        $encoded=$r->validate(['image'=>'required|string|max:1400000'])['image'];
        $bytes=base64_decode($encoded,true);
        $size=$bytes ? @getimagesizefromstring($bytes) : false;
        abort_unless($size && in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)
            && max($size[0],$size[1])<=2048 && min($size[0],$size[1])>=80,422,'Use a JPG, PNG or WebP, 80–2048 px.');
        $img=@imagecreatefromstring($bytes);
        abort_unless($img,422);
        ob_start();
        imagejpeg($img,null,82);
        $jpeg=ob_get_clean();
        abort_unless($jpeg,422);
        return encrypt(base64_encode($jpeg));
    }

    public static function expireTrials(): void {
        if (!app()->environment(['local','testing']) && !self::previewUsers()) return;
        $due=DB::table('bac_agent_orders')->where('status','reserved')->where('expires_at','<=',now())->limit(200)->get();
        foreach ($due as $row) {
            DB::transaction(function() use ($row){
                $agent=DB::table('bac_agents')->where('id',$row->agent_id);
                $agent->lockForUpdate()->first();
                if (!DB::table('bac_agent_orders')->where('id',$row->id)->where('status','reserved')
                    ->where('expires_at','<=',now())->update(['status'=>'cancelled','resolution'=>'Expired','updated_at'=>now()])) return;
                if ($row->side==='buy') $agent->increment('stock',$row->amount);
                else DB::table('bac_agent_trials')->where('user_id',$row->customer_id)->increment('balance',$row->amount);
            },3);
        }
    }

    private function transition($o,$action,$r,$customer,$admin,$ready,$uid) {
        $payer=$customer===($o->side==='buy');
        $expired=now()->gte($o->expires_at);
        $patch=['updated_at'=>now()];
        $state=$o->status;
        if ($action==='requestSettlement') {
            abort_unless(!$admin && !$customer && $ready && $state==='completed' && !$o->requested_at && !$o->settled_at && $o->commission_units>0,409);
            $patch['requested_at']=now();
        } elseif (in_array($action,['rate','replyReview','publishReview'],true)) {
            $patch+=P2P::review($r,$o,$admin?'admin':($customer?'customer':'agent'),$action);
        } elseif ($action==='settle') {
            abort_unless($admin && $ready && $state==='completed' && !$o->settled_at,409);
            abort_unless($o->requested_at && $o->commission_units>0,409,'Await an agent request.');
            DB::table('bac_agent_trial_credits')->insert(['agent_id'=>$o->agent_id,'order_id'=>$o->id,
                'units'=>$o->commission_units,'reviewer'=>$uid,'created_at'=>now()]);
            $patch['settled_at']=now();
        } elseif ($action==='paid') {
            abort_unless(!$admin && $payer && $ready && $state==='reserved' && !$expired,409);
            $patch['status']='paid';
        } elseif ($action==='dispute') {
            abort_unless(in_array($state,['paid','reserved'],true),409);
            $patch['status']='disputed';
            $patch['resolution']=$r->validate(['reason'=>'required|string|min:4|max:200'])['reason'];
        } else {
            $release=$action==='release';
            if ($admin) {
                abort_unless(in_array($action,['release','cancel'],true) && $state==='disputed',409);
                $patch['resolution']=$r->validate(['reason'=>'required|string|min:4|max:200'])['reason'];
            } elseif ($release) {
                abort_unless(!$payer && $state==='paid' && $ready,409);
            } else {
                abort_unless($action==='cancel' && $state==='reserved' && ($payer || $expired),409);
            }
            if ($release) $patch['completed_at']=now();
            $patch['status']=$release?'completed':'cancelled';
            if ($release===($o->side==='buy')) {
                DB::table('bac_agent_trials')->where('user_id',$o->customer_id)->increment('balance',$o->amount);
            } else {
                DB::table('bac_agents')->where('id',$o->agent_id)->increment('stock',$o->amount);
            }
        }
        DB::table('bac_agent_orders')->where('id',$o->id)->update($patch);
        Audit::log($uid,'wallet.agent_trial_'.$action,'bac_agent_order',(string)$o->id,['status'=>$state],$patch);
    }
}
