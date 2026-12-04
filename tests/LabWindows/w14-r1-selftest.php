<?php
declare(strict_types=1);
if(php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new RuntimeException('Offline PHP -n required');
require dirname(__DIR__,2).'/vendor/autoload.php';require __DIR__.'/W14R1Contract.php';
$r=W14R1Contract::selftest();echo json_encode(['status'=>'passed','assertions_passed'=>$r['assertions_passed'],'original_DDL_assertions'=>$r['original_DDL_selftest']['assertions_passed'],'SQL_executed'=>0]);
