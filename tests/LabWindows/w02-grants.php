<?php
declare(strict_types=1);
require __DIR__.'/W02Support.php';
$stage='grant_input';
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $old=LabIdentity::connect('lab_w01_provision',$input['provision']);
    LabIdentity::tables($old); LabW02::original($old); $old=null;
    $stage='admin_scope_identity';
    LabIdentity::manifest();
    $admin=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4','root',$input['admin'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_LOCAL_INFILE=>false]);
    unset($input['admin']);
    LabIdentity::verify($admin,'root');
    $stage='grant_table_alter';
    foreach (['purchase_invoices','periodos_contables','providers'] as $table) {
        $admin->exec("GRANT ALTER ON `salon_lab_core`.`$table` TO 'lab_w01_provision'@'127.0.0.1'");
    }
    $admin=null;
    $provision=LabIdentity::connect('lab_w01_provision',$input['provision'],true); unset($input);
    echo json_encode(['status'=>'scoped_alter_granted','identity'=>LabIdentity::verify($provision,'lab_w01_provision',false,true)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1); }
