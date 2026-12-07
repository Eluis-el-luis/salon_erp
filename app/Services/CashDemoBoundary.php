<?php

namespace App\Services;

use App\Contracts\CashDemoAuthority;
use App\Exceptions\ContabilidadException;
use App\Support\{CashDemoContext, CashDemoOperation, CashDemoScope};
use App\Models\SesionCaja;
use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;

/** Controlled demonstration only. No SQL adapter/authorization provider is installed here. */
final class CashDemoBoundary
{
    private string $state = 'closed';
    private ?Connection $connection = null;
    private ?object $pdo = null;
    private ?CashDemoScope $scope = null;
    private ?CashDemoAuthority $authority = null;
    private ?CashDemoContext $context = null;
    private \WeakMap $attached;

    public function __construct(private readonly ?\App\Services\CashDemoDurable\Bridge $durable = null) { $this->attached = new \WeakMap; }
    public function state(): string { return $this->durable ? ($this->durable->active() ? 'durable' : 'closed') : $this->state; }
    public function active(): bool { return $this->durable ? $this->durable->active() : $this->state !== 'closed'; }
    public static function contractHash(): string
    {
        return hash('sha256', 'F1C-DEMO/1:trusted-scope;bound-transport;early-coordinator;entry-and-sink;exact-query-manifest;no-external-proof-no-authority');
    }

    public function attach(Connection $connection): void
    {
        if (isset($this->attached[$connection])) return;
        $this->attached[$connection] = true;
        $connection->beforeExecuting(fn ($sql, $bindings, $actual) => $this->query($actual, $sql, $bindings));
    }
    public static function rejectLegacy(): void
    {
        $app = Container::getInstance();
        if ($app->bound(self::class) && $app->make(self::class)->active()) {
            throw new ContabilidadException('Demostración F1c armada: escritor ajeno o sin atribución rechazado.');
        }
    }
    public static function entry(CashDemoOperation ...$operations): void
    {
        $app = Container::getInstance();
        if (! $app->bound(self::class) || ! $app->make(self::class)->active()) return;
        $boundary = $app->make(self::class);
        $context = $boundary->requireContext(app('db')->connection());
        if (! in_array($context->operation, $operations, true) || (int) auth()->id() !== $context->actorId) {
            throw new ContabilidadException('Entrada fuera de la operación/actor de demostración.');
        }
    }
    public function arm(Connection $connection, CashDemoAuthority $authority): void
    {
        if ($this->durable) $this->reject('El protocolo durable no admite armado v1 ni sessionId=0.');
        if (! app()->environment('testing') || config('salon.cash_refund.demo_boundary_enabled', false) !== true
            || $this->active() || $connection->transactionLevel() !== 0) $this->reject('No se puede armar la frontera.');
        if (config('salon.inventory_fractional_v2', false) === true || config('salon.shared_services.enabled', false) === true
            || config('salon.shared_services.sql_verified', false) === true) $this->reject('La frontera no comparte H03/H04-B/H06.');
        $scope = $authority->scope($connection);
        if ($scope->uuid !== '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b' || $scope->schema !== 'salon_lab_core'
            || $scope->host !== '127.0.0.1' || $scope->port !== 3317 || $scope->datadir !== 'E:/salon-lab-w01/data/'
            || $scope->connectionId <= 0 || $scope->sessionId < 0 || $scope->ownerId <= 0 || $scope->runId === ''
            || $scope->version !== 1 || ! hash_equals(self::contractHash(), $scope->contractHash)
            || ! ($connection->getRawPdo() instanceof \PDO)
            || ($connection->getRawReadPdo() !== null && $connection->getRawReadPdo() !== $connection->getRawPdo())) $this->reject('Identidad de ensayo incompleta o PDO de lectura alternativo.');
        $authority->verify($connection, $scope);
        // Arm transition must be durable and drain pre-existing writers under the same authority.
        $authority->acquire($connection, $scope, 5);
        try {
            $this->state = 'draining';
            $authority->assertHeld($connection, $scope);
            $authority->transition($connection, $scope, 'armed');
            $this->connection = $connection; $this->pdo = $connection->getRawPdo();
            $this->scope = $scope; $this->authority = $authority; $this->state = 'armed';
            $this->attach($connection);
            // Laravel must not retry a statement on a different transport after connection loss.
            $connection->setReconnector(function (): never { $this->state = 'draining'; $this->reject('Reconexión prohibida.'); });
        } finally { $this->release($authority, $connection, $scope); }
    }
    public function execute(CashDemoOperation $operation, callable $action): mixed
    {
        if ($this->state !== 'armed' || $this->context || $this->connection->transactionLevel() !== 0) $this->reject('Contexto ausente, anidado o mutex tardío.');
        if (($this->scope->sessionId === 0) !== ($operation === CashDemoOperation::Open)) $this->reject('Apertura o fondo fuera del contrato.');
        $this->sameConnection($this->connection);
        $this->authority->verify($this->connection, $this->scope);
        $this->authority->acquire($this->connection, $this->scope, 5);
        $scopeBefore = $this->scope;
        try {
            $this->authority->assertHeld($this->connection, $this->scope);
            $this->context = new CashDemoContext($this->scope, $this->connection, $this->pdo, $operation,
                $this->scope->ownerId, 'armed', bin2hex(random_bytes(16)));
            // The controller/case of use owns its outer transaction; no commit is introduced here.
            $result = $action();
            if ($this->connection->transactionLevel() !== 0) $this->reject('El dueño no finalizó la transacción exterior.');
            return $result;
        } catch (\Throwable $e) {
            if ($this->scope !== $scopeBefore) $this->state = 'draining'; // Do not reuse a rolled-back/uncertain new session identity.
            while ($this->connection->transactionLevel() > 0) $this->connection->rollBack();
            throw $e;
        } finally {
            $this->context = null;
            if ($this->connection->transactionLevel() === 0) $this->release($this->authority, $this->connection, $this->scope);
            else $this->state = 'draining';
        }
    }
    public function requireContext(Connection $connection, ?CashDemoOperation $operation = null, ?int $session = null): CashDemoContext|\App\Services\CashDemoDurable\Context
    {
        if ($this->durable) return $this->durable->context($connection, $operation, $session);
        if ($this->state !== 'armed' || ! $this->context) $this->reject('F1c exige contexto de demostración acreditado.');
        $this->sameConnection($connection);
        if (($operation && $this->context->operation !== $operation) || ($session !== null && $session !== $this->scope->sessionId)) $this->reject('Operación o fondo fuera del contexto.');
        $this->authority->assertHeld($connection, $this->scope);
        return $this->context;
    }
    public function recordOpenedSession(SesionCaja $session): void
    {
        if ($this->durable) { $this->durable->bindSession($session); return; }
        $context = $this->requireContext($session->getConnection(), CashDemoOperation::Open);
        if ($this->scope->sessionId !== 0 || ! $session->wasRecentlyCreated || (int) $session->user_id !== $context->actorId
            || (int) $session->getRawOriginal('cash_refund_version') !== 1) $this->reject('Apertura sin origen nuevo acreditado.');
        $scope = $this->authority->openedScope($this->connection, $this->scope, $session);
        $old = (array) $this->scope; $new = (array) $scope; unset($old['sessionId'], $new['sessionId']);
        if ($old !== $new || $scope->sessionId !== (int) $session->id || $scope->sessionId <= 0) $this->reject('Identidad de apertura incompatible.');
        $this->scope = $scope;
        $this->context = new CashDemoContext($scope, $context->connection, $context->pdo, $context->operation,
            $context->actorId, $context->state, $context->transactionOwner);
    }
    public function query(Connection $connection, string $sql, array $bindings): void
    {
        if ($this->durable) { $this->durable->query($connection, $sql, $bindings); return; }
        if (! $this->active()) return;
        $context = $this->requireContext($connection);
        if (preg_match('/(?:;|\/\*|--|#)|^\s*(?:drop|truncate|alter|create|grant|revoke|call|load|with)\b/i', $sql)) $this->reject('SQL fuera del contrato de demostración.');
        if (! preg_match('/^\s*(select|insert|update|delete)\b/i', $sql, $verb)) $this->reject('Verbo no acreditado.');
        if ((strtolower($verb[1]) !== 'select' || preg_match('/\b(?:for update|for share|lock in share mode)\b/i', $sql))
            && $connection->transactionLevel() === 0) $this->reject('Escritura o lock sin transacción exterior.');
        $this->authority->assertQuery($context, $sql, $bindings);
    }
    public function model(Model $model, string $event): void
    {
        if ($this->durable) { $this->durable->model($model, $event); return; }
        if (! $this->active()) return;
        $context = $this->requireContext($model->getConnection());
        if ($context->connection->transactionLevel() === 0) $this->reject('Modelo sin transacción exterior.');
        $this->authority->assertModel($context, $model, $event);
    }
    public function close(): void
    {
        if ($this->state !== 'armed' || $this->context || $this->connection->transactionLevel() !== 0) $this->reject('No puede cerrarse el perímetro.');
        $this->sameConnection($this->connection);
        $this->authority->acquire($this->connection, $this->scope, 5);
        try {
            $this->authority->assertHeld($this->connection, $this->scope); $this->state = 'draining';
            $this->authority->transition($this->connection, $this->scope, 'draining');
            $this->authority->transition($this->connection, $this->scope, 'closed'); $this->state = 'closed';
        } finally { $this->release($this->authority, $this->connection, $this->scope); }
    }
    private function release(CashDemoAuthority $authority, Connection $connection, CashDemoScope $scope): void
    {
        try { $authority->release($connection, $scope); }
        catch (\Throwable $e) { $this->state = 'draining'; throw $e; }
    }
    private function sameConnection(Connection $connection): void
    {
        if ($connection !== $this->connection || $connection->getRawPdo() !== $this->pdo
            || ($connection->getRawReadPdo() !== null && $connection->getRawReadPdo() !== $this->pdo)) {
            $this->state = 'draining'; $this->reject('Conexión/PDO sustituido; capacidad invalidada.');
        }
    }
    private function reject(string $message): never { throw new ContabilidadException($message); }
}
