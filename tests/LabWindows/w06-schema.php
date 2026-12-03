<?php
declare(strict_types=1);
require __DIR__.'/W06Support.php';
$stage='ddl_identity'; $granted=false; $admin=null;
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $db=LabIdentity::connect('lab_w01_provision',$input['provision'],true);
    LabIdentity::tables($db,LabW05::tables());
    if (LabW05::snapshot($db)!==LabW06::evidence()) { throw new RuntimeException('W05 baseline changed'); }
    $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$input['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::ATTR_TIMEOUT=>5,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]); unset($input);
    LabIdentity::verify($admin,'root');
    $sql=trim(preg_replace('/^--[^\n]*$/m','',file_get_contents(__DIR__.'/w06-schema.sql')));
    $parts=array_values(array_filter(array_map('trim',explode(';',$sql))));
    if (count($parts)!==10||!str_starts_with($parts[0],'ALTER TABLE users ADD COLUMN role ')||substr_count($sql,'CREATE TABLE ')!==9||preg_match('/\b(DROP|TRUNCATE|DELETE|UPDATE|FOREIGN_KEY_CHECKS)\b/i',str_replace('ON DELETE','ON_FK_DELETE',$sql))) { throw new RuntimeException('Additive DDL rejected'); }
    $stage='temporary_table_scoped_ddl_grant';
    $admin->exec("GRANT ALTER ON salon_lab_core.users TO 'lab_w01_provision'@'127.0.0.1'"); $granted=true;
    try { foreach ($parts as $i=>$statement) { $stage='ddl_statement_'.($i+1); $db->exec($statement); } }
    finally { $admin->exec("REVOKE ALTER ON salon_lab_core.users FROM 'lab_w01_provision'@'127.0.0.1'"); $granted=false; }
    $admin=null;
    LabW06::historical($db); $tables=LabIdentity::tables($db,LabW06::tables());
    $fk=(int)$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==42) { throw new RuntimeException('FK count rejected'); }
    echo json_encode(['status'=>'created','ddl_sha256'=>hash_file('sha256',__DIR__.'/w06-schema.sql'),'tables'=>$tables,'foreign_keys'=>$fk,'original_values_preserved'=>true,'historical_user_additions_null'=>true,'temporary_grant_revoked'=>true,'provision'=>LabIdentity::verify($db,'lab_w01_provision',false,true)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    if ($granted&&$admin) { $admin->exec("REVOKE ALTER ON salon_lab_core.users FROM 'lab_w01_provision'@'127.0.0.1'"); }
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'line'=>$e->getLine()];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w06-schema-failure.json',json_encode($safe,JSON_PRETTY_PRINT));
    echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
