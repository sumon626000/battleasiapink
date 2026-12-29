<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class P2PPreviewSeeder extends Seeder
{
 public function run(): void {
  if (!app()->environment('local') || PHP_SAPI!=='cli') throw new \RuntimeException('Local CLI only');
  DB::transaction(function(){
   foreach ([
    ['BD','Dhaka Arcade','Bangla','bKash, Nagad',5000,'sandbox'],
    ['BD','Delta Play','English','Bank transfer',1200,'sandbox'],
    ['BD','Padma Games','Bangla','Nagad',800,'sandbox'],
    ['IN','Mumbai Arena','Hindi','UPI',3200,'sandbox'],
    ['ID','Java Squad','Indonesian','GoPay',2000,'sandbox'],
    ['BD','Meghna Play','Bangla','Bank transfer',0,'pending']
   ] as $i=>[$country,$business,$language,$methods,$stock,$status]){
    $email="p2p-preview-$i@battleasia.demo";
    if (DB::table('users')->where('email',$email)->exists()) continue;
    $user=DB::table('users')->insertGetId(['email'=>$email,'username'=>"P2PPreview$i",'password'=>Hash::make(Str::random(48)),
     'country'=>$country,'role_type'=>'player','email_verified'=>1,'status'=>1,'balance'=>0,'avatar'=>'/assets/images/mock/avatar/avatar-'.($i+2).'.webp','created_at'=>now(),'updated_at'=>now()]);
    $trial=$status==='sandbox';
    $apply=compact('business','language','country','methods')+['name'=>'Demo applicant','city'=>'Dhaka','volume'=>500,'telegram'=>'@preview_only','consent'=>true];
    DB::table('bac_agents')->insert(compact('country','business','language','methods','stock','status')+[
     'user_id'=>$user,'application'=>encrypt($apply),'created_at'=>now(),'updated_at'=>now(),'public_bio'=>'Local demo · Test BAC only',
     'order_cap'=>500,'daily_limit'=>2500,'p2p_enabled'=>$trial,'available'=>$trial,'holiday'=>$i===2,
     'can_sell'=>$trial,'can_buy'=>$trial && $i!==1,'work_zone'=>['BD'=>'Asia/Dhaka','IN'=>'Asia/Kolkata','ID'=>'Asia/Jakarta'][$country]
    ]);
   }
  });
 }
}
