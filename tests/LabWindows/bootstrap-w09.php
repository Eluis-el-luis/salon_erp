<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W09Support.php';
function labW09Application(PDO $db,int $actor,string $label):array
{
    if (!in_array($actor,[9001,9002],true)) { throw new RuntimeException('W09 actor rejected'); }
    $r=labW05Application($db,$actor,'w09-'.$label);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-31 16:00:00','America/Managua'));
    config(['salon.aprobaciones.monto_venta'=>1,'salon.aprobaciones.roles_supervisor'=>['alvaro']]);
    $user=LabW09::row($db,'users',$actor);
    if ($user['role']!=='alvaro'||(int)$user['is_active']!==1) { throw new RuntimeException('W09 synthetic role rejected'); }
    auth()->guard()->setUser(new \Illuminate\Auth\GenericUser($user));
    return $r;
}
