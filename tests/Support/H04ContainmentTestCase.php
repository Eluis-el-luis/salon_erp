<?php

namespace Tests\Support;

use App\Http\Controllers\VentaController;
use App\Models\Usuario;
use App\Services\NotificationService;
use Illuminate\Cache\{ArrayStore, RateLimiter, Repository as CacheRepository};
use Illuminate\Config\Repository;
use Illuminate\Database\ConnectionResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\{ArrayLoader, Translator};
use Illuminate\Validation\Factory;
use Mockery;
use PHPUnit\Framework\TestCase;

/** Controlador, PIN y lecturas/bloqueos de servicios reales sobre un doble en memoria. */
abstract class H04ContainmentTestCase extends TestCase
{
    protected H04ContainmentMemory $db;
    protected VentaController $controller;
    protected Store $session;
    protected Application $app;
    private $previousResolver;
    private Factory $validator;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame([], \PDO::getAvailableDrivers());
        $this->app = new Application(dirname(__DIR__, 2));
        $this->app->instance('env', 'local');
        $this->app->instance('config', new Repository(['salon' => [
            'inventory_fractional_v2' => false, 'seguridad' => ['roles_supervisor' => ['alvaro']],
            'shared_services' => ['enabled' => false, 'sql_verified' => false],
        ]]));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        $this->db = new H04ContainmentMemory;
        $this->app->instance('db', $this->db);
        $this->previousResolver = Model::getConnectionResolver();
        $resolver = new ConnectionResolver(['isolated' => $this->db]);
        $resolver->setDefaultConnection('isolated');
        Model::setConnectionResolver($resolver);

        $hash = new BcryptHasher(['rounds' => 4]);
        $this->app->instance('hash', $hash);
        $this->app->instance(RateLimiter::class, new RateLimiter(new CacheRepository(new ArrayStore)));
        $this->db->rows['users'] = [
            7 => ['id' => 7, 'role' => 'cajera', 'is_active' => true, 'pin_seguridad' => $hash->make('1234')],
            70 => ['id' => 70, 'role' => 'alvaro', 'is_active' => true, 'pin_seguridad' => $hash->make('4321')],
        ];
        $actor = new Usuario;
        $actor->setRawAttributes($this->db->rows['users'][7]);
        $auth = Mockery::mock(\Illuminate\Contracts\Auth\Factory::class);
        $auth->shouldReceive('id')->andReturn(7);
        $auth->shouldReceive('user')->andReturn($actor);
        $this->app->instance('auth', $auth);
        $this->app->instance(\Illuminate\Contracts\Auth\Factory::class, $auth);
        $log = Mockery::mock();
        $log->shouldReceive('info')->zeroOrMoreTimes();
        $log->shouldNotReceive('error'); // Un error técnico no se confunde con rechazo de dominio.
        $this->app->instance('log', $log);
        $this->session = new Store('h04-f1a-memory', new ArraySessionHandler(120));
        $redirect = Mockery::mock(\Illuminate\Routing\Redirector::class);
        $redirect->shouldReceive('back')->andReturnUsing(function () {
            $response = new RedirectResponse('/ventas');
            $response->setSession($this->session);
            return $response;
        });
        $this->app->instance('redirect', $redirect);
        $this->validator = new Factory(new Translator(new ArrayLoader, 'es'));
        $this->app->instance('validator', $this->validator);
        $this->controller = new VentaController(Mockery::mock(NotificationService::class));
        $this->db->rows['sales'][9] = ['id' => 9, 'cashier_id' => 7, 'appointment_id' => null,
            'status' => 'pagada', 'payload_aprobacion' => '{"synthetic":true}', 'annulment_evidence' => null,
            'service_contract_version' => null, 'total' => '200.00', 'updated_at' => '2026-12-01 12:00:00'];
        $this->db->rows['sale_details'][51] = ['id' => 51, 'sale_id' => 9, 'item_id' => 30,
            'service_id' => null, 'quantity' => '2.00', 'consumption_snapshot' => null];
        $this->db->rows['items'][30] = ['id' => 30, 'type' => 'producto', 'is_fractionable' => false,
            'existencia_actual' => '8', 'costo_promedio' => '38.750000', 'deleted_at' => null];
        $this->db->rows['lotes'] = [
            60 => ['id' => 60, 'item_id' => 30, 'cantidad_disponible' => '3', 'costo_unitario' => '20.000000'],
            61 => ['id' => 61, 'item_id' => 30, 'cantidad_disponible' => '5', 'costo_unitario' => '50.000000'],
        ];
    }

    protected function request(array $replace = []): Request
    {
        $request = new class extends Request {
            public Factory $factory;
            public function validate(array $rules, ...$params): array
            {
                return $this->factory->make($this->all(), $rules)->validate();
            }
        };
        $request->factory = $this->validator;
        $request->replace(array_replace(['motivo' => 'Recepción sintética declarada en arnés aislado', 'pin_supervisor' => '4321'], $replace));
        return $request;
    }

    protected function assertRejectedWithoutWrites(array $before, string $message): void
    {
        self::assertFalse($this->session->has('success'));
        self::assertStringContainsString($message, $this->session->get('error', ''));
        self::assertSame([], $this->db->writes, 'El rechazo debe preceder incluso a intentos de UPDATE/INSERT.');
        self::assertSame($before, $this->db->rows);
        self::assertSame(['begin', 'rollback'], $this->db->transactionsTrace);
        self::assertSame(0, $this->db->transactionLevel());
    }

    protected function tearDown(): void
    {
        try {
            Mockery::close();
        } finally {
            if ($this->previousResolver) Model::setConnectionResolver($this->previousResolver);
            else Model::unsetConnectionResolver();
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            \Illuminate\Container\Container::setInstance(null);
        }
        parent::tearDown();
    }
}
