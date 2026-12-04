<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W13R2Support.php';
require_once __DIR__.'/LabUnitInventoryAuthorization.php';

function labW13R2Application(PDO $pdo):array
{
    $r=labW05Application($pdo,W13R2::ACTOR,'w13-r2');
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-07 12:00:00','America/Managua'));
    config(['salon.aprobaciones.monto_venta'=>1,'salon.aprobaciones.roles_supervisor'=>['alvaro'],'salon.seguridad.roles_supervisor'=>['alvaro'],'salon.unit_inventory.enabled'=>false,'labw13r2.run'=>W13R2::RUN]);
    app()->instance('hash',new \Illuminate\Hashing\BcryptHasher);
    app()->instance(\Illuminate\Cache\RateLimiter::class,new \Illuminate\Cache\RateLimiter(new \Illuminate\Cache\Repository(new \Illuminate\Cache\ArrayStore)));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('hash');\Illuminate\Support\Facades\Facade::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);
    $handler=new \Monolog\Handler\TestHandler;app()->instance('log',new \Monolog\Logger('lab-w13-r2',[$handler]));\Illuminate\Support\Facades\Facade::clearResolvedInstance('log');
    auth()->guard()->setUser(new \Illuminate\Auth\GenericUser(['id'=>W13R2::ACTOR,'role'=>'alvaro','is_active'=>1]));
    return [...$r,$handler];
}
