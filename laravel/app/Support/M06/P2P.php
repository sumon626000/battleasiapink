<?php
namespace App\Support\M06;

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

    public static function reputation($cards,string $table): void
    {
        $base=\Illuminate\Support\Facades\DB::table($table)->whereIn('agent_id',collect($cards)->pluck('id'))->where('status','completed');
        $stats=(clone $base)->selectRaw('agent_id,count(*) as trades,count(rating) as votes,avg(rating) as stars')->groupBy('agent_id')->get()->keyBy('agent_id');
        $recent=(clone $base)->whereNotNull('rating')->selectRaw('agent_id,rating,coalesce(rated_at,updated_at) as updated_at,case when text_public=1 then review_text end as review_text,case when text_public=1 then agent_reply end as agent_reply,row_number() over(partition by agent_id order by coalesce(rated_at,updated_at) desc,id desc) as position');
        $reviews=\Illuminate\Support\Facades\DB::query()->fromSub($recent,'reviews')->where('position','<=',5)->orderBy('position')->get()->groupBy('agent_id');
        foreach($cards as $card){
            $row=$stats->get($card->id);
            $card->trades=(int)($row->trades??0);
            $card->review_count=(int)($row->votes??0);
            $card->rating=round((float)($row->stars??0),2);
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
        $time=now($a->work_zone)->format('H:i');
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
        unset($a->deposit_verified,$a->deposit_required,$a->available,$a->holiday,$a->p2p_enabled);
        if(!preg_match('~^/(?:assets|storage)/[a-zA-Z0-9_/-]+\.(?:webp|png|jpg|jpeg)$~i',$a->avatar??'')) $a->avatar=null;
    }

    public static function fields(string $prefix=''): array
    {
        return array_map(fn($v)=>$prefix.$v,['public_bio','can_sell','can_buy','p2p_enabled','available','holiday','opens','closes','work_zone','deposit_verified','deposit_required','order_cap']);
    }
}
