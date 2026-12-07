<?php
declare(strict_types=1);
// Compile/inspect only. No migration up(), server connection, credentials or drivers.
require __DIR__.'/../Support/h04-f1a-bootstrap.php';
use App\Services\CashDemoDurable\{ClosedContract,Protocol};
use Illuminate\Database\{MySqlConnection,ConnectionResolver};
use Illuminate\Database\Eloquent\Model;
$root=dirname(__DIR__,2);$dir=$root.'/docs/lab-w14-r2a-iv';
$c=new MySqlConnection(static function(){throw new LogicException('Offline SQL transport forbidden');},'salon_demo_f1c','',['name'=>'compile','version'=>'8.4.3']);
$resolver=new ConnectionResolver(['compile'=>$c]);$resolver->setDefaultConnection('compile');Model::setConnectionResolver($resolver);
$source=$root.'/app/Services/CashDemoDurable/LaravelStore.php';$entries=[];
$add=static function(string$id,string$sql,array$bindings,string$method)use(&$entries,$source):void{
    $entries[]=['id'=>$id,'type'=>'query','status'=>'PENDING_SQL_ACREDITATION','operation'=>'CONTROL','sql'=>$sql,'normalized'=>ClosedContract::normalized($sql),
        'bindings'=>$bindings,'binding_types'=>array_map('get_debug_type',$bindings),'source'=>$source,'source_hash'=>hash_file('sha256',$source),'source_method'=>$method,
        'transaction'=>'explicit technical tx or same outer business tx','document'=>'server run/operation IDs only; symbolic offline bindings are not authority'];
};
$add('issue_server_uuid','SELECT UUID() AS issued',[],'serverUuid');
foreach(['cash_demo_runs','cash_demo_operations']as$table){
    foreach([false,true]as$lock){$q=$c->table($table)->where('id',101)->limit(1);if($lock)$q->lockForUpdate();$add($table.($lock?'-lock':'-read'),$q->toSql(),$q->getBindings(),'read');}
    $values=$table==='cash_demo_runs'?['run_uuid'=>'symbolic-server-uuid','owner_id'=>7,'state'=>'PREPARED','generation'=>0]:['operation_uuid'=>'symbolic-server-uuid','run_id'=>101,'owner_id'=>7,'kind'=>'OPEN','state'=>'CLAIMED','claim_generation'=>1];
    $q=$c->table($table);$add($table.'-insert-shape',$c->getQueryGrammar()->compileInsert($q,$values),array_values($values),'insert');
    $q=$c->table($table)->where('id',101)->where('state',$table==='cash_demo_runs'?'PREPARED':'CLAIMED');$v=['state'=>$table==='cash_demo_runs'?'ARMED':'COMMITTED'];
    $add($table.'-CAS-shape',$c->getQueryGrammar()->compileUpdate($q,$v),array_merge(array_values($v),$q->getBindings()),'cas');
}
$sourceFunds=$root.'/app/Services/CashRefundFunds.php';
foreach(['cash_sessions','pagos','cash_refunds']as$t){$q=$c->table($t)->where($t==='cash_sessions'?'id':'cash_session_id',901)->orderBy('id')->sharedLock();$e=['id'=>'business-read-'.$t,'type'=>'query','status'=>'PENDING_SQL_ACREDITATION','operation'=>'POSITION','sql'=>$q->toSql(),'normalized'=>ClosedContract::normalized($q->toSql()),'bindings'=>$q->getBindings(),'binding_types'=>['int'],'source'=>$sourceFunds,'source_hash'=>hash_file('sha256',$sourceFunds),'source_method'=>'position'];$entries[]=$e;}
$migration=$root.'/database/migrations/lab/2026_12_05_000001_create_cash_demo_durable_control.php';$text=file_get_contents($migration);token_get_all($text,TOKEN_PARSE);
$checks=['no_DROP_TRUNCATE_DELETE'=>!preg_match('/\b(?:DROP|TRUNCATE|DELETE FROM)\b/',$text),'two_create_blocks'=>substr_count($text,'Schema::create(')===2,
    'restrictive_fk_edges'=>substr_count($text,'->restrictOnDelete()->restrictOnUpdate()')===7,
    'non_destructive_down'=>str_contains($text,'Durable financial evidence is never automatically dropped'),
    'no_up_invoked'=>true,'target_schema_guard'=>str_contains($text,"getDatabaseName()!=='salon_demo_f1c'"),
    'pending_fk_after_creates'=>strpos($text,"'demo_run_pending_fk'")>strpos($text,"Schema::create('cash_demo_operations'"),
    'two_CHECK_definitions'=>substr_count($text,'ADD CONSTRAINT')===2];
foreach($checks as$label=>$ok)if(!$ok)throw new RuntimeException($label);
$meta=json_decode(file_get_contents($root.'/docs/lab-w14-r2a-ii/final.json'),true,512,JSON_THROW_ON_ERROR)['preservation']['metadata'];
foreach(['cash_sessions','users','sales','cash_refunds']as$t){$cols=array_values(array_filter($meta['columns'],fn($r)=>$r['TABLE_NAME']===$t&&$r['COLUMN_NAME']==='id'));if(count($cols)!==1||$cols[0]['COLUMN_TYPE']!=='bigint unsigned')throw new RuntimeException('Parent type '.$t);}
$model=new App\Models\CashDemoRun;$model->setRawAttributes(['id'=>101,'state'=>'PREPARED','generation'=>0],true);$model->forceFill(['state'=>'ARMED','generation'=>1]);
$payload=['protocol'=>Protocol::VERSION,'entries'=>$entries,'permissions_applied'=>false,'migration_executed'=>false,
    'migration_sha256'=>hash_file('sha256',$migration),'migration_static_checks'=>$checks,'parents_from_sealed_metadata'=>'bigint unsigned; not live SQL',
    'model_capture'=>['class'=>get_class($model),'event'=>'saving (capture only, not dispatched)','dirty'=>$model->getDirty(),'original'=>$model->getRawOriginal()],
    'remaining_business_graph'=>['OPEN','SALE','payments/change','F1b consumption','ING/CMV','F1b return','REV-ING/REV-CMV','cash_refund prepared/recorded','POSITION','CLOSE'],
    'status'=>'ALL_PENDING_SQL_ACREDITATION','warning'=>'Read/CAS/insert shapes and symbolic bindings only. Full CAS predicates, all columns, dynamic document IDs, model events and callsites need accreditation; no table-wide permission.'];
$path=$dir.'/closed-contract.final.pending.json';if(file_exists($path))throw new RuntimeException('No contract overwrite');file_put_contents($path,json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(['compiled_entries'=>count($entries),'migration_checks'=>count($checks),'executed_SQL'=>0,'authorized_entries'=>0]);
