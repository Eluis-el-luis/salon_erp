<?php
declare(strict_types=1);
$stage = 'bootstrap';
try {
    require __DIR__.'/bootstrap.php';
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $keys = array_keys($input); sort($keys);
    if ($keys !== ['observer', 'runtime']) { throw new RuntimeException('Runner accepts only restricted accounts'); }
    $stage = 'connection_identity';
    $runtime = LabIdentity::connect('lab_w01_runtime', $input['runtime']);
    $observer = LabIdentity::connect('lab_w01_observer', $input['observer']);
    unset($input);
    $runtimeIdentity = LabIdentity::verify($runtime, 'lab_w01_runtime');
    $observerIdentity = LabIdentity::verify($observer, 'lab_w01_observer');
    $tables = LabIdentity::tables($observer);
    $connection = labApplication($runtime);
    $checks = [];
    $assert = static function (bool $condition, string $name) use (&$checks): void {
        if (!$condition) { throw new RuntimeException('Assertion failed: '.$name); }
        $checks[] = $name;
    };
    $runtimeId = (int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $observerId = (int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($runtimeId !== $observerId, 'independent_connection_ids');
    $assert(!$runtime->inTransaction() && !$observer->inTransaction(), 'no_outer_transactions');
    $assert((int)$runtime->query('SELECT @@autocommit')->fetchColumn() === 1, 'runtime_autocommit');
    $assert((int)$observer->query('SELECT @@autocommit')->fetchColumn() === 1, 'observer_autocommit');

    $snapshot = static function () use ($observer): array {
        $result = [];
        foreach (LabIdentity::TABLES as $table) {
            $result[$table] = $observer->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        }
        return $result;
    };
    $baseline = $snapshot();
    foreach (['lotes', 'stock_ledger_entries', 'purchase_invoices', 'purchase_invoice_lines', 'asientos_contables'] as $table) {
        $assert($baseline[$table] === [], 'initially_empty_'.$table);
    }
    // Deterministic fixture identity per run. No deletes/resets; a fresh run gets a new label.
    $prior = $observer->query("SELECT COUNT(*) FROM items WHERE codigo LIKE 'LAB-W01-%'")->fetchColumn();
    $run = sprintf('LAB-W01-%04d', (int)$prior + 1);
    $valid = [
        'codigo' => $run.'-EMPTY', 'producto' => $run.' synthetic catalogue item',
        'type' => 'producto_interno', 'precio_c' => '125.00', 'precio_usd' => '0.00',
        'stock_min' => 0, 'is_fractionable' => true, 'unit_measure' => 'ml', 'total_volume' => '250.00',
    ];
    $controller = new \App\Http\Controllers\InventarioController;
    $queries = [];
    $connection->beforeExecuting(static function (string $query) use (&$queries): void {
        // Statement classes/table names only: never payloads, SQL bindings or credentials.
        if (preg_match('/^\s*(select|insert|update|delete)\b/i', $query, $match)) { $queries[] = strtolower($match[1]); }
    });
    $stage = 'positive_controller';
    $response = $controller->store(\Illuminate\Http\Request::create('/inventario', 'POST', $valid));
    $assert($response instanceof \Illuminate\Http\JsonResponse && $response->getStatusCode() === 200, 'real_json_success_response');
    $assert(!$runtime->inTransaction() && $connection->transactionLevel() === 0, 'positive_committed_no_outer_transaction');
    $stage = 'positive_observation';
    $select = $observer->prepare('SELECT * FROM items WHERE codigo = ?');
    $select->execute([$valid['codigo']]);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC);
    $assert(count($rows) === 1, 'observer_reads_exactly_one_persisted_item');
    $item = $rows[0];
    $assert($item['producto'] === $valid['producto'], 'persisted_name');
    $assert($item['type'] === 'producto_interno', 'persisted_type');
    $assert($item['precio_c'] === '125.00', 'persisted_price_decimal');
    $assert((int)$item['is_fractionable'] === 1 && $item['total_volume'] === '250.00', 'persisted_fractional_metadata_without_enabling_v2');
    $assert((int)$item['existencia_actual'] === 0, 'initial_quantity_zero');
    $assert($item['current_volume'] === '0.00', 'initial_open_volume_zero');
    $assert($item['costo_promedio'] === '0.000000', 'initial_cost_zero');
    $assert($item['deleted_at'] === null && $item['created_at'] !== null, 'persisted_active_timestamps');
    $positive = $snapshot();
    $assert(count($positive['items']) === count($baseline['items']) + 1, 'one_item_added');
    foreach (LabIdentity::TABLES as $table) {
        if ($table !== 'items') { $assert($positive[$table] === $baseline[$table], 'no_positive_side_effect_'.$table); }
    }
    $assert(count(array_filter($queries, static fn ($op) => $op === 'insert')) === 1, 'one_real_laravel_insert');
    $positiveQueries = $queries;

    $stage = 'negative_controller';
    $negativeResults = [];
    foreach ([['existencia_actual', 7], ['current_volume', '12.50'], ['existencia_actual', 0], ['current_volume', null]] as $index => [$field, $value]) {
        $stage = 'negative_case_'.($index + 1);
        $attempt = $valid;
        $attempt['codigo'] = $run.'-REJECT-'.($index + 1);
        $attempt[$field] = $value;
        $queries = [];
        $rejected = false;
        try { $controller->store(\Illuminate\Http\Request::create('/inventario', 'POST', $attempt)); }
        catch (\Illuminate\Validation\ValidationException $e) {
            $rejected = isset($e->errors()[$field]);
            $assert($e->status === 422, 'validation_status_422_'.($index + 1));
        }
        $assert($rejected, 'forbidden_initial_stock_rejected_'.($index + 1));
        $assert(!array_intersect($queries, ['insert', 'update', 'delete']), 'no_negative_write_statement_'.($index + 1));
        $assert($snapshot() === $positive, 'observer_identical_all_tables_after_rejection_'.($index + 1));
        $assert(!$runtime->inTransaction() && $connection->transactionLevel() === 0, 'no_transaction_left_after_rejection_'.($index + 1));
        $negativeResults[] = ['field' => $field, 'value' => $value, 'result' => 'ValidationException', 'status' => 422, 'observer_all_tables_unchanged' => true];
    }
    $stage = 'final_identity';
    LabIdentity::verify($runtime, 'lab_w01_runtime');
    LabIdentity::verify($observer, 'lab_w01_observer');
    $result = [
        'status' => 'passed', 'run' => $run, 'framework' => \Illuminate\Foundation\Application::VERSION,
        'positive_cases' => 1, 'negative_cases' => count($negativeResults), 'assertions' => count($checks), 'checks' => $checks,
        'runtime' => $runtimeIdentity, 'observer' => $observerIdentity,
        'connection_ids' => ['runtime' => $runtimeId, 'observer' => $observerId],
        'observed_item' => $item, 'negative_results' => $negativeResults,
        'tables' => $tables, 'positive_statement_classes' => $positiveQueries,
        'side_effect_counts' => array_map('count', array_diff_key($positive, ['items' => true])),
        'coverage' => 'Real controller + Request validation + Eloquent + MySQL InnoDB; no HTTP kernel/middleware/session; H03/H06 closed',
    ];
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['status' => 'failed', 'stage' => $stage, 'code' => (int)$e->getCode()]);
    exit(1);
}
