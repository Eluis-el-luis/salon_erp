<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W08Support.php';
function labW08Application(PDO $db):array
{
    $r=labW05Application($db,8001,'w08');
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-31 15:00:00','America/Managua'));
    // Same versioned technical defaults as W07, without dotenv or new policies.
    config(['salon.nomina'=>['inss_empleado'=>0.07,'inss_empleador'=>0.185,'ir_exento'=>100000,'ir_tasa'=>0.15,'jornada_horas_diarias'=>8,'dias_nomina_mes'=>30]]);
    return $r;
}
