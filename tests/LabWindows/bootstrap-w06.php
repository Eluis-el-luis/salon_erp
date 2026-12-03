<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W06Support.php';
function labW06Application(PDO $db,int $actor,string $label):array
{
    $r=labW05Application($db,$actor,'w06-'.$label);
    // Versioned defaults, without loading config files or dotenv. Not a new policy.
    config(['salon.aprobaciones.monto_venta'=>1,'salon.aprobaciones.roles_supervisor'=>['alvaro']]);
    labW06Actor($db,$actor);
    return $r;
}
function labW06Actor(PDO $db,int $id):void
{
    if (!in_array($id,[6001,6002],true)) { throw new RuntimeException('W06 actor rejected'); }
    $user=LabW06::row($db,'users',$id);
    if ((int)$user['is_active']!==1||!in_array($user['role'],['recepcion','alvaro'],true)) { throw new RuntimeException('W06 role rejected'); }
    auth()->guard()->setUser(new \Illuminate\Auth\GenericUser($user));
}
function labW06Request(int $item,int $quantity,string $discount,string $payment,array $extra=[]):\Illuminate\Http\Request
{
    return \Illuminate\Http\Request::create('/ventas','POST',array_replace([
        'cart'=>[['id'=>$item,'type'=>'producto','quantity'=>$quantity,'precio_c'=>'100.00']],
        'discount'=>$discount,'action'=>'pagar',
        'payments'=>[['metodo'=>'efectivo','moneda'=>'nio','monto'=>$payment,'tasa'=>'1.000000']],
    ],$extra),[],[],['HTTP_ACCEPT'=>'application/json']);
}
