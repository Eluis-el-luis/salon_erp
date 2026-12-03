<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/W02Support.php';

function labW02Application(PDO $runtime, int $actor): array
{
    $connection=labApplication($runtime);
    // Routing only: all database methods/transactions are Laravel's real ones.
    $manager=new class(app(),new \Illuminate\Database\Connectors\ConnectionFactory(app()),$connection) extends \Illuminate\Database\DatabaseManager {
        public function __construct($app,$factory,private \Illuminate\Database\MySqlConnection $only) {
            parent::__construct($app,$factory); $this->connections=['lab'=>$only];
        }
        public function connection($name=null) {
            if ($name!==null && $name!=='lab') { throw new RuntimeException('Alternative database forbidden'); }
            return $this->only;
        }
    };
    app()->instance('db',$manager);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('db');
    \Illuminate\Database\Eloquent\Model::setConnectionResolver($manager);
    $events=new \Illuminate\Events\Dispatcher(app());
    $connection->setEventDispatcher($events);
    config(['auth'=>['defaults'=>['guard'=>'lab-fixed'],'guards'=>['lab-fixed'=>['driver'=>'lab-fixed']]]]);
    $auth=new \Illuminate\Auth\AuthManager(app());
    $auth->extend('lab-fixed',static fn()=>new \Illuminate\Auth\RequestGuard(
        static fn()=>new \Illuminate\Auth\GenericUser(['id'=>$actor]),
        \Illuminate\Http\Request::create('http://127.0.0.1/lab-w02')
    ));
    app()->instance('auth',$auth);
    $session=new \Illuminate\Session\Store('lab-w02',new \Illuminate\Session\ArraySessionHandler(120));
    $url=new \Illuminate\Routing\UrlGenerator(new \Illuminate\Routing\RouteCollection,\Illuminate\Http\Request::create('http://127.0.0.1/lab-w02'));
    $redirect=new \Illuminate\Routing\Redirector($url); $redirect->setSession($session);
    app()->instance('redirect',$redirect); app()->instance('session',$session);
    app()->instance('log',new \Monolog\Logger('lab-w02',[new \Monolog\Handler\StreamHandler(LabIdentity::ROOT.'/logs/w02-runtime.log')]));
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('auth');
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('log');
    if (array_keys(config('database.connections'))!==['lab'] || $manager->connection()->getPdo()!==$runtime || $manager->connection()->getReadPdo()!==$runtime || auth()->id()!==$actor) { throw new RuntimeException('Bootstrap identity rejected'); }
    return [$connection,$session];
}
