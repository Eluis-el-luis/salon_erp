<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W13R1BContract.php';
$m=W13R1BContract::build();$tests=W13R1BContract::selftest($m);
$p=__DIR__.'/w13-r1b-remaining-ddl.json';if(file_exists($p))throw new RuntimeException('R1B manifest overwrite prohibited');
file_put_contents($p,json_encode($m,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",LOCK_EX);
echo json_encode(['manifest_sha256'=>$m['manifest_sha256'],'satisfied'=>count($m['already_satisfied']),'remaining'=>count($m['remaining']),'selftest'=>$tests]);
