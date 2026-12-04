<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use App\Models\SesionCaja;
use App\Models\CuentaBancaria;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     * IMPORTANTE: morphMap debe registrarse ANTES de que se resuelva cualquier modelo
     * que use relaciones polimórficas (OperacionCambio, FondosService, etc.)
     * Incluye ambos nombres: el actual (SesionCaja) y el legado (CashSession)
     * que existe en datos históricos de la BD.
     */
    public function register(): void
    {
        // Coordination context only; this does not register any refund authorization.
        $this->app->scoped(\App\Services\CashRefundService::class);
        $this->app->singleton(\App\Services\CashDemoBoundary::class);
        Relation::morphMap([
            'App\Models\SesionCaja' => SesionCaja::class,
            'App\Models\CashSession' => SesionCaja::class,  // Legacy: datos históricos en BD
            'App\Models\CuentaBancaria' => CuentaBancaria::class,
        ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Inactive by default: installing callbacks neither opens PDO nor grants F1c authority.
        $boundary = $this->app->make(\App\Services\CashDemoBoundary::class);
        $events = $this->app->make('events');
        $events->listen(\Illuminate\Database\Events\ConnectionEstablished::class,
            fn ($event) => $boundary->attach($event->connection));
        foreach ($this->app->make('db')->getConnections() as $connection) $boundary->attach($connection);
        foreach (['saving', 'deleting', 'restoring'] as $event) {
            $events->listen('eloquent.'.$event.': *', function ($name, $data) use ($boundary, $event) {
                $boundary->model($data[0], $event);
            });
        }
    }
}
