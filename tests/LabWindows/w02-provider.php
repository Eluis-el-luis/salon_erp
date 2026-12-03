<?php
declare(strict_types=1);
require __DIR__.'/W02Support.php';
$stage='provider_identity';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    LabIdentity::manifest();
    $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$input['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);
    unset($input['admin']); LabIdentity::verify($admin,'root');
    $previous=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w02-grants.json'),true,512,JSON_THROW_ON_ERROR)['identity']['grants'];
    $actual=$admin->query("SHOW GRANTS FOR 'lab_w01_provision'@'127.0.0.1'")->fetchAll(PDO::FETCH_COLUMN);
    sort($previous); sort($actual);
    if ($previous!==$actual) { throw new RuntimeException('Previous exact grants changed'); }
    $admin->exec("GRANT ALTER ON `salon_lab_core`.`providers` TO 'lab_w01_provision'@'127.0.0.1'"); $admin=null;
    $stage='provider_column';
    $provision=LabIdentity::connect('lab_w01_provision',$input['provision'],true); unset($input);
    $before=LabW02::snapshot($provision); LabW02::original($provision);
    $sql=trim(preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/w02-provider.sql')));
    if ($sql!=='ALTER TABLE providers ADD COLUMN deleted_at TIMESTAMP NULL;') { throw new RuntimeException('DDL rejected'); }
    $provision->exec($sql);
    if ($before!==LabW02::snapshot($provision)) { throw new RuntimeException('Existing rows changed'); }
    echo json_encode(['status'=>'provider_dependency_added','ddl_sha256'=>hash_file('sha256',__DIR__.'/w02-provider.sql'),'identity'=>LabIdentity::verify($provision,'lab_w01_provision',false,true),'original_rows_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1); }
