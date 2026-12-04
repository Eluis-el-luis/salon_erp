<?php
declare(strict_types=1);
// No application bootstrap, dotenv, functional runner or capability provider.
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W13R1Support.php';
$phase='input';$stage='input';$admin=null;$db=null;$temporary=[];$events=[];$completed=[];$attempt=null;$revokeErrors=[];
$revoke=static function()use(&$temporary,&$admin,&$events,&$revokeErrors):void{
    foreach(array_reverse(array_keys($temporary))as$t){try{$priv=$temporary[$t];$admin->exec("REVOKE $priv ON salon_lab_core.`$t` FROM 'lab_w01_provision'@'127.0.0.1'");$events[]=['action'=>'REVOKE','table'=>$t,'privileges'=>$priv,'at'=>gmdate('c')];unset($temporary[$t]);}catch(Throwable$e){$revokeErrors[]=['table'=>$t,'type'=>get_class($e),'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null];}}
};
try{
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$input['phase'];$os=$input['os'];
    W13R1::assert(in_array($phase,['preflight','install','verify','inspect'],true),'R1_phase_allowlist');
    W13R1::assert($os['uuid']===W13R1Contract::UUID&&$os['bind']==='127.0.0.1'&&$os['port']===3317&&strtoupper($os['config_sha256'])==='999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E','OS_preflight_pinned');
    $m=W13R1::manifest();$hashes=W13R1::hashes();
    W13R1::assert(LabW13::hashes()===LabW13::load('w13-preflight.json')['artifact_hashes'],'original_W01_W12_and_functional_hashes_preserved');
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$input['observer']);$db=LabIdentity::connect('lab_w01_provision',$input['provision'],true);
    $identities=['runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true)];
    $connections=[];foreach(['runtime'=>$runtime,'observer'=>$observer,'provision'=>$db]as$n=>$pdo)$connections[$n]=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
    W13R1::assert(count(array_unique($connections))===3,'three_independent_connections');
    $counts=W13R1::history($observer);$stage='recognize_partial_state';
    if($phase==='preflight'){
        $initial=W13R1::initial($observer);W13R1::state($observer,$m,0,$initial);
        $result=['status'=>'passed','phase'=>$phase,'manifest_sha256'=>$m['manifest_sha256'],'manifest_file_sha256'=>hash_file('sha256',__DIR__.'/w13-r1-remaining-ddl.json'),'artifact_hashes'=>$hashes,'initial_metadata'=>$initial,'show_create'=>W13R1::show($observer),'row_counts'=>$counts,'identities'=>$identities,'connections'=>$connections,'os'=>$os];
    }else{
        $pre=LabW13::load('w13-r1-preflight.json');
        W13R1::assert($pre['artifact_hashes']===$hashes&&$pre['manifest_sha256']===$m['manifest_sha256']&&$pre['manifest_file_sha256']===hash_file('sha256',__DIR__.'/w13-r1-remaining-ddl.json'),'R1_preflight_seal_matches');$initial=$pre['initial_metadata'];
        if($phase==='install'){
            W13R1::assert(!file_exists(LabIdentity::ROOT.'/evidence/w13-r1-progress.json'),'no_R1_replay');W13R1::initial($observer);W13R1::state($observer,$m,0,$initial);
            $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$input['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);
            LabIdentity::verify($admin,'root');$connections['grant_admin']=(int)$admin->query('SELECT CONNECTION_ID()')->fetchColumn();
            unset($input);$db->exec('SET SESSION lock_wait_timeout=10');$db->exec('SET SESSION innodb_lock_wait_timeout=10');
            $grant=static function(string$t,string$priv)use(&$temporary,&$admin,&$events):void{
                if(!in_array($t,['sales','stock_unit_movements','stock_unit_lot_allocations'],true)||!in_array($priv,['ALTER','ALTER, INDEX'],true))throw new RuntimeException('Scoped grant allowlist');
                // Called only after successful CREATE for the two new tables.
                LabIdentity::verify($admin,'root');$admin->exec("GRANT $priv ON salon_lab_core.`$t` TO 'lab_w01_provision'@'127.0.0.1'");$temporary[$t]=$priv;$events[]=['action'=>'GRANT','table'=>$t,'privileges'=>$priv,'at'=>gmdate('c')];
            };
            $grant('sales','ALTER');
            foreach($m['remaining']as$i=>$step){
                $stage='remaining_statement_'.($i+1);$attempt=$step;
                W13R1::assert(W13R1::manifest()===$m,'manifest_unchanged_before_statement');
                // Exact expected grants while temporarily elevated; all other identity fields use existing validator.
                LabIdentity::verify($admin,'root');
                $r=$db->query('SELECT @@server_uuid uuid,@@port port,@@datadir datadir,DATABASE() db,CURRENT_USER() account,CONNECTION_ID() cid')->fetch(PDO::FETCH_ASSOC);
                W13R1::assert($r['uuid']===W13R1Contract::UUID&&(int)$r['port']===3317&&str_replace('\\','/',$r['datadir'])==='E:/salon-lab-w01/data/'&&$r['db']==='salon_lab_core'&&$r['account']==='lab_w01_provision@127.0.0.1'&&(int)$r['cid']===$connections['provision'],'provision_connection_bound_before_DDL');
                $actualGrants=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);$expectedGrants=$identities['provision']['grants'];foreach($temporary as$t=>$priv)$expectedGrants[]="GRANT $priv ON `salon_lab_core`.`$t` TO `lab_w01_provision`@`127.0.0.1`";
                $grantComparison=['actual'=>$actualGrants,'expected'=>$expectedGrants];
                W13R1::assert(W13R1Contract::normalizedGrants($actualGrants)===W13R1Contract::normalizedGrants($expectedGrants),'exact_temporary_grants_before_DDL');
                W13R1::state($observer,$m,$i,$initial);
                W13R1::save('w13-r1-progress.json',['manifest_sha256'=>$m['manifest_sha256'],'original_progress_sha256'=>$hashes[LabIdentity::ROOT.'/evidence/w13-ddl-progress.json'],'attempt'=>$step,'completed'=>$completed,'privilege_events'=>$events],true);
                $start=microtime(true);$db->exec($step['sql']);$completed[]=['order'=>$step['order'],'sql'=>$step['sql'],'sql_sha256'=>$step['sql_sha256'],'SQLSTATE'=>'00000','milliseconds'=>round((microtime(true)-$start)*1000,3),'connection_id'=>$connections['provision']];
                // Record durable DDL immediately, even if subsequent verification fails.
                W13R1::save('w13-r1-progress.json',['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events],true);
                W13R1::state($observer,$m,$i+1,$initial);
                if($step['expected']['kind']==='create')$grant($step['expected']['table'],'ALTER, INDEX');
            }
            $revoke();W13R1::assert(!$temporary&&!$revokeErrors,'all_temporary_grants_revoked');
        }else unset($input);
        $stage='final_structural_verification';$done=count($m['remaining']);
        if($phase==='inspect'){$failed=LabW13::load('w13-r1-install.json');W13R1::assert($failed['status']==='stopped'&&$failed['original_grants_restored']===true,'stopped_R1_and_cleanup_recorded');$done=count($failed['completed']);W13R1::assert($done===2,'exactly_two_R1_DDL_statements_persisted');}
        $meta=W13R1::state($observer,$m,$done,$initial);
        $counts=W13R1::history($observer);W13R1::assert(W13R1::hashes()===$pre['artifact_hashes'],'all_W01_W13_evidence_and_functional_hashes_unchanged');
        $finalProvision=LabIdentity::verify($db,'lab_w01_provision',false,true);W13R1::assert($finalProvision['grants']===$identities['provision']['grants'],'original_provision_grants_exactly_restored');
        W13R1::assert(LabIdentity::verify($runtime,'lab_w01_runtime')===$identities['runtime']&&LabIdentity::verify($observer,'lab_w01_observer')===$identities['observer'],'runtime_observer_exact_grants_preserved');
        $fks=array_values(array_filter($meta['constraints'],fn($c)=>in_array($c['TABLE_NAME'],array_keys($m['columns']),true)&&$c['CONSTRAINT_TYPE']==='FOREIGN KEY'));
        $fkCols=array_values(array_filter($meta['keys'],fn($c)=>in_array($c['TABLE_NAME'],array_keys($m['columns']),true)&&$c['REFERENCED_TABLE_NAME']!==null));
        if($phase==='inspect')W13R1::assert(count($fks)===0&&count($fkCols)===0,'no_F1b_FK_installed_before_stop');
        else W13R1::assert(count($fks)===8&&count($fkCols)===23,'eight_FK_constraints_twenty_three_columns');
        $result=['status'=>$phase==='install'?'installed':'passed','phase'=>$phase,'manifest_sha256'=>$m['manifest_sha256'],'completed'=>$completed,'verified_manifest_prefix'=>$done,'remaining_statements'=>count($m['remaining'])-$done,'schema_complete'=>$done===count($m['remaining']),'privilege_events'=>$events,'temporary_grants_revoked'=>true,'identities'=>$identities,'provision_final'=>$finalProvision,'connections'=>$connections,'os'=>$os,'metadata'=>$meta,'show_create'=>W13R1::show($observer),'row_counts'=>$counts,'artifact_hashes'=>$hashes,'new_FK_constraints'=>count($fks),'new_FK_columns'=>count($fkCols),'new_tables_empty'=>true];
    }
    W13R1::assert(!$runtime->inTransaction()&&!$observer->inTransaction()&&!$db->inTransaction(),'all_PDO_outside_transaction');
    $result+=['historical_unchanged'=>true,'capability_enabled'=>false,'capability_provider_registered'=>false,'business_operations'=>0,'assertions_passed'=>count(W13R1::$checks),'assertions_failed'=>0,'checks'=>W13R1::$checks];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable$e){
    $revoke();$failure=['status'=>'stopped','phase'=>$phase,'stage'=>$stage,'type'=>get_class($e),'reason'=>$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():null,'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'driver_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'attempt'=>$attempt,'completed'=>$completed,'privilege_events'=>$events,'grant_comparison'=>$grantComparison??null,'revocation_errors'=>$revokeErrors,'assertions_passed'=>count(W13R1::$checks),'assertions_failed'=>1,'source'=>basename($e->getFile()),'line'=>$e->getLine()];
    if($db)try{$failure['metadata']=LabW13::metadata($db);$failure['grants_after_cleanup']=$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);LabIdentity::verify($db,'lab_w01_provision',false,true);$failure['original_grants_restored']=true;}catch(Throwable){$failure['original_grants_restored']=false;}
    echo json_encode($failure,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
