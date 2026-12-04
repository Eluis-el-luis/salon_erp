<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoI;

use App\Models\SesionCaja;
use Illuminate\Database\{MySqlConnection,ConnectionResolver,Eloquent\Model};
use PHPUnit\Framework\TestCase;

final class TraditionalSessionTest extends TestCase
{
    public function test_real_legacy_opening_selector_skips_prospective_closes_without_requiring_new_sql_columns():void
    {
        self::assertSame([],\PDO::getAvailableDrivers());
        $db=new class extends MySqlConnection{
            public array $queries=[];
            public function __construct(){parent::__construct(fn()=>throw new \LogicException('No PDO'),'isolated');}
            public function cursor($sql,$bindings=[],$useReadPdo=true,array $fetchUsing=[]){
                $this->queries[]=$sql;
                yield(object)['id'=>12,'estado'=>'cerrada','cash_refund_version'=>1,'monto_fisico'=>'200.00'];
                yield(object)['id'=>11,'estado'=>'cerrada','monto_fisico'=>'30.00'];
            }
        };
        $resolver=new ConnectionResolver(['isolated'=>$db]);$resolver->setDefaultConnection('isolated');$old=Model::getConnectionResolver();Model::setConnectionResolver($resolver);
        try{self::assertSame(11,(int)SesionCaja::ultimaCerradaTradicional()->id);self::assertStringNotContainsString('cash_refund_version',$db->queries[0]);}
        finally{if($old){Model::setConnectionResolver($old);}else{Model::unsetConnectionResolver();}}
    }
}
