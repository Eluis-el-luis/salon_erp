<?php
declare(strict_types=1);
ini_set('zend.exception_ignore_args','1');ini_set('display_errors','0');
try {
 $root='E:/laragon/www/salon-demo-202612';require $root.'/vendor/autoload.php';
 $values=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.schema'));
 $private=stream_get_contents(STDIN);
 if(!is_string($private)||$private===''||!hash_equals($private,$values['DB_PASSWORD']??'')) throw new RuntimeException('Private credential mismatch');
 unset($private,$values);echo "SECRET_VERIFIED\n";
}catch(Throwable){fwrite(STDERR,"Private credential check failed. No SQL opened.\n");exit(1);}
