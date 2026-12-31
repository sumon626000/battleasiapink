<?php
namespace App\Support\M06;

use Illuminate\Support\Facades\DB;

final class P2P
{
    public const REVIEW_FIELDS=['rating','review_text','agent_reply','text_public','rated_at'];

    public static function review($r,$o,string $role,string $action): array
    {
        abort_unless($o->status==='completed',409);
        if ($action==='rate') {
            abort_unless($role==='customer' && !$o->rating,409);
            return $r->validate(['rating'=>'required|integer|min:1|max:5','review_text'=>'nullable|string|max:300'])+['rated_at'=>now()];
        }
        abort_unless($o->rating,409);
        if ($action==='replyReview') {
            abort_unless($role==='agent' && !$o->agent_reply,403);
            return $r->validate(['agent_reply'=>'required|string|max:300'])+['text_public'=>false];
        }
        abort_unless($role==='admin' && $action==='publishReview',403);
        return $r->validate(['text_public'=>'required|boolean']);
    }

    public static function commissionUnits(object $market,object $agent,int $qty): int
    {
        if ($market->market_bps!==null) return $qty*(int)$market->market_bps;
        $bps=$agent->tier_min && $qty>=$agent->tier_min ? $agent->tier_bps : $agent->commission_bps;
        return min($qty*10000,$qty*$bps+$agent->fixed_bac*10000);
    }

    public static function tier(int $trades, int $votes, float $stars, float $rate): string
    {
        return match (true) {
            $trades>=100 && $votes>=20 && $stars>=4.8 && $rate>=98 => 'Elite',
            $trades>=50 && $votes>=10 && $stars>=4.5 && $rate>=95 => 'Gold',
            $trades>=10 && $votes>=3 && $stars>=4 && $rate>=90 => 'Silver',
            $trades>0 => 'Bronze',
            default => 'New',
        };
    }

    // One sample per completed order, from first customer message to first subsequent agent reply.
    private static function replies($base, string $table)
    {
        $trial=$table==='bac_agent_orders';
        $messages=$trial?'bac_agent_messages':'agent_manual_messages';
        $first=DB::table($messages.' as m')
            ->joinSub((clone $base)->select('id','agent_id'),'o','o.id','=','m.order_id')
            ->where('m.role','customer')->groupBy('o.agent_id','m.order_id')
            ->selectRaw('o.agent_id,m.order_id,min(m.id) as first_id');
        $pairs=DB::query()->fromSub($first,'f')
            ->join($messages.' as c','c.id','=','f.first_id')
            ->join($messages.' as r','r.order_id','=','f.order_id')
            ->whereColumn('r.id','>','f.first_id')->where('r.role','agent')
            ->groupBy('f.agent_id','f.order_id','c.created_at')
            ->selectRaw('f.agent_id,c.created_at as asked,min(r.created_at) as answered');
        $seconds=DB::getDriverName()==='sqlite'?'unixepoch(answered)-unixepoch(asked)':'TIMESTAMPDIFF(SECOND,asked,answered)';
        return DB::query()->fromSub($pairs,'pairs')->whereColumn('answered','>=','asked')
            ->groupBy('agent_id')->selectRaw("agent_id,avg($seconds) as seconds")->pluck('seconds','agent_id');
    }

    public static function reputation($cards,string $table): void
    {
        $base=\Illuminate\Support\Facades\DB::table($table)->whereIn('agent_id',collect($cards)->pluck('id'))->where('status','completed');
        $closed=DB::table($table)->whereIn('agent_id',collect($cards)->pluck('id'))
            ->whereIn('status',['completed','cancelled'])->groupBy('agent_id')->selectRaw('agent_id,count(*) as total')->pluck('total','agent_id');
        $replies=self::replies($base,$table);
        $stats=(clone $base)->selectRaw('agent_id,count(*) as trades,count(rating) as votes,avg(rating) as stars')->groupBy('agent_id')->get()->keyBy('agent_id');
        $recent=(clone $base)->whereNotNull('rating')->selectRaw('agent_id,rating,coalesce(rated_at,updated_at) as updated_at,case when text_public=1 then review_text end as review_text,case when text_public=1 then agent_reply end as agent_reply,row_number() over(partition by agent_id order by coalesce(rated_at,updated_at) desc,id desc) as position');
        $reviews=\Illuminate\Support\Facades\DB::query()->fromSub($recent,'reviews')->where('position','<=',5)->orderBy('position')->get()->groupBy('agent_id');
        foreach($cards as $card){
            $row=$stats->get($card->id);
            $card->trades=(int)($row->trades??0);
            $card->review_count=(int)($row->votes??0);
            $card->rating=round((float)($row->stars??0),2);
            $card->closed_count=(int)$closed->get($card->id,0);
            $rate=$card->closed_count?100*$card->trades/$card->closed_count:null;
            $card->completion_rate=$rate===null?null:round($rate,1);
            $card->tier=self::tier($card->trades,$card->review_count,(float)($row->stars??0),$rate??0);
            $card->reply_seconds=$replies->has($card->id)?(int)round($replies[$card->id]):null;
            $card->reviews=$reviews->get($card->id,collect())->values();
        }
    }

    public static function listed($query, string $prefix=''): void
    {
        $query->where($prefix.'p2p_enabled',1)
            ->where($prefix.'order_cap','>',0)
            ->whereColumn($prefix.'deposit_verified','>=',$prefix.'deposit_required')
            ->where(fn($q)=>$q->where($prefix.'can_sell',1)->orWhere($prefix.'can_buy',1));
    }

    public static function open(object $a): bool
    {
        if (!$a->p2p_enabled || !$a->available || $a->holiday || $a->deposit_verified<$a->deposit_required || !$a->daily_limit || !$a->order_cap) return false;
        if ($a->status!=='sandbox' && (!$a->active_at || strtotime($a->active_at)<now()->subMinutes(3)->timestamp)) return false;
        $local=now($a->work_zone);
        $time=$local->format('H:i');
        if ($a->opens>$a->closes && $time<$a->closes) $local->subDay();
        if (!str_contains($a->work_days,$local->format('N'))) return false;
        return $a->opens===$a->closes || ($a->opens<$a->closes
            ? $time>=$a->opens && $time<$a->closes : $time>=$a->opens || $time<$a->closes);
    }

    public static function guard(object $a,string $side,int $qty): void
    {
        abort_unless(self::open($a) && ($side==='buy'?$a->can_sell:$a->can_buy),403,'Agent unavailable for this direction.');
        abort_if($qty>$a->order_cap,422,'Agent order limit exceeded.');
    }

    public static function card(object $a): void
    {
        $a->online=self::open($a);
        $a->order_cap=min($a->order_cap,$a->daily_limit);
        unset($a->active_at,$a->status,$a->deposit_verified,$a->deposit_required,$a->available,$a->holiday,$a->p2p_enabled);
        if(!preg_match('~^/(?:assets|storage)/[a-zA-Z0-9_/-]+\.(?:webp|png|jpg|jpeg)$~i',$a->avatar??'')) $a->avatar=null;
    }

    public static function fields(string $prefix=''): array
    {
        return array_map(fn($v)=>$prefix.$v,['work_days','active_at','status','public_bio','can_sell','can_buy','p2p_enabled','available','holiday','opens','closes','work_zone','deposit_verified','deposit_required','order_cap']);
    }
}
