<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CajaChica;
use App\Models\TipoGasto;
use App\Models\MovimientoCajaChica;
use App\Models\CuentaContable;
use App\Models\Usuario;
use App\Services\BitacoraService;
use App\Services\ContabilidadService;
use App\Services\OrigenFondosService;
use App\Traits\AutorizaPinSupervisor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CajaChicaController extends Controller
{
    use AutorizaPinSupervisor;

    public function index()
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        // 1. Truco: Crear tipos de gasto de prueba si no existen
        if (TipoGasto::count() == 0) {
            // Fase B: primer gasto de operación por tipo (no por prefijo 6.%), fuera de los otros egresos.
            $cuentaGasto = CuentaContable::where('tipo', \App\Support\ClaseCuenta::GASTO)->where('permite_movimiento', true)
                ->whereNotIn('id', \App\Support\ClaseCuenta::idsOtrosEgresos())->orderBy('codigo')->first();
            if ($cuentaGasto) {
                TipoGasto::create(['codigo' => 'TG-01', 'nombre' => 'Insumos de Cafetería y Limpieza', 'cuenta_contable_id' => $cuentaGasto->id]);
                TipoGasto::create(['codigo' => 'TG-02', 'nombre' => 'Transporte y Viáticos', 'cuenta_contable_id' => $cuentaGasto->id]);
            }
        }

        // 2. Usar una CAJA CHICA COMPARTIDA (única) para recepcion, admin, contador y alvaro
        // Se busca o crea la caja chica general con código fijo. D10: recepción usa la caja pero
        // nunca queda como responsable; si ella la crea, el responsable inicial es un alvaro activo.
        $esRecepcion = auth()->user()->role === 'recepcion';
        $responsableInicial = $esRecepcion
            ? (Usuario::where('role', 'alvaro')->where('is_active', true)->orderBy('id')->value('id') ?? auth()->id())
            : auth()->id();
        $caja = CajaChica::firstOrCreate(
            ['codigo' => 'CCH-GENERAL', 'estado' => 'activa'],
            ['responsable_id' => $responsableInicial, 'monto_fondo' => 2000]
        );

        // Si la caja existe pero el responsable no es el usuario actual y el usuario es alvaro/admin/contador,
        // actualizamos el responsable al usuario actual para trazabilidad (recepción nunca lo reasigna)
        if (in_array(auth()->user()->role, ['alvaro', 'admin', 'contador']) && $caja->responsable_id !== auth()->id()) {
            $caja->update(['responsable_id' => auth()->id()]);
        }

        $tiposGasto = TipoGasto::orderBy('nombre', 'asc')->get();
        
        // 3. Traer los gastos registrados
        $movimientos = MovimientoCajaChica::with('tipoGasto')
            ->where('caja_chica_id', $caja->id)
            ->orderBy('fecha', 'desc')
            ->orderBy('id', 'desc')
            ->get();
            
        // 4. Calcular saldo matemático
        $totalGastado = $movimientos->sum('monto');
        $saldoDisponible = $caja->monto_fondo - $totalGastado;

        // Fase 3: cajas abiertas de donde puede salir el efectivo (la propia, preseleccionada).
        $cajasAbiertas = \App\Models\SesionCaja::with('usuario')->where('estado', 'abierta')->orderBy('id')->get();

        return view('petty_cash.index', compact('caja', 'tiposGasto', 'movimientos', 'saldoDisponible', 'totalGastado', 'cajasAbiertas'));
    }

    public function store(Request $request)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $request->validate([
            'caja_chica_id' => 'required|exists:cajas_chicas,id',
            'tipo_gasto_id' => 'required|exists:tipos_gasto,id',
            'descripcion' => 'required|string|max:255',
            'monto' => 'required|numeric|min:1',
            // Fase 3: caja abierta de la que sale el efectivo; si no se indica, la caja abierta de quien registra.
            'sesion_caja_id' => 'nullable|integer|min:1',
        ]);

        // DOBLE CONFIRMACIÓN (D10): toda salida de efectivo de caja chica exige el PIN de un
        // autorizador (hoy solo Álvaro); el PIN propio no vale, tampoco para recepción.
        $autorizacion = $this->autorizarAccion($request, 'caja_chica.gasto', ['documento_tipo' => 'caja_chica', 'documento_id' => (int) $request->caja_chica_id]);

        DB::beginTransaction();

        try {
            // CAJ-05: el fondo se bloquea antes de leer su saldo; dos gastos simultáneos se turnan y el segundo
            // ve lo que gastó el primero (antes ambos pasaban con el mismo saldo).
            $caja = CajaChica::whereKey($request->caja_chica_id)->lockForUpdate()->firstOrFail();

            // Validar que la caja tenga dinero suficiente
            $gastado = MovimientoCajaChica::where('caja_chica_id', $caja->id)->sum('monto');
            $disponible = $caja->monto_fondo - $gastado;

            if ($request->monto > $disponible) {
                DB::rollBack();

                return back()->withErrors(['error' => 'No hay fondos suficientes. Saldo disponible: C$ ' . number_format($disponible, 2)]);
            }

            // Fase 3 (mínimo): el efectivo sale de una caja abierta, que debe tenerlo (mismo cálculo del arqueo).
            $origenes = app(OrigenFondosService::class);
            $origen = $origenes->resolver('efectivo', $request->filled('sesion_caja_id') ? (int) $request->sesion_caja_id : null, null);
            $origenes->exigirFondos($origen, (float) $request->monto);

            // Registrar el movimiento
            $movimiento = MovimientoCajaChica::create([
                'caja_chica_id' => $caja->id,
                'tipo_gasto_id' => $request->tipo_gasto_id,
                'descripcion' => $request->descripcion,
                'monto' => $request->monto,
                'fecha' => Carbon::now(),
            ]);

            // Disparar motor contable
            $contabilidad = new ContabilidadService();
            $movimiento->load('tipoGasto'); // Cargar la relación para que el servicio la lea
            $asientoId = $contabilidad->contabilizarGastoCajaChica($movimiento);
            $origenes->registrarSalida($origen, (float) $request->monto, 'caja_chica', 'movimiento_caja_chica', (int) $movimiento->id, $asientoId,
                'Gasto de caja chica: '.$request->descripcion);

            // Bitácora (fase D): quién pidió, quién dio el PIN, saldo antes y después. Misma transacción.
            app(BitacoraService::class)->registrar('caja_chica.gasto', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'movimiento_caja_chica',
                'documento_id' => $movimiento->id,
                'motivo' => $request->descripcion,
                'antes' => ['caja' => $caja->codigo, 'saldo' => round((float) $disponible, 2)],
                'despues' => [
                    'caja' => $caja->codigo,
                    'saldo' => round((float) $disponible - (float) $request->monto, 2),
                    'monto' => round((float) $request->monto, 2),
                    'tipo_gasto_id' => (int) $request->tipo_gasto_id,
                    'origen' => $origen->paraBitacora(),
                ],
            ]);

            DB::commit();

            return back()->with('success', 'Gasto menor registrado y contabilizado.');

        } catch (\App\Exceptions\ContabilidadException $e) {
            DB::rollBack();

            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al registrar gasto de caja chica', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);
            return back()->withErrors(['error' => 'Error al registrar el gasto. Contacte al administrador.']);
        }
    }
}
