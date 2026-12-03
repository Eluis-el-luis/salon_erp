<?php
declare(strict_types=1);
require __DIR__.'/Identity.php';
$stage = 'input';
try {
    if (($argv[1] ?? null) === '--preflight') {
        if (!defined('MYSQLI_CLIENT_CAN_HANDLE_EXPIRED_PASSWORDS')) { throw new RuntimeException('Expired-password support unavailable'); }
        echo json_encode(['php' => PHP_VERSION, 'pdo_mysql' => extension_loaded('pdo_mysql'), 'mysqli' => extension_loaded('mysqli'), 'expired_password_flag' => true]);
        exit(0);
    }
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $resuming = ($input['resume_rotated_admin'] ?? false) === true;
    foreach (array_merge($resuming ? [] : ['temporary'], ['admin', 'provision', 'runtime', 'observer']) as $key) {
        if (!is_string($input[$key] ?? null) || $input[$key] === '') { throw new RuntimeException('Missing credential'); }
    }
    $stage = 'expired_password_rotation';
    LabIdentity::manifest();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $db->options(MYSQLI_OPT_LOCAL_INFILE, false);
    // Expired root cannot execute identity SELECT until ALTER USER; OS PID,
    // executable, exact config, loopback listener and new auto.cnf were pinned first.
    $db->real_connect('127.0.0.1', 'root', $resuming ? $input['admin'] : $input['temporary'], null, 3317, null, MYSQLI_CLIENT_CAN_HANDLE_EXPIRED_PASSWORDS);
    if ($db->server_info !== '8.4.3') { throw new RuntimeException('Handshake version rejected'); }
    if (!$resuming) {
        $newPassword = $db->real_escape_string($input['admin']);
        $db->query("ALTER USER 'root'@'localhost' IDENTIFIED BY '$newPassword'");
        file_put_contents(LabIdentity::ROOT.'/run/admin-rotated.marker', 'Root credential rotated; no secret in this marker.');
    }
    unset($newPassword, $input['temporary'], $input['admin']);
    $stage = 'admin_identity';
    $admin = LabIdentity::verify($db, 'root', true);
    $db->query("CREATE DATABASE `salon_lab_core` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $db->select_db('salon_lab_core');
    $adminAfterSchema = LabIdentity::verify($db, 'root');
    $adminAfterSchema['grants'] = array_column($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetch_all(MYSQLI_NUM), 0);
    $stage = 'limited_accounts';
    foreach (['provision' => 'SELECT, INSERT, CREATE, REFERENCES', 'runtime' => 'SELECT, INSERT, UPDATE, DELETE', 'observer' => 'SELECT'] as $name => $privileges) {
        $password = $db->real_escape_string($input[$name]);
        $account = 'lab_w01_'.$name;
        $db->query("CREATE USER '$account'@'127.0.0.1' IDENTIFIED BY '$password'");
        $db->query("GRANT $privileges ON `salon_lab_core`.* TO '$account'@'127.0.0.1'");
        unset($password);
    }
    $db->close();
    $stage = 'limited_account_identity';
    $accounts = [];
    foreach (['provision','runtime','observer'] as $name) {
        $pdo = LabIdentity::connect('lab_w01_'.$name, $input[$name]);
        $accounts[$name] = LabIdentity::verify($pdo, 'lab_w01_'.$name);
        $pdo = null;
    }
    unset($input);
    echo json_encode(['status' => 'provisioned', 'admin_identity_before_schema' => $admin, 'admin_identity' => $adminAfterSchema, 'accounts' => $accounts], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    // Never expose an SQL exception, password, trace or query text.
    echo json_encode(['status' => 'failed', 'stage' => $stage, 'code' => (int)$e->getCode(), 'reason' => get_class($e) === RuntimeException::class ? $e->getMessage() : get_class($e), 'observed' => LabIdentity::$observed]);
    exit(1);
}
