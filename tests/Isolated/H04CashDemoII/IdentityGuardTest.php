<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoII;
require_once dirname(__DIR__,2).'/Support/CashDemoDoubles.php';
require_once dirname(__DIR__,2).'/LabWindows/Identity.php';

use App\Contracts\CashDemoAuthority;
use App\Models\SesionCaja;
use App\Services\CashDemoBoundary;
use App\Support\{CashDemoContext,CashDemoScope};
use Illuminate\Database\{Connection,Eloquent\Model};
use Illuminate\Foundation\Application;
use Illuminate\Config\Repository;
use PHPUnit\Framework\{TestCase,Attributes\DataProvider};
use Tests\Support\CashDemo\ProbeConnection;

final class GrantStatement extends \PDOStatement
{
    public function __construct(private array $rows){}
    public function fetchAll(int$mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return array_map(static fn($s)=>[$s],$this->rows);}
}
final class GrantPdo extends \PDO
{
    public function __construct(private array $rows){}
    public function query(string$query,?int$fetchMode=null,mixed ...$args):\PDOStatement|false
    {
        if($query!=='SHOW GRANTS FOR CURRENT_USER()')throw new \LogicException('No other SQL in grant double');
        return new GrantStatement($this->rows);
    }
}

final class IdentityGuardTest extends TestCase
{
    private const USAGE='GRANT USAGE ON *.* TO `lab_w01_runtime`@`127.0.0.1`';
    private const GRANT='GRANT SELECT, INSERT, UPDATE, DELETE ON `salon_lab_core`.* TO `lab_w01_runtime`@`127.0.0.1`';
    public function test_real_grant_validator_accepts_reordered_exact_set_without_driver():void
    {
        $rows=[self::USAGE,str_replace('SELECT, INSERT, UPDATE, DELETE','DELETE, SELECT, UPDATE, INSERT',self::GRANT)];
        self::assertSame($rows,\LabIdentity::grants(new GrantPdo($rows),'lab_w01_runtime'));
        self::assertSame([],\PDO::getAvailableDrivers());
    }
    public static function grants():array{return[
        'missing'=>[[self::USAGE]],
        'DDL extra'=>[[self::USAGE,str_replace('DELETE','DELETE, ALTER',self::GRANT)]],
        'wrong account'=>[[self::USAGE,str_replace('lab_w01_runtime','another',self::GRANT)]],
        'wrong host'=>[[self::USAGE,str_replace('127.0.0.1','localhost',self::GRANT)]],
        'other schema'=>[[self::USAGE,str_replace('salon_lab_core','other_schema',self::GRANT)]],
        'global privilege'=>[[self::USAGE,self::GRANT,'GRANT PROCESS ON *.* TO `lab_w01_runtime`@`127.0.0.1`']],
        'role'=>[[self::USAGE,self::GRANT,'GRANT `unexpected_role`@`%` TO `lab_w01_runtime`@`127.0.0.1`']],
        'grant option'=>[[self::USAGE,self::GRANT.' WITH GRANT OPTION']],
        'table extra'=>[[self::USAGE,self::GRANT,'GRANT ALTER ON `salon_lab_core`.`sales` TO `lab_w01_runtime`@`127.0.0.1`']],
    ];}
    #[DataProvider('grants')]
    public function test_real_grant_validator_rejects_missing_excess_identity_or_role(array$rows):void
    {
        $this->expectException(\RuntimeException::class);\LabIdentity::grants(new GrantPdo($rows),'lab_w01_runtime');
    }
    public static function scopes():array{return[['uuid','00000000-0000-0000-0000-000000000000'],['schema','other_schema'],['port',3306],['host','192.0.2.1'],['contractHash','altered'],['datadir','E:/other/data/']];}
    #[DataProvider('scopes')]
    public function test_real_boundary_rejects_forged_identity_before_authority_or_coordinator(string$field,mixed$value):void
    {
        $previous=\Illuminate\Container\Container::getInstance();$app=new Application(dirname(__DIR__,3));
        $app->instance('env','testing');$app->instance('config',new Repository(['salon'=>['cash_refund'=>['demo_boundary_enabled'=>true,'enabled'=>false]]]));
        $values=['uuid'=>'9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b','schema'=>'salon_lab_core','host'=>'127.0.0.1','port'=>3317,'datadir'=>'E:/salon-lab-w01/data/',
            'connectionId'=>1,'sessionId'=>9,'ownerId'=>7,'runId'=>'ISOLATED','version'=>1,'contractHash'=>CashDemoBoundary::contractHash()];$values[$field]=$value;
        $authority=new class(new CashDemoScope(...$values)) implements CashDemoAuthority{
            public int $afterScope=0;public function __construct(private CashDemoScope$s){}
            public function scope(Connection$c):CashDemoScope{return$this->s;}
            public function verify(Connection$c,CashDemoScope$s):void{$this->afterScope++;}
            public function acquire(Connection$c,CashDemoScope$s,int$t):void{$this->afterScope++;}
            public function assertHeld(Connection$c,CashDemoScope$s):void{$this->afterScope++;}
            public function release(Connection$c,CashDemoScope$s):void{$this->afterScope++;}
            public function transition(Connection$c,CashDemoScope$s,string$t):void{$this->afterScope++;}
            public function openedScope(Connection$c,CashDemoScope$s,SesionCaja$m):CashDemoScope{throw new \LogicException('Unreachable');}
            public function assertQuery(CashDemoContext$c,string$s,array$b):void{throw new \LogicException('Unreachable');}
            public function assertModel(CashDemoContext$c,Model$m,string$e):void{throw new \LogicException('Unreachable');}
        };
        $boundary=new CashDemoBoundary;$rejected=false;
        try{$boundary->arm(new ProbeConnection,$authority);}catch(\App\Exceptions\ContabilidadException){$rejected=true;}
        finally{\Illuminate\Container\Container::setInstance($previous);}
        self::assertTrue($rejected);self::assertSame(0,$authority->afterScope);self::assertFalse($boundary->active());
    }
}
