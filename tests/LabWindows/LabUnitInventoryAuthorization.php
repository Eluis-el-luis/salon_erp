<?php
declare(strict_types=1);

use App\Contracts\UnitInventoryAuthorization;
use Illuminate\Database\Connection;

/** Lab only: not registered by any normal application provider. */
final class LabUnitInventoryAuthorization implements UnitInventoryAuthorization
{
    public int $calls=0;
    private readonly int $connectionId;
    private readonly array $identity;
    public function __construct(private readonly PDO $pdo,private readonly Connection $connection,private readonly array $schema,private readonly array $os,private readonly array $hashes)
    {
        $this->identity=LabIdentity::verify($pdo,'lab_w01_runtime');$this->connectionId=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
        $connection->setReconnector(static function():never{throw new RuntimeException('R2 reconnect prohibited');});
    }
    public function assertFor(Connection $connection):void
    {
        if($connection!==$this->connection||$connection->getPdo()!==$this->pdo||$connection->getReadPdo()!==$this->pdo||$connection->transactionLevel()<1||!$this->pdo->inTransaction())throw new RuntimeException('R2 capability requires bound transactional PDO');
        if(!app()->environment('testing')||config('labw13r2.run')!==W13R2::RUN||config('salon.unit_inventory.enabled')!==true||array_keys(config('database.connections'))!==['lab']||app('db')->connection()!==$connection)throw new RuntimeException('R2 capability environment/opt-in rejected');
        if($this->os['uuid']!==W13R1Contract::UUID||$this->os['bind']!=='127.0.0.1'||$this->os['port']!==3317||strtoupper($this->os['config_sha256'])!=='999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E')throw new RuntimeException('R2 OS preflight rejected');
        if(strtoupper(hash_file('sha256','E:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqld.exe'))!=='EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E'||strtoupper(hash_file('sha256',LabIdentity::ROOT.'/my.ini'))!==strtoupper($this->os['config_sha256']))throw new RuntimeException('R2 executable/configuration changed');
        if(LabIdentity::verify($this->pdo,'lab_w01_runtime')!==$this->identity||(int)$this->pdo->query('SELECT CONNECTION_ID()')->fetchColumn()!==$this->connectionId)throw new RuntimeException('R2 SQL identity/grants changed');
        if(LabW13::metadata($this->pdo)!==$this->schema||W13R2::hashes()!==$this->hashes)throw new RuntimeException('R2 schema/evidence seal changed');
        if(\App\Services\CapturaConsumoService::activa()||config('salon.shared_services.enabled')!==false||config('salon.shared_services.sql_verified')!==false)throw new RuntimeException('R2 cannot open H03/H04B/H06');
        $this->calls++;
    }
}
