<?php
declare(strict_types=1);
require __DIR__.'/W02Support.php';
$stage='ddl_input';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $db=LabIdentity::connect('lab_w01_provision',$input['provision'],true); unset($input);
    LabIdentity::tables($db); LabW02::original($db);
    $before=[];
    foreach (LabIdentity::TABLES as $table) { $before[$table]=$db->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); }
    $ddl=preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/w02-schema.sql'));
    $statements=array_values(array_filter(array_map('trim',explode(';',$ddl))));
    if (count($statements)!==9) { throw new RuntimeException('DDL statement count rejected'); }
    foreach ($statements as $i=>$sql) {
        if (preg_match('/\b(DROP|TRUNCATE|MODIFY|CHANGE|RENAME|DISABLE|FOREIGN_KEY_CHECKS|USE|GRANT)\b/i',$sql)) { throw new RuntimeException('Non-additive DDL rejected'); }
        if ($i<7 && !preg_match('/^CREATE TABLE [a-z_]+ \(/',$sql)) { throw new RuntimeException('Unexpected CREATE'); }
        if ($i>=7 && !preg_match('/^ALTER TABLE (purchase_invoices|periodos_contables) ADD /',preg_replace('/\s+/',' ',$sql))) { throw new RuntimeException('Unexpected ALTER'); }
    }
    foreach ($statements as $i=>$sql) { $stage='ddl_'.($i+1); $db->exec($sql); }
    $stage='ddl_preservation';
    foreach ($before as $table=>$rows) {
        $after=$db->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        // Existing rows cannot change; the altered tables were empty in W01.
        if ($after!==$rows) { throw new RuntimeException('Existing rows changed'); }
    }
    LabW02::original($db);
    $tables=LabIdentity::tables($db,LabW02::tables());
    $fk=$db->query("SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,COLUMN_NAME")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['status'=>'additive_schema_applied','tables'=>$tables,'foreign_keys'=>$fk,'original_rows_unchanged'=>true,'ddl_sha256'=>hash_file('sha256',__DIR__.'/w02-schema.sql'),'identity'=>LabIdentity::verify($db,'lab_w01_provision',false,true)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1); }
