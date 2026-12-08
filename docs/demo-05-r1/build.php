<?php
/** Offline preparation only. Never executes migrations or connects to SQL. */
declare(strict_types=1);
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';
use PhpParser\{Node,NodeFinder,NodeTraverser,NodeVisitorAbstract,ParserFactory};
use PhpParser\Node\Stmt;
$dest=__DIR__.'/prepared';if(file_exists($dest)||file_exists(__DIR__.'/recovery-manifest.json'))throw new RuntimeException('Package exists; do not overwrite.');
$clone='E:/laragon/www/salon-demo-202612';
$plan=json_decode(file_get_contents($root.'/docs/demo-04/schema-plan.json'),true,flags:JSON_THROW_ON_ERROR);$oldHash=$plan['logical_sha256'];unset($plan['logical_sha256']);
if(hash('sha256',json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==$oldHash||$oldHash!=='a0911f7bca3428a40cc48964f24a7e3145736c5f404bac1e816e74788dca060c')throw new RuntimeException('Old plan changed.');
$journal=$clone.'/storage/app/private/demo-schema-installation.jsonl';$events=[];$h=fopen($journal,'r');while(($line=fgets($h))!==false)$events[]=json_decode($line,true,flags:JSON_THROW_ON_ERROR);fclose($h);
$confirmed=array_values(array_filter($events,static fn($e)=>$e['state']==='CONFIRMED'));
$intents=array_values(array_filter($events,static fn($e)=>$e['state']==='INTENT'));
if(count($confirmed)!==78||end($events)['state']!=='STOPPED'||end($intents)['position']!==82)throw new RuntimeException('Different historical prefix.');
$observer=json_decode(file_get_contents($clone.'/storage/app/private/demo05-schema-observer.json'),true,flags:JSON_THROW_ON_ERROR);
$snapshot=end($confirmed)['definitions'];
if($observer['definitions']!=$snapshot||count($snapshot)!==86||$observer['all_tables_empty']!==true)throw new RuntimeException('Prefix/observer mismatch.');
$prefix=[];foreach($snapshot as$name=>$ddl)$prefix[$name]=hash('sha256',$ddl['Create Table']);ksort($prefix);
$parser=(new ParserFactory)->createForNewestSupportedVersion();$printer=new PhpParser\PrettyPrinter\Standard;$finder=new NodeFinder;
$replacement= <<<'PHP'
<?php class Replacement {
 private function guard(): void {
  \SalonDemo\SchemaInstallGuard::assertTarget();
  if(!app()->environment('demo') || str_replace('\\','/',app()->basePath())!=='E:/laragon/www/salon-demo-202612'
     || DB::getDefaultConnection()!=='mysql' || array_keys(app('db')->getConnections())!==['mysql']
     || DB::connection()!==app('db')->connection('mysql')) throw new RuntimeException('Demo structural context not accredited.');
  $i=DB::selectOne('SELECT DATABASE() AS d,CURRENT_USER() AS u,VERSION() AS v');
  if(DB::connection()->getDriverName()!=='mysql'||DB::transactionLevel()!==0||$i->d!=='salon_demo_202612'
     ||$i->u!=='salon_demo_schema@127.0.0.1'||$i->v!=='8.4.3') throw new RuntimeException('Demo structural destination differs.');
 }
}
PHP;
$method=$finder->findFirstInstanceOf($parser->parse($replacement),Stmt\ClassMethod::class);
$operations=[];$payload=[];$dependencies=[];
foreach($plan['operations']as$op){
 if($op['position']<82)continue;
 $name=$op['source'];$source=$root.'/docs/demo-04/prepared/'.$name;
 if(hash_file('sha256',$source)!==$op['prepared_sha256']||hash_file('sha256',$root.'/database/migrations/'.$name)!==$op['source_sha256']||hash_file('sha256',$clone.'/database/migrations/'.$name)!==$op['source_sha256'])throw new RuntimeException('Source changed.');
 $code=file_get_contents($source);$ast=$parser->parse($code);
 if($op['position']===82){
  $old=$finder->findFirst($ast,static fn(Node$n)=>$n instanceof Stmt\ClassMethod&&(string)$n->name==='guard');
  if(!$old||!str_contains($printer->prettyPrint([$old]),'salon_erp_test'))throw new RuntimeException('Unexpected original guard.');
  $ast=(new NodeTraverser(new class($method)extends NodeVisitorAbstract{
   public function __construct(private Stmt\ClassMethod$replacement){}
   public function enterNode(Node$n){if($n instanceof Stmt\ClassMethod&&(string)$n->name==='guard')return clone $this->replacement;return null;}
  }))->traverse($ast);$code=$printer->prettyPrintFile($ast)."\n";
 }
 foreach($finder->findInstanceOf($ast,PhpParser\Node\Expr\MethodCall::class)as$call){
  if($call->name instanceof Node\Identifier&&in_array((string)$call->name,['constrained','on'])&&($call->args[0]->value??null)instanceof PhpParser\Node\Scalar\String_)$dependencies[]=$call->args[0]->value->value;
 }
 $payload[$name]=$code;
 $operations[]=['position'=>$op['position'],'source'=>$name,'historical_source_sha256'=>$op['source_sha256'],'prepared_source_sha256'=>$op['prepared_sha256'],'recovery_sha256'=>hash('sha256',$code),'change'=>$op['position']===82?'Only private structural guard retargeted to demo with existing PDO-bound SchemaInstallGuard; DDL unchanged.':'Byte-identical to DEMO-04 prepared source.'];
}
if(array_column($operations,'position')!==[82,83,84,85])throw new RuntimeException('Recovery scope changed.');
mkdir($dest);foreach($payload as$name=>$code)file_put_contents($dest.'/'.$name,$code);
copy($root.'/docs/demo-04/SchemaInstallGuard.php',__DIR__.'/SchemaInstallGuard.php');
file_put_contents(__DIR__.'/expected-prefix.json',json_encode($prefix,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
$verify=file_get_contents($root.'/docs/demo-05/verify-installed.php');
foreach(['demo05-schema-observer.json'=>'demo05-r1-schema-observer.json','demo-schema-installation.jsonl'=>'demo-schema-recovery-r1.jsonl','count($confirmed)===82'=>'count($confirmed)===4','count(array_unique($confirmed))===82'=>'count(array_unique($confirmed))===4','all 82 steps confirmed'=>'all four recovery steps confirmed',"require \$root.'/docs/demo-04/SchemaInstallGuard.php';"=>"require __DIR__.'/SchemaInstallGuard.php';"]as$old=>$new){if(substr_count($verify,$old)!==1)throw new RuntimeException('Observer template changed.');$verify=str_replace($old,$new,$verify);}
$needle='$connection=null;$pdo=null;$stage=\'MARKER\';';
if(substr_count($verify,$needle)!==1)throw new RuntimeException('Observer gate insertion point changed.');
$verify=str_replace($needle,"require __DIR__.'/RecoveryContract.php';\n\\SalonDemo\\RecoveryContract::approved(__DIR__);\n".$needle,$verify);
file_put_contents(__DIR__.'/verify-recovery.php',$verify);
$files=[];foreach(array_merge(['RecoveryContract.php','recover.php','SchemaInstallGuard.php','verify-recovery.php','expected-prefix.json'],array_map(static fn($o)=>'prepared/'.$o['source'],$operations))as$file)$files[$file]=hash_file('sha256',__DIR__.'/'.$file);
$manifest=['protocol'=>'SALON_DEMO_05_R1_STRUCTURAL_RECOVERY_V1','original_plan_sha256'=>$oldHash,'original_journal_sha256'=>hash_file('sha256',$journal),'prefix_observer_sha256'=>hash_file('sha256',$clone.'/storage/app/private/demo05-schema-observer.json'),'target'=>['database'=>'salon_demo_202612','server_uuid'=>'3204181f-8af1-11f1-91c3-0250ee2ea75b','datadir'=>'E:\\laragon\\data\\mysql-8.4\\','version'=>'8.4.3','host'=>'127.0.0.1','port'=>3306],'prefix_steps'=>78,'prefix_tables'=>86,'operations'=>$operations,'parent_tables'=>array_values(array_unique($dependencies)),'expected_final_tables'=>$plan['source_table_names'],'files'=>$files,'business_gates_remain_closed'=>true,'seeders_authorized'=>false];
$manifest['logical_sha256']=hash('sha256',json_encode($manifest,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
file_put_contents(__DIR__.'/recovery-manifest.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n");
file_put_contents(__DIR__.'/recovery-approval.pending.json',json_encode(['approved'=>false,'package_sha256'=>$manifest['logical_sha256']],JSON_PRETTY_PRINT)."\n");
echo json_encode(['package_sha256'=>$manifest['logical_sha256'],'pending_steps'=>4,'prefix_tables'=>86,'SQL_connections'=>0,'execution_approved'=>false],JSON_PRETTY_PRINT)."\n";
