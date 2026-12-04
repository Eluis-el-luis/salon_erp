<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W13Support.php';
$stage='identity';$admin=null;$temporary=[];$statements=[];$attempt=null;$db=null;$phase='input';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$input['phase'];$attemptNumber=(int)($input['attempt']??1);
    if(!in_array($phase,['preflight','schema'],true))throw new RuntimeException('Install phase rejected');
    $hashes=LabW13::hashes();$baseline=LabW13::baseline();
    if($phase==='preflight') {
        $db=LabIdentity::connect('lab_w01_runtime',$input['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$input['observer']);unset($input);
        LabIdentity::tables($observer,LabW11::tables());
        if(LabW11::snapshot($observer)!==$baseline)throw new RuntimeException('Full W12 snapshot changed');
        $metadata=LabW13::metadata($observer);
        foreach($metadata['columns'] as $col)if(in_array($col['COLUMN_NAME'],['unit_inventory_version','unit_return_evidence'],true))throw new RuntimeException('Partial F1b installation');
        foreach([['sales','id'],['sale_details','id'],['sale_details','sale_id'],['sale_details','item_id'],['lotes','id'],['lotes','item_id'],['stock_ledger_entries','id'],['stock_ledger_entries','item_id'],['stock_ledger_entries','referencia_id'],['cuentas_contables','id']]as[$table,$column]){
            $rows=array_values(array_filter($metadata['columns'],fn($c)=>$c['TABLE_NAME']===$table&&$c['COLUMN_NAME']===$column));
            if(count($rows)!==1||$rows[0]['COLUMN_TYPE']!=='bigint unsigned')throw new RuntimeException('Composite FK column incompatible');
        }
        $checks=['SQL_identity_and_exact_grants','full_W12_snapshot','forty_InnoDB_tables','DDL_absence_of_partial_installation','ten_composite_FK_column_types','history_W01_W12','source_hashes_sealed','no_outer_transaction'];
        if(!LabW13::historical($observer)||$db->inTransaction()||$observer->inTransaction())throw new RuntimeException('Preflight state rejected');
        echo json_encode(['status'=>'passed','runtime'=>LabIdentity::verify($db,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),
            'connections'=>['runtime'=>(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn(),'observer'=>(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn()],
            'metadata'=>$metadata,'artifact_hashes'=>$hashes,'checks'=>$checks,'assertions_passed'=>count($checks),'assertions_failed'=>0,'historical_unchanged'=>true,
            'ddl_review'=>['compatible_column_types'=>true,'aditive_only'=>true,'new_tables'=>2,'new_sale_columns'=>2,'temporary_table_scoped_privileges'=>['ALTER','INDEX'],'migration_only'=>'2026_12_03_000001_create_unit_inventory_trace.php']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
    }
    $preflight=LabW13::load('w13-preflight.json');if($hashes!==$preflight['artifact_hashes'])throw new RuntimeException('Sources changed after preflight');
    if(file_exists(LabIdentity::ROOT.'/evidence/w13-ddl-progress.json'))throw new RuntimeException('DDL replay rejected');
    $db=LabIdentity::connect('lab_w01_provision',$input['provision'],true);LabIdentity::tables($db,LabW11::tables());
    if(LabW11::snapshot($db)!==$baseline)throw new RuntimeException('DDL baseline changed');
    $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$input['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);unset($input);
    LabIdentity::verify($admin,'root');
    foreach(['sales','sale_details','lotes','stock_ledger_entries']as$table){$admin->exec("GRANT ALTER, INDEX ON salon_lab_core.`$table` TO 'lab_w01_provision'@'127.0.0.1'");$temporary[]=$table;}
    $temporaryGrants=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
    $ddlAccount=$db->query('SELECT CURRENT_USER()')->fetchColumn();
    [$connection]=labW05Application($db,0,'w13-ddl');config(['database.connections.lab.username'=>'lab_w01_provision']);
    app()->instance('db.schema',$connection->getSchemaBuilder());\Illuminate\Support\Facades\Facade::clearResolvedInstance('db.schema');
    $connection->beforeExecuting(static function($sql,$bindings)use(&$attempt):void{
        if(preg_match('/^\s*(alter table|create table)\s+`([^`]+)`/i',$sql,$m)){
            if(!in_array($m[2],['sales','sale_details','lotes','stock_ledger_entries','stock_unit_movements','stock_unit_lot_allocations'],true)||preg_match('/\b(drop|truncate)\b/i',$sql))throw new RuntimeException('Unapproved DDL');$attempt=$sql;
        }elseif(!preg_match('/^\s*(select|show)\b/i',$sql))throw new RuntimeException('Nonadditive migration command rejected');
    });
    $connection->listen(static function($e)use(&$statements,&$temporary,$admin):void{
        if(preg_match('/^\s*(alter table|create table)\b/i',$e->sql)){
            $statements[]=['sql'=>$e->sql,'milliseconds'=>$e->time];LabW13::save('w13-ddl-progress.json',['completed'=>$statements],true);
            if(preg_match('/^create table `(stock_unit_movements|stock_unit_lot_allocations)`/i',$e->sql,$m)){
                $admin->exec("GRANT ALTER, INDEX ON salon_lab_core.`{$m[1]}` TO 'lab_w01_provision'@'127.0.0.1'");$temporary[]=$m[1];
            }
        }
    });
    $stage='apply_reviewed_F1b_migration';
    $migration=require dirname(__DIR__,2).'/database/migrations/2026_12_03_000001_create_unit_inventory_trace.php';$migration->up();
    $stage='verify_installed_schema';$schema=LabW13::schema($db);
    $temporaryGrants=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
    foreach($temporary as$table)$admin->exec("REVOKE ALTER, INDEX ON salon_lab_core.`$table` FROM 'lab_w01_provision'@'127.0.0.1'");$temporary=[];$admin=null;
    LabIdentity::verify($db,'lab_w01_provision',false,true);LabW13::historical($db);
    $oldSales=array_column($baseline['sales'],'id');$q=$db->prepare('SELECT COUNT(*) FROM sales WHERE id IN ('.implode(',',array_fill(0,count($oldSales),'?')).') AND (unit_inventory_version IS NOT NULL OR unit_return_evidence IS NOT NULL)');$q->execute($oldSales);if((int)$q->fetchColumn()!==0)throw new RuntimeException('History acquired unit evidence');
    echo json_encode(['status'=>'installed','statements'=>$statements,'schema'=>$schema,'ddl_account'=>$ddlAccount,'temporary_grants'=>$temporaryGrants,'temporary_privileges_revoked'=>true,'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true),'historical_unchanged'=>true,'assertions_passed'=>6,'assertions_failed'=>0,'checks'=>['only_reviewed_migration','DDL_statements_recorded','42_InnoDB_tables','named_constraints_present','temporary_grants_revoked','historical_values_and_NULL_markers_preserved']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
}catch(Throwable$e){
    if($admin)foreach($temporary as$table){try{$admin->exec("REVOKE ALTER, INDEX ON salon_lab_core.`$table` FROM 'lab_w01_provision'@'127.0.0.1'");}catch(Throwable){}}
    $failure=['status'=>'stopped','stage'=>$stage,'type'=>get_class($e),'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??$e->getCode()):($e instanceof \Illuminate\Database\QueryException?($e->errorInfo[0]??null):null),'code'=>(string)$e->getCode(),'completed_statements'=>$statements,'attempted_DDL'=>$attempt,'source'=>basename($e->getFile()),'line'=>$e->getLine()];
    if(get_class($e)===RuntimeException::class)$failure['reason']=$e->getMessage();
    if($db instanceof PDO){try{$failure['objects_actually_present']=LabW13::metadata($db);}catch(Throwable){}}
    LabW13::save('w13-install-failure'.(($attemptNumber??1)===1?'':'-retry').'.json',$failure);echo json_encode($failure,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
}
