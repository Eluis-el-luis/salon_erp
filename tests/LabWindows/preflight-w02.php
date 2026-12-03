<?php
declare(strict_types=1);
$stage = 'preflight_input';
try {
    require __DIR__.'/bootstrap.php';
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $runtime = LabIdentity::connect('lab_w01_runtime', $input['runtime']);
    $observer = LabIdentity::connect('lab_w01_observer', $input['observer']);
    $provision = LabIdentity::connect('lab_w01_provision', $input['provision']);
    unset($input);
    $stage = 'preflight_original_objects';
    $tables = LabIdentity::tables($observer);
    $original = json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/LAB-W01-0001.json'), true, 512, JSON_THROW_ON_ERROR);
    $row = $observer->query("SELECT * FROM items WHERE codigo='LAB-W01-0001-EMPTY'")->fetch(PDO::FETCH_ASSOC);
    if ($row !== $original['observed_item']) { throw new RuntimeException('Original H01 fixture changed'); }
    $snapshot = [];
    foreach (LabIdentity::TABLES as $table) {
        $snapshot[$table] = $observer->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    }
    $stage = 'preflight_single_connection_configuration';
    $conn = labApplication($runtime);
    if (array_keys(config('database.connections')) !== ['lab'] || $conn->getPdo() !== $runtime || $conn->getReadPdo() !== $runtime) {
        throw new RuntimeException('Alternative connection rejected');
    }
    $result = ['status'=>'passed', 'identity'=>LabIdentity::verify($runtime,'lab_w01_runtime'), 'observer'=>LabIdentity::verify($observer,'lab_w01_observer'), 'provision'=>LabIdentity::verify($provision,'lab_w01_provision'), 'tables'=>$tables, 'original_h01_unchanged'=>true, 'snapshot'=>$snapshot, 'snapshot_sha256'=>hash('sha256',json_encode($snapshot, JSON_THROW_ON_ERROR)), 'one_laravel_connection'=>true];
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
