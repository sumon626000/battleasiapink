<?php
namespace App\Support\M06;

use App\Support\Audit;
use App\Http\Controllers\Api\M06\AgentDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ManualChat
{
    public static function counts($list,string $role): void
    {
        $ids=$list->getCollection()->pluck('id');
        if ($ids->isEmpty()) return;
        $counts=DB::table('agent_manual_messages as m')
            ->leftJoin('agent_thread_reads as r',fn($j)=>$j->on('r.order_id','=','m.order_id')->where('r.role',$role))
            ->whereIn('m.order_id',$ids)->groupBy('m.order_id')
            ->selectRaw('m.order_id, SUM(IF(m.role <> ? AND m.id > COALESCE(r.last_id,0),1,0)) AS unread, SUM(m.is_proof) AS proofs',[$role])
            ->get()->keyBy('order_id');
        foreach ($list as $row) {
            $row->unread=(int)($counts[$row->id]->unread??0);
            $row->proofs=(int)($counts[$row->id]->proofs??0);
        }
    }

    // The caller has authorized and locked this order in a transaction.
    public static function handle(Request $r,object $order,int $uid,string $role,string $action): array
    {
        $id=$order->id;
        $chat=DB::table('agent_manual_messages')->where('order_id',$id);
        $reads=DB::table('agent_thread_reads')->where('order_id',$id);
        $open=!in_array($order->status,['completed','cancelled'],true);
        $prefix="manual:typing:$id:";
        if ($action==='attachment') {
            $file=$chat->where('id',$r->integer('message_id'))->whereNotNull('attachment_type')
                ->first(['id','attachment','attachment_type']);
            abort_unless($file,404);
            if ($role==='admin') Audit::log($uid,'agent.evidence_access','agent_manual_order',(string)$id,[],['message'=>$file->id]);
            return ['type'=>$file->attachment_type,'content'=>decrypt($file->attachment)];
        }
        if ($action==='message') {
            abort_unless($open,409,'Order closed.');
            $d=$r->validate(['body'=>'nullable|string|max:800','image'=>'nullable|string|max:1398104',
                'pdf'=>'nullable|string|max:1398104','proof'=>'sometimes|boolean']);
            $body=trim($d['body']??'');
            $type=$r->filled('image')?'jpg':($r->filled('pdf')?'pdf':null);
            $proof=$r->boolean('proof');
            abort_if(($body==='' && !$type)||($r->filled('image')&&$r->filled('pdf')),422,'Add a message or one file.');
            if ($proof) {
                abort_unless($type && $role!=='admin' && (int)$order->buyer_id===$uid && $order->status!=='requested',403);
            }
            $attachment=null;
            if ($type) {
                abort_if((clone $chat)->where('sender_id',$uid)->whereNotNull('attachment_type')->count()>=10,422,'Maximum 10 files per participant.');
                $bytes=base64_decode($d[$type==='jpg'?'image':'pdf'],true);
                abort_unless($bytes && strlen($bytes)<=1048576,422,'Maximum file size is 1 MB.');
                if ($type==='pdf') {
                    abort_unless(str_starts_with($bytes,'%PDF-') && str_ends_with(rtrim($bytes),'%%EOF')
                        && (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)==='application/pdf',422,'Invalid PDF.');
                    $attachment=encrypt(base64_encode($bytes));
                } else $attachment=AgentDesk::image($r);
            }
            $fingerprint=$proof?hash('sha256',$bytes):null;
            abort_if($fingerprint && DB::table('agent_manual_messages')->where('proof_hash',$fingerprint)->exists(),409,'This proof was already submitted.');
            $chat->insert(['proof_hash'=>$fingerprint,'order_id'=>$id,'sender_id'=>$uid,'role'=>$role,'body'=>encrypt($body),
                'attachment_type'=>$type,'attachment'=>$attachment,'is_proof'=>$proof,'created_at'=>now()]);
            Cache::forget($prefix.$role);
        } elseif ($open && $r->boolean('typing')) Cache::put($prefix.$role,true,9);

        if ($role!=='admin' && $r->integer('delivered')>0) {
            (clone $chat)->where('role',$role==='customer'?'agent':'customer')
                ->where('id','<=',$r->integer('delivered'))->whereNull('delivered_at')->update(['delivered_at'=>now()]);
        }
        $seen=$r->integer('seen');
        if ($seen>0 && (clone $chat)->where('id',$seen)->exists() && $seen>(int)(clone $reads)->where('role',$role)->value('last_id')) {
            DB::table('agent_thread_reads')->updateOrInsert(['order_id'=>$id,'role'=>$role],['last_id'=>$seen]);
        }
        $marks=$reads->pluck('last_id','role');
        $cols=['id','delivered_at','body','role','created_at','attachment_type','is_proof'];
        $rows=(clone $chat)->latest('id')->limit(100)->get($cols)->reverse()->values();
        foreach ($rows as $row) {
            $row->body=decrypt($row->body);
            $row->seen=$row->role==='admin' ? max($marks['agent']??0,$marks['customer']??0)>=$row->id
                : ($marks[$row->role==='agent'?'customer':'agent']??0)>=$row->id;
        }
        $files=$chat->whereNotNull('attachment_type')->orderByDesc('is_proof')->latest('id')
            ->get(['id','role','created_at','attachment_type','is_proof']);
        $typing=[];
        if ($open) foreach (['customer','agent','admin'] as $other)
            if ($other!==$role && Cache::has($prefix.$other)) $typing[]=$other;
        return ['messages'=>$rows,'files'=>$files,'typing'=>$typing,'status'=>$order->status];
    }
}
