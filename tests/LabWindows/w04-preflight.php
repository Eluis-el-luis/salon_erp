<?php
declare(strict_types=1);
require __DIR__.'/W04Support.php';
$stage='evidence';
try {
    $expected=LabW04::evidence();
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $stage='identity';
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    $tables=LabIdentity::tables($observer,LabW02::tables());
    if (LabW02::snapshot($observer)!==$expected) { throw new RuntimeException('Full W03 baseline changed'); }
    LabW02::original($observer);
    $fk=(int)$observer->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk!==24) { throw new RuntimeException('Foreign key inventory changed'); }
    $status=LabW04::status($runtime);
    $processes=$runtime->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC);
    // No global privilege required: SHOW PROCESSLIST exposes only this runtime user.
    echo json_encode(['status'=>'passed','runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'tables'=>$tables,'foreign_keys'=>$fk,'w01_w02_w03_evidence_hashes_valid'=>true,'w03_full_snapshot_unchanged'=>true,'row_lock_status'=>$status,'runtime_metadata_access'=>true,'visible_runtime_threads'=>count($processes),'snapshot_sha256'=>hash('sha256',json_encode($expected,JSON_THROW_ON_ERROR))],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1); }
