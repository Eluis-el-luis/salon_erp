<?php
declare(strict_types=1);

// No Laravel bootstrap, dotenv, env(), historical test configuration or fallback.
final class LabIdentity
{
    public static array $observed = [];
    public const ROOT = 'E:/salon-lab-w01';
    public const SCHEMA = 'salon_lab_core';
    public const DENIED = ['salon_erp', 'salon_erp_test', 'salon_erp_bootstrap_check'];
    public const TABLES = ['asientos_contables', 'items', 'lotes', 'periodos_contables', 'providers', 'purchase_invoice_lines', 'purchase_invoices', 'stock_ledger_entries', 'users'];

    public static function manifest(): array
    {
        $m = json_decode(file_get_contents(self::ROOT.'/identity.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($m['host'] !== '127.0.0.1' || $m['port'] !== 3317 || $m['datadir'] !== self::ROOT.'/data/' || $m['schema'] !== self::SCHEMA
            || in_array($m['schema'], self::DENIED, true) || !preg_match('/^[a-f0-9-]{36}$/D', $m['uuid'])) {
            throw new RuntimeException('Manifest identity rejected');
        }
        return $m;
    }

    public static function connect(string $account, string $password, bool $w02Provision = false): PDO
    {
        if (!in_array($account, ['lab_w01_provision', 'lab_w01_runtime', 'lab_w01_observer'], true) || $password === '') {
            throw new RuntimeException('Account rejected');
        }
        self::manifest();
        $pdo = new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_lab_core;charset=utf8mb4', $account, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false, PDO::ATTR_TIMEOUT => 5, PDO::MYSQL_ATTR_LOCAL_INFILE => false,
        ]);
        self::verify($pdo, $account, false, $w02Provision);
        return $pdo;
    }

    public static function verify(PDO|mysqli $db, string $account, bool $beforeSchema = false, bool $w02Provision = false): array
    {
        $m = self::manifest();
        $q = "SELECT VERSION() AS version, @@port AS port, @@datadir AS datadir, @@server_uuid AS uuid, DATABASE() AS db, CURRENT_USER() AS account, @@default_storage_engine AS engine, @@sql_mode AS sql_mode, @@partial_revokes AS partial_revokes, @@bind_address AS bind_address, CURRENT_ROLE() AS active_role, @@tmpdir AS tmpdir, @@log_error AS log_error, @@pid_file AS pid_file, @@log_bin AS log_bin, @@local_infile AS local_infile, @@secure_file_priv AS secure_file_priv, @@named_pipe AS named_pipe, @@shared_memory AS shared_memory";
        $r = $db instanceof PDO ? $db->query($q)->fetch(PDO::FETCH_ASSOC) : $db->query($q)->fetch_assoc();
        self::$observed = $r;
        $expectedUser = $account === 'root' ? 'root@localhost' : $account.'@127.0.0.1';
        if ($r['version'] !== '8.4.3' || (int)$r['port'] !== 3317 || str_replace('\\', '/', $r['datadir']) !== $m['datadir']
            || $r['uuid'] !== $m['uuid'] || $r['account'] !== $expectedUser || $r['engine'] !== 'InnoDB'
            || $r['db'] !== ($beforeSchema ? null : self::SCHEMA) || (int)$r['partial_revokes'] !== 1
            || $r['bind_address'] !== '127.0.0.1' || $r['active_role'] !== 'NONE') {
            throw new RuntimeException('SQL identity rejected');
        }
        foreach (['tmpdir' => self::ROOT.'/tmp', 'log_error' => self::ROOT.'/logs/mysql-error.log', 'pid_file' => self::ROOT.'/run/mysqld.pid'] as $key => $path) {
            if (rtrim(str_replace('\\', '/', $r[$key]), '/') !== $path) { throw new RuntimeException('SQL path rejected'); }
        }
        foreach (['log_bin', 'local_infile', 'named_pipe', 'shared_memory'] as $key) {
            if ((int)$r[$key] !== 0) { throw new RuntimeException('SQL unsafe transport or logging option'); }
        }
        // MySQL 8.4 exposes the disabling value as the literal string NULL in
        // this system-variable SELECT; never accept an empty/unrestricted path.
        if ($r['secure_file_priv'] !== null && $r['secure_file_priv'] !== 'NULL') { throw new RuntimeException('SQL file access enabled'); }
        $modes = explode(',', $r['sql_mode']); sort($modes);
        $expectedModes = explode(',', 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'); sort($expectedModes);
        if ($modes !== $expectedModes) { throw new RuntimeException('SQL mode rejected'); }
        if ($account !== 'root') { $r['grants'] = self::grants($db, $account, $w02Provision); }
        return $r;
    }

    public static function grants(PDO|mysqli $db, string $account, bool $w02Provision = false): array
    {
        $result = $db->query('SHOW GRANTS FOR CURRENT_USER()');
        $rows = $db instanceof PDO ? $result->fetchAll(PDO::FETCH_NUM) : $result->fetch_all(MYSQLI_NUM);
        $allowed = match ($account) {
            'lab_w01_runtime' => ['DELETE', 'INSERT', 'SELECT', 'UPDATE'],
            'lab_w01_observer' => ['SELECT'],
            'lab_w01_provision' => ['CREATE', 'INSERT', 'REFERENCES', 'SELECT'],
            default => throw new RuntimeException('Grant account rejected'),
        };
        if ($w02Provision && $account !== 'lab_w01_provision') { throw new RuntimeException('W02 DDL mode requires provision account'); }
        $tableGrants = [];
        $schemaGrant = false;
        foreach ($rows as [$grant]) {
            if ($grant === "GRANT USAGE ON *.* TO `$account`@`127.0.0.1`") { continue; }
            if ($w02Provision && preg_match('/^GRANT ALTER ON `salon_lab_core`\.`(periodos_contables|providers|purchase_invoices)` TO `lab_w01_provision`@`127\.0\.0\.1`$/D', $grant, $tableMatch)) {
                $tableGrants[] = $tableMatch[1]; continue;
            }
            $pattern = '/^GRANT (.+) ON `salon_lab_core`\.\* TO `'.preg_quote($account, '/').'`@`127\.0\.0\.1`$/D';
            if (!preg_match($pattern, $grant, $matches) || $schemaGrant) { throw new RuntimeException('Effective grants rejected'); }
            $actual = explode(', ', $matches[1]); sort($actual); sort($allowed);
            if ($actual !== $allowed) { throw new RuntimeException('Privilege set rejected'); }
            $schemaGrant = true;
        }
        if (!$schemaGrant) { throw new RuntimeException('Missing schema grant'); }
        sort($tableGrants);
        if ($w02Provision && $tableGrants !== ['periodos_contables','providers','purchase_invoices']) { throw new RuntimeException('Exact additive DDL grants required'); }
        return array_column($rows, 0);
    }

    public static function tables(PDO $db, ?array $expected = null): array
    {
        $rows = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'salon_lab_core' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
        $expected ??= self::TABLES;
        if (array_column($rows, 'TABLE_NAME') !== $expected || array_unique(array_column($rows, 'ENGINE')) !== ['InnoDB']) {
            throw new RuntimeException('Unexpected schema objects or engine');
        }
        return $rows;
    }
}
