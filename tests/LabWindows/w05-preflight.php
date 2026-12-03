<?php
declare(strict_types=1);
require __DIR__.'/W05Support.php';
$stage='preflight';
try {
    $expected=LabW05::evidence();
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    $tables=LabIdentity::tables($observer,LabW02::tables());
    if (LabW02::snapshot($observer)!==$expected) { throw new RuntimeException('W04 full baseline changed'); }
    $fk=(int)$observer->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==24) { throw new RuntimeException('FK inventory changed'); }
    echo json_encode(['status'=>'passed','runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'tables'=>$tables,'foreign_keys'=>$fk,'w01_w04_unchanged'=>true,'row_lock_status'=>LabW05::status($runtime)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1); }
