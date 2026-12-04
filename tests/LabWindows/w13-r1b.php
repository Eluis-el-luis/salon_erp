<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W13R1BSupport.php';
$phase='input';$stage='input';$admin=null;$db=null;$runtime=null;$observer=null;$temporary=[];$events=[];$completed=[];$comparisons=[];$attempt=null;$revokeErrors=[];$originalGrants=null;
$revoke=static function()use(&$temporary,&$admin,&$events,&$revokeErrors):void{
    foreach(array_reverse(array_keys($temporary))as$t){try{$priv=$temporary[$t];LabIdentity::verify($admin,'root');$admin->exec("REVOKE $priv ON salon_lab_core.`$t` FROM 'lab_w01_provision'@'127.0.0.1'");$events[]=['action'=>'REVOKE','table'=>$t,'privileges'=>$priv,'at'=>gmdate('c')];unset($temporary[$t]);}catch(Throwable$e){$revokeErrors[]=['table'=>$t,'type'=>get_class($e),'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null];}}
};
try{
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$input['phase'];$os=$input['os'];
    W13R1::assert(in_array($phase,['ready','install','verify'],true),'R1B_phase_allowlist');
    W13R1::assert($os['uuid']===W13R1Contract::UUID&&$os['bind']==='127.0.0.1'&&$os['port']===3317&&strtoupper($os['config_sha256'])==='999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E','OS_identity_and_hashes_preflight');
    $m=W13R1B::manifest();$r1=W13R1Contract::build();$hashes=W13R1B::hashes();$selftest=W13R1BContract::selftest($m);
    W13R1::assert(LabW13::hashes()===LabW13::load('w13-preflight.json')['artifact_hashes'],'original_W01_W12_functional_and_evidence_hashes');
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$input['observer']);$db=LabIdentity::connect('lab_w01_provision',$input['provision'],true);
    $identities=['runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true)];$originalGrants=$identities['provision']['grants'];
    $connections=[];foreach(['runtime'=>$runtime,'observer'=>$observer,'provision'=>$db]as$n=>$pdo)$connections[$n]=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
    W13R1::assert(count(array_unique($connections))===3,'independent_verified_PDOs');$counts=W13R1::history($observer);
    $checkGrants=static function(string$label)use(&$comparisons,$db,$originalGrants,&$temporary):array{
        $actual=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);$expected=$originalGrants;
        foreach($temporary as$t=>$priv)$expected[]="GRANT $priv ON `salon_lab_core`.`$t` TO `lab_w01_provision`@`127.0.0.1`";
        $c=W13R1BContract::compare($actual,$expected);$c['stage']=$label;
        // Also validate the exact normalization prepared after R1 against real server output.
        $c['R1_normalizer_equal']=W13R1Contract::normalizedGrants($actual)===W13R1Contract::normalizedGrants($expected);
        $a=$actual;$e=$expected;sort($a);sort($e);$c['raw_sorted_equal']=$a===$e;$comparisons[]=$c;
        W13R1::assert($c['equal']&&$c['R1_normalizer_equal'],'structured_grants_no_missing_or_excess_'.$label);return $c;
    };
    $grant=static function(string$t)use(&$temporary,&$admin,&$events,$db):void{
        if(!in_array($t,['stock_unit_movements','stock_unit_lot_allocations'],true)||isset($temporary[$t]))throw new RuntimeException('R1B grant target/state');
        $q=$db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_lab_core' AND TABLE_NAME=? AND ENGINE='InnoDB'");$q->execute([$t]);W13R1::assert((int)$q->fetchColumn()===1,'grant_only_on_existing_InnoDB_table_'.$t);
        LabIdentity::verify($admin,'root');$admin->exec("GRANT ALTER, INDEX ON salon_lab_core.`$t` TO 'lab_w01_provision'@'127.0.0.1'");$temporary[$t]='ALTER, INDEX';$events[]=['action'=>'GRANT','table'=>$t,'privileges'=>'ALTER, INDEX','at'=>gmdate('c')];
    };
    if($phase==='ready'){
        $stage='recognize_exact_seven_operation_state';$initial=W13R1B::initial($observer,$m);$beforeMetadata=LabW13::metadata($observer);$beforeShow=W13R1::show($observer);
    }else{
        $pre=LabW13::load('w13-r1b-ready.json');W13R1::assert($pre['status']==='passed'&&$pre['selftest']['passed']&&$pre['grant_probe']['passed'],'ready_evidence_passed');
        W13R1::assert($pre['artifact_hashes']===$hashes&&$pre['manifest_sha256']===$m['manifest_sha256']&&$pre['manifest_file_sha256']===hash_file('sha256',__DIR__.'/w13-r1b-remaining-ddl.json'),'R1B_ready_sources_and_manifest_seal');$initial=$pre['original_W13_metadata'];
        if($phase==='install')W13R1B::initial($observer,$m);
    }
    if($phase!=='verify'){
        $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$input['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);LabIdentity::verify($admin,'root');$connections['grant_admin']=(int)$admin->query('SELECT CONNECTION_ID()')->fetchColumn();
    }
    unset($input);
    if($phase==='ready'){
        $stage='grant_probe_without_DDL';W13R1B::bound($db,$identities['provision'],$connections['provision']);$checkGrants('probe_before');
        $grant('stock_unit_movements');
        try{$probe=$checkGrants('probe_granted');W13R1B::bound($db,$identities['provision'],$connections['provision']);}finally{$revoke();}
        W13R1::assert(!$temporary&&!$revokeErrors,'grant_probe_revoked_immediately');$checkGrants('probe_restored');
        W13R1::assert(LabIdentity::verify($db,'lab_w01_provision',false,true)===$identities['provision'],'grant_probe_original_identity_and_grants_restored');
        W13R1::assert(LabW13::metadata($observer)===$beforeMetadata&&W13R1::show($observer)===$beforeShow,'grant_probe_no_schema_changes');
        W13R1::history($observer);W13R1::assert(W13R1B::hashes()===$hashes,'ready_evidence_preserved');
        $result=['status'=>'passed','phase'=>$phase,'manifest_sha256'=>$m['manifest_sha256'],'manifest_file_sha256'=>hash_file('sha256',__DIR__.'/w13-r1b-remaining-ddl.json'),'artifact_hashes'=>$hashes,'original_W13_metadata'=>$initial,'metadata'=>$beforeMetadata,'show_create'=>$beforeShow,'selftest'=>$selftest,'grant_probe'=>['passed'=>true,'DDL_executed'=>0,'raw_sorted_equal'=>$probe['raw_sorted_equal'],'normalized_equal'=>$probe['equal']]];
    }else{
        if($phase==='install'){
            W13R1::assert(!file_exists(LabIdentity::ROOT.'/evidence/w13-r1b-progress.json'),'no_R1B_replay');
            $db->exec('SET SESSION lock_wait_timeout=10');$db->exec('SET SESSION innodb_lock_wait_timeout=10');
            $grant('stock_unit_movements');$checkGrants('install_initial');
            foreach($m['remaining']as$i=>$step){
                $stage='DDL_position_'.($i+1);$attempt=$step;
                W13R1::assert(W13R1B::manifest()===$m,'sealed_manifest_before_DDL');$s=W13R1BContract::recognize($step['sql'],$i+1,$m);
                $bound=W13R1B::bound($db,$identities['provision'],$connections['provision']);$checkGrants('before_DDL_'.($i+1));
                // The precise per-operation requirement is also checked against effective scope tuples.
                $effective=W13R1BContract::grants($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN));
                foreach($s['required_privileges']as$p){$scope=$p==='REFERENCES'?'`salon_lab_core`.*':null;$has=false;foreach($effective as$g)if($g['privilege']===$p&&($g['scope']==='`salon_lab_core`.*'||($scope===null&&$g['scope']==='`salon_lab_core`.`'.$s['table'].'`')))$has=true;W13R1::assert($has,'required_'.$p.'_DDL_'.($i+1));}
                W13R1::state($observer,$r1,$step['before']['R1_prefix'],$initial);
                W13R1B::save('w13-r1b-progress.json',['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>$step,'completed'=>$completed,'privilege_events'=>$events,'grant_comparison'=>end($comparisons),'identity'=>$bound],true);
                $start=microtime(true);$db->exec($step['sql']);$completed[]=['position'=>$i+1,'R1_position'=>$step['R1_position'],'sql'=>$step['sql'],'sql_sha256'=>$step['sql_sha256'],'SQLSTATE'=>'00000','milliseconds'=>round((microtime(true)-$start)*1000,3),'connection_id'=>$connections['provision']];
                W13R1B::save('w13-r1b-progress.json',['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events],true);
                W13R1::state($observer,$r1,$step['after']['R1_prefix'],$initial);
                $completed[$i]['show_create_after']=W13R1B::showTable($observer,$step['table']);$completed[$i]['definition_verified']=true;
                if($step['operation']==='create'){$grant($step['table']);$checkGrants('after_CREATE_'.$step['table']);}
                W13R1B::save('w13-r1b-progress.json',['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events],true);
            }
            $revoke();W13R1::assert(!$temporary&&!$revokeErrors,'all_temporary_grants_revoked');$checkGrants('install_restored');
        }
        $stage='full_schema_verification';$meta=W13R1::state($observer,$r1,20,$initial);$counts=W13R1::history($observer);
        $fks=array_values(array_filter($meta['constraints'],fn($x)=>in_array($x['TABLE_NAME'],array_keys($m['columns']),true)&&$x['CONSTRAINT_TYPE']==='FOREIGN KEY'));
        $fkCols=array_values(array_filter($meta['keys'],fn($x)=>in_array($x['TABLE_NAME'],array_keys($m['columns']),true)&&$x['REFERENCED_TABLE_NAME']!==null));
        W13R1::assert(count($meta['tables'])===42&&count($fks)===8&&count($fkCols)===23,'42_InnoDB_tables_8_new_FK_23_reference_columns');
        W13R1::assert(W13R1B::hashes()===$hashes,'all_prior_evidence_functional_and_harness_sources_unchanged');
        W13R1::assert(LabIdentity::verify($db,'lab_w01_provision',false,true)===$identities['provision'],'provision_original_grants_exact_restoration');
        $result=['status'=>$phase==='install'?'installed':'passed','phase'=>$phase,'manifest_sha256'=>$m['manifest_sha256'],'artifact_hashes'=>$hashes,'metadata'=>$meta,'show_create'=>W13R1::show($observer),'completed'=>$completed,'schema_complete'=>true,'new_FK_constraints'=>8,'new_FK_columns'=>23,'new_tables_empty'=>true,'remaining_DDL'=>0,'selftest'=>$selftest];
    }
    W13R1::assert(LabIdentity::verify($runtime,'lab_w01_runtime')===$identities['runtime']&&LabIdentity::verify($observer,'lab_w01_observer')===$identities['observer'],'runtime_observer_roles_and_grants_unchanged');
    W13R1::assert(!$db->inTransaction()&&!$runtime->inTransaction()&&!$observer->inTransaction(),'all_PDO_outside_transaction');
    $result+=['os'=>$os,'identities'=>$identities,'connections'=>$connections,'row_counts'=>$counts,'privilege_events'=>$events,'grant_comparisons'=>$comparisons,'temporary_grants_revoked'=>!$temporary&&!$revokeErrors,'historical_unchanged'=>true,'capability_enabled'=>false,'business_operations'=>0,'assertions_passed'=>count(W13R1::$checks),'assertions_failed'=>0,'checks'=>W13R1::$checks];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable$e){
    $revoke();$failure=['status'=>'stopped','phase'=>$phase,'stage'=>$stage,'type'=>get_class($e),'reason'=>get_class($e)===RuntimeException::class?$e->getMessage():null,'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'driver_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'driver_message'=>$e instanceof PDOException?($e->errorInfo[2]??null):null,'attempt'=>$attempt,'completed'=>$completed,'privilege_events'=>$events,'grant_comparisons'=>$comparisons,'revocation_errors'=>$revokeErrors,'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_passed'=>count(W13R1::$checks),'assertions_failed'=>1];
    if($db)try{$failure['metadata']=LabW13::metadata($db);$failure['show_create']=W13R1::show($db);$failure['grants_after_cleanup']=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);$failure['original_grants_restored']=$failure['grants_after_cleanup']===$originalGrants;LabIdentity::verify($db,'lab_w01_provision',false,true);$failure['historical_counts_after_failure']=W13R1::history($db);}catch(Throwable$cleanup){$failure['inspection_error_type']=get_class($cleanup);}
    echo json_encode($failure,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
