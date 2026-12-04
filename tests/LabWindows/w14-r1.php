<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';require __DIR__.'/W14R1Support.php';
set_time_limit(180);
$phase='input';$stage='input';$db=null;$observer=null;$runtime=null;$admin=null;$temporary=[];$events=[];$completed=[];$attempt=null;$revokeErrors=[];$grantComparison=null;
$revoke=static function()use(&$temporary,&$admin,&$events,&$revokeErrors):void{
    foreach(array_reverse(array_keys($temporary))as$t)try{$priv=$temporary[$t];LabIdentity::verify($admin,'root');$admin->exec("REVOKE $priv ON salon_lab_core.`$t` FROM 'lab_w01_provision'@'127.0.0.1'");$events[]=['action'=>'REVOKE','table'=>$t,'privileges'=>$priv,'utc'=>gmdate('c')];unset($temporary[$t]);}catch(Throwable$e){$revokeErrors[]=['table'=>$t,'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null];}
};
try{
    $in=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$in['phase'];$os=$in['os'];W14::check(in_array($phase,['ready','install','verify'],true),'R1_phase_allowlist');W14::check($os['uuid']===W13R1Contract::UUID&&$os['bind']==='127.0.0.1'&&$os['port']===3317&&strtoupper($os['config_sha256'])==='999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E','R1_effective_OS_identity');
    $manifest=W14R1::manifest();$parent=W14Contract::build();$tests=W14R1Contract::selftest();W14R1::preserveOriginalArtifacts();$hashes=W14R1::hashes();
    $stage='SQL_identity';$runtime=LabIdentity::connect('lab_w01_runtime',$in['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$in['observer']);$db=LabIdentity::connect('lab_w01_provision',$in['provision'],true);
    $identity=['runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true)];$connections=[];foreach(['runtime'=>$runtime,'observer'=>$observer,'provision'=>$db]as$n=>$pdo)$connections[$n]=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();W14::check(count(array_unique($connections))===3,'R1_independent_actual_connections');
    $baseline=W14R1::original()['baseline_snapshot'];$preservation=W14::history($observer,$baseline);
    if($phase==='ready'){
        $stage='verify_exact_partial_state_and_live_expression';$base=W14R1::initial($observer,$parent);$expressions=W14R1::generatedExpressions($observer);
        $grants=W13R1BContract::compare($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN),$identity['provision']['grants']);W14::check($grants['equal'],'R1_real_original_grants_as_sets');
        $result=['status'=>'passed','phase'=>$phase,'metadata'=>LabW13::metadata($observer),'show_create'=>W13R1::show($observer),'original_metadata'=>$base,'generated_expressions'=>$expressions,'grant_comparison'=>$grants,'manifest_sha256'=>$manifest['manifest_sha256'],'manifest_file_sha256'=>hash_file('sha256',__DIR__.'/w14-r1-remaining-ddl.json'),'selftests'=>$tests,'artifact_hashes'=>$hashes,'DDL_executed'=>0];
    }else{
        $ready=W14R1::load('ready');W14::check($ready['status']==='passed'&&$ready['artifact_hashes']===$hashes&&$ready['manifest_sha256']===$manifest['manifest_sha256']&&$ready['manifest_file_sha256']===hash_file('sha256',__DIR__.'/w14-r1-remaining-ddl.json'),'R1_ready_and_manifest_source_seals');$base=$ready['original_metadata'];
        if($phase==='install'){
            W14::check(!file_exists(LabIdentity::ROOT.'/evidence/w14-r1-progress.json'),'R1_installation_no_replay');W14R1::initial($observer,$parent);
            $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$in['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);LabIdentity::verify($admin,'root');$connections['grant_admin']=(int)$admin->query('SELECT CONNECTION_ID()')->fetchColumn();unset($in);
            $db->exec('SET SESSION lock_wait_timeout=10');$db->exec('SET SESSION innodb_lock_wait_timeout=10');
            $grant=static function(string$t)use($admin,$observer,&$temporary,&$events):void{
                if(!in_array($t,['cash_sessions','sales','pagos','asientos_contables','cash_refunds','cash_refund_payments'],true))throw new RuntimeException('R1 grant target');$q=$observer->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_lab_core' AND TABLE_NAME=? AND ENGINE='InnoDB'");$q->execute([$t]);W14::check((int)$q->fetchColumn()===1,'R1_grant_existing_InnoDB_'.$t);
                $priv=$t==='asientos_contables'?'INDEX':'ALTER, INDEX';LabIdentity::verify($admin,'root');$admin->exec("GRANT $priv ON salon_lab_core.`$t` TO 'lab_w01_provision'@'127.0.0.1'");$temporary[$t]=$priv;$events[]=['action'=>'GRANT','table'=>$t,'privileges'=>$priv,'utc'=>gmdate('c')];
            };
            foreach(['cash_sessions','sales','pagos','asientos_contables']as$t)$grant($t);
            foreach($manifest['remaining']as$i=>$step){
                $stage='remaining_DDL_'.($i+1);$attempt=$step;W14::check(W14R1::manifest()===$manifest,'R1_manifest_unchanged_before_DDL');W14Contract::recognize($step['sql'],$step['original_position'],$parent);
                $r=$db->query('SELECT VERSION() version,@@server_uuid uuid,@@datadir datadir,@@port port,DATABASE() db,CURRENT_USER() account,CURRENT_ROLE() role,CONNECTION_ID() cid,@@sql_mode mode,@@default_storage_engine engine')->fetch(PDO::FETCH_ASSOC);
                W14::check($r['version']==='8.4.3'&&$r['uuid']===W13R1Contract::UUID&&str_replace('\\','/',$r['datadir'])==='E:/salon-lab-w01/data/'&&(int)$r['port']===3317&&$r['db']==='salon_lab_core'&&$r['account']==='lab_w01_provision@127.0.0.1'&&$r['role']==='NONE'&&(int)$r['cid']===$connections['provision']&&$r['mode']===$identity['provision']['sql_mode']&&$r['engine']==='InnoDB'&&!$db->inTransaction(),'R1_bound_provision_identity_before_DDL');
                $expected=$identity['provision']['grants'];foreach($temporary as$t=>$priv)$expected[]="GRANT $priv ON `salon_lab_core`.`$t` TO `lab_w01_provision`@`127.0.0.1`";$grantComparison=W13R1BContract::compare($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN),$expected);W14::check($grantComparison['equal'],'R1_exact_effective_grants_before_DDL');
                foreach($step['privileges']as$priv){$found=false;foreach($grantComparison['actual_normalized']as$g)if($g['privilege']===$priv&&($g['scope']==='`salon_lab_core`.*'||$g['scope']==='`salon_lab_core`.`'.$step['table'].'`'))$found=true;W14::check($found,'R1_required_'.$priv.'_before_DDL');}
                W14::state($observer,$parent,$step['requires_original_prefix'],$base);
                W14R1::saveProgress(['manifest_sha256'=>$manifest['manifest_sha256'],'attempt'=>$step,'completed'=>$completed,'privilege_events'=>$events,'grant_comparison'=>$grantComparison,'identity'=>$r]);
                $start=microtime(true);$db->exec($step['sql']);$completed[]=['position'=>$i+1,'original_position'=>$step['original_position'],'sql'=>$step['sql'],'sql_sha256'=>$step['sql_sha256'],'SQLSTATE'=>'00000','milliseconds'=>round((microtime(true)-$start)*1000,3),'connection_id'=>$connections['provision']];
                W14R1::saveProgress(['manifest_sha256'=>$manifest['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events]);
                W14::state($observer,$parent,$step['original_position'],$base);$completed[$i]['definition_verified']=true;$completed[$i]['show_create_after']=$observer->query('SHOW CREATE TABLE `'.$step['table'].'`')->fetch(PDO::FETCH_NUM)[1];
                if($step['operation']==='create')$grant($step['table']);W14R1::saveProgress(['manifest_sha256'=>$manifest['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events]);
            }
            $revoke();W14::check(!$temporary&&!$revokeErrors,'R1_all_temporary_privileges_revoked');
        }else unset($in);
        $stage='final_structural_verification';$metadata=W14::state($observer,$parent,count($parent['statements']),$base);$counts=W14R1::counts($observer,$parent);W14R1::noBackfill($observer);$preservation=W14::history($observer,$baseline);W14R1::preserveOriginalArtifacts();W14::check(W14R1::hashes()===$hashes,'R1_full_protected_artifact_seal_unchanged');
        W14::check(LabIdentity::verify($db,'lab_w01_provision',false,true)===$identity['provision'],'R1_provision_grants_exact_restoration');
        $result=['status'=>$phase==='install'?'installed':'passed','phase'=>$phase,'manifest_sha256'=>$manifest['manifest_sha256'],'completed'=>$completed,'metadata'=>$metadata,'show_create'=>W13R1::show($observer),'constraint_counts'=>$counts,'generated_expressions'=>W14R1::generatedExpressions($observer),'privilege_events'=>$events,'temporary_grants_revoked'=>true,'schema_complete'=>true,'artifact_hashes'=>$hashes,'selftests'=>$tests];
    }
    W14::check(LabIdentity::verify($runtime,'lab_w01_runtime')===$identity['runtime']&&LabIdentity::verify($observer,'lab_w01_observer')===$identity['observer'],'R1_runtime_observer_grants_unchanged');W14::check(!$runtime->inTransaction()&&!$observer->inTransaction()&&!$db->inTransaction(),'R1_all_PDO_outside_transaction');
    $result+=['identity'=>$identity,'connections'=>$connections,'os'=>$os,'preservation'=>$preservation,'F1c_capability_enabled'=>false,'business_executed'=>false,'assertions_passed'=>count(W14::$checks),'assertions_failed'=>0,'checks'=>W14::$checks];echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable$e){
    $revoke();$failure=['status'=>'stopped','phase'=>$phase,'stage'=>$stage,'type'=>get_class($e),'reason'=>get_class($e)===RuntimeException::class?$e->getMessage():null,'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'driver_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'driver_message'=>$e instanceof PDOException?($e->errorInfo[2]??null):null,'attempt'=>$attempt,'completed'=>$completed,'privilege_events'=>$events,'revocation_errors'=>$revokeErrors,'grant_comparison'=>$grantComparison,'assertions_passed'=>count(W14::$checks),'assertions_failed'=>1,'source'=>basename($e->getFile()),'line'=>$e->getLine()];
    if($db)try{$failure['metadata']=LabW13::metadata($db);$failure['show_create']=W13R1::show($db);$failure['provision_after_cleanup']=LabIdentity::verify($db,'lab_w01_provision',false,true);if(isset($baseline))$failure['preservation']=W14::history($db,$baseline);}catch(Throwable$inspection){$failure['inspection_error_type']=get_class($inspection);}echo json_encode($failure,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
