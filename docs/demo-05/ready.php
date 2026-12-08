<?php
/** Real console bootstrap with connectors replaced by a throwing connector. No SQL possible. */
declare(strict_types=1);
ini_set('zend.exception_ignore_args','1');
$root='E:/laragon/www/salon-demo-202612';require $root.'/vendor/autoload.php';
$plan=json_decode(file_get_contents($root.'/docs/demo-04/schema-plan.json'),true,flags:JSON_THROW_ON_ERROR);
$hash=$plan['logical_sha256'];unset($plan['logical_sha256']);
if($hash!=='a0911f7bca3428a40cc48964f24a7e3145736c5f404bac1e816e74788dca060c'||hash('sha256',json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==$hash)throw new RuntimeException('Plan changed');
if(count(glob($root.'/database/migrations/*.php'))!==85||count(glob($root.'/docs/demo-04/prepared/*.php'))!==82)throw new RuntimeException('Unexpected source/prepared set');
foreach($plan['operations']as$op){
 if(hash_file('sha256',$root.'/database/migrations/'.$op['source'])!==$op['source_sha256'])throw new RuntimeException('Source changed');
 if($op['execute']&&hash_file('sha256',$root.'/docs/demo-04/prepared/'.$op['source'])!==$op['prepared_sha256'])throw new RuntimeException('Prepared step changed');
}
$profile=json_decode(file_get_contents($root.'/docs/demo-04/installation-approval.json'),true,flags:JSON_THROW_ON_ERROR);
if(($profile['approved']??false)!==true||$profile['schema_plan_sha256']!==$hash||$profile['server_uuid']!=='3204181f-8af1-11f1-91c3-0250ee2ea75b'||$profile['datadir']!=='E:\\laragon\\data\\mysql-8.4\\')throw new RuntimeException('Profile differs');
$values=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.schema'));
foreach(['APP_ENV'=>'demo','DB_CONNECTION'=>'mysql','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306','DB_DATABASE'=>'salon_demo_202612','DB_USERNAME'=>'salon_demo_schema']as$key=>$expected)if(($values[$key]??'')!==$expected)throw new RuntimeException('Unexpected environment: '.$key);
if(!empty($values['DB_URL'])||!empty($values['DB_SOCKET'])||is_file($root.'/bootstrap/cache/config.php'))throw new RuntimeException('Alternate endpoint/cache');
foreach($values as$key=>$value){$_ENV[$key]=$value;$_SERVER[$key]=$value;putenv($key.'='.$value);}unset($values);
$app=require $root.'/bootstrap/app.php';$app->loadEnvironmentFrom('.env.schema');
$attempts=0;
foreach(['mysql','sqlite','pgsql','sqlsrv','mariadb']as$driver)$app->bind('db.connector.'.$driver,static function()use(&$attempts){return new class($attempts) implements Illuminate\Database\Connectors\ConnectorInterface {
 private $attempts;public function __construct(&$attempts){$this->attempts=&$attempts;}
 public function connect(array $config){++$this->attempts;throw new RuntimeException('SQL connector disabled for readiness');}
};});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($attempts!==0||!$app->environment('demo')||str_replace('\\','/',$app->basePath())!==$root)throw new RuntimeException('Unsafe readiness state');
foreach(['shared_services','unit_inventory','cash_refund']as$gate)if(config('salon.'.$gate.'.enabled')!==false)throw new RuntimeException('Feature gate changed');
$result=['console_bootstrap'=>'PASS','approved_plan_sha256'=>$hash,'sources'=>85,'prepared_steps'=>82,'SQL_connections'=>0,'connector_attempts'=>0,'financial_gates'=>'CLOSED','account_unlock_executed'=>false];
file_put_contents($root.'/storage/app/private/demo05-readiness.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT)."\n";
