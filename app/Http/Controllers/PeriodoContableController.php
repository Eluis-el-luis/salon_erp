<?php

namespace App\Http\Controllers;

use App\Models\CuentaContable;
use App\Models\DetalleAsiento;
use App\Models\PeriodoContable;
use App\Services\BitacoraService;
use App\Support\ClaseCuenta;
use App\Support\Cuentas;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PeriodoContableController extends Controller
{
    /**
     * Código de presentación de la utilidad/pérdida del ejercicio en el balance.
     * Es una línea calculada en memoria (new CuentaContable sin guardar), NO una
     * cuenta del catálogo ni de config/cuentas.php: ningún asiento debe usarla.
     */
    private const CODIGO_UTILIDAD_EJERCICIO = '3.99';

    /**
     * Listado de periodos contables con resumen de asientos.
     */
    public function index()
    {
        $periodos = PeriodoContable::with(['asientos.detalles'])
            ->withCount('asientos')
            ->orderBy('fecha_inicio', 'desc')
            ->paginate(15);

        return view('accounting.periodos.index', compact('periodos'));
    }

    /**
     * Formulario de creación de periodo contable.
     */
    public function create()
    {
        return view('accounting.periodos.create');
    }

    /**
     * Guardar un nuevo periodo contable.
     */
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:100',
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
        ]);

        // Evitar solapamiento de periodos (la contabilidad debe poder ubicar cada fecha)
        $solapado = PeriodoContable::whereDate('fecha_inicio', '<=', $request->fecha_fin)
            ->whereDate('fecha_fin', '>=', $request->fecha_inicio)
            ->exists();

        if ($solapado) {
            return back()
                ->withErrors(['error' => 'El rango de fechas se solapa con un periodo contable ya existente.'])
                ->withInput();
        }

        PeriodoContable::create([
            'nombre' => $request->nombre,
            'fecha_inicio' => $request->fecha_inicio,
            'fecha_fin' => $request->fecha_fin,
            'estado' => 'abierto',
        ]);

        return redirect()->route('periodos.index')
            ->with('success', 'Periodo contable creado exitosamente.');
    }

    /**
     * Detalle de un periodo con sus asientos.
     */
    public function show($id)
    {
        $periodo = PeriodoContable::with(['asientos.detalles.cuenta', 'asientos.detalles.centroCosto'])
            ->findOrFail($id);

        $totalDebe = $periodo->asientos->flatMap->detalles->sum('debe');
        $totalHaber = $periodo->asientos->flatMap->detalles->sum('haber');

        return view('accounting.periodos.show', compact('periodo', 'totalDebe', 'totalHaber'));
    }

    /**
     * Balance General en tiempo real a una fecha de corte.
     * Inyecta dinámicamente la "Utilidad del Ejercicio" para que el balance cuadre.
     */
    public function balanceGeneral(Request $request)
    {
        $fechaCorte = $request->query('fecha_corte', now()->toDateString());

        $cuentas = CuentaContable::where('permite_movimiento', true)
            ->with(['detalles' => function ($q) use ($fechaCorte) {
                $q->whereHas('asiento', function ($a) use ($fechaCorte) {
                    $a->whereDate('fecha', '<=', $fechaCorte);
                });
            }])
            ->orderBy('codigo')
            ->get();

        $cuentasActivoConSaldo = collect();
        $cuentasPasivoConSaldo = collect();
        $cuentasPatrimonioConSaldo = collect();
        // Fase B, paso 5: todo en CENTAVOS ENTEROS (igual que el cierre fiscal); la vista recibe córdobas al final.
        $totales = [ClaseCuenta::ACTIVO => 0, ClaseCuenta::PASIVO => 0, ClaseCuenta::PATRIMONIO => 0];
        $grupos = [ClaseCuenta::ACTIVO => $cuentasActivoConSaldo, ClaseCuenta::PASIVO => $cuentasPasivoConSaldo,
            ClaseCuenta::PATRIMONIO => $cuentasPatrimonioConSaldo];
        $utilidadCentavos = 0;

        // Fase B: la clase sale de `tipo` (ClaseCuenta), no del primer dígito; el signo es el de la clase, así que las
        // cuentas de naturaleza contraria (3.3 retiros, depreciación acumulada) restan dentro de su grupo, como antes.
        foreach ($cuentas as $cuenta) {
            $debe = 0;
            $haber = 0;
            foreach ($cuenta->detalles as $detalle) {
                $debe = $this->sumarCentavosCierre($debe, $this->centavosCierre($detalle->debe));
                $haber = $this->sumarCentavosCierre($haber, $this->centavosCierre($detalle->haber));
            }
            // Saldo leído con el signo de la clase: DEBE − HABER (activo, costo, gasto) o HABER − DEBE.
            $saldo = ClaseCuenta::signo($cuenta->tipo) * $this->sumarCentavosCierre($debe, -$haber);

            if (isset($grupos[$cuenta->tipo])) {
                if ($saldo !== 0) {
                    $cuenta->saldo_calculado = $saldo / 100;
                    $grupos[$cuenta->tipo]->push($cuenta);
                    $totales[$cuenta->tipo] = $this->sumarCentavosCierre($totales[$cuenta->tipo], $saldo);
                }
            } elseif ($cuenta->tipo === ClaseCuenta::INGRESO) {
                $utilidadCentavos = $this->sumarCentavosCierre($utilidadCentavos, $saldo);
            } else {
                // Costos, gastos de operación y otros egresos restan de la utilidad del ejercicio.
                $utilidadCentavos = $this->sumarCentavosCierre($utilidadCentavos, -$saldo);
            }
        }

        // Utilidad (o pérdida) del ejercicio no trasladada aún a capital.
        // Mantiene la identidad Activo = Pasivo + Patrimonio.
        if ($utilidadCentavos !== 0) {
            $cuentaUtilidad = new CuentaContable([
                'codigo' => self::CODIGO_UTILIDAD_EJERCICIO,
                'nombre' => 'Utilidad / Pérdida del Ejercicio',
                'tipo' => 'patrimonio',
                'naturaleza' => 'acreedora',
            ]);
            $cuentaUtilidad->saldo_calculado = $utilidadCentavos / 100;
            $cuentasPatrimonioConSaldo->push($cuentaUtilidad);
            $totales[ClaseCuenta::PATRIMONIO] = $this->sumarCentavosCierre($totales[ClaseCuenta::PATRIMONIO], $utilidadCentavos);
        }

        $totalActivo = $totales[ClaseCuenta::ACTIVO] / 100;
        $totalPasivo = $totales[ClaseCuenta::PASIVO] / 100;
        $totalPatrimonio = $totales[ClaseCuenta::PATRIMONIO] / 100;

        return view('accounting.balance', compact(
            'fechaCorte', 'cuentasActivoConSaldo', 'cuentasPasivoConSaldo', 'cuentasPatrimonioConSaldo',
            'totalActivo', 'totalPasivo', 'totalPatrimonio'
        ));
    }

    /**
     * Cierre Fiscal: genera el asiento que deja en cero las cuentas de
     * resultado (tipos ingreso, costo y gasto: fase B, ClaseCuenta) y traslada el resultado a Utilidades Retenidas.
     */
    public function cierreFiscal(PeriodoContable $periodo)
    {
        // Fase D: cerrar un período es irreversible; el motivo es obligatorio y queda en la bitácora.
        $motivo = trim((string) request()->validate(['motivo' => 'required|string|min:5|max:255'])['motivo']);

        if ($periodo->estado === 'cerrado') {
            return back()->withErrors(['error' => 'Este periodo ya está cerrado.']);
        }

        if ($periodo->fecha_fin > now()) {
            return back()->withErrors(['error' => 'No se puede cerrar un periodo futuro.']);
        }

        $cuentaUtilidades = CuentaContable::where('codigo', Cuentas::codigo('utilidades_acumuladas'))->first();
        if (!$cuentaUtilidades) {
            return back()->withErrors(['error' => 'No existe la cuenta de Utilidades Retenidas (3.2).']);
        }

        DB::beginTransaction();

        try {
            $monedaBase = DB::table('monedas')->where('es_base', true)->value('id');
            if (!$monedaBase) {
                throw new \Exception('No se ha definido una moneda base contable.');
            }

            $periodo = PeriodoContable::whereKey($periodo->id)->lockForUpdate()->firstOrFail();
            if ($periodo->estado === 'cerrado' || $periodo->fecha_fin > now()) {
                throw new \App\Exceptions\ContabilidadException('El período ya está cerrado o es futuro.');
            }
            $asientoCierre = \App\Models\AsientoContable::create([
                'numero_asiento' => 'CIE-' . $periodo->id . '-' . time(),
                'fecha' => $periodo->fecha_fin,
                'concepto' => 'Cierre Fiscal ' . $periodo->nombre . ' - Cierre de Ingresos/Gastos',
                'modulo_origen' => 'cierre_fiscal',
                'referencia_id' => $periodo->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            $ingresos = 0;
            $costos = 0;
            $gastos = 0;

            // Cuentas de resultado (por tipo, fase B) con saldo del periodo (se excluye el propio cierre).
            $cuentasResultado = CuentaContable::where('permite_movimiento', true)
                ->whereIn('tipo', ClaseCuenta::DE_RESULTADO)
                ->with(['detalles' => function ($q) use ($periodo) {
                    $q->whereHas('asiento', function ($a) use ($periodo) {
                        $a->where('periodo_id', $periodo->id)
                          ->where('modulo_origen', '!=', 'cierre_fiscal');
                    });
                }])
                ->get();

            foreach ($cuentasResultado as $cuenta) {
                // DECIMAL(15,2): conservar centavos exactos, incluso saldos contrarios.
                $debe = 0;
                $haber = 0;
                foreach ($cuenta->detalles as $detalle) {
                    $debe = $this->sumarCentavosCierre($debe, $this->centavosCierre($detalle->debe));
                    $haber = $this->sumarCentavosCierre($haber, $this->centavosCierre($detalle->haber));
                }

                if ($cuenta->tipo === ClaseCuenta::INGRESO) {
                    $saldo = $this->sumarCentavosCierre($haber, -$debe); // saldo acreedor, en centavos
                    $ingresos = $this->sumarCentavosCierre($ingresos, $saldo);
                    if ($saldo !== 0) {
                        DetalleAsiento::create([
                            'asiento_id' => $asientoCierre->id,
                            'cuenta_id' => $cuenta->id,
                            'moneda_id' => $monedaBase,
                            'debe' => $this->importeCierre(max($saldo, 0)),
                            'haber' => $this->importeCierre(max(-$saldo, 0)),
                            'descripcion' => 'Cierre Ingreso: ' . $cuenta->nombre,
                        ]);
                    }
                } else {
                    $saldo = $this->sumarCentavosCierre($debe, -$haber); // saldo deudor, en centavos
                    // Costos, gastos y otros egresos: la bitácora solo guarda su suma (egresos).
                    if ($cuenta->tipo === ClaseCuenta::COSTO) $costos = $this->sumarCentavosCierre($costos, $saldo);
                    else $gastos = $this->sumarCentavosCierre($gastos, $saldo);

                    if ($saldo !== 0) {
                        DetalleAsiento::create([
                            'asiento_id' => $asientoCierre->id,
                            'cuenta_id' => $cuenta->id,
                            'moneda_id' => $monedaBase,
                            'debe' => $this->importeCierre(max(-$saldo, 0)),
                            'haber' => $this->importeCierre(max($saldo, 0)),
                            'descripcion' => 'Cierre Resultado: ' . $cuenta->nombre,
                        ]);
                    }
                }
            }

            $egresos = $this->sumarCentavosCierre($costos, $gastos);
            $utilidadNeta = $this->sumarCentavosCierre($ingresos, -$egresos);

            if ($utilidadNeta !== 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asientoCierre->id,
                    'cuenta_id' => $cuentaUtilidades->id,
                    'moneda_id' => $monedaBase,
                    'debe' => $this->importeCierre(max(-$utilidadNeta, 0)),
                    'haber' => $this->importeCierre(max($utilidadNeta, 0)),
                    'descripcion' => 'Resultado del Ejercicio ' . $periodo->nombre,
                ]);
            }

            $this->validarCuadre($asientoCierre->id);

            $antes = ['estado' => $periodo->estado, 'nombre' => $periodo->nombre,
                'fecha_inicio' => (string) $periodo->fecha_inicio, 'fecha_fin' => (string) $periodo->fecha_fin];
            $periodo->update(['estado' => 'cerrado']);

            app(BitacoraService::class)->registrar('periodo.cierre', [
                'documento_tipo' => 'periodo_contable',
                'documento_id' => $periodo->id,
                'motivo' => $motivo,
                'antes' => $antes,
                'despues' => [
                    'estado' => 'cerrado',
                    'asiento' => $asientoCierre->numero_asiento,
                    'ingresos' => number_format($ingresos / 100, 2, '.', ''),
                    'egresos' => number_format($egresos / 100, 2, '.', ''),
                    'utilidad_neta' => number_format($utilidadNeta / 100, 2, '.', ''),
                ],
            ]);

            DB::commit();

            return redirect()->route('periodos.index')
                ->with('success', 'Cierre fiscal ejecutado exitosamente. Periodo cerrado.');

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error en cierre fiscal', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->withErrors(['error' => 'Error en cierre fiscal: ' . $e->getMessage()]);
        }
    }

    /** Lectura exacta de los importes originales; no normaliza datos inválidos. */
    private function centavosCierre($importe): int
    {
        if (!is_string($importe) || !preg_match('/^-?(?:0|[1-9][0-9]{0,12})\.[0-9]{2}$/D', $importe)) {
            throw new \App\Exceptions\ContabilidadException('Importe original de cierre no representable.');
        }
        return (str_starts_with($importe, '-') ? -1 : 1) * (int) str_replace(['-', '.'], '', $importe);
    }

    private function sumarCentavosCierre(int $acumulado, int $importe): int
    {
        $total = $acumulado + $importe;
        if (!is_int($total) || $total === PHP_INT_MIN) {
            throw new \App\Exceptions\ContabilidadException('Acumulado de cierre no representable.');
        }
        return $total;
    }

    /** Una línea DECIMAL(15,2) no admite un importe negativo ni fuera de rango. */
    private function importeCierre(int $centavos): string
    {
        if ($centavos < 0 || $centavos > 999999999999999) {
            throw new \App\Exceptions\ContabilidadException('Línea de cierre fuera del límite monetario.');
        }
        return intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Candado de partida doble (DEBE = HABER exacto al centavo).
     */
    protected function validarCuadre($asientoId)
    {
        app(\App\Services\AccountIntegrityService::class)->posting((int)$asientoId);
        $totales = DB::table('detalle_asientos')
            ->where('asiento_id', $asientoId)
            ->selectRaw('SUM(debe) as total_debe, SUM(haber) as total_haber')
            ->first();

        $debeCents = (int) round(((float) ($totales->total_debe ?? 0)) * 100);
        $haberCents = (int) round(((float) ($totales->total_haber ?? 0)) * 100);

        if ($debeCents !== $haberCents) {
            $diferencia = abs($debeCents - $haberCents) / 100;
            throw new \Exception(
                'Error Crítico de Partida Doble: Asiento de cierre descuadrado por C$ ' .
                number_format($diferencia, 2, '.', '') . '.'
            );
        }
    }
}
