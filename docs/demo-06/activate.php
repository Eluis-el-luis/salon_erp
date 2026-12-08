<?php
declare(strict_types=1);
ini_set('zend.exception_ignore_args','1');ini_set('display_errors','0');
$root='E:/laragon/www/salon-demo-202612';$stage='RUNTIME_PREFLIGHT';$c=null;$pdo=null;
try{
 require $root.'/vendor/autoload.php';
 $envPath=$root.'/.env';$text=file_get_contents($envPath);$v=Dotenv\Dotenv::parse($text);
 if(($v['APP_ENV']??'')!=='demo'||($v['APP_DEBUG']??'')!=='false'||($v['DB_DATABASE']??'')!=='salon_demo_202612'||($v['DB_USERNAME']??'')!=='salon_demo_runtime'||empty($v['DB_PASSWORD'])||!empty($v['DB_URL'])||!empty($v['DB_SOCKET']))throw new RuntimeException('Wrong demo environment');
 $pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=salon_demo_202612;charset=utf8mb4','salon_demo_runtime',$v['DB_PASSWORD'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_TIMEOUT=>5]);
 $identity=$pdo->query('SELECT VERSION() AS version,@@server_uuid AS uuid,@@port AS port,@@datadir AS datadir,DATABASE() AS db,CURRENT_USER() AS account,CURRENT_ROLE() AS roles')->fetch(PDO::FETCH_ASSOC);
 if($identity['version']!=='8.4.3'||$identity['uuid']!=='3204181f-8af1-11f1-91c3-0250ee2ea75b'||(int)$identity['port']!==3306||$identity['datadir']!=='E:\\laragon\\data\\mysql-8.4\\'||$identity['db']!=='salon_demo_202612'||$identity['account']!=='salon_demo_runtime@127.0.0.1'||$identity['roles']!=='NONE')throw new RuntimeException('Runtime identity mismatch');
 $grants=$pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN);$permissions=[];
 foreach($grants as$g){$g=str_replace('`','',$g);if(stripos($g,'GRANT OPTION')!==false)throw new RuntimeException('GRANT OPTION forbidden');if(preg_match('/^GRANT USAGE ON \*\.\* TO /i',$g))continue;if(!preg_match('/^GRANT ([A-Z, ]+) ON salon_demo_202612\.\* TO /i',$g,$m))throw new RuntimeException('Runtime privilege scope differs');$permissions=array_merge($permissions,array_map('trim',explode(',',strtoupper($m[1]))));}
 $permissions=array_values(array_unique($permissions));sort($permissions);if($permissions!==['DELETE','INSERT','SELECT','UPDATE'])throw new RuntimeException('Runtime privileges differ');
 $pdo=null;
 // Preserve the copy's key, credentials, environment and storage settings; only activate its endpoint.
 $text=preg_replace('/^DB_PORT=.*$/m','DB_PORT=3306',$text,1);file_put_contents($envPath,$text);
 $v=Dotenv\Dotenv::parse($text);foreach($v as$k=>$value){$_ENV[$k]=$value;$_SERVER[$k]=$value;putenv($k.'='.$value);}unset($v,$text);
 $app=require $root.'/bootstrap/app.php';$app->loadEnvironmentFrom('.env');$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
 $c=$app['db']->connection('mysql');
 $live=(array)$c->selectOne('SELECT DATABASE() AS db,CURRENT_USER() AS account,@@server_uuid AS uuid');
 if($live['db']!==$identity['db']||$live['account']!==$identity['account']||$live['uuid']!==$identity['uuid']||$app['db']->getDefaultConnection()!=='mysql'||array_keys($app['db']->getConnections())!==['mysql'])throw new RuntimeException('Laravel runtime connection differs');
 $c->setReconnector(static function():never{throw new RuntimeException('Initialization reconnection forbidden');});
 $c->beforeExecuting(static function(string$sql):void{if(preg_match('/\b(?:salon_erp(?:_test|_bootstrap_check)?|salon_lab_core)\b/i',$sql)||preg_match('/^\s*(?:CREATE|ALTER|DROP|TRUNCATE|GRANT|REVOKE)\b/i',$sql))throw new RuntimeException('Forbidden SQL target or DDL');});
 foreach(['shared_services','unit_inventory','cash_refund']as$gate)if(config('salon.'.$gate.'.enabled')!==false)throw new RuntimeException('Closed feature enabled');
 $stage='MINIMAL_INITIALIZATION';
 if($c->table('users')->exists()||$c->table('roles')->exists())throw new RuntimeException('Initialization already present; no automatic repeat');
 $access=['email'=>'demo.owner@example.test','password'=>rtrim(strtr(base64_encode(random_bytes(18)),'+/','-_'),'='),'pin'=>(string)random_int(100000,999999),'status'=>'PENDING'];
 $credentialFile=$root.'/storage/app/private/demo06-access.json';
 if(trim(file_get_contents($credentialFile))!=='')throw new RuntimeException('Credential reservation already populated; preserve');
 file_put_contents($credentialFile,json_encode($access,JSON_PRETTY_PRINT)."\n");
 $c->transaction(function()use($app,$access):void{
  foreach([Database\Seeders\RoleSeeder::class,Database\Seeders\ContabilidadBaseSeeder::class,Database\Seeders\CuentasComplementariasSeeder::class,Database\Seeders\AdminCatalogoSeeder::class,Database\Seeders\RrhhBaseSeeder::class]as$class)$app->make($class)->run();
  config(['salon.bootstrap_owner'=>['name'=>'Propietario Demo Academica','email'=>$access['email'],'password'=>$access['password'],'pin'=>$access['pin']]]);
  try{$app->make(Database\Seeders\UserSeeder::class)->run();}finally{config(['salon.bootstrap_owner'=>null]);}
 });
 $access['status']='CREATED';file_put_contents($credentialFile,json_encode($access,JSON_PRETTY_PRINT)."\n");unset($access);
 $counts=[];foreach(['roles','users','employees','monedas','cuentas_contables','customer_groups','service_categories','tax_templates','leave_types','shifts','salary_structures','salary_structure_details','periodos_contables']as$table)$counts[$table]=$c->table($table)->count();
 foreach(['sales','pagos','cash_sessions','purchase_invoices','asientos_contables','detalle_asientos','stock_ledger_entries','lotes','cash_refunds']as$table)if($c->table($table)->exists())throw new RuntimeException('Unexpected commercial records');
 $result=['status'=>'PASS','identity'=>$identity,'runtime_grants'=>$grants,'data_counts'=>$counts,'owner_role'=>'alvaro','login_email'=>'demo.owner@example.test','credential_file'=>$credentialFile,'DDL_executed'=>0,'commercial_records'=>0,'financial_gates'=>'CLOSED','transactions_final'=>$c->transactionLevel()];
 $c->disconnect();file_put_contents($root.'/storage/app/private/demo06-activation.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable$error){if($c)$c->disconnect();$pdo=null;$result=['status'=>'STOP','stage'=>$stage,'error_class'=>get_class($error),'source_file'=>basename($error->getFile()),'source_line'=>$error->getLine(),'SQLSTATE'=>$error instanceof PDOException?($error->errorInfo[0]??(string)$error->getCode()):null,'driver_code'=>$error instanceof PDOException?($error->errorInfo[1]??null):null];file_put_contents($root.'/storage/app/private/demo06-error.json',json_encode($result,JSON_PRETTY_PRINT)."\n");echo json_encode($result,JSON_PRETTY_PRINT)."\n";exit(1);}
