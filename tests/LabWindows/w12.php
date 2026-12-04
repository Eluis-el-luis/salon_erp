<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w12.php';

use App\Support\InventoryDecimal as D;

$phase = 'input'; $stage = 'input'; $checks = []; $runtime = null; $observer = null; $connection = null; $pinInstalled = false;
$check = static function (bool $ok, string $name) use (&$checks): void {
    $checks[] = ['name' => $name, 'passed' => $ok];
    if (! $ok) throw new RuntimeException('Assertion failed: '.$name);
};
$snapshot = static fn (PDO $db): array => LabW11::snapshot($db);
$free = static function () use (&$runtime, &$observer, &$connection): bool {
    return ! $runtime->inTransaction() && ! $observer->inTransaction() && ($connection === null || $connection->transactionLevel() === 0);
};

try {
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $phase = $input['phase'];
    if (! in_array($phase, ['preflight', 'prepare', 'verify'], true)) throw new RuntimeException('Phase rejected');
    $stage = 'identity';
    $hashes = LabW12::hashes(); $baseline = LabW12::baseline();
    $runtime = LabIdentity::connect('lab_w01_runtime', $input['runtime']);
    $observer = LabIdentity::connect('lab_w01_observer', $input['observer']); unset($input);
    $tables = LabIdentity::tables($observer, LabW11::tables());
    $writerId = (int) $runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $observerId = (int) $observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $check($writerId !== $observerId, $phase.'.independent_writer_and_observer');
    $check(count($tables) === 40, $phase.'.forty_expected_InnoDB_tables');
    $check(LabW12::historical($observer), $phase.'.W01_W11_original_rows_preserved');
    $fk = (int) $observer->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    $check($fk === 61, $phase.'.sixty_one_foreign_keys');
    $connections = ['writer' => $writerId, 'observer' => $observerId];
    $result = ['phase' => $phase, 'run' => LabW12::RUN, 'connections' => $connections, 'table_count' => count($tables), 'foreign_keys' => $fk];

    if ($phase === 'preflight') {
        $stage = 'preflight';
        $check(! file_exists(LabIdentity::ROOT.'/evidence/w12-preflight.json') && ! file_exists(LabIdentity::ROOT.'/evidence/w12-prepare-started.json'), 'preflight.new_run_only');
        $check($snapshot($observer) === $baseline, 'preflight.full_W11_final_snapshot_preserved');
        $check(! isset(array_column($baseline['users'], null, 'id')[12001]) && ! isset(array_column($baseline['users'], null, 'id')[12002]), 'preflight.new_actor_ids_available');
        $check((int) $observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn() === 0, 'preflight.no_existing_PIN');
        $check($free(), 'preflight.no_outer_transaction');
        $columns = $observer->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='salon_lab_core' ORDER BY TABLE_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
        $result += ['status' => 'passed', 'runtime' => LabIdentity::verify($runtime, 'lab_w01_runtime'), 'observer' => LabIdentity::verify($observer, 'lab_w01_observer'),
            'tables' => $tables, 'schema_columns' => $columns, 'artifact_hashes' => $hashes, 'historical_unchanged' => true, 'DDL_required' => false,
            'f1a_sha256' => LabW12::F1A_HASH, 'transaction_isolation' => $observer->query('SELECT @@transaction_isolation')->fetchColumn(),
            'expectations' => ['before_attempt' => ['units' => 8, 'ledger_cents' => 31000, 'inventory_GL_cents' => 31000, 'average' => '38.750000'],
                'applied_attempt' => 'domain_rejection_and_identical_business_snapshot', 'held_attempt' => 'only_documentary_annulment', 'W11_difference_cents_unchanged' => 3750]];
    } else {
        $preflight = LabW12::load('w12-preflight.json');
        $check($hashes === $preflight['artifact_hashes'], $phase.'.prior_artifact_and_functional_hashes_identical');
        if ($phase === 'prepare') {
            $stage = 'prepare_baseline';
            $check($snapshot($observer) === $baseline, 'prepare.full_preflight_baseline_identical');
            $check(! file_exists(LabIdentity::ROOT.'/evidence/w12-prepare.json'), 'prepare.no_existing_preparation');
            LabW12::save('w12-prepare-started.json', ['run' => LabW12::RUN, 'connections' => $connections]);
            $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (12001,'alvaro',1),(12002,'recepcion',1)");
            [$connection, $session] = labW12Application($runtime);
            foreach ([12001, 12002] as $actor) \App\Models\SesionCaja::create(['user_id' => $actor, 'fecha_apertura' => '2027-01-05 12:00:00', 'monto_apertura' => '0.00', 'estado' => 'abierta']);
            $provider = \App\Models\Proveedor::create(['name' => LabW12::RUN.' synthetic supplier', 'notes' => LabW12::RUN, 'credit_days' => 30, 'is_active' => true]);
            $stage = 'new_article';
            app(\App\Http\Controllers\InventarioController::class)->store(\Illuminate\Http\Request::create('/inventario', 'POST', [
                'codigo' => LabW12::RUN, 'producto' => LabW12::RUN.' nonfractional product', 'type' => 'producto_venta', 'precio_c' => '100.00',
                'stock_min' => 0, 'is_fractionable' => false, 'unit_measure' => 'unidad', 'total_volume' => '0.00', 'provider_id' => $provider->id,
            ]));
            $q = $observer->prepare('SELECT * FROM items WHERE codigo=?'); $q->execute([LabW12::RUN]); $empty = $q->fetch(PDO::FETCH_ASSOC);
            $check($empty !== false && (int) $empty['existencia_actual'] === 0 && $empty['current_volume'] === '0.00', 'prepare.real_article_initially_empty');
            $item = (int) $empty['id'];
            $purchase = static function (string $label, string $date, string $cost) use ($provider, $item) {
                return app(\App\Services\CompraService::class)->registrarFactura([
                    'provider_id' => $provider->id, 'condicion_pago' => 'credito', 'numero_documento' => LabW12::RUN.'-'.$label,
                    'fecha_factura' => $date, 'requiere_aprobacion' => false, 'descuento' => 0, 'gastos_envio' => 0, 'notas' => LabW12::RUN,
                    'articulos' => [['id' => $item, 'cantidad' => 5, 'costo' => $cost, 'impuesto_porcentaje' => 0, 'lote' => LabW12::RUN.'-'.$label, 'fecha_vencimiento' => '2028-01-31']],
                ], 12001);
            };
            $stage = 'initial_real_purchase'; $initial = $purchase('INITIAL', '2027-01-05', '20.000000');
            $check((int) LabW11::row($observer, 'items', $item)['existencia_actual'] === 5, 'prepare.initial_purchase_persisted');
            $stage = 'paid_real_sale'; \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-05 13:00:00', 'America/Managua'));
            $response = app(\App\Http\Controllers\VentaController::class)->store(labW12SaleRequest($item, false)); $body = $response->getData(true);
            $check($response->getStatusCode() === 201 && isset($body['sale_id']) && ! isset($body['pendiente_aprobacion']), 'prepare.real_paid_sale_created');
            $paid = (int) $body['sale_id'];
            $check(LabW11::row($observer, 'sales', $paid)['status'] === 'pagada' && (int) LabW11::row($observer, 'items', $item)['existencia_actual'] === 3, 'prepare.sale_consumed_two_units');
            $stage = 'later_real_purchase'; \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-06 12:00:00', 'America/Managua'));
            $later = $purchase('LATER', '2027-01-06', '50.000000');
            $beforeHeld = $snapshot($observer);
            $stage = 'real_held_sale'; labW12Actor($runtime, 12002);
            $response = app(\App\Http\Controllers\VentaController::class)->store(labW12SaleRequest($item, true)); $body = $response->getData(true);
            $check($response->getStatusCode() === 201 && ($body['pendiente_aprobacion'] ?? false) === true, 'prepare.real_sale_retained');
            $held = (int) $body['sale_id']; $prepared = $snapshot($observer); $stock = LabW11::row($observer, 'items', $item);
            $check(LabW11::row($observer, 'sales', $held)['status'] === 'pendiente_aprobacion', 'prepare.held_document_status');
            foreach (['items', 'lotes', 'stock_ledger_entries', 'pagos', 'asientos_contables', 'detalle_asientos', 'comisiones_generadas'] as $table) $check($prepared[$table] === $beforeHeld[$table], 'prepare.held_no_effects_'.$table);
            $ledger = LabW11::rows($prepared, 'stock_ledger_entries', 'item_id', $item); $lots = LabW11::rows($prepared, 'lotes', 'item_id', $item);
            $check(count($ledger) === 3 && array_column($ledger, 'valor') === ['100.00', '-40.00', '250.00'], 'prepare.real_purchase_sale_purchase_values');
            $check((int) $stock['existencia_actual'] === 8 && $stock['costo_promedio'] === '38.750000' && $ledger[2]['saldo_valor'] === '310.00', 'prepare.eight_units_310_value_average_38_75');
            $check(array_column($lots, 'cantidad_disponible') === ['3.0000', '5.0000'], 'prepare.lot_availability_three_and_five');
            $journals = array_values(array_filter($prepared['asientos_contables'], static fn ($r) => (int) $r['referencia_id'] === $paid && in_array($r['modulo_origen'], ['ventas', 'inventario'], true) && ! str_starts_with($r['numero_asiento'], 'REV-')));
            $journalIds = array_merge([(int) $initial->asiento_contable_id, (int) $later->asiento_contable_id], array_map(static fn ($r) => (int) $r['id'], $journals));
            $check(count($journals) === 2 && LabW11::inventoryGL($observer, $journalIds) === 31000, 'prepare.attributed_inventory_GL_310');
            $check($free(), 'prepare.no_open_transactions');
            $check(LabW12::historical($observer), 'prepare.all_previous_rows_unchanged');
            $check((int) $observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn() === 0, 'prepare.no_PIN_persisted');
            $result += ['status' => 'prepared', 'provider' => $provider->id, 'item' => $item, 'paid_sale' => $paid, 'held_sale' => $held,
                'supervisor' => 12001, 'cashier' => 12002, 'initial_invoice' => $initial->id, 'later_invoice' => $later->id,
                'empty_article' => $empty, 'item_before_attempt' => $stock, 'lots_before_attempt' => $lots, 'ledger_before_attempt' => $ledger,
                'original_journal_ids' => $journalIds, 'prepared_snapshot' => $prepared, 'historical_unchanged' => true, 'DDL_executed' => false];
        } else {
            $stage = 'verification_baseline'; $prepared = LabW12::load('w12-prepare.json');
            $check($snapshot($observer) === $prepared['prepared_snapshot'], 'verify.prepared_business_snapshot_identical');
            $check(! file_exists(LabIdentity::ROOT.'/evidence/w12-result.json'), 'verify.no_prior_result');
            LabW12::save('w12-verify-started.json', ['run' => LabW12::RUN, 'connections' => $connections]);
            [$connection, $session, $logger] = labW12Application($runtime);
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-06 18:00:00', 'America/Managua'));
            $check(array_keys(config('database.connections')) === ['lab'] && $connection->getPdo() === $runtime && $connection->getReadPdo() === $runtime, 'verify.one_fixed_laravel_PDO');
            $blocked = false; try { app('db')->connection('mysql'); } catch (RuntimeException) { $blocked = true; }
            $check($blocked, 'verify.alternative_connection_rejected');
            $check(! \App\Services\CapturaConsumoService::activa() && config('salon.shared_services.enabled') === false && config('salon.shared_services.sql_verified') === false, 'verify.H03_H04B_H06_closed');
            $active = null; $traces = []; $beforeCommit = null; $heldBefore = null;
            $connection->beforeExecuting(static function ($sql, $bindings, $db) use (&$active, &$traces): void {
                if ($active !== null) $traces[$active]['attempts'][] = ['sql' => $sql, 'level' => $db->transactionLevel(), 'PDO_in_transaction' => $db->getPdo()->inTransaction()];
            });
            $connection->listen(static function ($event) use (&$active, &$traces): void {
                if ($active !== null) $traces[$active]['executed'][] = ['sql' => $event->sql, 'level' => $event->connection->transactionLevel(), 'PDO_in_transaction' => $event->connection->getPdo()->inTransaction(), 'milliseconds' => $event->time];
            });
            foreach ([\Illuminate\Database\Events\TransactionBeginning::class => 'begin', \Illuminate\Database\Events\TransactionCommitted::class => 'commit', \Illuminate\Database\Events\TransactionRolledBack::class => 'rollback'] as $event => $name) {
                $connection->getEventDispatcher()->listen($event, static function ($e) use (&$active, &$traces, $name): void {
                    if ($active !== null) $traces[$active]['transactions'][] = ['event' => $name, 'level' => $e->connection->transactionLevel(), 'PDO_in_transaction' => $e->connection->getPdo()->inTransaction(), 'utc' => LabW03::clock()];
                });
            }
            $connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class, static function () use (&$active, &$beforeCommit, &$heldBefore, $runtime, $observer, $prepared, $snapshot): void {
                if ($active === 'held') $beforeCommit = ['writer_sale' => LabW11::row($runtime, 'sales', (int) $prepared['held_sale']),
                    'observer_sale' => LabW11::row($observer, 'sales', (int) $prepared['held_sale']), 'observer_snapshot_unchanged' => $snapshot($observer) === $heldBefore,
                    'writer_in_transaction' => $runtime->inTransaction(), 'observer_in_transaction' => $observer->inTransaction()];
            });
            $start = static function (string $label) use (&$active, &$traces, $session, $logger): void {
                $active = $label; $traces[$label] = ['attempts' => [], 'executed' => [], 'transactions' => []]; $session->forget(['success', 'error', 'errors']); $logger->clear();
            };
            $writes = static fn (array $trace): array => array_values(array_filter($trace['attempts'], static fn ($q) => preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $q['sql']) === 1));
            $authEvidence = static function () use ($logger): array {
                $r = [];
                foreach ($logger->getRecords() as $record) if ($record->message === 'Acción crítica autorizada con PIN de supervisor') $r[] = array_intersect_key($record->context, array_flip(['usuario_accion', 'rol_usuario_accion', 'autorizado_por', 'rol_autorizador', 'modo', 'ruta']));
                return $r;
            };
            $privatePin = (string) random_int(100000, 999999);
            $q = $runtime->prepare('UPDATE users SET pin_seguridad=? WHERE id=12001 AND role=?'); $q->execute([\Illuminate\Support\Facades\Hash::make($privatePin), 'alvaro']); $pinInstalled = true;
            $check($observer->query('SELECT id FROM users WHERE pin_seguridad IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === [12001], 'verify.only_new_supervisor_has_ephemeral_PIN');
            $request = static fn (int $sale, string $pin) => \Illuminate\Http\Request::create('/ventas/'.$sale.'/anular', 'POST', ['motivo' => LabW12::RUN.' documented synthetic test', 'pin_supervisor' => $pin], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $paid = (int) $prepared['paid_sale']; $held = (int) $prepared['held_sale']; $cases = [];

            $stage = 'applied_rejection'; $before = $snapshot($observer); $start('applied');
            $response = app(\App\Http\Controllers\VentaController::class)->anular($request($paid, $privatePin), $paid); $active = null;
            $after = $snapshot($observer); $auth = $authEvidence();
            $check($response->getStatusCode() === 302 && $session->get('success') === null && str_contains((string) $session->get('error'), 'mecanismo heredado no acredita'), 'verify.applied_real_controller_domain_rejection');
            $check(count($auth) === 1 && $auth[0]['autorizado_por'] === 12001 && $auth[0]['modo'] === 'solo_supervisor', 'verify.applied_real_supervisor_PIN_authorized');
            $check(array_column($traces['applied']['transactions'], 'event') === ['begin', 'rollback'], 'verify.applied_real_begin_and_rollback');
            foreach (['sales', 'items'] as $table) $check(count(array_filter($traces['applied']['executed'], static fn ($q) => str_contains($q['sql'], 'from `'.$table.'`') && str_contains($q['sql'], 'for update') && $q['level'] === 1 && $q['PDO_in_transaction'])) > 0, 'verify.applied_real_locking_read_'.$table);
            $check($writes($traces['applied']) === [], 'verify.applied_zero_write_attempts');
            $check($after === $before && $snapshot($runtime) === $before, 'verify.applied_complete_snapshot_identical_both_PDO');
            $check(LabW11::row($observer, 'sales', $paid)['status'] === 'pagada', 'verify.applied_sale_still_paid');
            foreach (['lotes', 'items', 'stock_ledger_entries', 'pagos', 'asientos_contables', 'detalle_asientos'] as $table) $check($after[$table] === $before[$table], 'verify.applied_unchanged_'.$table);
            $check($free(), 'verify.applied_no_open_transaction');
            $cases['applied'] = ['response_status' => $response->getStatusCode(), 'error' => $session->get('error'), 'success' => null, 'authorization' => $auth, 'snapshot_before' => $before, 'snapshot_after' => $after, 'trace' => $traces['applied']];

            $stage = 'held_documentary_annulment'; $heldBefore = $snapshot($observer); $start('held');
            $response = app(\App\Http\Controllers\VentaController::class)->anular($request($held, $privatePin), $held); $active = null;
            $heldAfter = $snapshot($observer); $expected = $heldBefore;
            foreach ($expected['sales'] as &$saleRow) if ((int) $saleRow['id'] === $held) {
                $saleRow = array_replace($saleRow, ['status' => 'anulada', 'anulada_at' => '2027-01-06 18:00:00', 'anulada_por' => 12001,
                    'motivo_anulacion' => LabW12::RUN.' documented synthetic test', 'payload_aprobacion' => null, 'updated_at' => '2027-01-06 18:00:00']);
            } unset($saleRow);
            $check($response->getStatusCode() === 302 && str_contains((string) $session->get('success'), 'sin movimientos de devolución') && $session->get('error') === null, 'verify.held_real_controller_success');
            $check($heldAfter === $expected && $snapshot($runtime) === $expected, 'verify.held_only_expected_document_audit_changes');
            $check($beforeCommit !== null && $beforeCommit['writer_sale']['status'] === 'anulada' && $beforeCommit['observer_sale']['status'] === 'pendiente_aprobacion', 'verify.held_writer_sees_uncommitted_document_observer_does_not');
            $check($beforeCommit['observer_snapshot_unchanged'] && $beforeCommit['writer_in_transaction'] && ! $beforeCommit['observer_in_transaction'], 'verify.held_observer_isolation_before_real_commit');
            $check(array_column($traces['held']['transactions'], 'event') === ['begin', 'commit'], 'verify.held_real_begin_and_commit');
            $heldWrites = $writes($traces['held']);
            $check(count($heldWrites) === 1 && str_starts_with($heldWrites[0]['sql'], 'update `sales`'), 'verify.held_only_document_UPDATE');
            foreach (['pagos', 'items', 'lotes', 'stock_ledger_entries', 'asientos_contables', 'detalle_asientos', 'comisiones_generadas'] as $table) $check($heldAfter[$table] === $heldBefore[$table], 'verify.held_no_effect_'.$table);
            $check(LabW11::row($observer, 'sales', $paid) === LabW11::row($runtime, 'sales', $paid) && $heldAfter['sale_details'] === $heldBefore['sale_details'], 'verify.held_other_sale_and_all_details_preserved');
            $check($free(), 'verify.held_no_open_transaction');
            $cases['held'] = ['response_status' => $response->getStatusCode(), 'success' => $session->get('success'), 'authorization' => $authEvidence(), 'before_commit' => $beforeCommit,
                'snapshot_before' => $heldBefore, 'snapshot_after' => $heldAfter, 'trace' => $traces['held']];

            $stage = 'second_documentary_annulment'; $before = $snapshot($observer); $start('second');
            $response = app(\App\Http\Controllers\VentaController::class)->anular($request($held, $privatePin), $held); $active = null;
            $check($response->getStatusCode() === 302 && str_contains((string) $session->get('error'), 'ya está anulada') && $session->get('success') === null, 'verify.second_annulment_original_rejection');
            $check($snapshot($observer) === $before && $writes($traces['second']) === [], 'verify.second_annulment_no_effects');
            $check(array_column($traces['second']['transactions'], 'event') === ['begin', 'rollback'] && $free(), 'verify.second_annulment_real_rollback_and_closed');
            $cases['second'] = ['error' => $session->get('error'), 'trace' => $traces['second'], 'snapshot_unchanged' => true];

            $stage = 'incorrect_PIN'; $before = $snapshot($observer); $start('wrong_pin'); $invalid = false;
            $wrongPin = $privatePin === '000000' ? '111111' : '000000';
            try { app(\App\Http\Controllers\VentaController::class)->anular($request($paid, $wrongPin), $paid); }
            catch (\Illuminate\Validation\ValidationException $error) { $invalid = array_key_exists('pin_supervisor', $error->errors()); }
            $active = null;
            $check($invalid, 'verify.incorrect_PIN_real_validation_rejection');
            $check($snapshot($observer) === $before && $writes($traces['wrong_pin']) === [] && $traces['wrong_pin']['transactions'] === [], 'verify.incorrect_PIN_no_writes_or_transaction');
            $check($free(), 'verify.incorrect_PIN_closed');
            $cases['wrong_pin'] = ['exception' => \Illuminate\Validation\ValidationException::class, 'trace' => $traces['wrong_pin'], 'snapshot_unchanged' => true];

            $stage = 'direct_service'; $before = $snapshot($observer); $start('direct'); $direct = null;
            $connection->beginTransaction();
            try { (new \App\Services\InventarioService)->revertirPorVenta(\App\Models\Venta::with('detalles')->findOrFail($paid)); }
            catch (\App\Exceptions\ContabilidadException $error) { $direct = ['class' => get_class($error), 'message' => $error->getMessage(), 'level_before_owner_rollback' => $connection->transactionLevel(), 'PDO_before_owner_rollback' => $runtime->inTransaction()]; }
            finally { if ($connection->transactionLevel() > 0) $connection->rollBack(); }
            $active = null;
            $check($direct !== null && str_contains($direct['message'], 'mecanismo heredado no acredita'), 'verify.direct_service_real_F1a_domain_exception');
            $check($direct['level_before_owner_rollback'] === 1 && $direct['PDO_before_owner_rollback'], 'verify.direct_service_leaves_transaction_to_owner');
            $check($snapshot($observer) === $before && $snapshot($runtime) === $before && $writes($traces['direct']) === [], 'verify.direct_service_zero_writes_both_PDO');
            $check(array_column($traces['direct']['transactions'], 'event') === ['begin', 'rollback'] && $free(), 'verify.direct_service_real_owner_rollback_and_closed');
            $cases['direct'] = ['exception' => $direct, 'trace' => $traces['direct'], 'snapshot_unchanged' => true];

            $stage = 'final_preservation';
            $q = $runtime->prepare('UPDATE users SET pin_seguridad=NULL WHERE id=12001'); $q->execute(); $pinInstalled = false; unset($privatePin, $wrongPin);
            $check((int) $observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn() === 0, 'verify.ephemeral_PIN_cleared');
            $check(LabW12::historical($observer), 'verify.W01_W11_every_original_row_unchanged');
            $check(LabW12::hashes() === $preflight['artifact_hashes'], 'verify.previous_artifacts_and_functional_sources_unchanged');
            $final = $snapshot($observer); $stock = LabW11::row($observer, 'items', (int) $prepared['item']);
            $check($stock === $prepared['item_before_attempt'], 'verify.final_W12_stock_average_unchanged');
            $check(LabW11::inventoryGL($observer, $prepared['original_journal_ids']) === 31000, 'verify.final_W12_inventory_GL_310');
            $check($free(), 'verify.final_both_PDO_and_laravel_closed');
            $allChecks = array_merge($preflight['checks'], $prepared['checks'], $checks);
            $result += ['status' => 'passed', 'cases' => $cases, 'final_snapshot' => $final, 'historical_unchanged' => true,
                'ephemeral_PIN_cleared' => true, 'transaction_level' => 0, 'writer_in_transaction' => false, 'observer_in_transaction' => false,
                'assertions_by_phase' => ['preflight' => count($preflight['checks']), 'prepare' => count($prepared['checks']), 'verify' => count($checks)],
                'W11_unchanged' => ['item' => 20, 'sale' => 12, 'ledger_cents' => 38750, 'inventory_GL_cents' => 35000, 'difference_cents' => 3750],
                'DDL_executed' => false, 'functional_code_modified' => false, 'V2_enabled' => false, 'http_kernel_exercised' => false,
                'unexpected_SQLSTATEs' => [], 'preparation' => array_intersect_key($prepared, array_flip(['item', 'paid_sale', 'held_sale', 'initial_invoice', 'later_invoice', 'provider', 'supervisor', 'cashier']))];
            $checks = $allChecks;
        }
    }
    $result['checks'] = $checks;
    $result['assertions_passed'] = count(array_filter($checks, static fn ($c) => $c['passed']));
    $result['assertions_failed'] = count($checks) - $result['assertions_passed'];
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $failure = ['stage' => $stage, 'phase' => $phase, 'code' => (int) $error->getCode(), 'type' => get_class($error), 'source' => basename($error->getFile()), 'line' => $error->getLine(), 'checks' => $checks];
    if ($error instanceof PDOException) $failure['SQLSTATE'] = $error->errorInfo[0] ?? (string) $error->getCode();
    if (get_class($error) === RuntimeException::class) $failure['reason'] = $error->getMessage();
    if ($runtime instanceof PDO && $runtime->inTransaction()) {
        if ($connection !== null) { while ($connection->transactionLevel() > 0) $connection->rollBack(); }
        else $runtime->rollBack();
    }
    if ($pinInstalled && $runtime instanceof PDO) {
        try { $runtime->exec('UPDATE users SET pin_seguridad=NULL WHERE id=12001'); $failure['PIN_cleared'] = true; } catch (Throwable) { $failure['PIN_cleared'] = false; }
    }
    LabW12::save('w12-failure-'.$phase.'.json', $failure);
    echo json_encode(['stage' => $stage, 'code' => (int) $error->getCode(), 'type' => get_class($error)]); exit(1);
}
