<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';require __DIR__.'/W14R1BSupport.php';
set_time_limit(240);
$stage='input';$phase='input';$db=null;$observer=null;$runtime=null;$admin=null;
$temporary=[];$events=[];$completed=[];$attempt=null;$revokeErrors=[];
$revoke=static function()use(&$temporary,&$admin,&$events,&$revokeErrors):void{
    foreach(array_reverse(array_keys($temporary))as$t){
        if(!$temporary[$t])continue;
        try{
            LabIdentity::verify($admin,'root');$priv=implode(', ',$temporary[$t]);
            $admin->exec("REVOKE $priv ON salon_lab_core.`$t` FROM 'lab_w01_provision'@'127.0.0.1'");
            $events[]=['action'=>'REVOKE','table'=>$t,'privileges'=>$temporary[$t],'utc'=>gmdate('c')];unset($temporary[$t]);
        }catch(Throwable$e){$revokeErrors[]=['table'=>$t,'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null];}
    }
};
try{
    $in=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$in['phase'];$os=$in['os'];
    W14::check(in_array($phase,['preflight','grants','validation','install','verify'],true),'R1B_phase_allowlist');
    W14::check($os['uuid']===W13R1Contract::UUID&&$os['bind']==='127.0.0.1'&&$os['port']===3317
        &&strtoupper($os['config_sha256'])==='999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E'
        &&strtoupper($os['binary_sha256'])==='EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E','R1B_OS_preflight_hashes');
    $m=W14R1BContract::manifest();$parent=W14Contract::build();$tests=W14R1BContract::selftest();$hashes=W14R1B::hashes();
    $stage='SQL_identity';
    $runtime=LabIdentity::connect('lab_w01_runtime',$in['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$in['observer']);
    $db=LabIdentity::connect('lab_w01_provision',$in['provision'],true);
    $identity=['runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),
        'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true)];
    $connections=[];foreach(['runtime'=>$runtime,'observer'=>$observer,'provision'=>$db]as$n=>$pdo)$connections[$n]=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
    W14::check(count(array_unique($connections))===3,'R1B_distinct_PDO_connections');
    $oldIdentity=W14R1BContract::read(dirname(__DIR__,2).'/docs/lab-w14-r1/ready.json')['identity'];
    W14::check($identity===$oldIdentity,'R1B_exact_identity_grants_roles_from_R1');
    $preservation=W14R1B::preserved($observer);$base=W14R1::original()['metadata'];
    $matrix=W14R1B::matrix($m,$identity['provision']['grants']);$stage='structural_prefix';
    if($phase!=='verify')W14R1B::initial($observer,$parent);
    $revision=[];
    if($phase==='validation'){
        $first=W14R1B::load('preflight');$failure=W14R1B::load('grants');
        W14::check($failure['reason']==='R1B_grantor_can_grant_table_privileges'&&!$failure['completed']&&!$failure['privilege_events'],'R1B_failed_grantor_string_check_had_zero_effects');
        foreach($first['artifact_hashes']as$p=>$h){
            $now=hash_file('sha256',$p);
            if($now!==$h){
                W14::check(in_array(basename($p),['W14R1BContract.php','W14R1BSupport.php','w14-r1b.php','run-w14-r1b.ps1'],true),'R1B_only_grantor_validation_harness_revised');
                $revision[$p]=['initial_sha256'=>$h,'current_sha256'=>$now];
            }else W14::check(true,'R1B_initial_preflight_preserved_'.basename($p));
        }
    }elseif($phase!=='preflight'){
        $pre=W14R1B::load(in_array($phase,['install','verify'],true)?'validation':'preflight');
        W14::check($pre['status']==='passed'&&$pre['artifact_hashes']===$hashes&&$pre['manifest_sha256']===$m['manifest_sha256'],'R1B_preflight_seal_unchanged');
    }
    if(in_array($phase,['grants','validation','install'],true)){
        $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$in['admin'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);
        LabIdentity::verify($admin,'root');$connections['grant_admin']=(int)$admin->query('SELECT CONNECTION_ID()')->fetchColumn();
        $adminGrants=$admin->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
        $grantorAuthority=[];
        foreach($matrix as$s)foreach($s['temporary_required']as$r)$grantorAuthority[]=W14R1BContract::grantor($adminGrants,$r['table'],[$r['privilege']]);
        W14::check(count($grantorAuthority)>0,'R1B_grantor_actual_object_authority');
    }
    unset($in);
    $grant=static function(string$t,array$priv)use(&$temporary,&$events,$admin,$observer,$db,$connections,$identity):void{
        W14R1B::existingTable($observer,$t);
        $before=W14R1B::bound($db,$connections['provision'],$identity['provision'],$temporary);
        $add=[];foreach($priv as$p){
            if(!in_array($p,['ALTER','INDEX'],true))throw new RuntimeException('R1B grant privilege outside finite policy');
            if(!W14R1BContract::covered($before['grants']['actual_normalized'],$t,$p))$add[]=$p;
        }
        if(!$add)return;
        LabIdentity::verify($admin,'root');$sql='GRANT '.implode(', ',$add)." ON salon_lab_core.`$t` TO 'lab_w01_provision'@'127.0.0.1'";
        $admin->exec($sql);$temporary[$t]=array_merge($temporary[$t]??[],$add);
        $after=W14R1B::bound($db,$connections['provision'],$identity['provision'],$temporary);
        $events[]=['action'=>'GRANT','SQL'=>$sql,'table'=>$t,'privileges'=>$add,'utc'=>gmdate('c'),'before'=>$before['grants'],'after'=>$after['grants']];
    };
    $result=[];
    if(in_array($phase,['grants','validation'],true)){
        $stage='grant_probe_no_DDL';$before=LabW13::metadata($observer);$beforeShow=W13R1::show($observer);
        $existingPlan=[];$futurePlan=[];
        foreach($matrix as$s)foreach($s['temporary_required']as$r){
            if($s['target_exists_initially'])$existingPlan[$r['table']][]=$r['privilege'];else$futurePlan[$r['table']][]=$r['privilege'];
        }
        foreach($existingPlan as$t=>$priv){
            $grant($t,array_values(array_unique($priv)));$revoke();
            W14::check(!$temporary&&!$revokeErrors,'R1B_probe_revoked_'.$t);
            W14::check(LabIdentity::verify($db,'lab_w01_provision',false,true)===$identity['provision'],'R1B_probe_original_grants_'.$t);
        }
        W14::check(LabW13::metadata($observer)===$before&&W13R1::show($observer)===$beforeShow,'R1B_grant_probe_no_DDL_no_definition_changes');
        $result=['DDL_executed'=>0,'existing_privilege_probe'=>$existingPlan,'future_grants_plan'=>$futurePlan,'grantor_grants'=>$adminGrants,'grantor_authority'=>$grantorAuthority,'harness_revision_since_preflight'=>$revision];
    }
    if($phase==='install'){
        $probe=W14R1B::load('validation');
        W14::check($probe['status']==='passed'&&$probe['artifact_hashes']===$hashes&&$probe['DDL_executed']===0&&$probe['temporary_grants_revoked']===true,'R1B_live_probe_passed_before_DDL');
        W14::check(!file_exists(LabIdentity::ROOT.'/evidence/w14-r1b-progress.json'),'R1B_no_installation_replay');
        $db->exec('SET SESSION lock_wait_timeout=10');$db->exec('SET SESSION innodb_lock_wait_timeout=10');
        foreach($m['remaining']as$step){
            $pos=$step['original_position'];$stage='DDL_original_'.$pos;$attempt=$step;
            W14::check(W14R1BContract::manifest()===$m,'R1B_manifest_unchanged_before_statement');
            W14R1B::bound($db,$connections['provision'],$identity['provision'],$temporary);
            W14::state($observer,$parent,$pos-1,$base);
            W14R1BContract::classify($step['sql'],$pos,$parent);
            if($step['classification']['verb']!=='CREATE TABLE'){
                $grant($step['classification']['table'],array_column($step['temporary_required'],'privilege'));
            }
            $bound=W14R1B::bound($db,$connections['provision'],$identity['provision'],$temporary);
            W14R1B::requirePrivileges($step,$bound['grants']['actual_normalized']);
            W14R1B::progress(['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>$step,'completed'=>$completed,'privilege_events'=>$events,'bound_connection'=>$bound]);
            $start=microtime(true);$db->exec($step['sql']);
            $completed[]=['original_position'=>$pos,'sql'=>$step['sql'],'sql_sha256'=>$step['sql_sha256'],'SQLSTATE'=>'00000',
                'milliseconds'=>round((microtime(true)-$start)*1000,3),'connection_id'=>$connections['provision'],'definition_verified'=>false];
            W14R1B::progress(['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events]);
            W14::state($observer,$parent,$pos,$base);
            $last=array_key_last($completed);$completed[$last]['definition_verified']=true;
            $completed[$last]['show_create_after']=$observer->query('SHOW CREATE TABLE `'.$step['classification']['table'].'`')->fetch(PDO::FETCH_NUM)[1];
            W14R1B::progress(['manifest_sha256'=>$m['manifest_sha256'],'attempt'=>null,'completed'=>$completed,'privilege_events'=>$events]);$attempt=null;
        }
        $revoke();W14::check(!$temporary&&!$revokeErrors,'R1B_all_temporary_grants_revoked');
    }
    $stage='final_checks';
    if(in_array($phase,['install','verify'],true)){
        if($phase==='verify'){
            $installed=W14R1B::load('install');W14::check($installed['status']==='installed'&&count($installed['completed'])===19,'R1B_19_confirmed_before_new_PDO_verification');
        }
        $metadata=W14::state($observer,$parent,30,$base);$counts=W14R1::counts($observer,$parent);
        W14::check(count($metadata['tables'])===44,'R1B_44_InnoDB_tables');
        $result+=['schema_complete'=>true,'constraint_counts'=>$counts];
    }else$metadata=LabW13::metadata($observer);
    $preservation=W14R1B::preserved($observer);
    W14::check(W14R1B::hashes()===$hashes,'R1B_all_protected_hashes_unchanged');
    W14::check(LabIdentity::verify($db,'lab_w01_provision',false,true)===$identity['provision'],'R1B_provision_original_grants_restored');
    W14::check(LabIdentity::verify($runtime,'lab_w01_runtime')===$identity['runtime']&&LabIdentity::verify($observer,'lab_w01_observer')===$identity['observer'],'R1B_runtime_observer_original_grants');
    W14::check(!$db->inTransaction()&&!$observer->inTransaction()&&!$runtime->inTransaction(),'R1B_no_open_transactions');
    $result+=['status'=>$phase==='install'?'installed':'passed','phase'=>$phase,'utc'=>gmdate('c'),'os'=>$os,'identity'=>$identity,'connections'=>$connections,
        'manifest_sha256'=>$m['manifest_sha256'],'privilege_matrix'=>$matrix,'selftests'=>$tests,'metadata'=>$metadata,'show_create'=>W13R1::show($observer),
        'generated_expressions'=>W14R1::generatedExpressions($observer),'artifact_hashes'=>$hashes,'privilege_events'=>$events,'temporary_grants_revoked'=>!$temporary&&!$revokeErrors,
        'completed'=>$completed,'preservation'=>$preservation,'F1c_capability_enabled'=>false,'business_executed'=>false];
    $result+=['assertions_passed'=>count(W14::$checks),'assertions_failed'=>0,'checks'=>W14::$checks];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable$e){
    $revoke();
    $failure=['status'=>'stopped','phase'=>$phase,'stage'=>$stage,'type'=>get_class($e),'reason'=>get_class($e)===RuntimeException::class?$e->getMessage():null,
        'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'driver_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,
        'driver_message'=>$e instanceof PDOException?($e->errorInfo[2]??null):null,'attempt'=>$attempt,'completed'=>$completed,'privilege_events'=>$events,
        'revocation_errors'=>$revokeErrors,'assertions_passed'=>count(W14::$checks),'assertions_failed'=>1];
    if($db)try{
        $failure['metadata']=LabW13::metadata($db);$failure['show_create']=W13R1::show($db);
        $failure['provision_after_cleanup']=LabIdentity::verify($db,'lab_w01_provision',false,true);
        $failure['preservation']=W14R1B::preserved($db);
    }catch(Throwable$inspection){$failure['inspection_error_type']=get_class($inspection);}
    echo json_encode($failure,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
