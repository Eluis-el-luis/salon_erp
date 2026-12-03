<?php
declare(strict_types=1);

require __DIR__.'/Identity.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Illuminate\Config\Repository;
use Illuminate\Contracts\Routing\ResponseFactory as ResponseFactoryContract;
use Illuminate\Database\ConnectionResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Providers\FoundationServiceProvider;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\DatabasePresenceVerifier;
use Illuminate\Validation\Factory;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory as ViewFactory;
use Illuminate\View\FileViewFinder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Events\Dispatcher;

/** Minimal real Laravel components; no app bootstrap/providers/config/cache/env. */
function labApplication(PDO $runtime): MySqlConnection
{
    $app = new Application(LabIdentity::ROOT);
    $app->instance('env', 'testing');
    $app->instance('config', new Repository([
        'app' => ['env' => 'testing', 'timezone' => 'America/Managua'],
        'salon' => ['inventory_fractional_v2' => false, 'shared_services' => ['enabled' => false, 'sql_verified' => false]],
        'database' => ['default' => 'lab', 'connections' => ['lab' => ['database' => LabIdentity::SCHEMA, 'username' => 'lab_w01_runtime']]],
    ]));
    date_default_timezone_set('America/Managua');
    $app->instance('date', new DateFactory);
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    // Existing verified PDO only. No connector, closure, URL, read/write replica or reconnect.
    $connection = new MySqlConnection($runtime, LabIdentity::SCHEMA, '', ['name' => 'lab', 'driver' => 'mysql', 'database' => LabIdentity::SCHEMA, 'prefix' => '']);
    $connection->setReconnector(static function (): never { throw new RuntimeException('Lab reconnect forbidden'); });
    $resolver = new ConnectionResolver(['lab' => $connection]);
    $resolver->setDefaultConnection('lab');
    $app->instance('db', $resolver);
    Model::setConnectionResolver($resolver);

    $translator = new Translator(new ArrayLoader, 'es');
    $validator = new Factory($translator, $app);
    $validator->setPresenceVerifier(new DatabasePresenceVerifier($resolver));
    $app->instance('validator', $validator);
    $app->instance(\Illuminate\Contracts\Validation\Factory::class, $validator);
    // Registers Laravel's real Request::validate macro, without booting the provider.
    (new FoundationServiceProvider($app))->registerRequestValidation();

    // Real JSON ResponseFactory; no view is rendered and no session is opened.
    $files = new Filesystem;
    $views = new ViewFactory(new EngineResolver, new FileViewFinder($files, []), new Dispatcher($app));
    $request = \Illuminate\Http\Request::create('http://127.0.0.1/lab', 'POST');
    $url = new UrlGenerator(new RouteCollection, $request);
    $redirect = new Redirector($url);
    $app->instance(ResponseFactoryContract::class, new ResponseFactory($views, $redirect));
    if (\App\Services\CapturaConsumoService::activa() || config('salon.shared_services.enabled') !== false || config('salon.shared_services.sql_verified') !== false) {
        throw new RuntimeException('Prospective gate unexpectedly active');
    }
    return $connection;
}
