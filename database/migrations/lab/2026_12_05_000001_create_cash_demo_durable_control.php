<?php
// Explicit --path only after separate approval. Not in the general migrator glob.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration
{
    public $withinTransaction=false;
    public function up():void
    {
        if(DB::connection()->getDriverName()!=='mysql'||DB::connection()->getDatabaseName()!=='salon_demo_f1c'||DB::transactionLevel()!==0)throw new RuntimeException('Reviewed segregated MySQL DDL only, outside transaction');
        if(Schema::hasTable('cash_demo_runs')||Schema::hasTable('cash_demo_operations')||Schema::hasIndex('cash_sessions','demo_session_owner_identity'))throw new RuntimeException('Partial/existing durable installation: inspect, do not replay');
        Schema::table('cash_sessions',fn(Blueprint$t)=>$t->unique(['id','user_id'],'demo_session_owner_identity'));
        Schema::create('cash_demo_runs',function(Blueprint$t){
            $t->engine='InnoDB';$t->id();$t->uuid('run_uuid')->unique();$t->uuid('instance_uuid');$t->char('target_hash',64);$t->char('contract_hash',64);$t->unsignedTinyInteger('protocol_version');
            $t->unsignedBigInteger('owner_id');$t->string('state',24);$t->unsignedBigInteger('generation');$t->unsignedBigInteger('cash_session_id')->nullable()->unique();$t->unsignedBigInteger('pending_operation_id')->nullable()->unique();$t->json('close_result')->nullable();
            $t->unsignedTinyInteger('active_slot')->nullable()->storedAs("CASE WHEN state IN ('PREPARED','ARMED','DRAINING','RECOVERY_REQUIRED') THEN 1 ELSE NULL END");$t->unique('active_slot','demo_one_active_target');$t->timestamps();
            $t->unique(['id','owner_id'],'demo_run_owner_identity');$t->unique(['id','cash_session_id','owner_id'],'demo_run_fund_identity');
            $t->foreign('owner_id','demo_run_owner_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['cash_session_id','owner_id'],'demo_run_session_fk')->references(['id','user_id'])->on('cash_sessions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::create('cash_demo_operations',function(Blueprint$t){
            $t->engine='InnoDB';$t->id();$t->uuid('operation_uuid')->unique();$t->unsignedBigInteger('run_id');$t->unsignedBigInteger('owner_id');$t->unsignedBigInteger('cash_session_id')->nullable();
            $t->string('kind',16);$t->unsignedBigInteger('claim_generation');$t->char('intent_hash',64);$t->char('target_hash',64);$t->char('contract_hash',64);$t->string('state',16);
            $t->unsignedBigInteger('sale_id')->nullable();$t->unsignedBigInteger('refund_id')->nullable();$t->json('result')->nullable();$t->json('postconditions')->nullable();
            $t->unsignedBigInteger('active_claim_run')->nullable()->storedAs("CASE WHEN state IN ('CLAIMED','UNCERTAIN') THEN run_id ELSE NULL END");$t->unique('active_claim_run','demo_one_pending_claim');$t->timestamps();
            $t->unique(['run_id','claim_generation'],'demo_operation_generation');$t->unique(['id','run_id','owner_id'],'demo_operation_run_identity');
            $t->foreign(['run_id','owner_id'],'demo_operation_run_fk')->references(['id','owner_id'])->on('cash_demo_runs')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['run_id','cash_session_id','owner_id'],'demo_operation_fund_fk')->references(['id','cash_session_id','owner_id'])->on('cash_demo_runs')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign('sale_id','demo_operation_sale_fk')->references('id')->on('sales')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign('refund_id','demo_operation_refund_fk')->references('id')->on('cash_refunds')->restrictOnDelete()->restrictOnUpdate();
        });
        // The nullable circular edge is installed only after both parent indexes exist.
        Schema::table('cash_demo_runs',fn(Blueprint$t)=>$t->foreign(['pending_operation_id','id','owner_id'],'demo_run_pending_fk')->references(['id','run_id','owner_id'])->on('cash_demo_operations')->restrictOnDelete()->restrictOnUpdate());
        DB::statement("ALTER TABLE cash_demo_runs ADD CONSTRAINT demo_run_state CHECK (protocol_version=2 AND generation<=9223372036854775807 AND state IN ('PREPARED','ARMED','DRAINING','CLOSED','FAILED','RECOVERY_REQUIRED') AND ((state IN ('PREPARED','FAILED') AND cash_session_id IS NULL) OR (state IN ('ARMED','DRAINING','CLOSED') AND cash_session_id IS NOT NULL) OR state='RECOVERY_REQUIRED') AND (state<>'CLOSED' OR (close_result IS NOT NULL AND pending_operation_id IS NULL)) AND (state<>'FAILED' OR pending_operation_id IS NULL))");
        DB::statement("ALTER TABLE cash_demo_operations ADD CONSTRAINT demo_operation_state CHECK (claim_generation<=9223372036854775807 AND kind IN ('PREPARE','OPEN','SALE','REFUND','POSITION','DRAIN','CLOSE','RECOVERY') AND state IN ('CLAIMED','COMMITTED','ROLLED_BACK','UNCERTAIN') AND ((state='COMMITTED' AND result IS NOT NULL AND postconditions IS NOT NULL) OR (state<>'COMMITTED' AND result IS NULL AND postconditions IS NULL)) AND (state<>'COMMITTED' OR kind<>'OPEN' OR cash_session_id IS NOT NULL) AND (state<>'COMMITTED' OR kind<>'SALE' OR sale_id IS NOT NULL) AND (state<>'COMMITTED' OR kind<>'REFUND' OR (sale_id IS NOT NULL AND refund_id IS NOT NULL)))");
    }
    public function down():void{throw new RuntimeException('Durable financial evidence is never automatically dropped; explicit recovery plan required');}
};
