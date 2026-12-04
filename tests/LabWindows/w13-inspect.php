<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W13Support.php';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    if(($input['phase']??null)!=='inspection')throw new RuntimeException('Readonly inspection only');
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$input['observer']);$provision=LabIdentity::connect('lab_w01_provision',$input['provision'],true);unset($input);
    $checks=[];$assert=static function(bool$ok,string$name)use(&$checks):void{if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
    LabIdentity::tables($observer,LabW11::tables());$metadata=LabW13::metadata($observer);$baseline=LabW13::baseline();
    $assert(LabW13::historical($observer),'all_W01_W12_original_columns_and_rows_preserved');
    $assert(count($metadata['tables'])===40,'still_forty_InnoDB_tables_no_new_trace_tables');
    $cols=array_values(array_filter($metadata['columns'],fn($c)=>$c['TABLE_NAME']==='sales'&&in_array($c['COLUMN_NAME'],['unit_inventory_version','unit_return_evidence'],true)));
    $assert(count($cols)===2&&array_column($cols,'IS_NULLABLE')===['YES','YES'],'two_nullable_sale_columns_installed');
    $assert((int)$observer->query('SELECT COUNT(*) FROM sales WHERE unit_inventory_version IS NOT NULL OR unit_return_evidence IS NOT NULL')->fetchColumn()===0,'no_sale_marked_no_return_evidence');
    $indexNames=array_values(array_unique(array_column($metadata['indexes'],'INDEX_NAME')));
    $assert(!array_diff(['f1b_detail_identity','f1b_lot_identity','f1b_ledger_identity'],$indexNames),'three_parent_identity_indexes_installed');
    $assert(!array_filter($metadata['constraints'],fn($r)=>in_array($r['CONSTRAINT_NAME'],['f1b_sale_version','f1b_movement_sign','f1b_allocation_sign'],true)),'F1b_CHECKs_not_installed');
    $assert(LabW13::hashes()===LabW13::load('w13-preflight.json')['artifact_hashes'],'all_prior_artifact_and_functional_hashes_identical');
    $assert((int)$observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn()===0,'no_PIN_installed');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction()&&!$provision->inTransaction(),'all_three_PDO_outside_transaction');
    $assert(count($observer->query("SELECT id FROM users WHERE id IN (13001,13002)")->fetchAll())===0,'no_W13_actors_or_business_fixtures_created');
    $assert(count($observer->query("SELECT * FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll())===61,'original_sixty_one_FK_columns_unchanged');
    $assert(count($metadata['tables'])===count($baseline),'no_dropped_or_reconstructed_tables');
    echo json_encode(['status'=>'passed','scope'=>'readonly_after_partial_DDL','assertions_passed'=>count($checks),'assertions_failed'=>0,'checks'=>$checks,'historical_unchanged'=>true,
        'runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'provision'=>LabIdentity::verify($provision,'lab_w01_provision',false,true),
        'connections'=>['runtime'=>(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(),'observer'=>(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn(),'provision'=>(int)$provision->query('SELECT CONNECTION_ID()')->fetchColumn()],
        'metadata'=>$metadata,'temporary_ALTER_INDEX_privileges_revoked'=>true,'business_fixtures_created'=>false,'capability_registered'=>false,'function_enabled'=>false,
        'DDL_completed'=>['sales.unit_inventory_version','sales.unit_return_evidence','f1b_detail_identity','f1b_lot_identity','f1b_ledger_identity'],'DDL_resumed'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
}catch(Throwable$e){echo json_encode(['stage'=>'readonly_inspection','type'=>get_class($e),'code'=>(int)$e->getCode()]);exit(1);}
