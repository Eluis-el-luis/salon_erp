<?php

namespace App\Http\Controllers;

use App\Models\RetiroPropietario;
use App\Services\ContabilidadService;
use App\Services\OrigenFondosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RetiroController extends Controller
{
    public function index()
    {
        $retiros = RetiroPropietario::with('usuario')->orderBy('fecha', 'desc')->get();
        return view('retiros.index', compact('retiros'));
    }

    public function store(Request $request)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $validated = $request->validate([
            'fecha' => 'required|date',
            'monto' => 'required|numeric|min:0.01',
            'moneda' => 'required|in:nio,usd',
            'metodo_pago' => 'required|in:efectivo,banco',
            'concepto' => 'required|string|max:255',
            // Fase 3: origen del dinero (caja abierta, por defecto la propia; o cuenta bancaria de la moneda del retiro).
            'sesion_caja_id' => 'nullable|integer|min:1',
            'cuenta_bancaria_id' => 'nullable|integer|min:1',
        ]);

        DB::beginTransaction();

        try {
            $origenes = app(OrigenFondosService::class);
            $moneda = strtoupper($validated['moneda']);
            $origen = $origenes->resolver($validated['metodo_pago'], $request->filled('sesion_caja_id') ? (int) $request->sesion_caja_id : null,
                $request->filled('cuenta_bancaria_id') ? (int) $request->cuenta_bancaria_id : null, $moneda);
            $monto = round((float) $validated['monto'], 2);
            $origenes->exigirFondos($origen, $monto);

            // Decisión 3 del arqueo: en USD, patrimonio a la tasa oficial del día del retiro (sin ella se rechaza); los
            // dólares salen del origen a su valor en libros (costo promedio de la caja o, en banco, la tasa oficial).
            $contabilidad = new ContabilidadService();
            $tasaOficial = $moneda === 'USD' ? $contabilidad->tasaOficialUsd($validated['fecha']) : null;
            $tasaLibro = $moneda === 'USD' ? ($origen->esCaja() ? $origenes->tasaValoracion($origen) : $tasaOficial) : null;
            $montoNio = $moneda === 'USD' ? round($monto * $tasaOficial, 2) : $monto;

            $retiro = RetiroPropietario::create([
                'fecha' => $validated['fecha'],
                'monto' => $monto,
                'moneda' => $validated['moneda'],
                'metodo_pago' => $validated['metodo_pago'],
                'concepto' => $validated['concepto'],
                'user_id' => auth()->id(),
                'tasa_oficial' => $tasaOficial,
                'monto_nio' => $montoNio,
            ]);

            $asientoId = $contabilidad->contabilizarRetiroPropietario($retiro, $validated['metodo_pago'], $origenes->cuentaContable($origen),
                $moneda === 'USD' ? round($monto * $tasaLibro, 2) : null);
            $origenes->registrarSalida($origen, $monto, 'retiro_propietario', 'retiro_propietario', (int) $retiro->id, $asientoId,
                'Retiro del propietario: '.$validated['concepto'], $tasaLibro, $validated['fecha']);

            // Bitácora (regla del 2026-12-22): una fila por retiro, en la misma transacción; si falla, el retiro se revierte.
            // Se guarda lo solicitado (moneda y monto) y lo asentado en córdobas contra patrimonio (a la tasa oficial en USD).
            app(\App\Services\BitacoraService::class)->registrarOperacion('retiro.registrar', 'retiro_propietario', (int) $retiro->id, $monto, $validated['moneda'], [
                'metodo_pago' => $validated['metodo_pago'],
                'concepto' => $validated['concepto'],
                'fecha' => $validated['fecha'],
                'monto_asentado_nio' => number_format($montoNio, 2, '.', ''),
                'asiento' => 'RET-'.str_pad($retiro->id, 5, '0', STR_PAD_LEFT),
                'origen' => $origen->paraBitacora(),
            ], $tasaOficial);

            DB::commit();

            return back()->with('success', 'Retiro de propietario registrado y contabilizado contra Patrimonio.');
        } catch (\App\Exceptions\ContabilidadException $e) {
            DB::rollBack();

            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al registrar retiro de propietario', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);
            return back()->withErrors(['error' => 'Error al registrar el retiro. Contacte al administrador.']);
        }
    }
}
