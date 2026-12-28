<?php
use App\Models\User;
use App\Http\Controllers\Api\M06\GatewayTrial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
if (PHP_SAPI!=='cli') exit;
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local')) exit(2);
function verify($ok,$label){if(!$ok)throw new Exception($label);echo "OK $label\n";}
function denies($fn,$code,$label){
    try{$fn();throw new Exception($label);}catch(HttpException $e){verify($e->getStatusCode()===$code,$label);}
}
DB::beginTransaction();
try {
    $admin=User::where('role_type','admin')->firstOrFail();
    $before=$admin->balance;
    $call=function($data=null) use($admin){
        $r=Request::create('/api/v3/wallet/gateway-trials',$data===null?'GET':'POST',$data??[]);
        $r->attributes->set('authUser',$admin);
        $r->attributes->set('userId',$admin->id);
        return (new GatewayTrial)->handle($r)->getData()->data;
    };
    $markets=$call()->markets;
    foreach($markets as $m) echo $m->country.' '.($m->rate?:'no rate').' channels '.count($m->methods)."\n";
    $id=(string)Str::uuid();
    $create=['action'=>'create','id'=>$id,'country'=>'BD','bac'=>100];
    verify(!$call($create)->duplicate,'new trial');
    verify($call($create)->duplicate,'order retry');
    $row=DB::table('gateway_trials')->find($id);
    $e=['id'=>$id,'event'=>(string)Str::uuid(),'currency'=>'BDT','amount'=>$row->amount_minor,'status'=>'paid','time'=>time()];
    $callback=function($event,$bad=false) use($call){
        $payload=json_encode($event);
        $signature=$bad?str_repeat('0',64):hash_hmac('sha256','gateway-trial-v1:'.$payload,app('encrypter')->getKey());
        return $call(compact('payload','signature')+['action'=>'callback']);
    };
    denies(fn()=>$callback($e,true),403,'invalid signature');
    denies(fn()=>$callback(['time'=>time()-500]+$e),409,'stale event');
    denies(fn()=>$callback(['amount'=>1]+$e),422,'amount mismatch');
    denies(fn()=>$callback(['currency'=>'INR']+$e),422,'currency mismatch');
    verify(!$callback($e)->duplicate,'success');
    verify($callback($e)->duplicate,'retry ignored');
    denies(fn()=>$call(['action'=>'failed','id'=>$id]),409,'final state preserved');
    $second=(string)Str::uuid();
    $call(['id'=>$second]+$create);
    denies(fn()=>$callback(['id'=>$second]+$e),409,'event reuse blocked');
    $call(['action'=>'failed','id'=>$second]);
    verify(DB::table('gateway_trials')->find($second)->status==='failed','failure');
    verify($admin->fresh()->balance===$before,'unchanged balance');
} finally {DB::rollBack();}
