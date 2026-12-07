<?php
declare(strict_types=1);
// Root OS maintenance only. SQL DDL is executed ONLY by the limited structural account.
require __DIR__.'/W15P2StructuralTarget.php';require __DIR__.'/W15P2Inspector.php';
umask(0077);ini_set('display_errors','0');ini_set('zend.exception_ignore_args','1');
$dir=__DIR__.'/evidence';if(!is_dir($dir)&&!mkdir($dir,0700))throw new RuntimeException('Evidence directory');
$journal=fopen($dir.'/progress.jsonl','x');if(!$journal)throw new RuntimeException('No installation replay');$sequence=0;$chain='';
function event(string$kind,array$data=[]):void{global$journal,$sequence,$chain;$r=['sequence'=>++$sequence,'utc'=>gmdate('c'),'kind'=>$kind,'previous_sha256'=>$chain,'data'=>$data];$chain=W15P2StructuralTarget::digest((object)$r);$r['sha256']=$chain;fwrite($journal,json_encode($r,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");fflush($journal);fsync($journal);}
function save(string$name,mixed$value):void{global$dir;$f=fopen($dir.'/'.$name,'x');if(!$f)throw new RuntimeException('No evidence overwrite');fwrite($f,json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));fflush($f);fsync($f);fclose($f);}
function account(PDO$db,string$name):array{return $db->query("SHOW GRANTS FOR `".$name."`@`127.0.0.1`")->fetchAll(PDO::FETCH_COLUMN);}
function connect(string$role):PDO{
    $path=$role==='admin'?'/root/w15/sql-admin.secret':'/etc/w15/secrets/'.$role.'.secret';$secret=file_get_contents($path);if($secret===false)throw new RuntimeException('Private credential unavailable');
    $dsn=$role==='admin'?'mysql:unix_socket=/run/w15-mysql/mysql.sock;dbname=salon_demo_f1c;charset=utf8mb4':'mysql:host=127.0.0.1;port=3317;dbname=salon_demo_f1c;charset=utf8mb4';
    $db=new PDO($dsn,$role==='admin'?'root':'w15_'.$role,$secret,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);unset($secret);W15P2StructuralTarget::identity($db,$role==='admin'?'root@localhost':'w15_'.$role.'@127.0.0.1');return$db;
}
function census(PDO$db,array$allowed):array{$rows=$db->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC);foreach($rows as$r)if(!in_array((int)$r['Id'],$allowed,true))throw new RuntimeException('Unaccredited SQL connection '.$r['Id'].' user '.$r['User']);return$rows;}
function technical(PDO$db):array{$rows=$db->query('SELECT id,value FROM salon_demo_f1c.w15_technical_probe ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);if(count($rows)!==1||(string)$rows[0]['id']!=='1'||(string)$rows[0]['value']!=='42')throw new RuntimeException('Technical row changed');return['rows'=>$rows,'show_create'=>$db->query('SHOW CREATE TABLE salon_demo_f1c.w15_technical_probe')->fetch(PDO::FETCH_NUM)[1]];}
function expectedGrants(array$baseline,array$extras):array{$r=$baseline;foreach($extras as$table=>$privs)foreach($privs as$p)$r[]='w15_structural@127.0.0.1|`salon_demo_f1c`.`'.$table.'`|'.$p;$r=array_values(array_unique($r));sort($r);return$r;}
function revoke(PDO$db,array&$extras):void{foreach($extras as$table=>$privs){if(!$privs)continue;$sql='REVOKE '.implode(', ',$privs).' ON `salon_demo_f1c`.`'.$table.'` FROM `w15_structural`@`127.0.0.1`';$db->exec($sql);event('revoke',['sql'=>$sql,'SQLSTATE'=>$db->errorCode()]);} $extras=[];}
function grant(PDO$db,array$wanted,array$baseline,array&$extras):void{
    foreach($wanted as$table=>$privs){if(!preg_match('/^[a-z_]+$/D',$table))throw new RuntimeException('Grant identifier');
        $exists=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_f1c' AND TABLE_NAME=".$db->quote($table))->fetchColumn();if((int)$exists!==1)throw new RuntimeException('No grant on nonexistent table');
        $add=[];foreach(array_unique($privs)as$p){if(!in_array($p,['ALTER','CREATE','INSERT','INDEX','REFERENCES'],true))throw new RuntimeException('Grant privilege');$tuple='w15_structural@127.0.0.1|`salon_demo_f1c`.`'.$table.'`|'.$p;if(in_array($tuple,$baseline,true)||($p==='CREATE'&&in_array('w15_structural@127.0.0.1|`salon_demo_f1c`.*|CREATE',$baseline,true)))continue;$add[]=$p;}
        if(!$add)continue;$sql='GRANT '.implode(', ',$add).' ON `salon_demo_f1c`.`'.$table.'` TO `w15_structural`@`127.0.0.1`';$db->exec($sql);$extras[$table]=array_values(array_unique(array_merge($extras[$table]??[],$add)));event('grant',['sql'=>$sql,'SQLSTATE'=>$db->errorCode()]);
    }
    $actual=account($db,'w15_structural');$norm=W15P2StructuralTarget::grants($actual,'w15_structural');$expected=expectedGrants($baseline,$extras);if($norm!==$expected)throw new RuntimeException('Grant set mismatch');event('grants_verified',['original_representation'=>$actual,'normalized'=>$norm,'expected'=>$expected]);
}
$admin=null;$struct=null;$observer=null;$extras=[];$baseline=[];$startGrants=[];$originalTech=null;$state=[];$confirmed=0;$attempted=0;$failure=null;$cleanup=[];$own=[];$lock=false;$unlocked=false;
try{
    if(posix_geteuid()!==0||gethostname()!=='salon-w15')throw new RuntimeException('Guest maintenance identity');
    $payload=json_decode(file_get_contents(__DIR__.'/payload.json'),true,512,JSON_THROW_ON_ERROR);$profilePath=__DIR__.'/observed-profile.json';$planPath=__DIR__.'/ddl-manifest.json';
    if(hash_file('sha256',$profilePath)!==W15P2StructuralTarget::PROFILE||hash_file('sha256',$planPath)!==$payload['manifest_file_sha256'])throw new RuntimeException('Approved file mismatch');
    $object=json_decode(file_get_contents($planPath),false,512,JSON_THROW_ON_ERROR);$stored=$object->logical_sha256;unset($object->logical_sha256);if($stored!==W15P2StructuralTarget::PLAN||W15P2StructuralTarget::digest($object)!==W15P2StructuralTarget::PLAN)throw new RuntimeException('Approved logical manifest');
    $plan=json_decode(file_get_contents($planPath),true,512,JSON_THROW_ON_ERROR);$profile=json_decode(file_get_contents($profilePath),true,512,JSON_THROW_ON_ERROR);
    if(($payload['authorization']['scope']??'')!=='LAB-W15-P2-STRUCTURAL-ONLY'||($payload['authorization']['profile_sha256']??'')!==W15P2StructuralTarget::PROFILE||($payload['authorization']['manifest_logical_sha256']??'')!==W15P2StructuralTarget::PLAN)throw new RuntimeException('Structural approval receipt');
    if(count($plan['statements'])!==178)throw new RuntimeException('Closed statement count');
    foreach($payload['files']as$f=>$h)if(!hash_equals($h,hash_file('sha256',__DIR__.'/'.$f)))throw new RuntimeException('Transferred source drift '.$f);
    if(hash_file('sha256','/usr/sbin/mysqld')!==$profile['mysql']['binary_sha256']||hash_file('sha256','/etc/w15/mysql.cnf')!==$profile['mysql']['config_sha256'])throw new RuntimeException('Guest binary/config drift');
    preg_match('/server-uuid=([a-f0-9-]+)/',file_get_contents('/var/lib/w15-mysql/auto.cnf'),$uuid);if(($uuid[1]??'')!==W15P2StructuralTarget::UUID)throw new RuntimeException('Datadir UUID');
    $environment=json_decode(file_get_contents(__DIR__.'/environment.json'),true,512,JSON_THROW_ON_ERROR);if(!$environment['passed'])throw new RuntimeException('OS perimeter');
    $admin=connect('admin');$aid=(int)W15P2StructuralTarget::identity($admin,'root@localhost')['cid'];$own=[$aid];$preflight=['admin'=>W15P2StructuralTarget::identity($admin,'root@localhost'),'processes'=>census($admin,$own),'environment'=>$environment];
    $accounts=$admin->query('SELECT User,Host,account_locked FROM mysql.user ORDER BY User,Host')->fetchAll(PDO::FETCH_ASSOC);if($accounts!==$profile['accounts'])throw new RuntimeException('Account inventory drift');
    foreach(['structural','writer','observer']as$role){$name='w15_'.$role;$startGrants[$role]=account($admin,$name);$a=W15P2StructuralTarget::grants($startGrants[$role],$name);$b=W15P2StructuralTarget::grants($profile['grants'][$role],$name);if($a!==$b)throw new RuntimeException('Original grant drift '.$role);}
    $baseline=W15P2StructuralTarget::grants($startGrants['structural'],'w15_structural');
    $originalTech=technical($admin);$initial=W15P2Inspector::snapshot($admin);W15P2Inspector::compare([],$initial);
    $tc=array_values(array_filter($initial['columns'],fn($r)=>$r['TABLE_NAME']==='w15_technical_probe'));
    if(array_column($tc,'COLUMN_NAME')!==['id','value']||$tc[0]['COLUMN_TYPE']!=='bigint unsigned'||$tc[1]['COLUMN_TYPE']!=='bigint'||count($initial['checks'])!==1||$initial['checks'][0]['ENFORCED']!=='YES'||W15P2Expression::tree($initial['checks'][0]['CHECK_CLAUSE'],'metadata')!==W15P2Expression::tree('value>=0'))throw new RuntimeException('Technical definition');
    save('preflight.json',$preflight+['accounts'=>$accounts,'grants'=>$startGrants,'technical'=>$originalTech,'metadata'=>$initial,'approval'=>$payload['authorization'],'approved_version'=>'8.4.13','commercial_TargetProfile_modified'=>false]);event('preflight_passed',['DDL_executed'=>0]);
    $admin->exec("ALTER USER `w15_structural`@`127.0.0.1` ACCOUNT UNLOCK");$unlocked=true;event('structural_account_unlocked');
    $struct=connect('structural');$sid=(int)W15P2StructuralTarget::identity($struct,'w15_structural@127.0.0.1')['cid'];$own[]=$sid;
    if((int)$struct->query("SELECT GET_LOCK('w15-p2-structural-cc899a60',5)")->fetchColumn()!==1)throw new RuntimeException('Structural coordinator unavailable');$lock=true;
    // Operational grant validation on the already-existing technical table; no DDL/DML.
    try{grant($admin,['w15_technical_probe'=>['ALTER','CREATE','INSERT','INDEX','REFERENCES']],$baseline,$extras);$test=account($admin,'w15_structural');$testCurrent=$struct->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);if(W15P2StructuralTarget::grants($test,'w15_structural')!==W15P2StructuralTarget::grants($testCurrent,'w15_structural'))throw new RuntimeException('Connection grant disagreement');save('grant-selftest.json',['passed'=>true,'before'=>$startGrants['structural'],'during'=>$test,'current_connection'=>$testCurrent,'DDL_executed'=>0,'DML_executed'=>0]);}
    finally{revoke($admin,$extras);}
    if(W15P2StructuralTarget::grants(account($admin,'w15_structural'),'w15_structural')!==$baseline)throw new RuntimeException('Grant test did not restore');event('grant_selftest_restored');
    foreach($plan['statements']as$i=>$s){
        $position=$i+1;if($s['position']!==$position||$s['requires_prefix']!==$i||hash('sha256',$s['sql'])!==$s['sql_sha256']||str_contains($s['sql'],';')||!preg_match('/^(create|alter) table `?([a-z_]+)`?\s/i',$s['sql'],$sqlMatch)||$sqlMatch[2]!==$s['table'])throw new RuntimeException('Closed statement validation');
        W15P2StructuralTarget::identity($admin,'root@localhost');W15P2StructuralTarget::identity($struct,'w15_structural@127.0.0.1');census($admin,$own);
        if((int)$struct->query("SELECT IS_USED_LOCK('w15-p2-structural-cc899a60')")->fetchColumn()!==$sid)throw new RuntimeException('Coordinator lost');
        W15P2Inspector::compare($state,W15P2Inspector::snapshot($admin));if(technical($admin)!==$originalTech)throw new RuntimeException('Technical preservation before DDL');
        $wanted=[];if($s['verb']==='ALTER TABLE')$wanted[$s['table']]=$s['privileges_on_target'];elseif($s['verb']!=='CREATE TABLE')throw new RuntimeException('Unapproved verb');foreach($s['references_privileges']as$parent)$wanted[$parent]=array_values(array_unique(array_merge($wanted[$parent]??[],['REFERENCES'])));
        try{
            grant($admin,$wanted,$baseline,$extras);W15P2StructuralTarget::identity($struct,'w15_structural@127.0.0.1');
            $current=W15P2StructuralTarget::grants($struct->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN),'w15_structural');if($current!==expectedGrants($baseline,$extras))throw new RuntimeException('DDL executor grant drift');
            event('ddl_intent',['position'=>$position,'sql'=>$s['sql'],'sha256'=>$s['sql_sha256'],'prefix'=>$confirmed]);$attempted=$position;$start=hrtime(true);
            $struct->exec($s['sql']);$sqlstate=$struct->errorCode();event('ddl_returned',['position'=>$position,'SQLSTATE'=>$sqlstate,'duration_ms'=>(hrtime(true)-$start)/1e6]);if($sqlstate!=='00000')throw new RuntimeException('DDL SQLSTATE');
            $state[$s['table']]=$s['expected_target_after'];$snapshot=W15P2Inspector::snapshot($admin);$comparison=W15P2Inspector::compare($state,$snapshot);
            $show=$admin->query('SHOW CREATE TABLE `salon_demo_f1c`.`'.$s['table'].'`')->fetch(PDO::FETCH_NUM)[1];
            save(sprintf('object-%03d.json',$position),['position'=>$position,'comparison'=>$comparison,'show_create'=>$show,'metadata'=>array_map(fn($rows)=>array_values(array_filter($rows,fn($r)=>($r['TABLE_NAME']??'')===$s['table'])),$snapshot),'whole_prefix_metadata_sha256'=>W15P2StructuralTarget::digest((object)$snapshot)]);
            $confirmed=$position;event('ddl_confirmed',['position'=>$position,'SQLSTATE'=>'00000','comparison'=>$comparison]);
        }finally{revoke($admin,$extras);if(W15P2StructuralTarget::grants(account($admin,'w15_structural'),'w15_structural')!==$baseline)throw new RuntimeException('Original grants not restored after operation');}
        if($position%10===0||$position===178){echo 'P2|PROGRESS|'.$position."\n";flush();}
    }
    $fresh=connect('admin');$own[]=(int)W15P2StructuralTarget::identity($fresh,'root@localhost')['cid'];$final=W15P2Inspector::snapshot($fresh);$verify=W15P2Inspector::compare($state,$final);$counts=[];$show=[];
    foreach(array_keys($state)as$t){$counts[$t]=(int)$fresh->query('SELECT COUNT(*) FROM `salon_demo_f1c`.`'.$t.'`')->fetchColumn();if($counts[$t]!==0)throw new RuntimeException('Unexpected ERP data');$show[$t]=$fresh->query('SHOW CREATE TABLE `salon_demo_f1c`.`'.$t.'`')->fetch(PDO::FETCH_NUM)[1];}
    if(technical($fresh)!==$originalTech)throw new RuntimeException('Technical final preservation');save('structural-final.json',['comparison'=>$verify,'metadata'=>$final,'show_create'=>$show,'empty_tables'=>$counts,'technical'=>$originalTech,'fresh_connection'=>W15P2StructuralTarget::identity($fresh,'root@localhost')]);$fresh=null;
}catch(Throwable$e){$failure=['class'=>get_class($e),'message'=>$e->getMessage(),'SQLSTATE'=>$e instanceof PDOException?(string)$e->getCode():null,'mysql_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'position_attempted'=>$attempted,'confirmed'=>$confirmed];event('stopped',$failure);}
finally{
    try{
        if(!$admin)$admin=connect('admin');W15P2StructuralTarget::identity($admin,'root@localhost');
        revoke($admin,$extras);
        if($struct){if($struct->inTransaction())throw new RuntimeException('Unexpected structural transaction');if($lock){$released=(int)$struct->query("SELECT RELEASE_LOCK('w15-p2-structural-cc899a60')")->fetchColumn();if($released!==1)throw new RuntimeException('Coordinator release');$lock=false;} $struct=null;}
        if($unlocked){$admin->exec("ALTER USER `w15_structural`@`127.0.0.1` ACCOUNT LOCK");$unlocked=false;event('structural_account_locked');}
        $cleanup['account_locked']=$admin->query("SELECT account_locked FROM mysql.user WHERE User='w15_structural' AND Host='127.0.0.1'")->fetchColumn()==='Y';
        $cleanup['grants']=[];foreach(['structural','writer','observer']as$role){$rows=account($admin,'w15_'.$role);$cleanup['grants'][$role]=$rows;if(isset($startGrants[$role])&&W15P2StructuralTarget::grants($rows,'w15_'.$role)!==W15P2StructuralTarget::grants($startGrants[$role],'w15_'.$role))throw new RuntimeException('Final grant mismatch '.$role);}
        $cleanup['grants_restored']=true;$cleanup['admin_in_transaction']=$admin->inTransaction();$cleanup['named_lock_owner']=$admin->query("SELECT IS_USED_LOCK('w15-p2-structural-cc899a60')")->fetchColumn();if($cleanup['named_lock_owner']!==null)throw new RuntimeException('Named lock residue');
        $cleanup['final_metadata']=W15P2Inspector::snapshot($admin);$cleanup['technical']=$originalTech===null?technical($admin):technical($admin);if($originalTech!==null&&$cleanup['technical']!==$originalTech)throw new RuntimeException('Technical cleanup preservation');
        $observer=connect('observer');$cleanup['observer_identity']=W15P2StructuralTarget::identity($observer,'w15_observer@127.0.0.1');$cleanup['observer_technical']=$observer->query('SELECT id,value FROM w15_technical_probe ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$cleanup['observer_in_transaction']=$observer->inTransaction();$observer=null;
        if(!$cleanup['account_locked']||$cleanup['admin_in_transaction'])throw new RuntimeException('Unsafe final state');event('cleanup_verified',['grants_restored'=>true,'account_locked'=>true,'no_named_lock'=>true]);
    }catch(Throwable$e){$cleanup['error']=$e->getMessage();event('cleanup_error',['message'=>$e->getMessage()]);}
    save('result.json',['status'=>$failure===null&&!isset($cleanup['error'])&&$confirmed===178?'STRUCTURAL_VERIFIED':'STOPPED','confirmed'=>$confirmed,'attempted'=>$attempted,'failure'=>$failure,'cleanup'=>$cleanup,'business_operations'=>0,'negative_DML_tests'=>'NOT_AUTHORIZED_NOT_EXECUTED','business_authorized'=>false,'normal_TargetProfile_changed'=>false]);
    $observer=null;$struct=null;$admin=null;event('connections_closed');fclose($journal);
    echo 'P2|RESULT|'.($failure===null&&!isset($cleanup['error'])&&$confirmed===178?'STRUCTURAL_VERIFIED':'STOPPED')."|$confirmed\n";
}
