<?php
namespace App\Http\Controllers\Api\M06;

use App\Models\User;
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
            abort_unless(DB::table('bac_agent_markets')->where('country',$country)->where('enabled',true)->lockForUpdate()->first(),422,'Market closed.');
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
        $sandbox=app()->environment(['local','testing']);
        if (!$admin && $sandbox && in_array($action,['create','release','requestSettlement'],true)) {
            $r->validate(['walletPin'=>'nullable|string|max:16']);
            if ($deny=\App\Support\M16\WalletPin::guard($r,$u)) return $deny;
        }
        if ($admin && $action==='pause_all') {
            DB::transaction(function() use($uid){
                $prior=DB::table('bac_agent_markets')->lockForUpdate()->pluck('enabled','country')->all();
                DB::table('bac_agent_markets')->update(['enabled'=>false]);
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
                $q->update(['enabled'=>$d['enabled']]);
                Audit::log($uid,'wallet.agent_market','agent_market',$d['country'],['enabled'=>$m->enabled],$d);
            });
            return $this->ok(['saved'=>true]);
        }
        $market=strtoupper((string)$u->country);
        if (!$market && app()->environment('local') && self::trialPlayers()->where('id',$uid)->exists()) {
            $market=DB::table('bac_agents')->where('user_id',$uid)->where('status','sandbox')->value('country');
        }
        if (!$id) {
            abort_unless(!$admin && $sandbox && $action==='read' && !$oid,403);
            $agents=DB::table('bac_agents as a')->join('users as u','u.id','=','a.user_id')
                ->whereIn('a.country',DB::table('bac_agent_markets')->where('enabled',true)->select('country'))
                ->where(function($q){
                    $q->where(fn($active)=>$active->whereIn('a.user_id',AgentAccess::eligible())
                        ->where('a.status','approved')->whereRaw('UPPER(u.country)=a.country'));
                    if (app()->environment('local')) {
                        $q->orWhere(fn($demo)=>$demo->where('a.status','sandbox')->whereIn('a.user_id',self::trialPlayers()));
                    }
                })->where('a.daily_limit','>',0)->where('a.user_id','<>',$uid)
                ->where('a.country',$market)
                ->when($r->filled('language'),fn($q)=>$q->where('a.language',$r->input('language')))
                ->when($r->filled('method'),fn($q)=>$q->where('a.methods','like','%'.mb_substr($r->string('method')->toString(),0,50).'%'))
                ->when($r->boolean('online'),fn($q)=>$q->where('a.active_at','>=',now()->subMinute()))
                ->select('a.methods','a.id','a.business','a.language','a.country','a.stock','a.daily_limit')
                ->selectRaw('a.active_at >= ? as online',[now()->subMinute()])->selectSub(DB::table('bac_agent_orders')->selectRaw('AVG(rating)')->whereColumn('agent_id','a.id'),'rating')
                ->when($r->integer('minimum')>0,fn($q)=>$q->where('a.stock','>=',$r->integer('minimum')))
                ->orderByDesc('online')->orderByDesc('rating')->orderBy('a.id')->paginate(20);
            $ratings=DB::table('bac_agent_orders')->whereIn('agent_id',$agents->getCollection()->pluck('id'))
                ->whereNotNull('rating')->select('agent_id','rating','updated_at')->orderByDesc('updated_at')->get()->groupBy('agent_id');
            foreach ($agents as $card) {
                $reviews=$ratings->get($card->id,collect());
                $card->review_count=$reviews->count();
                $card->reviews=$reviews->take(5)->values();
            }
            return $this->ok(['agents'=>$agents,'previous'=>DB::table('bac_agent_orders')->where('customer_id',$uid)->distinct()->get(['agent_id']),'balance'=>DB::table('bac_agent_trials')->where('user_id',$uid)->value('balance') ?? 1000]);
        }
        return DB::transaction(function() use($r,$uid,$id,$oid,$action,$admin,$sandbox,$u,$market){
            $agents=DB::table('bac_agents')->where('id',$id);
            $a=$agents->lockForUpdate()->first();
            abort_unless($a,404);
            $owner=(int)$a->user_id===$uid;
            abort_if($admin && $owner,403);
            $ready=$a->status==='approved' && AgentAccess::ready($a->user_id,$a->country);
            if ($a->status==='sandbox' && app()->environment('local')) {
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
                    $out['selected']=array_intersect_key((array)$order,array_flip(['id','chat_locked','amount','side','status','rating','resolution','requested_at','created_at','settled_at']));
                    $out['selected']['expires_at']=\Illuminate\Support\Carbon::parse($order->expires_at)->toIso8601String();
                    if (!$customer) $out['selected']['commission_units']=(int)$order->commission_units;
                    $out['selected']['hasProof']=(bool)$order->proof;
                }
                if (isset($chat)) {
                    if ($oid && !$admin) $out['typing']=!$order->chat_locked && \Illuminate\Support\Facades\Cache::has($typing.$other);
                    if ((!$oid || !$admin) && $r->boolean('viewing')) {
                        (clone $chat)->where('role',$other)->where('private',false)->whereNull('seen_at')->update(['seen_at'=>now()]);
                    }
                    $messages=$chat->select('id','role','body','private','created_at','seen_at')->selectRaw('image IS NOT NULL AS attached')->orderByDesc('id')->limit(100)->get()->reverse()->values();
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
                    $columns=['id','side','amount','status','rating','expires_at','resolution','created_at'];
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
                abort_unless(DB::table('bac_agent_markets')->where('country',$a->country)->where('enabled',true)->lockForUpdate()->first(),403);
                abort_if(AgentAccess::restricted($uid),403,'Account review required.');
                $qty=(int)$d['amount'];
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
                $bps=$a->tier_min && $qty >= $a->tier_min ? $a->tier_bps : $a->commission_bps;
                $commission=min($qty*10000,$qty*$bps+$a->fixed_bac*10000);
                $new=DB::table('bac_agent_orders')->insertGetId(['agent_id'=>$id,'customer_id'=>$uid,'side'=>$d['side'],
                    'request_id'=>$d['request_id'],'amount'=>$qty,'commission_units'=>$commission,
                    'status'=>'reserved','expires_at'=>now()->addMinutes(15),'created_at'=>now(),'updated_at'=>now()]);
                self::notify($id,0);
                return $this->ok(['id'=>$new]);
            }
            abort_unless($order,404);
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
        if (!app()->environment(['local','testing'])) return;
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
        } elseif ($action==='rate') {
            abort_unless($customer && $state==='completed' && !$o->rating,409);
            $patch['rating']=$r->validate(['rating'=>'required|integer|min:1|max:5'])['rating'];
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
