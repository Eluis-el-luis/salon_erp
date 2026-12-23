<?php

namespace Tests\Support;

use App\Models\Adelanto;
use App\Models\AdelantoCuota;
use App\Models\Articulo;
use App\Models\ComisionGenerada;
use App\Models\Empleado;
use App\Models\FacturaCompra;
use App\Models\FormulaServicio;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\SesionCaja;
use App\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Escenario comun de las pruebas de bitacora de operaciones de dinero e inventario (mismo montaje que la
 * caracterizacion contable): alvaro con caja abierta, un proveedor, inventario para vender y compras por HTTP.
 * Requiere DatabaseTransactions en la clase que lo use. Llamar a prepararEscenario() desde setUp().
 */
trait EscenarioOperaciones
{
    protected Usuario $alvaro;

    protected SesionCaja $caja;

    protected Servicio $servicio;

    protected Articulo $shampoo;

    protected Articulo $tinte;

    protected Proveedor $proveedor;

    protected function prepararEscenario(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');

        $this->seed(RoleSeeder::class);
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);

        $this->alvaro = $this->crearUsuario('alvaro-esc@t.com', 'alvaro', 'Álvaro (Propietario)');
        $this->actingAs($this->alvaro);

        $this->caja = SesionCaja::create([
            'user_id' => $this->alvaro->id, 'monto_apertura' => 5000, 'estado' => 'abierta', 'fecha_apertura' => now(),
        ]);

        $this->proveedor = Proveedor::create(['name' => 'Distribuidora Test', 'credit_days' => 15]);
    }

    protected function terminarEscenario(): void
    {
        Carbon::setTestNow();
    }

    protected function crearUsuario(string $email, string $role, string $nombreRol, array $extra = []): Usuario
    {
        return Usuario::create(array_merge([
            'name' => ucfirst($role), 'email' => $email, 'password' => 'password', 'role' => $role,
            'role_id' => Rol::where('name', $nombreRol)->firstOrFail()->id, 'is_active' => true,
        ], $extra));
    }

    protected function crearShampoo(): Articulo
    {
        return $this->shampoo = Articulo::create([
            'producto' => 'Shampoo Test', 'type' => 'producto_venta', 'precio_c' => 300, 'precio_usd' => 0,
            'existencia_actual' => 0, 'is_fractionable' => false, 'unit_measure' => 'und', 'total_volume' => 0, 'current_volume' => 0,
        ]);
    }

    protected function crearTinte(): Articulo
    {
        return $this->tinte = Articulo::create([
            'producto' => 'Tinte Test 1L', 'type' => 'producto_interno', 'precio_c' => 0, 'precio_usd' => 0,
            'existencia_actual' => 0, 'is_fractionable' => true, 'unit_measure' => 'ml', 'total_volume' => 1000, 'current_volume' => 0,
        ]);
    }

    /** Compra por HTTP (el flujo real) y devuelve la factura. */
    protected function comprar(array $lineas, array $extra = []): FacturaCompra
    {
        $r = $this->postJson('/inventario/comprar', array_merge([
            'provider_id' => $this->proveedor->id, 'condicion_pago' => 'credito', 'articulos' => $lineas,
        ], $extra));
        $r->assertStatus(201);

        return FacturaCompra::findOrFail($r->json('factura_id'));
    }

    /**
     * 10 shampoo a costo 50 y 5 botellas de tinte a costo 200 (a crédito); servicio de 1000 que consume 100 ml de tinte.
     * Fase 3 (dato de entrada): era de contado en efectivo, que entonces no salía de ninguna caja; desde la fase 3 una
     * compra de contado sí sale de la caja, y estas pruebas miden el arqueo de las ventas: la compra va a crédito para no
     * tocar el efectivo que miden. La compra de contado tiene sus propias pruebas (CompraYAbonoConOrigenTest).
     */
    protected function prepararInventarioParaVender(): void
    {
        $this->crearShampoo();
        $this->crearTinte();
        $this->comprar([
            ['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50],
            ['id' => $this->tinte->id, 'cantidad' => 5, 'costo' => 200],
        ]);

        $this->servicio = Servicio::create(['name' => 'Tinte y Peinado', 'price' => 1000, 'duration' => 60, 'is_active' => true]);
        FormulaServicio::create(['service_id' => $this->servicio->id, 'item_id' => $this->tinte->id, 'quantity_used' => 100]);
    }

    protected function carritoServicioMasProducto(): array
    {
        return [
            ['id' => $this->servicio->id, 'precio_c' => 1000, 'quantity' => 1, 'type' => 'servicio'],
            ['id' => $this->shampoo->id, 'precio_c' => 300, 'quantity' => 1, 'type' => 'producto_venta'],
        ];
    }

    protected function carritoSoloServicio(): array
    {
        return [['id' => $this->servicio->id, 'precio_c' => 1000, 'quantity' => 1, 'type' => 'servicio']];
    }

    /**
     * Estilista con salario 10000, comisión congelada 3000, cuota de adelanto 2000 y propina 500 registrada por la ruta
     * real (POST /rrhh/propinas). Periodo de la corrida: 2026-11-01 a 2026-11-15. Devuelve [Empleado, Usuario].
     */
    protected function montarNomina(): array
    {
        $colaborador = $this->crearUsuario('estilista-nom@t.com', 'estilista', 'Estilista', ['salario_fijo' => 10000]);
        $empleado = Empleado::crearParaUsuario($colaborador, ['salario_base' => 10000, 'fecha_ingreso' => '2026-01-01']);

        $ventaId = DB::table('sales')->insertGetId([
            'cashier_id' => $colaborador->id, 'subtotal' => 10000, 'total' => 10000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        ComisionGenerada::create([
            'empleado_id' => $colaborador->id, 'venta_id' => $ventaId, 'monto_venta' => 10000,
            'porcentaje_aplicado' => 30, 'monto_comision' => 3000, 'fecha' => '2026-11-05', 'estado' => 'pendiente',
        ]);

        $adelanto = Adelanto::create([
            'user_id' => $colaborador->id, 'date' => '2026-11-01', 'amount' => 2000, 'type' => 'debe', 'description' => 'Adelanto (test)',
        ]);
        AdelantoCuota::create([
            'adelanto_id' => $adelanto->id, 'numero_cuota' => 1, 'fecha_vencimiento' => '2026-11-10',
            'monto' => 2000, 'estado' => 'pendiente', 'monto_pagado' => 0,
        ]);

        $this->post('/rrhh/propinas', ['employee_id' => $empleado->id, 'fecha' => '2026-11-05', 'monto' => 500])->assertRedirect();

        return [$empleado, $colaborador];
    }

    /** Vende por el endpoint real y devuelve el id de la venta creada. */
    protected function vender(array $payload, int $status = 201): int
    {
        $this->postJson('/sales', $payload)->assertStatus($status);

        return (int) DB::table('sales')->max('id');
    }
}
