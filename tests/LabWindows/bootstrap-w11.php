<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W11Support.php';
function labW11Application(PDO $db,string $label):array
{
    $r=labW05Application($db,11001,'w11-'.$label);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-30 12:00:00','America/Managua'));
    config(['salon.aprobaciones.monto_venta'=>1,'salon.aprobaciones.roles_supervisor'=>['alvaro'],'salon.seguridad.roles_supervisor'=>['alvaro']]);
    app()->instance('hash',new \Illuminate\Hashing\BcryptHasher);
    app()->instance(\Illuminate\Cache\RateLimiter::class,new \Illuminate\Cache\RateLimiter(new \Illuminate\Cache\Repository(new \Illuminate\Cache\ArrayStore)));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('hash'); \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);
    $actor=LabW11::row($db,'users',11001);
    if ($actor['role']!=='alvaro'||(int)$actor['is_active']!==1) { throw new RuntimeException('W11 synthetic supervisor rejected'); }
    auth()->guard()->setUser(new \Illuminate\Auth\GenericUser($actor)); return $r;
}
