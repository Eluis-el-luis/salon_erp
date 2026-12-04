<?php
declare(strict_types=1);
require __DIR__.'/W09Support.php';
try {
    $baseline=LabW09::evidence(); $hashes=LabW09::artifactHashes();
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    $tables=LabIdentity::tables($observer,LabW09::tables());
    if (LabW09::snapshot($observer)!==$baseline) { throw new RuntimeException('W08 full baseline changed'); }
    $fk=(int)$observer->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==59) { throw new RuntimeException('FK inventory changed'); }
    echo json_encode(['status'=>'passed','runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'tables'=>$tables,'foreign_keys'=>$fk,'historical_unchanged'=>true,'artifact_hashes'=>$hashes,'DDL_required'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>'preflight','code'=>(int)$e->getCode(),'type'=>get_class($e)]); exit(1); }
