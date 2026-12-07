<?php
declare(strict_types=1);
// Anonymous stdin only; caller captures stdout privately, never in evidence.
$password=stream_get_contents(STDIN);
if(strlen($password)<32)exit(2);
$hash=crypt($password,'$6$rounds=100000$'.bin2hex(random_bytes(8)).'$');
if(!str_starts_with($hash,'$6$'))exit(3);
echo $hash;
