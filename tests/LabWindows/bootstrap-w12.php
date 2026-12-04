<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W12Support.php';

function labW12Actor(PDO $db, int $actor): void
{
    if (! in_array($actor, [12001, 12002], true)) throw new RuntimeException('W12 actor rejected');
    $user = LabW11::row($db, 'users', $actor);
    if ((int) $user['is_active'] !== 1 || $user['role'] !== ($actor === 12001 ? 'alvaro' : 'recepcion')) throw new RuntimeException('W12 role rejected');
    auth()->guard()->setUser(new \Illuminate\Auth\GenericUser($user));
}

function labW12Application(PDO $db): array
{
    $result = labW05Application($db, 12001, 'w12');
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-05 12:00:00', 'America/Managua'));
    config(['salon.aprobaciones.monto_venta' => 1, 'salon.aprobaciones.roles_supervisor' => ['alvaro'], 'salon.seguridad.roles_supervisor' => ['alvaro']]);
    app()->instance('hash', new \Illuminate\Hashing\BcryptHasher);
    app()->instance(\Illuminate\Cache\RateLimiter::class, new \Illuminate\Cache\RateLimiter(new \Illuminate\Cache\Repository(new \Illuminate\Cache\ArrayStore)));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('hash');
    \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);
    $handler = new \Monolog\Handler\TestHandler;
    app()->instance('log', new \Monolog\Logger('lab-w12', [$handler]));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('log');
    labW12Actor($db, 12001);
    return [...$result, $handler];
}

function labW12SaleRequest(int $item, bool $held): \Illuminate\Http\Request
{
    return \Illuminate\Http\Request::create('/ventas', 'POST', [
        'cart' => [['id' => $item, 'type' => 'producto', 'quantity' => 2, 'precio_c' => '100.00']],
        'discount' => '0.00', 'action' => 'pagar', 'requiere_aprobacion' => $held,
        'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => '200.00', 'tasa' => '1.000000']],
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
}
