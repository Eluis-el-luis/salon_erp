<?php
declare(strict_types=1);
require __DIR__.'/Identity.php';
$stage = 'schema_input';
try {
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $db = LabIdentity::connect('lab_w01_provision', $input['provision']);
    unset($input);
    $stage = 'schema_empty_guard';
    $count = $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'salon_lab_core'")->fetchColumn();
    if ((int)$count !== 0) { throw new RuntimeException('Schema is not empty; no reset permitted'); }
    $stage = 'ddl_review';
    $ddl = preg_replace('/^--[^\n]*$/m', '', file_get_contents(__DIR__.'/schema.sql'));
    $statements = array_values(array_filter(array_map('trim', explode(';', $ddl))));
    $names = [];
    foreach ($statements as $sql) {
        if (!preg_match('/^CREATE TABLE ([a-z_]+) \(/', $sql, $match) || !str_ends_with($sql, 'ENGINE=InnoDB')) {
            throw new RuntimeException('DDL statement rejected');
        }
        $names[] = $match[1];
        if (preg_match('/\b(USE|DROP|ALTER|TRUNCATE|GRANT|DATABASE)\b/i', $sql)) { throw new RuntimeException('DDL token rejected'); }
    }
    sort($names);
    if ($names !== LabIdentity::TABLES) { throw new RuntimeException('DDL table allowlist rejected'); }
    foreach ($statements as $index => $sql) {
        $stage = 'ddl_statement_'.($index + 1);
        // MySQL DDL commits independently; preserve partial evidence, never drop/recreate.
        $db->exec($sql);
    }
    $stage = 'schema_verification';
    $tables = LabIdentity::tables($db);
    $fks = $db->query("SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = 'salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, COLUMN_NAME")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['status' => 'schema_created', 'identity' => LabIdentity::verify($db, 'lab_w01_provision'), 'ddl_sha256' => hash_file('sha256', __DIR__.'/schema.sql'), 'tables' => $tables, 'foreign_keys' => $fks, 'fixtures_created' => 0], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['status' => 'failed', 'stage' => $stage, 'code' => (int)$e->getCode()]);
    exit(1);
}
