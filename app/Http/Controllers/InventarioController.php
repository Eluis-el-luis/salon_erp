<?php

namespace App\Http\Controllers;

use App\Exports\KardexExport;
use App\Models\Articulo;
use App\Models\Lote;
use App\Models\Proveedor;
use App\Models\StockLedger;
use App\Services\AprobacionService;
use App\Services\BitacoraService;
use App\Services\CompraService;
use App\Services\InventarioService;
use App\Traits\AutorizaPinSupervisor;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class InventarioController extends Controller
{
    use AutorizaPinSupervisor;

    // 1. Leer: Mostrar la tabla de inventario
    // Drill-down del Dashboard: ?stock=critico filtra los artículos en o bajo
    // su mínimo (mismo criterio que el KPI "Inventario crítico" del panel).
    public function index(Request $request)
    {
        $soloCriticos = $request->query('stock') === 'critico';

        $articulos = Articulo::where('type', '!=', 'servicio')
            ->when($soloCriticos, fn ($q) => $q->criticos())
            ->orderBy('producto', 'asc')
            ->get();
        $proveedores = Proveedor::all();

        return view('inventory.index', compact('articulos', 'proveedores', 'soloCriticos'));
    }

    public function store(Request $request)
    {
        $data = $this->datosCatalogo($request);
        $item=new Articulo(array_merge($data, ['existencia_actual' => 0, 'current_volume' => 0]));
        // Únicamente altas nuevas vacías y dentro del ensayo activado; nunca backfill.
        if(\App\Services\CapturaConsumoService::activa()&&$item->is_fractionable) {
            $item->forceFill(['inventory_representation_version'=>2]);
        }
        DB::transaction(function () use ($item, $request) {
            $item->save();

            // Fase D: el precio inicial queda en la bitácora (alta: sin valores "antes", motivo opcional).
            app(BitacoraService::class)->registrar('inventario.precio', [
                'documento_tipo' => 'articulo',
                'documento_id' => $item->id,
                'motivo' => $request->input('motivo'),
                'antes' => null,
                'despues' => $this->preciosArticulo($item) + ['producto' => $item->producto],
            ]);
        });

        return response()->json(['message' => 'Producto agregado exitosamente']);
    }

    /** Precios de venta del artículo con dos decimales (lo único comparable que edita el catálogo). */
    private function preciosArticulo(Articulo $articulo): array
    {
        return [
            'precio_c' => round((float) $articulo->precio_c, 2),
            'precio_usd' => round((float) $articulo->precio_usd, 2),
        ];
    }

    // Catálogo comercial; las cantidades físicas pertenecen a operaciones documentadas.
    public function update(Request $request, $id)
    {
        $data = $this->datosCatalogo($request, (int) $id);
        $request->validate(['motivo' => 'nullable|string|max:255']);
        DB::transaction(function () use ($id, $data, $request) {
            $articulo = Articulo::lockForUpdate()->findOrFail($id);
            $cambios = [];
            foreach (['type', 'unit_measure', 'is_fractionable', 'total_volume'] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }
                $igual = match ($field) {
                    'is_fractionable' => (bool) $data[$field] === (bool) $articulo->$field,
                    'total_volume' => (float) $data[$field] === (float) $articulo->$field,
                    default => $data[$field] === $articulo->$field,
                };
                if (! $igual) {
                    $cambios[] = $field;
                }
            }
            if ($cambios && $this->tieneContextoFisico($articulo)) {
                throw ValidationException::withMessages(array_fill_keys($cambios,
                    'No se puede reinterpretar un artículo con existencias, historial o fórmulas vinculadas.'));
            }
            if ($cambios && ($data['is_fractionable'] ?? $articulo->is_fractionable) && (float) ($data['total_volume'] ?? $articulo->total_volume) <= 0) {
                throw ValidationException::withMessages(['total_volume' => 'Defina una capacidad positiva para fraccionamiento.']);
            }
            if ((int)$articulo->inventory_representation_version === 2 && ($data['is_fractionable'] ?? $articulo->is_fractionable)) {
                if (array_key_exists('total_volume', $data)) {
                    try { \App\Support\InventoryDecimal::scaled($data['total_volume'], 2, 99999999); }
                    catch (\App\Exceptions\ContabilidadException $e) { throw ValidationException::withMessages(['total_volume' => $e->getMessage()]); }
                }
                if (!in_array($data['unit_measure'] ?? $articulo->unit_measure, ['ml', 'gr', 'oz'], true)) {
                    throw ValidationException::withMessages(['unit_measure' => 'Seleccione una unidad nativa explícita: ml, gr u oz.']);
                }
            }
            // Una alta V2 vacía puede dejar de ser fraccionable; no hay existencias ni historia que convertir.
            if ($cambios && (int)$articulo->inventory_representation_version === 2 && !($data['is_fractionable'] ?? $articulo->is_fractionable)) {
                $articulo->inventory_representation_version = null;
            }
            $preciosAntes = $this->preciosArticulo($articulo);
            $articulo->update($data);
            $preciosDespues = $this->preciosArticulo($articulo);

            // Fase D: un cambio de precio exige motivo y queda en la bitácora con antes y después.
            // Si falta el motivo, la ValidationException revierte toda la transacción (nada se guarda).
            if ($preciosAntes !== $preciosDespues) {
                app(BitacoraService::class)->registrar('inventario.precio', [
                    'documento_tipo' => 'articulo',
                    'documento_id' => $articulo->id,
                    'motivo' => $this->motivoDeCambio($request),
                    'antes' => $preciosAntes + ['producto' => $articulo->producto],
                    'despues' => $preciosDespues,
                ]);
            }
        });

        return response()->json(['message' => 'Producto actualizado correctamente']);
    }

    /** Motivo de un cambio de precio: obligatorio (mín. config bitacora.motivo_minimo). */
    private function motivoDeCambio(Request $request): string
    {
        $motivo = trim((string) $request->input('motivo'));
        $minimo = (int) config('bitacora.motivo_minimo', 5);
        if (mb_strlen($motivo) < $minimo) {
            throw ValidationException::withMessages([
                'motivo' => "Un cambio de precio exige el motivo (mínimo {$minimo} caracteres).",
            ]);
        }

        return $motivo;
    }

    private function datosCatalogo(Request $request, ?int $id = null): array
    {
        // missing rechaza incluso cero/NULL: no admitir cantidades en este contrato.
        $data = $request->validate([
            'existencia_actual' => 'missing', 'current_volume' => 'missing',
            'producto' => 'required|string|max:255', 'precio_c' => 'required|numeric|min:0',
            'precio_usd' => 'sometimes|required|numeric|min:0', 'stock_min' => 'sometimes|required|integer|min:0',
            'codigo' => ['nullable', 'string', 'max:255', Rule::unique('items', 'codigo')->ignore($id)],
            'ubicacion' => 'nullable|string|max:255', 'categoria' => 'nullable|string|max:255', 'marca' => 'nullable|string|max:255',
            'provider_id' => 'nullable|integer|exists:providers,id',
            'type' => ($id ? 'sometimes|' : 'required|').'in:servicio,producto_venta,producto_interno',
            'is_fractionable' => 'sometimes|required|boolean', 'unit_measure' => 'sometimes|required|string|max:10',
            'total_volume' => 'sometimes|required|numeric|min:0|max:999999.99',
        ], [
            'existencia_actual.missing' => 'Las existencias no se modifican desde el catálogo; requieren una operación documentada.',
            'current_volume.missing' => 'El volumen abierto no se modifica desde el catálogo; requiere una operación documentada.',
        ]);
        if (! $id && ($data['is_fractionable'] ?? false) && (float) ($data['total_volume'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['total_volume' => 'Defina una capacidad positiva para fraccionamiento.']);
        }
        if(!$id&&\App\Services\CapturaConsumoService::activa()&&($data['is_fractionable']??false)) {
            try {\App\Support\InventoryDecimal::scaled($data['total_volume']??null,2,99999999);}
            catch(\App\Exceptions\ContabilidadException $e){throw ValidationException::withMessages(['total_volume'=>$e->getMessage()]);}
            if(!in_array($data['unit_measure']??null,['ml','gr','oz'],true))throw ValidationException::withMessages(['unit_measure'=>'Seleccione una unidad nativa explícita: ml, gr u oz.']);
        }

        return $data;
    }

    private function tieneContextoFisico(Articulo $articulo): bool
    {
        if ((float) $articulo->existencia_actual != 0 || (float) $articulo->current_volume != 0) {
            return true;
        }
        // Incluye documentos retenidos e historial agotado/eliminado lógicamente.
        foreach (['lotes', 'stock_ledger_entries', 'purchase_invoice_lines', 'sale_details', 'sale_detail_consumptions', 'service_formulas', 'mermas'] as $table) {
            if (DB::table($table)->where('item_id', $articulo->id)->orderBy('id')->lockForUpdate()->first()) {
                return true;
            }
        }

        return false;
    }

    /**
     * 4. Eliminar: quitar un producto del catálogo (baja lógica; el historial se conserva).
     *
     * D7: solo admin y alvaro (ruta), con el PIN de un autorizador (también Álvaro teclea el suyo) y
     * motivo obligatorio. No se elimina un artículo con existencias, volumen abierto, lotes, movimientos
     * de kárdex o fórmulas de servicio: antes hay que dar la salida con una merma (la contabilidad no
     * queda con inventario huérfano). La acción queda en la bitácora con la ficha antes de eliminarla.
     */
    public function destroy(Request $request, $id)
    {
        $request->validate(['motivo' => 'required|string|min:5|max:255']);
        $autorizacion = $this->autorizarAccion($request, 'producto.eliminar', ['documento_tipo' => 'articulo', 'documento_id' => (int) $id]);

        DB::transaction(function () use ($id, $autorizacion, $request) {
            $articulo = Articulo::whereKey($id)->lockForUpdate()->firstOrFail();

            $bloqueos = [];
            if ((float) $articulo->existencia_actual != 0 || (float) $articulo->current_volume != 0) {
                $bloqueos[] = 'tiene existencias o volumen abierto';
            }
            foreach (['lotes' => 'lotes', 'stock_ledger_entries' => 'movimientos de kárdex', 'service_formulas' => 'fórmulas de servicio'] as $tabla => $texto) {
                if (DB::table($tabla)->where('item_id', $articulo->id)->orderBy('id')->lockForUpdate()->exists()) {
                    $bloqueos[] = 'tiene '.$texto;
                }
            }
            if ($bloqueos) {
                throw ValidationException::withMessages([
                    'producto' => 'No se puede eliminar "'.$articulo->producto.'": '.implode(', ', $bloqueos).'. Dé primero la salida con una merma o retírelo de las fórmulas.',
                ]);
            }

            $ficha = [
                'producto' => $articulo->producto, 'codigo' => $articulo->codigo, 'type' => $articulo->type,
                'precio_c' => (float) $articulo->precio_c, 'existencia_actual' => (float) $articulo->existencia_actual,
                'current_volume' => (float) $articulo->current_volume,
            ];
            $articulo->delete();

            app(BitacoraService::class)->registrar('producto.eliminar', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'articulo',
                'documento_id' => $articulo->id,
                'motivo' => $request->input('motivo'),
                'antes' => $ficha,
                'despues' => ['eliminado' => true],
            ]);
        });

        return response()->json(['message' => 'Producto eliminado del sistema']);
    }

    public function registrarCompra(Request $request)
    {
        $request->validate([
            'provider_id' => 'required|exists:providers,id',
            'condicion_pago' => 'required|in:contado,credito',
            'metodo_pago_contado' => 'nullable|in:efectivo,banco',
            'fecha_factura' => 'nullable|date',
            'numero_documento' => 'nullable|string|max:60',
            'descuento' => 'nullable|numeric|min:0',
            'gastos_envio' => 'nullable|numeric|min:0',
            'articulos' => 'required|array|min:1',
            'articulos.*.id' => 'required|integer|exists:items,id',
            'articulos.*.cantidad' => 'required|numeric|min:0.0001',
            'articulos.*.costo' => 'required|numeric|min:0',
            'articulos.*.impuesto_porcentaje' => 'nullable|numeric|min:0|max:100',
            // GOBERNANZA: fuerza la retención de la compra para aprobación
            'requiere_aprobacion' => 'nullable|boolean',
            // Fase 3: origen del pago de contado (caja abierta, por defecto la propia; o cuenta bancaria en córdobas).
            'sesion_caja_id' => 'nullable|integer|min:1',
            'cuenta_bancaria_id' => 'nullable|integer|min:1',
        ]);

        try {
            // FLUJO DE PRE-APROBACIÓN: compras sobre el umbral de
            // config('salon.aprobaciones.monto_compra') (o con flag explícito)
            // quedan como documento retenido SIN stock, kárdex, CxP ni asiento
            // hasta que un supervisor las apruebe desde /aprobaciones.
            $subtotalCompra = round(collect($request->articulos)->sum(
                fn ($linea) => ((float) $linea['cantidad']) * ((float) ($linea['costo'] ?? 0))
            ), 2);

            $requiereAprobacion = app(AprobacionService::class)->requiereAprobacionCompra(
                $subtotalCompra,
                auth()->user()->role ?? null,
                $request->boolean('requiere_aprobacion')
            );

            $factura = (new CompraService)->registrarFactura([
                'provider_id' => (int) $request->provider_id,
                'condicion_pago' => $request->condicion_pago ?? $request->tipo_pago,
                'metodo_pago_contado' => $request->metodo_pago_contado ?? 'efectivo',
                'numero_documento' => $request->numero_documento,
                'fecha_factura' => $request->fecha_factura,
                'descuento' => (float) ($request->descuento ?? 0),
                'gastos_envio' => (float) ($request->gastos_envio ?? 0),
                'notas' => $request->notas,
                'articulos' => $request->articulos,
                'requiere_aprobacion' => $requiereAprobacion,
                'sesion_caja_id' => $request->filled('sesion_caja_id') ? (int) $request->sesion_caja_id : null,
                'cuenta_bancaria_id' => $request->filled('cuenta_bancaria_id') ? (int) $request->cuenta_bancaria_id : null,
            ]);

            return response()->json([
                'message' => $requiereAprobacion
                    ? 'Compra RETENIDA para aprobación: no afecta inventario ni contabilidad hasta que un supervisor la apruebe.'
                    : 'Compra registrada: inventario, kárdex, lotes y contabilidad actualizados.',
                'factura_id' => $factura->id,
                'pendiente_aprobacion' => $requiereAprobacion,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Error al procesar compra de inventario', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);

            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function createCompra()
    {
        // Proveedores activos con sus condiciones de crédito
        $proveedores = Proveedor::where('is_active', true)->orderBy('name', 'asc')->get();

        // Solo productos físicos o insumos, NO servicios, con costo actual
        // de valoración para prellenar el formulario (promedio de lotes).
        $articulos = Articulo::where('type', '!=', 'servicio')->orderBy('producto', 'asc')->get();

        $mapaCostos = Articulo::mapaCostosActuales($articulos->pluck('id')->all());
        foreach ($articulos as $articulo) {
            $articulo->costo_actual = $mapaCostos[$articulo->id]['costo_unitario'] ?? 0;
        }

        return view('inventory.purchases', compact('proveedores', 'articulos'));
    }

    /**
     * APERTURA DE KÁRDEX: fija el saldo inicial de un artículo que existía
     * antes del ledger corporativo. Registro real y auditable; solo aplica
     * si el artículo no tiene movimientos aún.
     */
    public function registrarApertura(Request $request)
    {
        $request->validate([
            'item_id' => 'required|exists:items,id',
            'motivo' => 'required|string|min:5|max:255', // D3: fijar un saldo de apertura es un ajuste de inventario
        ]);

        $articulo = Articulo::findOrFail($request->item_id);

        DB::beginTransaction();
        try {
            $antes = ['existencia_actual' => (float) $articulo->existencia_actual, 'current_volume' => (float) $articulo->current_volume, 'costo_promedio' => (float) $articulo->costo_promedio];
            $entrada = StockLedger::registrarApertura($articulo, auth()->id());

            if (! $entrada) {
                DB::rollBack();

                return back()->withErrors(['error' => 'Este artículo ya tiene movimientos en el kárdex; no requiere apertura.']);
            }

            app(BitacoraService::class)->registrar('inventario.apertura', [
                'documento_tipo' => 'kardex',
                'documento_id' => $entrada->id,
                'motivo' => $request->motivo,
                'antes' => $antes + ['item_id' => $articulo->id, 'producto' => $articulo->producto],
                'despues' => ['saldo_cantidad' => (float) $entrada->saldo_cantidad, 'saldo_volumen' => (float) $entrada->saldo_volumen],
            ]);

            DB::commit();

            return back()->with('success', 'Saldo de apertura registrado en el kárdex.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al registrar apertura de kárdex', ['exception' => $e->getMessage()]);

            return back()->withErrors(['error' => 'No se pudo registrar la apertura. Contacte al administrador.']);
        }
    }

    /**
     * KÁRDEX CORPORATIVO: estado de cuenta del inventario de un producto leído
     * del stock ledger inmutable (stock_ledger_entries): entradas (compras/
     * ajustes) y salidas (ventas/mermas) con saldo corrido valorado a costo
     * promedio móvil. Incluye lotes próximos a vencer y datos de valoración.
     */
    public function kardex(Request $request)
    {
        $articulos = Articulo::where('type', '!=', 'servicio')->orderBy('producto', 'asc')->get();
        $articulo = null;
        $entradas = collect();
        $lotes = collect();
        $requiereApertura = false;
        $resumenVolumen = null;

        if ($request->item_id) {
            $articulo = Articulo::find($request->item_id);

            if ($articulo) {
                $entradas = StockLedger::with('usuario')
                    ->where('item_id', $articulo->id)
                    ->orderBy('fecha')
                    ->orderBy('id')
                    ->get();

                // Artículos con stock físico previo al ledger corporativo
                $requiereApertura = $entradas->isEmpty()
                    && (int)$articulo->inventory_representation_version!==2
                    && ((float) $articulo->existencia_actual > 0 || (float) $articulo->current_volume > 0);

                // Lotes abiertos con caducidad (FIFO + vencimiento)
                $lotes = Lote::where('item_id', $articulo->id)
                    ->where(function($q) use($articulo) {
                        $q->where('cantidad_disponible','>',0);
                        if((int)$articulo->inventory_representation_version===2)$q->orWhere('volumen_abierto','>',0);
                    })
                    ->orderBy('fecha_entrada')
                    ->orderBy('id')
                    ->get();

                if ($articulo->is_fractionable && $articulo->total_volume > 0) {
                    $inventarioService = new InventarioService;
                    $resumenVolumen = [
                        'existencia_unidades' => $articulo->existencia_actual,
                        'volumen_total_ml' => round($articulo->existencia_actual * $articulo->total_volume + $articulo->current_volume, 2),
                        'costo_promedio_ml' => round($inventarioService->calcularCostoPromedioVolumen($articulo), 6),
                        'lotes_activos' => $lotes->count(),
                    ];
                }
            }
        }

        return view('inventory.kardex', compact(
            'articulos', 'articulo', 'entradas', 'lotes', 'requiereApertura', 'resumenVolumen'
        ));
    }

    /**
     * Exportar Kárdex a Excel
     */
    public function kardexExcel(Request $request)
    {
        $request->validate(['item_id' => 'required|exists:items,id']);

        return Excel::download(new KardexExport($request->item_id), 'kardex_'.now()->format('Ymd_His').'.xlsx');
    }

    /**
     * Exportar Kárdex a PDF (lectura directa del ledger inmutable)
     */
    public function kardexPdf(Request $request)
    {
        $request->validate(['item_id' => 'required|exists:items,id']);

        $articulo = Articulo::findOrFail($request->item_id);

        $entradas = StockLedger::with('usuario')
            ->where('item_id', $articulo->id)
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $pdf = Pdf::loadView('inventory.kardex_pdf', compact('articulo', 'entradas'));

        return $pdf->download('kardex_'.$request->item_id.'_'.now()->format('Ymd_His').'.pdf');
    }

    /**
     * Alertas de caducidad de lotes
     */
    public function alertasCaducidad(Request $request)
    {
        $dias = $request->query('dias', 30);
        $fechaLimite = Carbon::now()->addDays($dias);

        $lotesProximos = Lote::with('articulo')
            ->where(function($q){$q->where('cantidad_disponible','>',0);if(\App\Services\CapturaConsumoService::activa())$q->orWhere('volumen_abierto','>',0);})
            ->whereNotNull('fecha_vencimiento')
            ->where('fecha_vencimiento', '<=', Carbon::now()->addDays($dias))
            ->orderBy('fecha_vencimiento', 'asc')
            ->get()
            ->groupBy('item_id')
            ->map(function ($lotes, $articuloId) {
                $articulo = $lotes->first()->articulo;

                return [
                    'articulo' => $lotes->first()->articulo,
                    'lotes' => $lotes->map(function ($lote) {
                        return [
                            'lote' => $lote->lote,
                            'fecha_vencimiento' => $lote->fecha_vencimiento->format('d/m/Y'),
                            'dias_restantes' => $lote->fecha_vencimiento->diffInDays(now(), false),
                            'cantidad_disponible' => $lote->cantidad_disponible,
                            'volumen_abierto' => $lote->volumen_abierto,
                            'unidad_nativa' => $lote->unidad_nativa,
                        ];
                    }),
                ];
            });

        return response()->json([
            'alertas' => $lotesProximos->values(),
            'total_alertas' => $lotesProximos->sum(fn($grupo)=>$grupo['lotes']->count()),
        ]);
    }
}
