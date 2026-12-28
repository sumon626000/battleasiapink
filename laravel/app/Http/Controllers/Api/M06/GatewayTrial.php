<?php
namespace App\Http\Controllers\Api\M06;

use App\Support\AdminAccess;
use App\Support\M06\{Channels,Quote,Rates};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Local payment simulator. Never writes to deposits, wallet balances or the ledger.
class GatewayTrial
{
    public function handle(Request $r)
    {
        abort_unless(app()->environment(['local','testing']),404);
        if ($deny=AdminAccess::deny($r,'wallet.config')) return $deny;
        $actor=AdminAccess::actorId($r);
        abort_unless($actor,403);
        $mine=DB::table('gateway_trials')->where('actor_id',$actor);
        if ($r->isMethod('get')) {
            $markets=DB::table('bac_agent_markets')->get();
            foreach ($markets as $m) {
                $currency=Rates::currency($m->currency);
                $m->rate=$currency?->enabled ? Rates::current($m->currency)?->bac_per_unit : null;
                $m->methods=Channels::list('deposit',$m->country,false)
                    ->filter(fn($c)=>!$c->currency_code || strtoupper($c->currency_code)===$m->currency)
                    ->pluck('channel_name')->values();
            }
            $orders=$mine->latest()->limit(10)->get();
            foreach ($orders as $order) {
                if ($order->status==='pending' && now()->gte($order->expires_at)) $order->status='expired';
            }
            return $this->reply(compact('markets','orders'));
        }
        $d=$r->validate(['action'=>'required|in:create,paid,failed,callback']);
        if ($d['action']==='create') {
            $v=$r->validate(['country'=>'required|string|size:2','bac'=>'required|integer|min:1|max:1000000','id'=>'required|uuid']);
            $m=DB::table('bac_agent_markets')->where('country',$v['country'])->where('enabled',true)->first();
            abort_unless($m && Rates::currency($m->currency)?->enabled,422,'Market or currency disabled.');
            $q=Quote::deposit(['currency'=>$m->currency,'bac'=>$v['bac'],'_custom'=>true],null,true);
            abort_unless($q['ok'] && $q['payTotal']>0 && $q['currencyDecimals']<=6,422,implode(' ', $q['errors']) ?: 'Invalid quote.');
            $minor=(int)round($q['payTotal']*10**$q['currencyDecimals']);
            abort_unless($minor>0,422);
            $inserted=DB::table('gateway_trials')->insertOrIgnore([
                'actor_id'=>$actor,'id'=>$v['id'],'country'=>$m->country,'currency'=>$m->currency,
                'amount_minor'=>$minor,'decimals'=>$q['currencyDecimals'],'bac'=>$v['bac'],
                'rate_id'=>$q['rate']['snapshotId'],'expires_at'=>now()->addMinutes(15),
                'created_at'=>now(),'updated_at'=>now()
            ]);
            if (!$inserted) {
                $old=$mine->where('id',$v['id'])->first();
                abort_unless($old && $old->country===$m->country && $old->bac==(int)$v['bac'],409);
            }
            return $this->reply(['id'=>$v['id'],'duplicate'=>!$inserted]);
        }
        if ($d['action']==='callback') {
            $v=$r->validate(['payload'=>'required|string|max:2048','signature'=>'required|string|size:64']);
            return $this->receive($actor,$v['payload'],$v['signature']);
        }
        $r->validate(['id'=>'required|uuid']);
        $order=$mine->where('id',$r->input('id'))->first();
        abort_unless($order,404);
        $body=json_encode(['id'=>$order->id,'event'=>(string)Str::uuid(),'time'=>time(),
            'amount'=>$order->amount_minor,'currency'=>$order->currency,'status'=>$d['action']],JSON_THROW_ON_ERROR);
        return $this->receive($actor,$body,$this->sign($body));
    }

    private function sign(string $body): string
    {
        return hash_hmac('sha256','gateway-trial-v1:'.$body,app('encrypter')->getKey());
    }

    private function receive(int $actor,string $body,string $signature)
    {
        abort_unless(hash_equals($this->sign($body),$signature),403);
        $event=json_decode($body,true);
        abort_unless(is_array($event),422);
        validator($event,['time'=>'required|integer','id'=>'required|uuid','event'=>'required|uuid',
            'status'=>'required|in:paid,failed','amount'=>'required|integer|min:1','currency'=>'required|string|size:3'])->validate();
        abort_if(abs(time()-$event['time'])>300,409,'Stale callback.');
        return DB::transaction(function() use($actor,$event){
            $q=DB::table('gateway_trials')->where('actor_id',$actor)->where('id',$event['id']);
            $order=$q->lockForUpdate()->first();
            abort_unless($order,404);
            abort_unless($order->currency===$event['currency'] && (int)$order->amount_minor===$event['amount'],422,'Quote mismatch.');
            if ($order->event_id===$event['event'] && $order->status===$event['status']) {
                return $this->reply(['duplicate'=>true]);
            }
            abort_if($order->status!=='pending' || now()->gte($order->expires_at),409,'Order closed.');
            abort_if(DB::table('gateway_trials')->where('event_id',$event['event'])->exists(),409);
            $q->update(['event_id'=>$event['event'],'status'=>$event['status'],'updated_at'=>now()]);
            return $this->reply(['duplicate'=>false]);
        });
    }

    private function reply(array $data)
    {
        return response()->json(['status'=>true,'data'=>$data])->header('Cache-Control','private, no-store');
    }
}
