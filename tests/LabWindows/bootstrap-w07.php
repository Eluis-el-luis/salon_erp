<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
require_once __DIR__.'/W07Support.php';
function labW07Application(PDO $db):array
{
    $r=labW05Application($db,7001,'w07');
    // Exact versioned defaults, not a legal/tax approval or environment configuration.
    config(['salon.nomina'=>['inss_empleado'=>0.07,'inss_empleador'=>0.185,'ir_exento'=>100000,'ir_tasa'=>0.15,'jornada_horas_diarias'=>8,'dias_nomina_mes'=>30]]);
    return $r;
}
