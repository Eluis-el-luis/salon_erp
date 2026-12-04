<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W10Support.php';
function labW10Application(PDO $db,int $actor=10001):array
{
    $r=labW05Application($db,$actor,'w10');
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-31 17:00:00','America/Managua'));
    config(['salon.aprobaciones.monto_venta'=>1,'salon.aprobaciones.roles_supervisor'=>['alvaro'],'salon.seguridad.roles_supervisor'=>['alvaro']]);
    // Real bcrypt (framework default 12 rounds) and real RateLimiter with
    // isolated in-memory cache; neither authorisation method is overridden.
    app()->instance('hash',new \Illuminate\Hashing\BcryptHasher);
    app()->instance(\Illuminate\Cache\RateLimiter::class,new \Illuminate\Cache\RateLimiter(new \Illuminate\Cache\Repository(new \Illuminate\Cache\ArrayStore)));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('hash');
    \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);
    labW10Actor($db,$actor); return $r;
}
function labW10Actor(PDO $db,int $actor):void
{
    if (!in_array($actor,[10001,10002],true)) { throw new RuntimeException('W10 actor rejected'); }
    $user=LabW10::row($db,'users',$actor);
    if ((int)$user['is_active']!==1||$user['role']!==($actor===10001?'alvaro':'recepcion')) { throw new RuntimeException('Synthetic role rejected'); }
    auth()->guard()->setUser(new \Illuminate\Auth\GenericUser($user));
}
function labW10SaleRequest(int $item,bool $held=false):\Illuminate\Http\Request
{
    return \Illuminate\Http\Request::create('/ventas','POST',[
        'cart'=>[['id'=>$item,'type'=>'producto','quantity'=>2,'precio_c'=>'100.00']],
        'discount'=>'20.00','action'=>'pagar','requiere_aprobacion'=>$held,
        'payments'=>[['metodo'=>'efectivo','moneda'=>'nio','monto'=>'180.00','tasa'=>'1.000000']],
    ],[],[],['HTTP_ACCEPT'=>'application/json']);
}
