<?php

namespace Database\Seeders;

use App\Models\CuentaBancaria;
use App\Models\MetodoPagoCuenta;
use Illuminate\Database\Seeder;

/**
 * Fase 2a: asignación inicial método de pago + moneda -> cuenta bancaria (metodo_pago_cuentas).
 *
 * Idempotente y prudente: solo crea la fila que falta y solo si existe EXACTAMENTE una cuenta bancaria activa, con cuenta
 * contable, del banco del método (bac -> BAC, lafise -> LAFISE) en esa moneda. Nunca cambia una asignación existente.
 * Lo que no pueda asignar lo avisa y queda sin fila: esos cobros se rechazan hasta que Álvaro los asigne en Bancos.
 * No se ejecuta solo: php artisan db:seed --class=MetodoPagoCuentasSeeder (con respaldo previo).
 */
class MetodoPagoCuentasSeeder extends Seeder
{
    public const BANCO_DEL_METODO = ['bac' => 'BAC', 'lafise' => 'LAFISE'];

    public function run(): void
    {
        foreach (self::BANCO_DEL_METODO as $metodo => $codigoBanco) {
            foreach (MetodoPagoCuenta::MONEDAS as $moneda) {
                if (MetodoPagoCuenta::where('metodo', $metodo)->where('moneda', $moneda)->exists()) {
                    continue;
                }
                $candidatas = CuentaBancaria::where('activa', true)->whereNotNull('cuenta_contable_id')
                    ->whereHas('banco', fn ($q) => $q->where('codigo', $codigoBanco))
                    ->whereHas('moneda', fn ($q) => $q->where('codigo', $moneda))
                    ->orderBy('id')->get();
                if ($candidatas->count() !== 1) {
                    $this->command?->warn("Sin asignar {$metodo}/{$moneda}: hay {$candidatas->count()} cuentas activas de {$codigoBanco} en {$moneda}. Asígnela en Bancos.");

                    continue;
                }
                MetodoPagoCuenta::create(['metodo' => $metodo, 'moneda' => $moneda, 'cuenta_bancaria_id' => $candidatas->first()->id]);
            }
        }
    }
}
