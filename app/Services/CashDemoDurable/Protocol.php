<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;

final class Protocol
{
    public const VERSION=2;
    public const RUN_STATES=['PREPARED','ARMED','DRAINING','CLOSED','FAILED','RECOVERY_REQUIRED'];
    public const KINDS=['PREPARE','OPEN','SALE','REFUND','POSITION','DRAIN','CLOSE','RECOVERY'];
    public static function hash(array $intent):string
    {
        $normalize=static function(mixed $v)use(&$normalize):mixed{
            if(is_float($v)||is_object($v)||is_resource($v))throw new \DomainException('Only exact scalar/array intent values');
            if(!is_array($v))return$v;
            if(!array_is_list($v))ksort($v,SORT_STRING);
            foreach($v as$k=>&$value){if(is_string($k)&&preg_match('/pin|password|secret|token|cookie|authorization/i',$k))throw new \DomainException('Sensitive intent field prohibited');$value=$normalize($value);}unset($value);return$v;
        };
        return hash('sha256',json_encode($normalize($intent),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }
    public static function require(bool $value,string $reason):void{if(!$value)throw new \DomainException($reason);}
    public static function next(int $generation):int{self::require($generation>=0&&$generation<PHP_INT_MAX,'Generation exhausted');return$generation+1;}
}
