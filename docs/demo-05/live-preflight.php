<?php
/** Explicit fresh SELECT/SHOW only. Run once during the authorized installation window. */
declare(strict_types=1);
ini_set('zend.exception_ignore_args','1');ini_set('display_errors','0');
$root='E:/laragon/www/salon-demo-202612';$stage='FILES';$output=$root.'/storage/app/private/demo05-live-preflight.json';
if(file_exists($output))throw new RuntimeException('Preflight evidence already exists: preserve, do not repeat automatically.');
try{
 require $root.'/vendor/autoload.php';require $root.'/docs/demo-04/SchemaInstallGuard.php';
 $profile=json_decode(file_get_contents($root.'/docs/demo-04/installation-approval.json'),true,flags:JSON_THROW_ON_ERROR);
 $values=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.schema'));
 if(($values['DB_USERNAME']??'')!=='salon_demo_schema'||empty($values['DB_PASSWORD']))throw new RuntimeException('Structural credential not ready');
 $stage='CONNECT';
 $pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=salon_demo_202612;charset=utf8mb4','salon_demo_schema',$values['DB_PASSWORD'],[
  PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_TIMEOUT=>5]);
 unset($values);
 $connection=new Illuminate\Database\MySqlConnection($pdo,'salon_demo_202612','',['driver'=>'mysql','host'=>'127.0.0.1','port'=>3306,'username'=>'salon_demo_schema']);
 $stage='IDENTITY_AND_GRANTS';SalonDemo\SchemaInstallGuard::arm($connection,$profile);SalonDemo\SchemaInstallGuard::assertTarget();
 $identity=(array)$connection->selectOne('SELECT VERSION() AS version, @@server_uuid AS uuid, @@datadir AS datadir, @@port AS port, DATABASE() AS db, CURRENT_USER() AS account, CURRENT_ROLE() AS roles, @@sql_mode AS sql_mode, @@default_storage_engine AS engine');
 $grants=array_map(static fn($row)=>(string)array_values((array)$row)[0],$connection->select('SHOW GRANTS FOR CURRENT_USER'));
 $stage='EMPTY_SCHEMA';
 $schema=(array)$connection->selectOne("SELECT SCHEMA_NAME, DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='salon_demo_202612'");
 if(($schema['DEFAULT_CHARACTER_SET_NAME']??'')!=='utf8mb4'||($schema['DEFAULT_COLLATION_NAME']??'')!=='utf8mb4_unicode_ci')throw new RuntimeException('Schema charset/collation differs');
 $counts=[];
 foreach(['tables_views'=>['TABLES','TABLE_SCHEMA'],'routines'=>['ROUTINES','ROUTINE_SCHEMA'],'events'=>['EVENTS','EVENT_SCHEMA'],'triggers'=>['TRIGGERS','TRIGGER_SCHEMA']]as$kind=>[$table,$column]){
  $counts[$kind]=(int)$connection->selectOne("SELECT COUNT(*) AS n FROM information_schema.$table WHERE $column='salon_demo_202612'")->n;
  if($counts[$kind]!==0)throw new RuntimeException('Unexpected object in new schema: '.$kind);
 }
 $stage='CLOSE';if($pdo->inTransaction()||$connection->transactionLevel()!==0)throw new RuntimeException('Unexpected open transaction');
 $connection->disconnect();$pdo=null;
 $result=['utc'=>gmdate('c'),'status'=>'PASS','identity'=>$identity,'structural_grants'=>$grants,'schema'=>$schema,'visible_object_counts'=>$counts,'commercial_writes'=>0,'DDL_executed'=>0,'transactions_final'=>0,'visibility_note'=>'Routine/event metadata is privilege filtered; administrator empty-schema attestation remains required. Runtime grants are verified administratively, not inferred from this account.'];
 file_put_contents($output,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable $error){
 $result=['utc'=>gmdate('c'),'status'=>'STOP','stage'=>$stage,'error_class'=>get_class($error),'SQLSTATE'=>$error instanceof PDOException?($error->errorInfo[0]??(string)$error->getCode()):null,'driver_code'=>$error instanceof PDOException?($error->errorInfo[1]??null):null,'DDL_executed'=>0];
 file_put_contents($output,json_encode($result,JSON_PRETTY_PRINT)."\n");echo json_encode($result,JSON_PRETTY_PRINT)."\n";exit(1);
}
