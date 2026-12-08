<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);$clone='E:/laragon/www/salon-demo-202612';require $root.'/vendor/autoload.php';require __DIR__.'/RecoveryContract.php';require __DIR__.'/SchemaInstallGuard.php';
use PhpParser\{Node,NodeTraverser,NodeVisitorAbstract,ParserFactory};
use PhpParser\Node\Stmt;
$n=0;$assert=static function(bool$ok,string$label)use(&$n):void{if(!$ok)throw new RuntimeException($label);++$n;};
$m=SalonDemo\RecoveryContract::manifest(__DIR__);$assert(array_column($m['operations'],'position')===[82,83,84,85],'Exactly four pending positions');
$assert(hash_file('sha256',$clone.'/storage/app/private/demo-schema-installation.jsonl')===$m['original_journal_sha256'],'Original journal intact');
$observer=json_decode(file_get_contents($clone.'/storage/app/private/demo05-schema-observer.json'),true,flags:JSON_THROW_ON_ERROR);
$prefix=json_decode(file_get_contents(__DIR__.'/expected-prefix.json'),true,flags:JSON_THROW_ON_ERROR);
$assert(count($prefix)===86&&$observer['all_tables_empty']===true,'86-table empty prefix evidence');
SalonDemo\RecoveryContract::assertPrefix($observer['definitions'],$prefix);$assert(true,'Exact prefix fingerprints');
$parser=(new ParserFactory)->createForNewestSupportedVersion();$printer=new PhpParser\PrettyPrinter\Standard;
$withoutGuard=static function(string$code)use($parser,$printer):string{
 $ast=(new NodeTraverser(new class extends NodeVisitorAbstract {
  public function enterNode(Node$n){if($n instanceof Stmt\ClassMethod&&(string)$n->name==='guard')return NodeTraverser::REMOVE_NODE;return null;}
 }))->traverse($parser->parse($code));return $printer->prettyPrintFile($ast);
};
foreach($m['operations']as$op){
 foreach([$root,$clone]as$base)$assert(hash_file('sha256',$base.'/database/migrations/'.$op['source'])===$op['historical_source_sha256'],'Historical source unchanged '.$op['source']);
 $old=$root.'/docs/demo-04/prepared/'.$op['source'];$new=__DIR__.'/prepared/'.$op['source'];
 $assert(hash_file('sha256',$old)===$op['prepared_source_sha256'],'DEMO-04 source intact '.$op['source']);
 if($op['position']===82){
  $code=file_get_contents($new);$assert($withoutGuard(file_get_contents($old))===$withoutGuard($code),'Only bank private guard changed; all DDL unchanged');
  foreach(['salon_demo_202612','salon_demo_schema@127.0.0.1',"environment('demo')",'SchemaInstallGuard::assertTarget()',"'8.4.3'",'getConnections()']as$needle)$assert(str_contains($code,$needle),'Bank guard requires '.$needle);
  $assert(!str_contains($code,'salon_erp_test')&&!str_contains($code,'salon_erp_tester'),'No historical destination in recovery bank guard');
 }else $assert(hash_file('sha256',$new)===$op['prepared_source_sha256'],'Other pending source byte-identical '.$op['source']);
}
$available=array_merge(array_keys($prefix),array_values(array_diff($m['expected_final_tables'],array_keys($prefix))));
foreach($m['parent_tables']as$parent)$assert(in_array($parent,$available,true),'FK parent accounted for '.$parent);
$assert(str_contains($observer['definitions']['sale_details']['Create Table'],'`consumption_snapshot`')&&str_contains($observer['definitions']['stock_ledger_entries']['Create Table'],'`sale_detail_id`'),'H06 structural parents exist in confirmed prefix');
$profile=json_decode(file_get_contents($clone.'/docs/demo-04/installation-approval.json'),true,flags:JSON_THROW_ON_ERROR);
foreach(['database','server_uuid','datadir']as$key)$assert($m['target'][$key]===$profile[$key],'Exact previously observed target '.$key);
$bad=$observer['definitions'];$first=array_key_first($bad);$bad[$first]['Create Table'].=' changed';
$rejected=false;try{SalonDemo\RecoveryContract::assertPrefix($bad,$prefix);}catch(RuntimeException){$rejected=true;}$assert($rejected,'Changed prefix rejected despite same table count');
$rejected=false;try{SalonDemo\RecoveryContract::approved(__DIR__);}catch(RuntimeException){$rejected=true;}$assert($rejected,'Unstaged/unapproved package rejected before SQL');
$rejected=false;try{SalonDemo\SchemaInstallGuard::assertTarget();}catch(RuntimeException){$rejected=true;}$assert($rejected,'Unarmed PDO guard rejected');
foreach(['INSERT INTO users VALUES (1)','DROP TABLE sales','TRUNCATE sales','SELECT * FROM salon_erp.users','ALTER USER x ACCOUNT UNLOCK']as$sql){$rejected=false;try{SalonDemo\SchemaInstallGuard::assertSql($sql);}catch(RuntimeException){$rejected=true;}$assert($rejected,'Out-of-scope SQL rejected');}
foreach(array_keys($m['files'])as$file)if(str_ends_with($file,'.php')){$lines=[];$exit=0;exec(escapeshellarg(PHP_BINARY).' -n -l '.escapeshellarg(__DIR__.'/'.$file).' 2>&1',$lines,$exit);$assert($exit===0,'PHP syntax '.$file);}
$result=['passed'=>$n,'failed'=>0,'package_sha256'=>$m['logical_sha256'],'scope'=>'OFFLINE_HASHES_AST_GUARDS_AND_RECORDED_PREFIX','pending_positions'=>[82,83,84,85],'SQL_connections'=>0,'DDL_executed'=>0,'fresh_SQL_prefix_check'=>'REQUIRED_AT_EXECUTION','new_package_approval'=>'PENDING'];
file_put_contents(__DIR__.'/verification.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT)."\n";
