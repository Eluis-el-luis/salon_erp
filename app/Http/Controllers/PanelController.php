<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
use App\Models\Cita;
use App\Models\CompanyTarget;
use App\Models\Venta;
use App\Services\DashboardService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * DASHBOARD GERENCIAL (Centro de Mando) — arquitectura BI:
 *
 *  - El financiero se lee EXCLUSIVAMENTE del Libro Mayor vía
 *    DashboardService (detalle_asientos), misma fuente del Estado de
 *    Resultados. Ver §Dashboard en AGENTS.md.
 *  - index() pinta el primer render; datos() alimenta la SPA asíncrona
 *    (Alpine.js + fetch) al cambiar el filtro de tiempo.
 *  - movimiento() sirve el Quick View (modal) de un movimiento de caja.
 *  - guardarMeta() persiste la meta mensual dinámica (company_targets).
 */
class PanelController extends Controller
{
    public function __construct(private DashboardService $bi) {}

    /**
     * Resuelve el rango de fechas según el filtro global (?rango=).
     * Valores: hoy | semana | mes | anio (se acepta 'año' por compatibilidad
     * de URLs antiguas y se normaliza a 'anio').
     */
    protected function resolverRango(Request $request): array
    {
        $rango = $request->query('rango', 'hoy');
        if (! in_array($rango, ['hoy', 'semana', 'mes', 'año', 'anio'])) {
            $rango = 'hoy';
        }
        if ($rango === 'año') {
            $rango = 'anio';
        }

        $fin = Carbon::now();

        switch ($rango) {
            case 'semana':
                $inicio = Carbon::now()->startOfWeek();
                break;
            case 'mes':
                $inicio = Carbon::now()->startOfMonth();
                break;
            case 'anio':
                $inicio = Carbon::now()->startOfYear();
                break;
            default:
                $inicio = Carbon::today();
                break;
        }

        return [$inicio, $fin, $rango];
    }

    public function index(Request $request)
    {
        [$inicio, $fin, $rango] = $this->resolverRango($request);

        // PAYLOAD BI inicial (el mismo que devuelve /panel/api/datos): el
        // primer render ya trae KPIs del mayor, serie, métodos, ranking y meta.
        $estado = $this->bi->panel($inicio, $fin, $rango);

        // ==========================================
        // KPIs OPERATIVOS (independientes del rango)
        // ==========================================
        $hoy = Carbon::today();
        $citasTotal = Cita::whereDate('appointment_date', $hoy)->count();
        $citasCompletadas = Cita::whereDate('appointment_date', $hoy)->where('status', 'completada')->count();

        // ALERTAS DE INVENTARIO: críticos AHORA (drill-down: /inventario?stock=critico)
        $stockCritico = Articulo::where('type', '!=', 'servicio')
            ->criticos()
            ->count();

        // ÚLTIMOS MOVIMIENTOS (eager loading: cajero + cliente + conteo de pagos)
        $ultimasVentas = $this->bi->ultimosMovimientos();

        // FLAGS DE ROL para drill-down condicional y alertas (mismo criterio del
        // menú RBAC: 'alvaro' tiene bypass global; 'admin' es operativo y queda
        // FUERA de la contabilidad; contador = auditoría financiera).
        $rol = auth()->user()->role ?? null;
        $puedeAprobar = in_array($rol, ['alvaro', 'admin']);
        $pendientesAprobacion = $puedeAprobar
            ? Venta::where('status', Venta::ESTADO_PENDIENTE_APROBACION)->count()
                + \App\Models\FacturaCompra::where('estado', \App\Models\FacturaCompra::ESTADO_PENDIENTE_APROBACION)->count()
            : 0;

        return view('dashboard', [
            'estado' => $estado,
            'rango' => $rango,
            'citasTotal' => $citasTotal,
            'citasPendientes' => max(0, $citasTotal - $citasCompletadas),
            'stockCritico' => $stockCritico,
            'ultimasVentas' => $ultimasVentas,
            'puedeFinanzas' => in_array($rol, ['alvaro', 'contador']),
            'puedeCaja' => in_array($rol, ['alvaro', 'admin', 'recepcion', 'contador']),
            // D4: el contador ya lee el inventario, así que el drill-down de stock crítico le sirve.
            'puedeInventario' => in_array($rol, ['alvaro', 'admin', 'contador']),
            'puedeEditarMeta' => in_array($rol, ['alvaro', 'admin']),
            'puedeAprobar' => $puedeAprobar,
            'pendientesAprobacion' => $pendientesAprobacion,
            'cajasAbiertas' => $rol === 'alvaro' ? $this->cajasAbiertas() : null,
        ]);
    }

    /**
     * Fase 1 del arqueo (2026-12-22): solo Álvaro ve el efectivo esperado de cada caja abierta, con el mismo cálculo
     * del cierre (EfectivoTurnoService). Es información operativa de caja, no un KPI del mayor. El cajero no lo ve
     * (su conteo es ciego) y ningún otro rol recibe estos datos en la vista.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function cajasAbiertas(): array
    {
        $efectivo = app(\App\Services\EfectivoTurnoService::class);

        return \App\Models\SesionCaja::with('usuario')->where('estado', 'abierta')->orderBy('id')->get()
            ->reject(fn ($s) => \App\Services\CashRefundFunds::marked($s))
            ->map(function ($s) use ($efectivo) {
                $posicion = $efectivo->posicion($s);
                $retenido = $efectivo->retenido($s);

                return [
                    'id' => $s->id, 'usuario' => $s->usuario->name ?? '—',
                    'apertura' => Carbon::parse($s->fecha_apertura)->format('d/m/y h:i A'),
                    'nio' => $posicion['nio'], 'usd' => $posicion['usd'],
                    'retenido_nio' => $retenido['nio'], 'retenido_usd' => $retenido['usd'],
                ];
            })->values()->all();
    }

    /**
     * ENDPOINT BI ASÍNCRONO: devuelve el payload completo del rango pedido
     * (KPIs del mayor, serie temporal, cobros por método, ranking y meta).
     * Lo consume Alpine.js al pulsar Hoy/Semana/Mes/Año sin recargar la página.
     */
    public function datos(Request $request)
    {
        [$inicio, $fin, $rango] = $this->resolverRango($request);

        return response()->json($this->bi->panel($inicio, $fin, $rango));
    }

    /**
     * DRILL-DOWN (Quick View): detalle de un movimiento de caja en JSON para
     * el modal del dashboard — líneas del ticket, libro de pagos, estado y
     * asientos contables vinculados (para saltar al Libro Diario).
     */
    public function movimiento($id)
    {
        $venta = Venta::with([
            'cliente:id,name',
            'cajero:id,name,role',
            'detalles.servicio:id,name',
            'detalles.articulo:id,producto',
            'detalles.variante:id,name',
            'detalles.estilista:id,name',
            'pagos',
            'anuladaPor:id,name',
        ])->findOrFail($id);

        // Asientos de origen de la venta (ING-*, COG-*, REV-*): trazabilidad
        // completa sin abandonar el panel.
        $asientos = AsientoContable::where('modulo_origen', 'ventas')
            ->where('referencia_id', $venta->id)
            ->orderBy('id')
            ->get(['id', 'numero_asiento', 'concepto', 'fecha']);

        return response()->json([
            'id' => $venta->id,
            'estado' => $venta->status,
            'fecha' => $venta->created_at->format('d/m/Y'),
            'hora' => $venta->created_at->format('h:i A'),
            'cliente' => $venta->cliente?->name ?? 'Público general',
            'cajero' => $venta->cajero?->name ?? 'Admin Salón',
            'subtotal' => (float) $venta->subtotal,
            'descuento' => (float) $venta->discount,
            'total' => (float) $venta->total,
            'items' => $venta->detalles->map(function ($d) {
                return [
                    'producto' => $d->performance_key ? $d->nombreComercial() : trim(($d->servicio?->name ?? $d->articulo?->producto ?? 'Ítem')
                        .($d->variante ? ' ('.$d->variante->name.')' : '')),
                    'estilista' => $d->performance_key ? $d->participantes->map(fn ($p) => $p->usuario?->name)->implode(', ') : $d->estilista?->name,
                    'cantidad' => (int) $d->quantity,
                    'precio' => (float) $d->unit_price,
                    'subtotal' => round((float) $d->quantity * (float) $d->unit_price, 2),
                ];
            })->values(),
            'pagos' => $venta->pagos->map(fn ($p) => [
                'tipo' => $p->tipo,
                'metodo' => $p->metodo,
                'moneda' => $p->moneda,
                'monto' => (float) $p->monto,
                'valor_nio' => (float) $p->valor_nio,
            ])->values(),
            'anulacion' => $venta->status === Venta::ESTADO_ANULADA ? [
                'por' => $venta->anuladaPor?->name,
                'motivo' => $venta->motivo_anulacion,
                'fecha' => $venta->anulada_at?->format('d/m/Y h:i A'),
            ] : null,
            'asientos' => $asientos->map(fn ($a) => [
                'id' => $a->id,
                'numero' => $a->numero_asiento,
                'concepto' => $a->concepto,
                'fecha' => $a->fecha,
            ])->values(),
        ]);
    }

    /** Bitácora de acciones sensibles (D4). Alcance del contador forzado en servidor; ver cuerpo. */
    public function bitacora(Request $request)
    {
        $datos = $request->validate([
            'rango' => 'nullable|in:hoy,semana,mes,año,anio',
            'accion' => 'nullable|string|max:60',
            'usuario_id' => 'nullable|integer',
            'ambito' => 'nullable|in:contable,operativo',
            'resultado' => 'nullable|in:ejecutada,pin_fallido',
            'cursor' => 'nullable|integer|min:1',
            'limite' => 'nullable|integer|min:1|max:100',
        ]);

        // BITÁCORA («Movimientos» → pestaña Bitácora): quién, cuándo, cómo y por qué de las acciones sensibles.
        // El alcance se decide AQUÍ, en la consulta, nunca en la interfaz: el contador solo recibe acciones
        // contables ejecutadas (ni apertura, descuentos, productos, citas ni intentos de PIN fallidos),
        // aunque pida otros filtros. Álvaro lo ve todo. Paginación por cursor (id descendente).
        $esPropietario = (auth()->user()->role ?? null) === 'alvaro';
        [$inicio, $fin] = $this->resolverRango($request);
        $limite = (int) ($datos['limite'] ?? 25);
        $catalogo = config('bitacora.acciones');

        $consulta = BitacoraAccion::query()
            ->with(['usuario:id,name', 'autorizador:id,name'])
            ->whereBetween('created_at', [$inicio, $fin])
            ->orderByDesc('id');

        if (! $esPropietario) {
            $consulta->where('ambito', 'contable')->where('resultado', 'ejecutada');
        } else {
            $consulta->when($datos['ambito'] ?? null, fn ($q, $v) => $q->where('ambito', $v))
                ->when($datos['resultado'] ?? null, fn ($q, $v) => $q->where('resultado', $v));
        }

        $consulta->when($datos['accion'] ?? null, fn ($q, $v) => $q->where('accion', $v))
            ->when($datos['usuario_id'] ?? null, fn ($q, $v) => $q->where('usuario_id', $v))
            ->when($datos['cursor'] ?? null, fn ($q, $v) => $q->where('id', '<', $v));

        $filas = $consulta->limit($limite + 1)->get();
        $hayMas = $filas->count() > $limite;
        $filas = $filas->take($limite);

        return response()->json([
            'items' => $filas->map(fn (BitacoraAccion $f) => [
                'id' => $f->id,
                'fecha' => $f->created_at->format('d/m/Y'),
                'hora' => $f->created_at->format('h:i A'),
                'accion' => $f->accion,
                'etiqueta' => $catalogo[$f->accion]['etiqueta'] ?? $f->accion,
                'ambito' => $f->ambito,
                'resultado' => $f->resultado,
                'usuario' => $f->usuario?->name,
                'autorizado_por' => $f->autorizador?->name,
                'modo' => $f->modo_autorizacion,
                'pantalla' => $f->pantalla,
                'documento_tipo' => $f->documento_tipo,
                'documento_id' => $f->documento_id,
                'enlace' => $this->enlaceDocumento($f->documento_tipo, $f->documento_id),
                'motivo' => $f->motivo,
                'antes' => $f->antes,
                'despues' => $f->despues,
            ])->values(),
            'siguiente' => $hayMas ? $filas->last()->id : null,
            // Opciones de filtro: solo lo que este rol puede ver.
            'acciones' => collect($catalogo)
                ->filter(fn ($d) => $esPropietario || $d['ambito'] === 'contable')
                ->map(fn ($d, $clave) => ['clave' => $clave, 'etiqueta' => $d['etiqueta']])
                ->values(),
            'puede_filtrar_ambito' => $esPropietario,
        ]);
    }

    /** Enlace al documento afectado, solo para los tipos con una vista a la que ambos roles acceden. */
    private function enlaceDocumento(?string $tipo, ?int $id): ?string
    {
        if (! $tipo || ! $id) {
            return null;
        }

        return match ($tipo) {
            'venta' => url('/ventas/'.$id.'/ticket'),
            'asiento' => url('/asientos/'.$id),
            default => null,
        };
    }

    /**
     * CONFIGURACIÓN DE METAS: persiste la meta de facturación del mes en
     * curso (company_targets). Ruta protegida con role:admin en web.php.
     */
    public function guardarMeta(Request $request)
    {
        $datos = $request->validate([
            'monto' => 'required|numeric|min:0|max:9999999999.99',
        ]);

        CompanyTarget::updateOrCreate(
            ['periodo' => now()->startOfMonth()->toDateString()],
            [
                'monto' => round((float) $datos['monto'], 2),
                'moneda' => 'NIO',
                'creado_por' => auth()->id(),
            ]
        );

        return response()->json(['meta' => $this->bi->metaMes()]);
    }
}
