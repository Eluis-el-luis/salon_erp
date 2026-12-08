<?php
/** Independent PDO observer: SELECT/SHOW only, no Laravel application bootstrap. */
declare(strict_types=1);
ini_set('zend.exception_ignore_args','1');ini_set('display_errors','0');
$root='E:/laragon/www/salon-demo-202612';$out=$root.'/storage/app/private/demo05-r1-schema-observer.json';
if(file_exists($out))throw new RuntimeException('Observer evidence exists; preserve instead of repeating.');
$checks=[];$assert=static function(bool $ok,string $label)use(&$checks):void{$checks[$label]=$ok;if(!$ok)throw new RuntimeException($label);};
require __DIR__.'/RecoveryContract.php';
\SalonDemo\RecoveryContract::approved(__DIR__);
$connection=null;$pdo=null;$stage='MARKER';
try{
 require $root.'/vendor/autoload.php';require __DIR__.'/SchemaInstallGuard.php';
 $plan=json_decode(file_get_contents($root.'/docs/demo-04/schema-plan.json'),true,flags:JSON_THROW_ON_ERROR);
 $marker=$root.'/storage/app/private/demo-schema-recovery-r1.jsonl';$events=[];$confirmed=[];$recorded=[];
 $handle=fopen($marker,'r');while(($line=fgets($handle))!==false){$event=json_decode($line,true,flags:JSON_THROW_ON_ERROR);$events[]=$event;if(($event['state']??'')==='CONFIRMED'){$confirmed[]=$event['position'];$recorded=$event['definitions'];}}fclose($handle);
 $finished=($events[array_key_last($events)]['state']??'')==='DDL_SEQUENCE_COMPLETED';
 $values=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.schema'));
 $profile=json_decode(file_get_contents($root.'/docs/demo-04/installation-approval.json'),true,flags:JSON_THROW_ON_ERROR);
 $stage='CONNECT';$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=salon_demo_202612;charset=utf8mb4','salon_demo_schema',$values['DB_PASSWORD'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_TIMEOUT=>5]);unset($values);
 $connection=new Illuminate\Database\MySqlConnection($pdo,'salon_demo_202612','',['driver'=>'mysql','host'=>'127.0.0.1','port'=>3306,'username'=>'salon_demo_schema']);
 SalonDemo\SchemaInstallGuard::arm($connection,$profile);SalonDemo\SchemaInstallGuard::assertTarget();$stage='METADATA';
 $tables=$connection->select("SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_202612' ORDER BY TABLE_NAME");
 $columns=$connection->select("SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='salon_demo_202612' ORDER BY TABLE_NAME,ORDINAL_POSITION");
 $indexes=$connection->select("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='salon_demo_202612' ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX");
 $constraints=$connection->select("SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='salon_demo_202612' ORDER BY TABLE_NAME,CONSTRAINT_NAME");
 $foreign=$connection->select("SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA='salon_demo_202612' ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION");
 $checkClauses=$connection->select("SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA='salon_demo_202612' AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME");
 $definitions=[];$rowCounts=[];$columnMap=[];$indexGroups=[];
 foreach($columns as$c)$columnMap[$c->TABLE_NAME][$c->COLUMN_NAME]=$c;
 foreach($indexes as$i)$indexGroups[$i->TABLE_NAME][$i->INDEX_NAME][]=$i;
 foreach($tables as$t){
  $name=$t->TABLE_NAME;$assert((bool)preg_match('/^[a-zA-Z0-9_]+$/D',$name),'safe identifier '.$name);
  $definitions[$name]=(array)$connection->selectOne('SHOW CREATE TABLE `'.$name.'`');
  $rowCounts[$name]=(int)$connection->selectOne('SELECT COUNT(*) AS n FROM `'.$name.'`')->n;
  $assert($rowCounts[$name]===0,'empty '.$name);$assert($t->ENGINE==='InnoDB'&&$t->TABLE_TYPE==='BASE TABLE','InnoDB base table '.$name);
  $ddl=$definitions[$name]['Create Table'];
  if($finished)$assert(isset($recorded[$name])&&$recorded[$name]===$definitions[$name],'fresh definition equals persisted step result '.$name);
  preg_match_all('/^\s*`([^`]+)`\s+([^\n]+)/m',$ddl,$declarations,PREG_SET_ORDER);
  $assert(count($declarations)===count($columnMap[$name]??[]),'all columns represented '.$name);
  foreach($declarations as$offset=>$decl){$c=$columnMap[$name][$decl[1]]??null;
   $assert($c!==null&&(int)$c->ORDINAL_POSITION===$offset+1&&stripos($decl[2],$c->COLUMN_TYPE)===0,'column order/type '.$name.'.'.$decl[1]);
  }
  foreach($indexGroups[$name]??[]as$indexName=>$parts){
   $assert($indexName==='PRIMARY'?str_contains($ddl,'PRIMARY KEY ('):str_contains($ddl,'KEY `'.$indexName.'` ('),'index persisted '.$name.'.'.$indexName);
   foreach($parts as$offset=>$part)$assert((int)$part->SEQ_IN_INDEX===$offset+1,'index sequence '.$name.'.'.$indexName.'.'.$offset);
  }
 }
 foreach($foreign as$f){
  $assert($f->REFERENCED_TABLE_SCHEMA==='salon_demo_202612','FK same schema '.$f->CONSTRAINT_NAME.'.'.$f->ORDINAL_POSITION);
  $child=$columnMap[$f->TABLE_NAME][$f->COLUMN_NAME]??null;$parent=$columnMap[$f->REFERENCED_TABLE_NAME][$f->REFERENCED_COLUMN_NAME]??null;
  $assert($child!==null&&$parent!==null&&str_contains($definitions[$f->TABLE_NAME]['Create Table'],'CONSTRAINT `'.$f->CONSTRAINT_NAME.'` FOREIGN KEY'),'FK identities '.$f->CONSTRAINT_NAME.'.'.$f->ORDINAL_POSITION);
  if(preg_match('/^(?:bigint|int|smallint|mediumint|tinyint)\b/',$child->COLUMN_TYPE))$assert($child->COLUMN_TYPE===$parent->COLUMN_TYPE,'FK integer type '.$f->CONSTRAINT_NAME.'.'.$f->ORDINAL_POSITION);
 }
 foreach($checkClauses as$c)$assert($c->ENFORCED==='YES'&&str_contains($definitions[$c->TABLE_NAME]['Create Table'],'CONSTRAINT `'.$c->CONSTRAINT_NAME.'` CHECK'),'CHECK enforced '.$c->CONSTRAINT_NAME);
 $expected=$plan['source_table_names'];$actual=array_keys($definitions);sort($expected);sort($actual);
 if($finished){$assert(count($confirmed)===4&&count(array_unique($confirmed))===4,'all four recovery steps confirmed');$assert($expected===$actual,'complete source table set and no unexpected objects');}
 $counts=array_count_values(array_map(static fn($c)=>$c->CONSTRAINT_TYPE,$constraints));
 $assert(!$pdo->inTransaction()&&$connection->transactionLevel()===0,'zero observer transactions');
 $connection->disconnect();$pdo=null;
 $result=['utc'=>gmdate('c'),'status'=>$finished?'PASS':'PARTIAL_OBSERVATION','confirmed_steps'=>count($confirmed),'table_count'=>count($tables),'column_count'=>count($columns),'index_count'=>array_sum(array_map('count',$indexGroups)),'constraints'=>$counts,'FK_referencing_columns'=>count($foreign),'generated_columns'=>array_values(array_map(static fn($c)=>['table'=>$c->TABLE_NAME,'column'=>$c->COLUMN_NAME,'expression'=>$c->GENERATION_EXPRESSION],array_filter($columns,static fn($c)=>$c->GENERATION_EXPRESSION!==''&&$c->GENERATION_EXPRESSION!==null))),'passed_checks'=>count($checks),'failed_checks'=>0,'all_tables_empty'=>true,'SQL_writes'=>0,'transactions_final'=>0,'definitions'=>$definitions,'columns'=>$columns,'indexes'=>$indexes,'foreign_keys'=>$foreign,'check_clauses'=>$checkClauses,'row_counts'=>$rowCounts,'validation_limit'=>'Comparison uses approved source/step hashes and installer SHOW CREATE results versus fresh observer metadata. It is not a separate previously certified final-schema fixture.'];
 file_put_contents($out,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
 foreach(['definitions','columns','indexes','foreign_keys','check_clauses','row_counts']as$key)unset($result[$key]);echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable$error){
 if($connection)$connection->disconnect();$pdo=null;
 $result=['utc'=>gmdate('c'),'status'=>'STOP','stage'=>$stage,'passed_checks'=>count(array_filter($checks)),'failed_labels'=>array_keys(array_filter($checks,static fn($v)=>!$v)),'error_class'=>get_class($error),'SQLSTATE'=>$error instanceof PDOException?($error->errorInfo[0]??(string)$error->getCode()):null,'driver_code'=>$error instanceof PDOException?($error->errorInfo[1]??null):null,'SQL_writes'=>0];
 file_put_contents($out,json_encode($result,JSON_PRETTY_PRINT)."\n");echo json_encode($result,JSON_PRETTY_PRINT)."\n";exit(1);
}
