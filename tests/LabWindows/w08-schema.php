<?php
declare(strict_types=1);
require __DIR__.'/W08Support.php';
$stage='ddl_identity';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $db=LabIdentity::connect('lab_w01_provision',$input['provision'],true); unset($input);
    LabIdentity::tables($db,LabW07::tables());
    if (LabW07::snapshot($db)!==LabW08::evidence()) { throw new RuntimeException('W07 baseline changed'); }
    $sql=trim(preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/w08-schema.sql')));
    $parts=array_values(array_filter(array_map('trim',explode(';',$sql))));
    if (count($parts)!==2||substr_count($sql,'CREATE TABLE ')!==2||preg_match('/\b(ALTER|DROP|TRUNCATE|UPDATE|INSERT|DELETE|FOREIGN_KEY_CHECKS)\b/i',str_replace('ON DELETE','ON_FK_DELETE',$sql))) { throw new RuntimeException('Additive DDL rejected'); }
    foreach ($parts as $i=>$s) { if (!str_starts_with($s,'CREATE TABLE ')||!str_ends_with($s,'ENGINE=InnoDB')) { throw new RuntimeException('DDL rejected'); } $stage='create_'.($i+1); $db->exec($s); }
    LabW08::historical($db); $tables=LabIdentity::tables($db,LabW08::tables());
    $fk=(int)$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==59) { throw new RuntimeException('FK count rejected'); }
    echo json_encode(['status'=>'created','ddl_sha256'=>hash_file('sha256',__DIR__.'/w08-schema.sql'),'tables'=>$tables,'foreign_keys'=>$fk,'historical_unchanged'=>true,'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true),'grants_changed'=>false,'previous_tables_altered'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode(),'type'=>get_class($e)]); exit(1); }
