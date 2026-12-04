<?php

namespace Tests\Support;

use Illuminate\Database\MySqlConnection;

/** Doble aislado, sin PDO. Las comprobaciones de UNIQUE no son evidencia MySQL. */
final class UnitInventoryMemory extends MySqlConnection
{
    public array $rows = [];
    public array $trace = [];
    public ?\Closure $afterWrite = null;
    private array $snapshots = [];

    public function __construct()
    {
        parent::__construct(fn () => throw new \LogicException('PDO prohibido en F1b.'), 'unit-memory', '', ['name' => 'isolated']);
        foreach (['sales','sale_details','users','items','lotes','stock_ledger_entries','stock_unit_movements','stock_unit_lot_allocations','asientos_contables','detalle_asientos','cuentas_contables','monedas','pagos','comisiones_generadas'] as $table) $this->rows[$table] = [];
    }
    public function beginTransaction() { $this->snapshots[] = $this->rows; ++$this->transactions; }
    public function commit() { if (! $this->transactions) throw new \LogicException('Commit sin transacción.'); array_pop($this->snapshots); --$this->transactions; }
    public function rollBack($toLevel = null) { if ($toLevel !== null || ! $this->transactions) throw new \LogicException('Rollback inesperado.'); $this->rows = array_pop($this->snapshots); --$this->transactions; }
    public function select($sql, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        $this->trace[] = [$sql, $this->transactionLevel()];
        if (! preg_match('/from `([a-z_]+)`/', $sql, $m) || ! isset($this->rows[$m[1]])) throw new \LogicException('Lectura no prevista: '.$sql);
        $rows = array_values($this->rows[$m[1]]);
        if (preg_match('/ where (.*?)(?: order by| limit | for update| lock in share mode|$)/', $sql, $where)) $rows = $this->filter($rows, preg_replace('/\) as `exists`$/', '', $where[1]), $bindings);
        if (str_starts_with($sql, 'select exists')) return [(object) ['exists' => (bool) $rows]];
        if (preg_match('/order by (.*?)(?: limit | for update| lock in share mode|$)/', $sql, $order)) {
            preg_match_all('/`([a-z_]+)` (asc|desc)/', $order[1], $clauses, PREG_SET_ORDER);
            usort($rows, static function ($a, $b) use ($clauses) {
                foreach ($clauses as [, $column, $direction]) { $cmp = ($a[$column] ?? null) <=> ($b[$column] ?? null); if ($cmp) return $direction === 'desc' ? -$cmp : $cmp; }
                return 0;
            });
        }
        if (str_contains($sql, 'limit 1')) $rows = array_slice($rows, 0, 1);
        return array_map(fn ($r) => (object) $r, $rows);
    }
    private function filter(array $rows, string $where, array $bindings): array
    {
        $where = preg_replace('/`[a-z_]+`\./', '', $where); $index = 0;
        foreach (explode(' and ', $where) as $clause) {
            if (! preg_match('/^`([a-z_]+)` (= \?|in \([^)]*\)|is null|is not null|not like \?)$/', $clause, $m)) throw new \LogicException('Predicado no previsto: '.$clause);
            [, $column, $operator] = $m; $count = substr_count($operator, '?'); $values = array_slice($bindings, $index, $count); $index += $count;
            if (str_starts_with($operator, 'in (') && ! $count) { $literal = substr($operator, 4, -1); if (! preg_match('/^\d+(?:, \d+)*$/', $literal)) throw new \LogicException('IN no previsto.'); $values = array_map('intval', explode(', ', $literal)); }
            $rows = array_values(array_filter($rows, fn ($r) => match (true) {
                $operator === 'is null' => ($r[$column] ?? null) === null,
                $operator === 'is not null' => ($r[$column] ?? null) !== null,
                $operator === 'not like ?' && $values === ['REV-%'] => ! str_starts_with($r[$column], 'REV-'),
                default => in_array($r[$column] ?? null, $values),
            }));
        }
        if ($index !== count($bindings)) throw new \LogicException('Bindings sin consumir.');
        return $rows;
    }
    public function insert($sql, $bindings = [], $sequence = null)
    {
        if (! $this->transactions || ! preg_match('/insert into `([a-z_]+)` \((.*?)\) values/', $sql, $m) || ! isset($this->rows[$m[1]])) throw new \LogicException('Insert no previsto.');
        preg_match_all('/`([a-z_]+)`/', $m[2], $columns); $row = array_combine($columns[1], $bindings);
        if ($m[1] === 'stock_unit_movements') foreach ($this->rows[$m[1]] as $old) {
            if ($old['stock_ledger_entry_id'] === $row['stock_ledger_entry_id']
                || ($row['reverses_movement_id'] !== null && $old['reverses_movement_id'] === $row['reverses_movement_id'])
                || ($row['reverses_movement_id'] === null && $old['reverses_movement_id'] === null && $old['sale_detail_id'] === $row['sale_detail_id'])) throw new \RuntimeException('Simulated movement UNIQUE');
        }
        if ($m[1] === 'stock_unit_lot_allocations') foreach ($this->rows[$m[1]] as $old) {
            if (($old['unit_movement_id'] === $row['unit_movement_id'] && $old['lote_id'] === $row['lote_id'])
                || ($row['reverses_allocation_id'] !== null && $old['reverses_allocation_id'] === $row['reverses_allocation_id'])) throw new \RuntimeException('Simulated allocation UNIQUE');
        }
        $id = $this->rows[$m[1]] ? max(array_keys($this->rows[$m[1]])) + 1 : 1;
        $row['id'] = $id; $this->rows[$m[1]][$id] = $row; $this->lastInsertId = $id;
        $this->trace[] = [$sql, $this->transactionLevel()];
        if ($this->afterWrite) ($this->afterWrite)($m[1], $this);
        return true;
    }
    public function update($sql, $bindings = [])
    {
        if (! $this->transactions || ! preg_match('/^update `([a-z_]+)` set (.*?) where (.*)$/', $sql, $m) || ! isset($this->rows[$m[1]])) throw new \LogicException('Update no previsto.');
        preg_match_all('/`([a-z_]+)` = \?/', $m[2], $columns);
        $changes = array_combine($columns[1], array_splice($bindings, 0, count($columns[1])));
        $selected = $this->filter(array_values($this->rows[$m[1]]), $m[3], $bindings);
        foreach ($selected as $row) $this->rows[$m[1]][$row['id']] = array_replace($row, $changes);
        $this->trace[] = [$sql, $this->transactionLevel()];
        if ($this->afterWrite) ($this->afterWrite)($m[1], $this);
        return count($selected);
    }
}
