<?php
declare(strict_types=1);
require __DIR__.'/W07Support.php';
$stage='ddl_identity';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $db=LabIdentity::connect('lab_w01_provision',$input['provision'],true); unset($input);
    LabIdentity::tables($db,LabW06::tables());
    if (LabW06::snapshot($db)!==LabW07::evidence()) { throw new RuntimeException('W06 baseline changed'); }
    $sql=trim(preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/w07-schema.sql')));
    $parts=array_values(array_filter(array_map('trim',explode(';',$sql))));
    if (count($parts)!==11||substr_count($sql,'CREATE TABLE ')!==11||preg_match('/\b(ALTER|DROP|TRUNCATE|UPDATE|INSERT|DELETE|FOREIGN_KEY_CHECKS)\b/i',str_replace('ON DELETE','ON_FK_DELETE',$sql))) { throw new RuntimeException('Additive DDL rejected'); }
    foreach ($parts as $i=>$statement) {
        if (!str_starts_with($statement,'CREATE TABLE ')||!str_ends_with($statement,'ENGINE=InnoDB')) { throw new RuntimeException('DDL statement rejected'); }
        $stage='create_'.($i+1); $db->exec($statement);
    }
    LabW07::historical($db); $tables=LabIdentity::tables($db,LabW07::tables());
    $fk=(int)$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==56) { throw new RuntimeException('FK count rejected'); }
    echo json_encode(['status'=>'created','ddl_sha256'=>hash_file('sha256',__DIR__.'/w07-schema.sql'),'tables'=>$tables,'foreign_keys'=>$fk,'historical_unchanged'=>true,'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true),'existing_tables_altered'=>false,'grants_changed'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode(),'type'=>get_class($e)]); exit(1); }
