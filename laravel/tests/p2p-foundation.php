<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Models\User;
use App\Http\Controllers\Api\M06\AgentController;
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local')) exit(2);
function check($ok,$msg){if(!$ok)throw new Exception($msg);echo "OK $msg\n";}
function req($u,$data=[]){$r=Request::create('/api/v2/wallet/agent','POST',$data);$r->attributes->set('authUser',$u);$r->attributes->set('userId',$u->id);return $r;}

$desk=new App\Http\Controllers\Api\M06\AgentDesk();
$admin=User::where('role_type','admin')->firstOrFail();
$user=User::where('role_type','player')->first()??User::where('role_type','!=','admin')->firstOrFail();
$country=collect(App\Support\M16\PersonalInfo::countries())->except(DB::table('bac_agent_markets')->pluck('country')->all())->keys()->first();
$currency=DB::table('wallet_currencies')->where('enabled',1)->value('code');
$body=['action'=>'add_market','country'=>$country,'currency'=>$currency,'languages'=>'English, Hindi'];
DB::beginTransaction();
try {
 check($desk->admin(req($user,$body))->getStatusCode()===403,'player denied');
 check($desk->admin(req($admin,$body))->getStatusCode()===200,'market added');
 $query=DB::table('bac_agent_markets')->where('country',$country);
 check(!$query->first()->enabled&&!$query->first()->manual_trading,'paused by default');
 try{$desk->admin(req($admin,$body));check(false,'duplicate');}
 catch(Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===409,'duplicate rejected');}
 $desk->admin(req($admin,['action'=>'market','country'=>$country,'enabled'=>true]));
 check($query->first()->enabled&&!$query->first()->manual_trading,'applications only');
 $data=(new AgentController())->index(req($admin))->getData()->data;
 check(isset($data->countryOptions->$country)&&in_array($currency,$data->currencyOptions),'admin catalogue');
} finally {DB::rollBack();}
check(!$query->exists(),'rolled back');
