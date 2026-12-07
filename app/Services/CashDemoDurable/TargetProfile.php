<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;

/** Technical approval hash comes from the trusted launcher, NEVER request input. */
final readonly class TargetProfile
{
    private function __construct(public array $manifest,public string $hash){}
    public static function approvedFile(string $path,string $expectedHash):self
    {
        Protocol::require(is_file($path)&&preg_match('/^[a-f0-9]{64}$/D',$expectedHash)===1&&hash_equals($expectedHash,hash_file('sha256',$path)),'Unapproved target manifest');
        $m=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        Protocol::require(($m['protocol']??null)===Protocol::VERSION&&in_array($m['state']??null,['PENDING_PROVISIONING','SEALED'],true),'Target protocol/state');
        return new self($m,$expectedHash);
    }
    public function assertOperational():void
    {
        $m=$this->manifest;
        Protocol::require($m['state']==='SEALED','PENDING_PROVISIONING: no operational authorization');
        Protocol::require(($m['mysql']??null)==='8.4.3'&&($m['engine']??null)==='InnoDB'&&($m['host']??null)==='127.0.0.1'
            &&is_int($m['port']??null)&&$m['port']>1024&&$m['port']<65536,'Target engine/endpoint');
        Protocol::require(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$m['uuid']??'')===1&&$m['uuid']!=='9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b','New real server UUID required');
        Protocol::require(($m['schema']??null)==='salon_demo_f1c'&&!str_contains(strtolower($m['datadir']??''),'salon-lab-w01')&&($m['datadir']??'')!=='','Segregated schema/datadir');
        foreach(['binary_sha256','config_sha256','contract_sha256','code_sha256','process_policy_sha256','grants_sha256']as$k)
            Protocol::require(preg_match('/^[a-f0-9]{64}$/D',$m[$k]??'')===1,'Missing sealed '.$k);
        Protocol::require(($m['executable']??'')!==''&&($m['runtime_account']??'')!==''&&($m['runtime_account']??'')!=='lab_w01_runtime@127.0.0.1','Dedicated executable/account');
        Protocol::require(($m['roles']??null)===[]&&is_array($m['runtime_grants']??null)&&$m['runtime_grants']!==[],'Sealed grants and roles required');
        Protocol::require(hash_equals($m['grants_sha256'],Protocol::hash($m['runtime_grants'])),'Grant manifest digest mismatch');
        Protocol::require(is_array($m['process_identity']??null)&&($m['process_identity']['principal']??'')!==''
            &&preg_match('/^[a-f0-9]{64}$/D',$m['process_identity']['launcher_hash']??'')===1&&($m['process_identity']['policy_version']??null)===1,'Approved process identity policy required');
    }
}
