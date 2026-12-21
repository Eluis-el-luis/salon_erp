<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AsientoContable;
use App\Models\DetalleAsiento;
use App\Models\CuentaContable;
use App\Models\CentroCosto;
use App\Services\BitacoraService;
use App\Services\ContabilidadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class AsientoManualController extends Controller
{
    public function index()
    {
        $asientos = AsientoContable::where('modulo_origen', 'manual')
            ->with(['detalles.cuenta', 'detalles.centroCosto'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('accounting.asientos.index', compact('asientos'));
    }

    public function create()
    {
        $cuentas = CuentaContable::where('permite_movimiento', true)
            ->where('activa', true)
            ->orderBy('codigo')
            ->get();

        $centrosCosto = \App\Models\CentroCosto::where('activo', true)->get();

        return view('accounting.asientos.create', compact('cuentas', 'centrosCosto'));
    }

    public function store(Request $request)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $request->validate([
            'fecha' => 'required|date',
            'concepto' => 'required|string|max:255',
            // D3: el motivo (por qué se hace el ajuste) es distinto del concepto (qué dice el asiento).
            'motivo' => ['required', 'string', 'min:5', 'max:255', function ($atributo, $valor, $fallar) use ($request) {
                if (mb_strtolower(trim((string) $valor)) === mb_strtolower(trim((string) $request->input('concepto')))) {
                    $fallar('El motivo debe explicar por qué se hace el asiento; no puede ser igual al concepto.');
                }
            }],
            'lineas' => 'required|array|min:2',
            'lineas.*.cuenta_id' => 'required|exists:cuentas_contables,id',
            // Importes a dos decimales: el cuadre se compara en centavos enteros, sin tolerancia (AGENTS §3).
            'lineas.*.debe' => 'nullable|numeric|min:0|decimal:0,2',
            'lineas.*.haber' => 'nullable|numeric|min:0|decimal:0,2',
            'lineas.*.centro_costo_id' => 'nullable|exists:centros_costo,id',
            'lineas.*.descripcion' => 'nullable|string|max:255',
        ]);

        // Validar que hay al menos un debe y un haber
        $tieneDebe = collect($request->lineas)->contains('debe', '>', 0);
        $tieneHaber = collect($request->lineas)->contains('haber', '>', 0);

        if (!$tieneDebe || !$tieneHaber) {
            return back()->withErrors(['lineas' => 'Debe haber al menos una línea en DEBE y una en HABER.'])->withInput();
        }

        // Validar que DEBE = HABER
        $centavos = fn (string $campo) => collect($request->lineas)->sum(fn ($l) => (int) round(((float) ($l[$campo] ?? 0)) * 100));
        $totalDebe = $centavos('debe') / 100;
        $totalHaber = $centavos('haber') / 100;

        if ($centavos('debe') !== $centavos('haber')) {
            return back()->withErrors(['lineas' => 'La suma del DEBE debe ser igual a la suma del HABER.'])->withInput();
        }

        DB::beginTransaction();

        try {
            $monedaBase = $this->getMonedaBaseId();

            $asiento = AsientoContable::create([
                'numero_asiento' => 'MAN-' . time(),
                'fecha' => $request->fecha,
                'concepto' => $request->concepto,
                'modulo_origen' => 'manual',
                'usuario_id' => auth()->id() ?? 1,
                'periodo_id' => $this->getPeriodoAbierto($request->fecha)->id,
            ]);

            foreach ($request->lineas as $linea) {
                if (($linea['debe'] ?? 0) > 0 || ($linea['haber'] ?? 0) > 0) {
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id,
                        'cuenta_id' => $linea['cuenta_id'],
                        'centro_costo_id' => $linea['centro_costo_id'] ?? null,
                        'moneda_id' => $monedaBase,
                        'debe' => $linea['debe'] ?? 0,
                        'haber' => $linea['haber'] ?? 0,
                        'descripcion' => $linea['descripcion'] ?? '',
                    ]);
                }
            }

            $this->validarCuadre($asiento->id);

            $codigos = CuentaContable::whereIn('id', collect($request->lineas)->pluck('cuenta_id'))->pluck('codigo', 'id');
            app(BitacoraService::class)->registrar('asiento.manual', [
                'documento_tipo' => 'asiento',
                'documento_id' => $asiento->id,
                'motivo' => $request->motivo,
                'despues' => [
                    'numero_asiento' => $asiento->numero_asiento,
                    'fecha' => (string) $request->fecha,
                    'concepto' => $request->concepto,
                    'total' => round((float) $totalDebe, 2),
                    'lineas' => $asiento->detalles()->orderBy('id')->get()->map(fn ($d) => [
                        'cuenta' => $codigos[$d->cuenta_id] ?? $d->cuenta_id,
                        'debe' => (float) $d->debe,
                        'haber' => (float) $d->haber,
                    ])->all(),
                ],
            ]);
            DB::commit();

            return redirect()->route('asientos.show', $asiento->id)
                ->with('success', 'Asiento manual creado y contabilizado exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al crear asiento manual', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion(),
            ]);
            return back()->withErrors(['error' => 'Error al crear el asiento: ' . $e->getMessage()])->withInput();
        }
    }

    public function show($id)
    {
        $asiento = AsientoContable::with(['detalles.cuenta', 'detalles.centroCosto', 'usuario'])->findOrFail($id);
        return view('accounting.asientos.show', compact('asiento'));
    }

    public function reversar(Request $request, $id)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $request->validate(['motivo' => 'required|string|min:5|max:255']);
        DB::beginTransaction();

        try {
            $asientoOriginal = AsientoContable::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($asientoOriginal->modulo_origen !== 'manual' || $asientoOriginal->estado !== 'contabilizado') {
                throw new \App\Exceptions\ContabilidadException('Un asiento automático o no contabilizado solo se revierte mediante su documento de origen.');
            }
            if (AsientoContable::where('modulo_origen','reversion')->where('referencia_id',$asientoOriginal->id)->lockForUpdate()->first()) {
                throw new \App\Exceptions\ContabilidadException('Este asiento ya fue revertido.');
            }
            $asientoOriginal->setRelation('detalles', $asientoOriginal->detalles()->orderBy('id')->lockForUpdate()->get());
            $monedaBase = $this->getMonedaBaseId();

            $asientoReversion = \App\Models\AsientoContable::create([
                'numero_asiento' => 'REV-' . $id,
                'fecha' => now(),
                'concepto' => 'Reversión de asiento #' . $asientoOriginal->numero_asiento . ': ' . $asientoOriginal->concepto,
                'modulo_origen' => 'reversion',
                'referencia_id' => $asientoOriginal->id,
                'periodo_id' => $this->getPeriodoAbierto(now()->toDateString())->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            foreach ($asientoOriginal->detalles as $detalle) {
                \App\Models\DetalleAsiento::create([
                    'asiento_id' => $asientoReversion->id,
                    'cuenta_id' => $detalle->cuenta_id,
                    'centro_costo_id' => $detalle->centro_costo_id,
                    'moneda_id' => $detalle->moneda_id ?? $monedaBase,
                    'debe' => $detalle->haber,  // Invertido
                    'haber' => $detalle->debe,  // Invertido
                    'descripcion' => 'Reversión: ' . $detalle->descripcion,
                ]);
            }

            app(ContabilidadService::class)->validarCuadre($asientoReversion->id, $asientoOriginal->id);

            app(BitacoraService::class)->registrar('asiento.reversar', [
                'documento_tipo' => 'asiento',
                'documento_id' => $asientoOriginal->id,
                'motivo' => $request->motivo,
                'antes' => ['numero_asiento' => $asientoOriginal->numero_asiento, 'estado' => $asientoOriginal->estado, 'concepto' => $asientoOriginal->concepto],
                'despues' => ['asiento_reversion' => $asientoReversion->numero_asiento, 'reversion_id' => $asientoReversion->id],
            ]);
            DB::commit();

            return back()->with('success', 'Asiento revertido exitosamente. Se creó el asiento de reversión.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al revertir asiento', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->withErrors(['error' => 'Error al revertir el asiento: ' . $e->getMessage()]);
        }
    }

    protected function getPeriodoAbierto($fecha)
    {
        return app(ContabilidadService::class)->periodoParaFecha($fecha);
    }

    protected function getMonedaBaseId()
    {
        $moneda = DB::table('monedas')->where('es_base', true)->first();
        if (!$moneda) {
            throw new \Exception('No se ha definido una moneda base contable.');
        }
        return $moneda->id;
    }

    protected function validarCuadre($asientoId)
    {
        app(ContabilidadService::class)->validarCuadre($asientoId);
    }
}
