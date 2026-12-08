<?php
/** Offline only: parse source, never require a migration or bootstrap Laravel/PDO. */
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';
use PhpParser\{Node, NodeFinder, NodeTraverser, NodeVisitorAbstract, ParserFactory};
use PhpParser\Node\{Expr, Stmt, Scalar};

$root = dirname(__DIR__, 2);
$out = __DIR__.'/prepared';
if (file_exists($out)) { throw new RuntimeException('Existing preparation: do not overwrite.'); }
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$printer = new PhpParser\PrettyPrinter\Standard;
$finder = new NodeFinder;
$baseline = json_decode(file_get_contents($root.'/docs/demo-03/schema-inventory.json'), true, flags: JSON_THROW_ON_ERROR);
$sources = glob($root.'/database/migrations/*.php'); sort($sources, SORT_STRING);
if (count($sources) !== 85) { throw new RuntimeException('Source set changed.'); }
$sourceHashes = array_column($baseline['migration_operations'], 'sha256', 'file');
$skip = [
 '2026_07_29_032133_create_sales_table.php' => 'Superseded by final sales CREATE in 2026_07_31_061430; no intermediate table.',
 '2026_07_29_032141_create_sale_details_table.php' => 'Superseded by final sale_details CREATE in 2026_07_31_061430; no intermediate table.',
 '2026_08_06_002355_remove_stylist_id_from_appointments_table.php' => 'Obsolete column omitted at initial CREATE; no DROP COLUMN.',
];
$all = []; $changes = []; $payload = []; $originalTables = []; $preparedTables = [];
$tables = static function (array $ast) use ($finder): array {
 $names = [];
 foreach ($finder->findInstanceOf($ast, Expr\StaticCall::class) as $call) {
  if ($call->class instanceof Node\Name && $call->class->toString() === 'Schema'
      && $call->name instanceof Node\Identifier && $call->name->toString() === 'create'
      && ($call->args[0]->value ?? null) instanceof Scalar\String_) { $names[] = $call->args[0]->value->value; }
 }
 return $names;
};
foreach ($sources as $position => $path) {
 $name = basename($path); $hash = hash_file('sha256', $path);
 if (($sourceHashes[$name] ?? null) !== $hash) { throw new RuntimeException('Changed source: '.$name); }
 $ast = $parser->parse(file_get_contents($path));
 // down() is excluded from all comparisons and from prepared installation.
 $removeDown = new NodeTraverser(new class extends NodeVisitorAbstract {
  public function enterNode(Node $n) { if ($n instanceof Stmt\ClassMethod && $n->name->toString() === 'down') return NodeTraverser::REMOVE_NODE; return null; }
 });
 $ast = $removeDown->traverse($ast);
 $originalTables = array_merge($originalTables, $tables($ast));
 $row = ['position' => $position + 1, 'source' => $name, 'source_sha256' => $hash];
 if (isset($skip[$name])) { $all[] = $row + ['execute' => false, 'reason' => $skip[$name]]; continue; }
 $visitor = new class($name, $changes, $printer) extends NodeVisitorAbstract {
  private array $changes;
  public function __construct(private string $file, array &$changes, private $printer) { $this->changes =& $changes; }
  private function drop(Stmt $n, string $reason): int {
   $this->changes[] = ['file' => $this->file, 'line' => $n->getStartLine(), 'reason' => $reason,
     'removed_sha256' => hash('sha256', $this->printer->prettyPrint([$n]))];
   return NodeTraverser::REMOVE_NODE;
  }
  private function has(Node $n, callable $predicate): bool { return (new NodeFinder)->findFirst([$n], $predicate) !== null; }
  public function enterNode(Node $n) {
   if (!$n instanceof Stmt || $n instanceof Stmt\Class_ || $n instanceof Stmt\ClassMethod || $n instanceof Stmt\Return_) return null;
   if ($this->file === '2026_07_31_061430_fix_sales_and_details_schema.php' && $n instanceof Stmt\Expression
       && $n->expr instanceof Expr\StaticCall && (string)$n->expr->class === 'Schema'
       && (string)$n->expr->name === 'dropIfExists') return $this->drop($n, 'No intermediate sales tables are created; omit historical DROP.');
   if ($this->file === '2026_07_30_040530_create_appointments_table.php' && $n instanceof Stmt\Expression
       && $n->expr instanceof Expr\MethodCall
       && $this->has($n, fn(Node $x) => $x instanceof Expr\MethodCall && (string)$x->name === 'foreignId'
         && ($x->args[0]->value ?? null) instanceof Scalar\String_ && $x->args[0]->value->value === 'stylist_id'))
      return $this->drop($n, 'Omit obsolete appointment stylist column at creation; final pivot is preserved.');
   $schemaWrite = $this->has($n, fn(Node $x) => $x instanceof Expr\StaticCall && $x->class instanceof Node\Name
      && (string)$x->class === 'Schema' && in_array((string)$x->name, ['create','table','rename','drop','dropIfExists']));
   $rawDdl = $this->has($n, fn(Node $x) => $x instanceof Expr\StaticCall && $x->class instanceof Node\Name
      && (string)$x->class === 'DB' && in_array((string)$x->name, ['statement','unprepared']));
   $mutator = $this->has($n, function(Node $x): bool {
    if ($x instanceof Expr\MethodCall && $x->name instanceof Node\Identifier
        && in_array((string)$x->name, ['insert','insertGetId','insertOrIgnore','upsert','update','updateOrInsert','delete','truncate','save','firstOrCreate','updateOrCreate'])) return true;
    if ($x instanceof Expr\StaticCall && $x->name instanceof Node\Identifier
        && in_array((string)$x->name, ['insert','update','delete','create','firstOrCreate','updateOrCreate']) && (string)$x->class !== 'Schema') return true;
    return $x instanceof Expr\New_ && $x->class instanceof Node\Name && str_ends_with((string)$x->class, 'Seeder');
   });
   // Remove complete data-only blocks, preserving all schema callbacks and structural guards.
   if ($mutator && !$schemaWrite && !$rawDdl && !$this->has($n, fn(Node $x) => $x instanceof Expr\Throw_ || $x instanceof Stmt\Throw_))
      return $this->drop($n, 'Data migration/backfill/seeder excluded from schema-only preparation.');
   return null;
  }
  public function leaveNode(Node $n) {
   if ($n instanceof Stmt\ClassMethod && $n->name->toString() === 'up') {
    array_unshift($n->stmts, new Stmt\Expression(new Expr\StaticCall(new Node\Name\FullyQualified('SalonDemo\\SchemaInstallGuard'), 'assertTarget')));
   }
   return null;
  }
 };
 $derived = (new NodeTraverser($visitor))->traverse($ast);
 // A prepared file cannot be used as an automatic destructive rollback.
 $code = $printer->prettyPrintFile($derived)."\n";
 $parser->parse($code); // Syntax only. No execution of returned migration classes.
 if (preg_match('/Schema::drop(?:IfExists)?\(/', $code) || str_contains($code, '->dropColumn(')) {
    throw new RuntimeException('Unresolved destructive operation: '.$name);
 }
 $preparedTables = array_merge($preparedTables, $tables($derived));
 $payload[$name] = $code;
 $all[] = $row + ['execute' => true, 'prepared_sha256' => hash('sha256', $code)];
}
$a = array_values(array_unique($originalTables)); $b = array_values(array_unique($preparedTables)); sort($a); sort($b);
if ($a !== $b) { throw new RuntimeException('Table coverage changed: '.json_encode(array_diff($a, $b))); }
// Store only after the entire offline transformation succeeds.
mkdir($out, 0777, true);
foreach ($payload as $name => $code) { file_put_contents($out.'/'.$name, $code); }
$manifest = ['protocol' => 'SALON_DEMO_FULL_SCHEMA_PREPARATION_V1', 'database' => 'salon_demo_202612',
 'source_migrations' => 85, 'prepared_migrations' => count($payload), 'source_table_names' => $a,
 'final_table_count_not_certified' => true, 'SQL_executed' => false, 'seeders_authorized' => false,
 'execution_authorized' => false, 'requires_target_guard_and_fresh_SQL_preflight' => true,
 'operations' => $all, 'removed_blocks' => $changes];
$manifest['logical_sha256'] = hash('sha256', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
file_put_contents(__DIR__.'/schema-plan.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
echo json_encode(['source_files' => 85, 'prepared_files' => count($payload), 'table_names_preserved' => count($a),
 'removed_blocks' => count($changes), 'logical_sha256' => $manifest['logical_sha256'], 'SQL_executed' => false], JSON_PRETTY_PRINT)."\n";
