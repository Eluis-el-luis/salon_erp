<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w02.php';
require_once __DIR__.'/W05Support.php';
function labW05Application(PDO $db,int $actor,string $label):array
{
    $result=labW02Application($db,$actor);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-02 15:00:00','America/Managua'));
    if (!preg_match('/^[a-zA-Z0-9_-]+$/D',$label)) { throw new RuntimeException('Logger label rejected'); }
    app()->instance('log',new \Monolog\Logger('lab-w05',[new \Monolog\Handler\StreamHandler(LabIdentity::ROOT.'/logs/w05-'.$label.'.log')]));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('log');
    return $result;
}
