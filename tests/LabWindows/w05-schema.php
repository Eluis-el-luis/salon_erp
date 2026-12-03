<?php
declare(strict_types=1);
require __DIR__.'/W05Support.php';
$stage='ddl_identity';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $db=LabIdentity::connect('lab_w01_provision',$input['provision'],true); unset($input);
    LabIdentity::tables($db,LabW02::tables());
    if (LabW02::snapshot($db)!==LabW05::evidence()) { throw new RuntimeException('W04 baseline changed'); }
    $sql=trim(preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/w05-schema.sql')));
    if (!str_starts_with($sql,'CREATE TABLE pagos_proveedor (')||!str_ends_with($sql,'ENGINE=InnoDB;')||substr_count($sql,';')!==1) { throw new RuntimeException('DDL rejected'); }
    $stage='ddl_create'; $db->exec($sql);
    LabW05::historical($db); $tables=LabIdentity::tables($db,LabW05::tables());
    $fk=(int)$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==26) { throw new RuntimeException('FK count rejected'); }
    echo json_encode(['status'=>'created','ddl_sha256'=>hash_file('sha256',__DIR__.'/w05-schema.sql'),'tables'=>$tables,'foreign_keys'=>$fk,'historical_unchanged'=>true,'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1); }
