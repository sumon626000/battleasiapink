<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('bac_agent_markets',function(Blueprint $t){
            $t->char('country',2)->primary();
            $t->string('name',50);
            $t->char('currency',3);
            $t->string('languages');
            $t->boolean('enabled')->default(true);
        });
        foreach ([
            ['BD','Bangladesh','BDT','Bangla,English'],
            ['IN','India','INR','Hindi,English,Bangla,Tamil,Telugu'],
            ['ID','Indonesia','IDR','Indonesian,English'],
            ['PK','Pakistan','PKR','Urdu,English,Punjabi'],
            ['PH','Philippines','PHP','Filipino,English,Cebuano']
        ] as [$country,$name,$currency,$languages]) {
            DB::table('bac_agent_markets')->insert(compact('country','name','currency','languages'));
        }
    }
    public function down(): void { Schema::dropIfExists('bac_agent_markets'); }
};
