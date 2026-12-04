<?php

namespace Tests\Support;

use Illuminate\Database\MySqlConnection;

/** Interpreta solo consultas conocidas en arrays; nunca abre PDO ni ejecuta SQL. */
final class H04ContainmentMemory extends MySqlConnection
{
    public array $rows = [];
    public array $reads = [];
    public array $writes = [];
    public array $transactionsTrace = [];
    private array $snapshots = [];

    public function __construct()
    {
        parent::__construct(fn () => throw new \LogicException('PDO prohibido en H04-F1a.'), 'memory-only', '', ['name' => 'isolated']);
        foreach (['users', 'sales', 'sale_details', 'pagos', 'items', 'lotes', 'stock_ledger_entries', 'asientos_contables', 'comisiones_generadas', 'sale_detail_consumptions'] as $table) {
            $this->rows[$table] = [];
        }
    }

    public function beginTransaction()
    {
        $this->snapshots[] = $this->rows;
        ++$this->transactions;
        $this->transactionsTrace[] = 'begin';
    }

    public function commit()
    {
        if (! $this->transactions) throw new \LogicException('Commit sin transacción simulada.');
        array_pop($this->snapshots);
        --$this->transactions;
        $this->transactionsTrace[] = 'commit';
    }

    public function rollBack($toLevel = null)
    {
        if ($toLevel !== null || ! $this->transactions) throw new \LogicException('Rollback inesperado.');
        $this->rows = array_pop($this->snapshots);
        --$this->transactions;
        $this->transactionsTrace[] = 'rollback';
    }

    public function select($sql, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        $this->reads[] = [$sql, $bindings, $this->transactionLevel()];
        if (! preg_match('/from `([a-z_]+)`/', $sql, $m) || ! array_key_exists($m[1], $this->rows)) {
            throw new \LogicException('Lectura no prevista: '.$sql);
        }
        $rows = array_values($this->rows[$m[1]]);
        if (preg_match('/ where (.*?)(?: order by| limit | for update| lock in share mode|$)/', $sql, $where)) {
            $predicate = preg_replace('/\) as `exists`$/', '', $where[1]);
            $rows = $this->filter($rows, $predicate, $bindings);
        } elseif ($bindings) {
            throw new \LogicException('Bindings sin predicado.');
        }
        if (str_starts_with($sql, 'select exists')) return [(object) ['exists' => (bool) $rows]];
        if (str_contains($sql, 'limit 1')) $rows = array_slice($rows, 0, 1);

        return array_map(fn ($row) => (object) $row, $rows);
    }

    private function filter(array $rows, string $predicate, array $bindings): array
    {
        $predicate = preg_replace('/`[a-z_]+`\./', '', $predicate);
        $index = 0;
        foreach (explode(' and ', $predicate) as $clause) {
            if (! preg_match('/^`([a-z_]+)` (= \?|in \([^)]*\)|is null|is not null|not like \?)$/', $clause, $m)) {
                throw new \LogicException('Predicado no previsto: '.$clause);
            }
            [, $column, $operator] = $m;
            $count = substr_count($operator, '?');
            $values = $count ? array_slice($bindings, $index, $count) : [];
            $index += $count;
            if (str_starts_with($operator, 'in (') && ! $count) {
                $literal = substr($operator, 4, -1);
                if (! preg_match('/^\d+(?:, \d+)*$/', $literal)) throw new \LogicException('IN literal no previsto.');
                $values = array_map('intval', explode(', ', $literal));
            }
            $rows = array_values(array_filter($rows, function ($row) use ($column, $operator, $values) {
                $value = $row[$column] ?? null;
                return match (true) {
                    $operator === 'is null' => $value === null,
                    $operator === 'is not null' => $value !== null,
                    $operator === 'not like ?' && $values === ['REV-%'] => ! str_starts_with((string) $value, 'REV-'),
                    $operator === '= ?', str_starts_with($operator, 'in (') => in_array($value, $values),
                    default => throw new \LogicException('Operador no previsto.'),
                };
            }));
        }
        if ($index !== count($bindings)) throw new \LogicException('Bindings sin consumir.');

        return $rows;
    }

    public function update($sql, $bindings = [])
    {
        // Se conserva también el intento, aunque un rollback restaure las filas.
        $this->writes[] = [$sql, $bindings, $this->transactionLevel()];
        if (! $this->transactions || ! preg_match('/^update `(sales|comisiones_generadas)` set (.*?) where (.*)$/', $sql, $m)) {
            throw new \LogicException('Escritura no prevista: '.$sql);
        }
        preg_match_all('/`([a-z_]+)` = \?/', $m[2], $columns);
        $changes = array_combine($columns[1], array_splice($bindings, 0, count($columns[1])));
        $selected = $this->filter(array_values($this->rows[$m[1]]), $m[3], $bindings);
        foreach ($selected as $row) $this->rows[$m[1]][$row['id']] = array_replace($row, $changes);

        return count($selected);
    }

    public function insert($query, $bindings = [], $sequence = null)
    {
        $this->writes[] = [$query, $bindings, $this->transactionLevel()];
        throw new \LogicException('INSERT prohibido en el arnés F1a.');
    }

    public function delete($query, $bindings = [])
    {
        $this->writes[] = [$query, $bindings, $this->transactionLevel()];
        throw new \LogicException('DELETE prohibido en el arnés F1a.');
    }
}
