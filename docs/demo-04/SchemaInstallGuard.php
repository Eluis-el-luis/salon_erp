<?php
declare(strict_types=1);
namespace SalonDemo;
use Illuminate\Database\Connection;
use PDO;
use RuntimeException;

/** Structural installer only. Never registered with the ERP. No connection until arm(). */
final class SchemaInstallGuard
{
 private static ?Connection $connection = null;
 private static ?PDO $pdo = null;
 private static array $identity = [];
 private static array $approval = [];
 public static function arm(Connection $connection, array $approval): void
 {
  if (($approval['approved'] ?? false) !== true || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $approval['server_uuid'] ?? '')
      || !is_string($approval['datadir'] ?? null) || $approval['datadir'] === ''
      || ($approval['database'] ?? '') !== 'salon_demo_202612') throw new RuntimeException('Missing approved target profile.');
  if ($connection->getDriverName() !== 'mysql' || $connection->getDatabaseName() !== 'salon_demo_202612'
      || $connection->getConfig('host') !== '127.0.0.1' || (int)$connection->getConfig('port') !== 3306
      || $connection->getConfig('username') !== 'salon_demo_schema' || $connection->getTablePrefix() !== '')
      throw new RuntimeException('Unexpected structural connection; runtime/admin accounts are forbidden.');
  self::$connection = $connection; self::$approval = $approval;
  self::$pdo = $connection->getPdo();
  if ($connection->getReadPdo() !== self::$pdo) throw new RuntimeException('Alternate PDO forbidden.');
  self::$identity = self::readIdentity();
  self::checkIdentity(self::$identity);
  $permissions = [];
  foreach ($connection->select('SHOW GRANTS FOR CURRENT_USER') as $row) {
   $grant = str_replace('`', '', (string)array_values((array)$row)[0]);
   if (stripos($grant, 'GRANT OPTION') !== false) throw new RuntimeException('GRANT OPTION forbidden.');
   if (preg_match('/^GRANT USAGE ON \*\.\* TO /i', $grant)) continue;
   if (!preg_match('/^GRANT ([A-Z, ]+) ON salon_demo_202612\.\* TO /i', $grant, $m)
       || stripos($grant, 'GRANT OPTION') !== false) throw new RuntimeException('Grant outside dedicated schema or role grant.');
   $permissions = array_merge($permissions, array_map('trim', explode(',', strtoupper($m[1]))));
  }
  $permissions = array_values(array_unique($permissions)); sort($permissions);
  $expected = ['ALTER','CREATE','INDEX','INSERT','REFERENCES','SELECT']; sort($expected);
  if ($permissions !== $expected) throw new RuntimeException('Structural grants differ from the exact authorized set.');
  $connection->setReconnector(static function (): never { throw new RuntimeException('Installer reconnection forbidden.'); });
  $connection->beforeExecuting(static function (string $sql): void {
   if (self::$connection->getPdo() !== self::$pdo || self::$connection->getReadPdo() !== self::$pdo)
      throw new RuntimeException('PDO changed.');
   self::assertSql($sql);
  });
 }
 private static function readIdentity(): array
 {
  return (array)self::$connection->selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS account, CURRENT_ROLE() AS roles, VERSION() AS version, @@server_uuid AS uuid, @@port AS port, @@datadir AS datadir, @@SESSION.sql_mode AS modes, @@default_storage_engine AS engine, CONNECTION_ID() AS connection_id');
 }
 private static function checkIdentity(array $i): void
 {
  if ($i['db'] !== 'salon_demo_202612' || $i['account'] !== 'salon_demo_schema@127.0.0.1' || $i['roles'] !== 'NONE'
      || $i['uuid'] !== self::$approval['server_uuid'] || $i['version'] !== '8.4.3' || (int)$i['port'] !== 3306
      || $i['engine'] !== 'InnoDB' || ($i['datadir'] ?? '') !== self::$approval['datadir']
      || !preg_match('/(?:^|,)(STRICT_TRANS_TABLES|STRICT_ALL_TABLES)(?:,|$)/', $i['modes']))
      throw new RuntimeException('SQL identity/engine/mode differs from approved profile.');
 }
 public static function assertTarget(): void
 {
  if (!self::$connection || self::$connection->transactionLevel() !== 0 || self::$connection->getPdo() !== self::$pdo
      || self::$pdo->inTransaction()) throw new RuntimeException('Installer not armed, nested transaction or PDO changed.');
  $current = self::readIdentity(); self::checkIdentity($current);
  if ($current['connection_id'] !== self::$identity['connection_id']) throw new RuntimeException('Connection changed.');
 }
 public static function assertSql(string $sql): void
 {
  if (preg_match('/\b(?:salon_erp(?:_test|_bootstrap_check)?|salon_lab_core)\b/i', $sql)
      || preg_match('/\b(?:DROP\s+(?:TABLE|DATABASE|COLUMN)|TRUNCATE|INTO\s+OUTFILE|LOAD_FILE)\b/i', $sql)
      || str_contains($sql, ';')
      || !preg_match('/^\s*(?:SELECT\b|SHOW\b|CREATE\s+TABLE\b|ALTER\s+TABLE\b|CREATE\s+(?:UNIQUE\s+)?INDEX\b)/i', $sql))
      throw new RuntimeException('SQL outside schema-only installation contract.');
 }
}
