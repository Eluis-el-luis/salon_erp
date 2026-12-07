<?php
declare(strict_types=1);
$v=['run_id'=>'__RUN__','hostname'=>gethostname(),'effective_uid'=>posix_geteuid(),'principal'=>posix_getpwuid(posix_geteuid())['name'],'PHP'=>PHP_VERSION,'PID'=>getmypid(),'network_interfaces'=>array_values(array_diff(scandir('/sys/class/net'),['.','..']))];
$v['accepted']=$v['hostname']==='salon-w15'&&$v['effective_uid']===0&&$v['network_interfaces']===['lo'];
echo "\nW15R1|__RUN__|__DATA_TAG__|".base64_encode(json_encode($v,JSON_THROW_ON_ERROR))."\n";exit($v['accepted']?0:3);
