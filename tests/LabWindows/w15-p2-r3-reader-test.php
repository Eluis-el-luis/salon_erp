<?php
declare(strict_types=1);
define('W15_R3_TEST',true);require __DIR__.'/w15-p2-r3-health.php';
$n=0;function checkR3(bool$v):void{global$n;if(!$v)throw new RuntimeException('R3 assertion '.($n+1));$n++;}
$path='/run/w15-mysql/mysqld.pid';
foreach(['missing','unreadable']as$kind){$r=r3PidRead($path,fn($p)=>false);checkR3($r['status']==='READ_FAILED'&&$r['pid']===null&&!$r['authority']);checkR3(r3PidCompare($r,123,true)['service_available_not_inferred_from_pidfile']);}
foreach(['','0','1','-12','12x','12; echo x','99999999999999999999',"12\n34"]as$bad){$r=r3PidRead($path,fn($p)=>$bad);checkR3($r['status']==='INVALID_CONTENT'&&$r['pid']===null);}
$r=r3PidRead($path,fn($p)=>"123\n");checkR3($r['pid']===123&&!$r['authority']);checkR3(r3PidCompare($r,123,true)['comparison']==='MATCH');checkR3(r3PidCompare($r,456,true)['comparison']==='STALE_OR_DIFFERENT');checkR3(!r3PidCompare($r,0,false)['service_available_not_inferred_from_pidfile']);
$r=r3PidRead(__DIR__.'/R3-ABSENT-PID-FILE');checkR3($r['status']==='READ_FAILED'&&is_string($r['error']));
checkR3(r3Properties("MainPID=123\nActiveState=active\n")===['MainPID'=>'123','ActiveState'=>'active']);
echo json_encode(['passed'=>true,'assertions'=>$n,'scope'=>'REAL_PID_READER_WITH_EXPLICIT_FS_PROCESS_DOUBLES_NO_SQL_NO_VM'])."\n";
