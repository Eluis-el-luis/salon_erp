<?php
/** No effect without --execute, an independently approved profile, and a NEW structural .env. */
declare(strict_types=1);
ini_set('zend.exception_ignore_args', '1');
if (($argv[1] ?? '') !== '--execute') { echo "PREPARATION ONLY. No SQL opened. Independent installation authorization required.\n"; exit(0); }
$root = 'E:/laragon/www/salon-demo-202612';
$approvalFile = __DIR__.'/installation-approval.json';
if (!is_file($approvalFile)) throw new RuntimeException('Approved installation profile absent.');
$approval = json_decode(file_get_contents($approvalFile), true, flags: JSON_THROW_ON_ERROR);
$plan = json_decode(file_get_contents(__DIR__.'/schema-plan.json'), true, flags: JSON_THROW_ON_ERROR);
$sealed = $plan['logical_sha256']; unset($plan['logical_sha256']);
if ($approval['approved'] !== true || ($approval['schema_plan_sha256'] ?? '') !== $sealed
    || hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) !== $sealed)
    throw new RuntimeException('Plan/profile not approved or changed.');
if (!is_file($root.'/.env.schema') || is_file($root.'/bootstrap/cache/config.php')) throw new RuntimeException('Separate structural environment required; cached configuration forbidden.');
require $root.'/vendor/autoload.php';
require __DIR__.'/SchemaInstallGuard.php';
$values = Dotenv\Dotenv::parse(file_get_contents($root.'/.env.schema'));
foreach (['APP_ENV'=>'demo','DB_CONNECTION'=>'mysql','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306',
 'DB_DATABASE'=>'salon_demo_202612','DB_USERNAME'=>'salon_demo_schema'] as $key=>$expected) {
 if (($values[$key] ?? '') !== $expected) throw new RuntimeException('Wrong structural environment field: '.$key);
}
if (!empty($values['DB_URL']) || !empty($values['DB_SOCKET'])) throw new RuntimeException('Alternative SQL endpoint forbidden.');
// Prevent inherited shell database settings from overriding the independent environment.
foreach ($values + ['DB_URL'=>'','DB_SOCKET'=>''] as $key=>$value) { $_ENV[$key]=$value; $_SERVER[$key]=$value; putenv($key.'='.$value); }
// Do not load the runtime .env or any original project environment/bootstrap.
// The normal builder is loaded only from the independent copy.
$app = require $root.'/bootstrap/app.php'; $app->loadEnvironmentFrom('.env.schema');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('demo') || str_replace('\\','/', $app->basePath()) !== $root) throw new RuntimeException('Wrong application root/environment.');
foreach ($plan['operations'] as $op) {
 if (hash_file('sha256', $root.'/database/migrations/'.$op['source']) !== $op['source_sha256']) throw new RuntimeException('Migration source changed.');
 if ($op['execute'] && hash_file('sha256', __DIR__.'/prepared/'.$op['source']) !== $op['prepared_sha256']) throw new RuntimeException('Prepared file changed.');
}
$connection = $app['db']->connection('mysql');
SalonDemo\SchemaInstallGuard::arm($connection, $approval);
SalonDemo\SchemaInstallGuard::assertTarget();
if ($connection->getSchemaBuilder()->getTables() !== []) throw new RuntimeException('Demo schema not empty: no automatic recovery.');
$marker = $root.'/storage/app/private/demo-schema-installation.jsonl';
$handle = fopen($marker, 'x'); if (!$handle) throw new RuntimeException('Existing installation marker: preserve and stop.');
$record = static function (array $value) use ($handle): void { fwrite($handle, json_encode($value, JSON_THROW_ON_ERROR)."\n"); fflush($handle); };
try {
 foreach ($plan['operations'] as $op) {
  if (!$op['execute']) continue;
  SalonDemo\SchemaInstallGuard::assertTarget();
  $record(['position'=>$op['position'],'source'=>$op['source'],'state'=>'INTENT','sha256'=>$op['prepared_sha256']]);
  $migration = require __DIR__.'/prepared/'.$op['source']; $migration->up();
  $definitions = [];
  foreach ($connection->getSchemaBuilder()->getTables() as $table) {
   $name=$table['name']; if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name)) throw new RuntimeException('Unexpected table identifier.');
   if ($connection->table($name)->exists()) throw new RuntimeException('Unexpected data in schema-only installation.');
   $definitions[$name] = (array)$connection->selectOne('SHOW CREATE TABLE `'.$name.'`');
  }
  $record(['position'=>$op['position'],'state'=>'CONFIRMED','definitions'=>$definitions]);
 }
 $record(['state'=>'DDL_SEQUENCE_COMPLETED','SQL_structural_validation_still_requires_review'=>true,'seeders_run'=>false]);
} catch (Throwable $error) {
 $record(['state'=>'STOPPED','class'=>get_class($error),'code'=>(string)$error->getCode()]);
 throw new RuntimeException('Installation stopped. Preserve marker and persisted prefix; no retry, rollback or cleanup.', previous: $error);
} finally { fclose($handle); $app['db']->disconnect('mysql'); }
