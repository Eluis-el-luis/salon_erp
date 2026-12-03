<?php
declare(strict_types=1);
require __DIR__.'/Identity.php';
try {
    LabIdentity::manifest();
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $db->real_connect('127.0.0.1', 'root', $input['admin'], null, 3317);
    unset($input);
    try { LabIdentity::verify($db, 'root', true); $reason = 'identity accepted'; }
    catch (RuntimeException $e) { $reason = $e->getMessage(); }
    // Fixed identity SELECT only; no schema selection, account change or business read.
    echo json_encode(['status' => 'inspected', 'reason' => $reason, 'observed' => LabIdentity::$observed], JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    echo json_encode(['stage' => 'admin_inspection', 'code' => (int)$e->getCode()]); exit(1);
}
