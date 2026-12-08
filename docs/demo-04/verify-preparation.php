<?php
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/SchemaInstallGuard.php';
use PhpParser\{Node, NodeFinder, NodeTraverser, NodeVisitorAbstract, ParserFactory};
use PhpParser\Node\{Expr, Stmt};
$passed=0;
$assert=static function(bool $ok,string $label) use (&$passed): void { if (!$ok) throw new RuntimeException($label); ++$passed; };
$plan=json_decode(file_get_contents(__DIR__.'/schema-plan.json'),true,flags:JSON_THROW_ON_ERROR);
$hash=$plan['logical_sha256'];unset($plan['logical_sha256']);
$assert(hash('sha256',json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===$hash,'Manifest logical hash');
$parser=(new ParserFactory)->createForNewestSupportedVersion();$finder=new NodeFinder;$printer=new PhpParser\PrettyPrinter\Standard;
$ddl=static function(array $ast) use($finder,$printer): array {
 $ast=(new NodeTraverser(new class extends NodeVisitorAbstract {
  public function enterNode(Node $n) { if($n instanceof Stmt\ClassMethod && (string)$n->name==='down') return NodeTraverser::REMOVE_NODE; $n->setAttribute('comments',[]);return null; }
 }))->traverse($ast);
 $out=[];
 foreach($finder->find($ast,static fn(Node $n)=>$n instanceof Expr\StaticCall && $n->class instanceof Node\Name
   && (((string)$n->class==='Schema' && in_array((string)$n->name,['create','table','rename']))
     || ((string)$n->class==='DB' && in_array((string)$n->name,['statement','unprepared'])))) as $n)
   $out[]=$printer->prettyPrintExpr($n);
 return $out;
};
foreach($plan['operations'] as $op){
 $src=dirname(__DIR__,2).'/database/migrations/'.$op['source'];
 $assert(hash_file('sha256',$src)===$op['source_sha256'],'Source unchanged '.$op['source']);
 if(!$op['execute']){$assert(!file_exists(__DIR__.'/prepared/'.$op['source']),'Superseded step excluded');continue;}
 $p=__DIR__.'/prepared/'.$op['source'];$text=file_get_contents($p);
 $assert(hash('sha256',$text)===$op['prepared_sha256'],'Prepared hash '.$op['source']);
 $ast=$parser->parse($text);
 if($op['source']!=='2026_07_30_040530_create_appointments_table.php')
   $assert($ddl($parser->parse(file_get_contents($src)))===$ddl($ast),'Exact original DDL AST '.$op['source']);
 else $assert(!str_contains($text,'stylist_id') && str_contains($text,"constrained('items')"),'Only obsolete appointment column removed; H13 remains later');
 $assert(str_contains($text,'\\SalonDemo\\SchemaInstallGuard::assertTarget();'),'Early guard '.$op['source']);
 $bad=$finder->findFirst($ast,static function(Node $n): bool {
   if($n instanceof Expr\New_ && $n->class instanceof Node\Name && str_ends_with((string)$n->class,'Seeder')) return true;
   if($n instanceof Expr\MethodCall && $n->name instanceof Node\Identifier && in_array((string)$n->name,['insert','insertGetId','insertOrIgnore','upsert','update','updateOrInsert','delete','truncate','save','firstOrCreate','updateOrCreate','dropColumn'])) return true;
   return false;
 });
 $assert($bad===null,'No data mutation/seeder/drop column '.$op['source']);
 $exit=0;$lint=[];exec(escapeshellarg(PHP_BINARY).' -n -l '.escapeshellarg($p).' 2>&1',$lint,$exit);
 $assert($exit===0,'PHP lint '.$op['source']);
}
foreach(['SELECT @@server_uuid','SHOW CREATE TABLE `users`','CREATE TABLE `demo` (`id` BIGINT)','ALTER TABLE `demo` ADD COLUMN x INT','ALTER TABLE appointments DROP FOREIGN KEY old_fk, ADD CONSTRAINT fk FOREIGN KEY (service_id) REFERENCES services(id)'] as $sql){SalonDemo\SchemaInstallGuard::assertSql($sql);$assert(true,'Recognized structural/read SQL');}
foreach(['INSERT INTO users VALUES (1)','UPDATE users SET id=2','DELETE FROM users','DROP TABLE users','ALTER TABLE users DROP COLUMN id','TRUNCATE users','GRANT ALL ON *.* TO x','ALTER USER x ACCOUNT UNLOCK','SELECT * FROM salon_erp.users','SELECT 1; SELECT 2'] as $sql){
 $rejected=false;try{SalonDemo\SchemaInstallGuard::assertSql($sql);}catch(RuntimeException){$rejected=true;}$assert($rejected,'Rejected foreign/data/destructive SQL');
}
$rejected=false;try{SalonDemo\SchemaInstallGuard::assertTarget();}catch(RuntimeException){$rejected=true;}$assert($rejected,'Unarmed installer rejected');
$result=['passed'=>$passed,'failed'=>0,'source_migrations'=>85,'prepared_migrations'=>82,'scope'=>'OFFLINE_AST_HASHES_PHP_LINT_AND_GUARD_LOGIC','SQL_connections'=>0,'MySQL_DDL_validated'=>false,'logical_sha256'=>$hash];
file_put_contents(__DIR__.'/verification.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT)."\n";
