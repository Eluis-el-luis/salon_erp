<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\Articulo;
use App\Models\AsientoContable;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\DetalleAsiento;
use App\Models\FacturaCompra;
use App\Models\MetodoPagoCuenta;
use App\Models\Servicio;
use App\Models\SesionCaja;
use App\Models\StockLedger;
use App\Support\Cuentas;
use App\Support\InventoryDecimal as D;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ContabilidadService
{
    // Caché en memoria para evitar consultas redundantes a la base de datos
    protected array $cachedCuentas = [];

    protected ?int $monedaBaseId = null;

    // Notificaciones generadas durante la operación (ej. periodo autogenerado)
    protected array $notificaciones = [];

    /**
     * Devuelve las notificaciones acumuladas (para mostrarlas al usuario).
     */
    public function notificaciones(): array
    {
        return $this->notificaciones;
    }

    /**
     * CAJ-05: número de asiento estable y único sin depender de time() (dos asientos en el mismo segundo
     * chocaban con UNIQUE(numero_asiento) y daban 500). Con documento propio se usa su id; sin él, el id del
     * propio asiento, que se fija con un número provisional único dentro de la misma transacción.
     */
    public static function numeroPorId(string $prefijo, int $id): string
    {
        return $prefijo.'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    protected function provisional(string $prefijo): string
    {
        return $prefijo.'-P'.\Illuminate\Support\Str::uuid()->toString();
    }

    protected function fijarNumeroPorAsiento(AsientoContable $asiento, string $prefijo): void
    {
        $asiento->numero_asiento = self::numeroPorId($prefijo, (int) $asiento->id);
        $asiento->save();
    }

    protected function notificar(string $mensaje): void
    {
        $this->notificaciones[] = $mensaje;

        try {
            session()->flash('info', $mensaje);
        } catch (\Throwable $e) {
            // Sin sesión disponible (consola): solo se registra en el log.
        }

        Log::info('[Contabilidad] '.$mensaje);
    }

    /**
     * Resuelve el periodo contable que cubre una fecha.
     *
     * - Si existe un periodo abierto que la cubre, lo devuelve.
     * - Si el periodo que la cubre está cerrado, bloquea la operación.
     * - Si no existe ninguno, genera automáticamente el periodo mensual,
     *   lo registra (generado_automaticamente) y notifica al usuario.
     */
    public function periodoParaFecha($fecha): object
    {
        return $this->resolverPeriodo($fecha);
    }

    protected function resolverPeriodo($fecha): object
    {
        $fecha = Carbon::parse($fecha)->startOfDay();

        $periodo = DB::table('periodos_contables')
            ->whereDate('fecha_inicio', '<=', $fecha->toDateString())
            ->whereDate('fecha_fin', '>=', $fecha->toDateString())
            ->orderBy('fecha_inicio')
            ->first();

        if ($periodo) {
            if ($periodo->estado !== 'abierto') {
                throw new ContabilidadException(
                    "Operación Cancelada: El periodo contable [{$periodo->nombre}] está cerrado. ".
                    "No se pueden registrar operaciones con fecha {$fecha->toDateString()}."
                );
            }

            return $periodo;
        }

        $inicio = $fecha->copy()->startOfMonth();
        $fin = $fecha->copy()->endOfMonth();
        $nombre = $this->nombrePeriodoMensual($inicio);

        $id = DB::table('periodos_contables')->insertGetId([
            'nombre' => $nombre,
            'fecha_inicio' => $inicio->toDateString(),
            'fecha_fin' => $fin->toDateString(),
            'estado' => 'abierto',
            'generado_automaticamente' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->notificar(
            "Se generó automáticamente el periodo contable [{$nombre}] ".
            "({$inicio->format('d/m/Y')} al {$fin->format('d/m/Y')}) para poder registrar la operación."
        );

        return DB::table('periodos_contables')->find($id);
    }

    /**
     * Nombre del periodo mensual en español (ej. "Septiembre 2026").
     */
    protected function nombrePeriodoMensual(Carbon $fecha): string
    {
        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];

        return $meses[(int) $fecha->month].' '.$fecha->year;
    }

    /**
     * Resuelve el ID de una cuenta contable por su código (versión pública
     * para servicios de dominio: FondosService, etc.). Usa la misma caché.
     */
    public function cuentaIdPorCodigo(string $codigo): int
    {
        return $this->getCuentaIdByCodigo($codigo);
    }

    /**
     * Obtiene el ID de una cuenta contable mediante su código, utilizando caché local.
     */
    protected function getCuentaIdByCodigo(string $codigo): int
    {
        if (! isset($this->cachedCuentas[$codigo])) {
            $cuenta = CuentaContable::where('codigo', $codigo)->first();
            if (! $cuenta) {
                throw new Exception("Error de Configuración Contable: La cuenta con código [{$codigo}] no existe en el catálogo.");
            }
            $this->cachedCuentas[$codigo] = $cuenta->id;
        }

        return $this->cachedCuentas[$codigo];
    }

    /**
     * Resuelve el id de una cuenta por su clave lógica (config/cuentas.php).
     * Pasa siempre por getCuentaIdByCodigo() para conservar su caché local y
     * el punto de sustitución que usan las pruebas.
     */
    protected function cuentaId(string $clave): int
    {
        return $this->getCuentaIdByCodigo(Cuentas::codigo($clave));
    }

    /**
     * Obtiene la moneda base del sistema.
     */
    protected function getMonedaBaseId(): int
    {
        if (is_null($this->monedaBaseId)) {
            $moneda = DB::table('monedas')->where('es_base', true)->first();
            if (! $moneda) {
                throw new Exception('Error del Sistema: No se ha definido una Moneda Base contable.');
            }
            $this->monedaBaseId = $moneda->id;
        }

        return $this->monedaBaseId;
    }

    /**
     * MANDAMIENTO CATÁLOGO ADAPTADO: resuelve la subcuenta de banco específica
     * (BAC -> 1.1.2.2, LAFISE -> 1.1.2.1). "banco" genérico apunta a Lafise.
     */
    protected function getBancoIdPorMetodo(string $metodoPago): int
    {
        if ($metodoPago === 'bac') {
            return $this->cuentaId('banco_bac');
        }

        return $this->cuentaId('banco_lafise'); // lafise / banco genérico
    }

    /**
     * MANDAMIENTO CATÁLOGO ADAPTADO: deduce la subcuenta de banco a partir de la
     * CuentaBancaria de destino de una transferencia (BAC/LAFISE).
     */
    protected function getCuentaBancoDestino($transferencia): int
    {
        $codigoBanco = Cuentas::codigo('banco_lafise'); // Lafise por defecto
        if ($transferencia->destino_tipo === CuentaBancaria::class) {
            $cuenta = CuentaBancaria::with('banco')->find($transferencia->destino_id);
            if ($cuenta && $cuenta->banco && strtoupper($cuenta->banco->codigo) === 'BAC') {
                $codigoBanco = Cuentas::codigo('banco_bac');
            }
        }

        return $this->getCuentaIdByCodigo($codigoBanco);
    }

    public function contabilizarVenta($sale)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Sale);
        // 1. Identificar (o autogenerar) el periodo contable que cubre la venta
        $periodo = $this->resolverPeriodo($sale->created_at);

        $monedaBase = $this->getMonedaBaseId();

        // PAGOS MIXTOS: si la venta tiene líneas en el libro de pagos, los precios
        // del detalle y el total YA están en moneda base (NIO). Normalizar con el
        // tipo de cambio del primer pago descuadraría el asiento (debe en valor_nio
        // vs haber inflado por la tasa). Solo el flujo legacy (pago único) convierte.
        $usaPagosMixtos = $sale->pagos && $sale->pagos->count() > 0;

        // Determinar factor de conversión bimonetaria
        $tasa = (! $usaPagosMixtos && ($sale->currency === 'usd' || $sale->currency === 'dolar'))
            ? $sale->exchange_rate
            : 1.00;

        // Desglose de ingresos, descuentos y costos (moneda base)
        $d = $this->desgloseIngresoVenta($sale, $tasa);

        // Monto total neto que entra a caja/banco
        $montoTotalNetoNormalizado = round($sale->total * $tasa, 2);

        // Iniciar transacción atómica
        DB::beginTransaction();
        try {
            // ASIENTO 1: RECONOCIMIENTO DE INGRESO NETO
            $asientoIngreso = AsientoContable::create([
                'numero_asiento' => 'ING-'.str_pad($sale->id, 5, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Ingreso por venta de factura #'.$sale->id.($tasa > 1 ? ' (Conversión USD a NIO)' : ''),
                'modulo_origen' => 'ventas',
                'referencia_id' => $sale->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            // DEBE: Desglose por pagos mixtos (si existen) o pago único legacy
            if ($sale->pagos && $sale->pagos->count() > 0) {
                foreach ($sale->pagos as $pago) {
                    if ($pago->tipo !== 'pago') {
                        continue;
                    }

                    // Fase 2a: tarjeta o transferencia -> cuenta contable de la cuenta bancaria real que recibió el cobro.
                    $cuenta = $this->cuentaCobroPorLinea($pago);

                    DetalleAsiento::create([
                        'asiento_id' => $asientoIngreso->id,
                        'cuenta_id' => $cuenta,
                        'moneda_id' => $monedaBase,
                        'debe' => round((float) $pago->valor_nio, 2),
                        'haber' => 0,
                        'descripcion' => 'Cobro '.strtoupper($pago->metodo).' ('.strtoupper($pago->moneda).') factura #'.$sale->id,
                    ]);
                    if (MetodoPagoCuenta::esBancario($pago->metodo)) {
                        app(CobroBancarioService::class)->ligarAsiento($pago, (int) $asientoIngreso->id);
                    }
                }

                // Vuelto entregado al cliente (reduce la caja de la moneda entregada)
                foreach ($sale->pagos->where('tipo', 'vuelto')->groupBy('moneda') as $monedaVuelto => $vueltos) {
                    $montoVuelto = round((float) $vueltos->sum('valor_nio'), 2);
                    if ($montoVuelto <= 0) {
                        continue;
                    }

                    DetalleAsiento::create([
                        'asiento_id' => $asientoIngreso->id,
                        'cuenta_id' => $monedaVuelto === 'usd'
                            ? $this->cuentaId('caja_usd')
                            : $this->cuentaId('caja'),
                        'moneda_id' => $monedaBase,
                        'debe' => 0,
                        'haber' => $montoVuelto,
                        'descripcion' => 'Vuelto/cambio entregado al cliente ('.strtoupper($monedaVuelto).') factura #'.$sale->id,
                    ]);
                }
            } else {
                // Pago único legacy (venta sin libro de pagos). Fase 2a: un cobro bancario sin libro de pagos no tiene
                // cuenta bancaria real ni movimiento: se rechaza en lugar de asentarlo en una cuenta por defecto.
                if (MetodoPagoCuenta::esBancario($sale->payment_method)) {
                    throw new ContabilidadException(
                        'La factura #'.$sale->id.' se cobró con '.strtoupper((string) $sale->payment_method)
                        .' sin libro de pagos: registre el cobro con su cuenta bancaria. No se contabilizó.'
                    );
                } else {
                    $cuentaDestinoFondos = ($sale->currency === 'usd' || $sale->currency === 'dolar')
                        ? $this->cuentaId('bancos')
                        : $this->cuentaId('caja');
                }

                DetalleAsiento::create([
                    'asiento_id' => $asientoIngreso->id,
                    'cuenta_id' => $cuentaDestinoFondos,
                    'moneda_id' => $monedaBase,
                    'debe' => $montoTotalNetoNormalizado,
                    'haber' => 0,
                    'descripcion' => 'Cobro neto de factura #'.$sale->id,
                ]);
            }

            // HABER ingresos netos y DEBE descuentos (contra-ingreso)
            $this->registrarLineasIngreso($asientoIngreso, $d, $monedaBase, $sale);

            $this->validarCuadre($asientoIngreso->id);

            // ASIENTOS DE COSTO (insumos por fórmulas y mercadería vendida)
            $this->crearAsientosCostoVenta($sale, $d, $periodo);

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Desglose del ingreso de una venta: subtotales BRUTOS por tipo, reparto
     * proporcional del descuento entre servicios y productos, y costos (insumos
     * y mercadería). Todos los importes se devuelven en moneda base según la
     * $tasa indicada.
     *
     * CORRECCIÓN DE CUADRE (octubre 2026): el HABER de ingresos debe ser el
     * BRUTO. El descuento ya se registra como DEBE contra-ingreso (4.5) en
     * registrarLineasIngreso(); si el HABER fuera neto, el descuento se
     * restaría dos veces y el asiento descuadraría exactamente por el
     * descuento. Con HABER bruto: DEBE (pagos + descuento) == HABER (bruto +
     * vuelto) en venta cobrada, y DEBE (CxC + descuento) == HABER bruto en
     * venta a crédito.
     */
    protected function desgloseIngresoVenta($sale, float $tasa): array
    {
        $subtotalBrutoServicios = 0;
        $subtotalBrutoProductos = 0;
        $costoInsumosConsumidos = 0;
        $costoMercaderiaProductos = 0; // Costo de mercadería para productos físicos (cuenta 5.1)

        foreach ($sale->detalles as $detail) {
            $subtotalLinea = $detail->unit_price * $detail->quantity;
            $subtotalLineaNormalizado = $subtotalLinea * $tasa;

            if ($detail->service_id != null) {
                $subtotalBrutoServicios += $subtotalLineaNormalizado;
            } else {
                $subtotalBrutoProductos += $subtotalLineaNormalizado;
            }
        }

        // CADENA DE SUMINISTRO (octubre 2026): el COGS lo DICTA EL KÁRDEX
        // inmutable. Las salidas de esta venta ya quedaron valoradas en
        // stock_ledger_entries al costo promedio del saldo PREVIO (costo real
        // al momento de vender, no al de después). Ya no se usa el precio de
        // venta (precio_c), que sobrestimaba el costo y destruía la
        // rentabilidad reportada.
        $consumosVenta = StockLedger::query()
            ->where('referencia_tipo', 'venta')
            ->where('referencia_id', $sale->id)
            ->where('origen', StockLedger::ORIGEN_VENTA)
            ->get();

        $inventarioPorCosto = ['insumos' => [], 'mercaderia' => []];
        $modernos = $sale->detalles->filter(fn ($d) => ($d->consumption_snapshot['version'] ?? null) === 2);
        if ($modernos->isNotEmpty()) {
            if ($modernos->count() !== $sale->detalles->count()) {
                throw new ContabilidadException('La venta mezcla composiciones sin evidencia compatible.');
            }
            $details = $modernos->keyBy('id');
            $serviciosCent = 0;
            $productosCent = 0;
            foreach ($consumosVenta as $consumo) {
                $detail = $details->get($consumo->sale_detail_id);
                if (! $detail) {
                    throw new ContabilidadException('Movimiento sin detalle de origen verificable.');
                }
                $value = abs(\App\Support\InventoryDecimal::signed($consumo->getRawOriginal('valor')));
                $articulo = Articulo::withTrashed()->find($consumo->item_id);
                if (! $articulo) {
                    throw new ContabilidadException('Artículo de origen no verificable para la salida contable.');
                }
                $codigo = $this->codigoInventarioArticulo($articulo);
                $grupo = $detail->service_id ? 'insumos' : 'mercaderia';
                $inventarioPorCosto[$grupo][$codigo] = ($inventarioPorCosto[$grupo][$codigo] ?? 0) + $value;
                if ($detail->service_id) {
                    $serviciosCent += $value;
                } else {
                    $productosCent += $value;
                }
            }
            $costoInsumosConsumidos = $serviciosCent / 100;
            $costoMercaderiaProductos = $productosCent / 100;
        } elseif ($consumosVenta->isNotEmpty()) {
            $itemsProductos = $sale->detalles->whereNotNull('item_id')->pluck('item_id')->unique()->flip();

            foreach ($consumosVenta as $consumo) {
                $valor = abs((float) $consumo->valor);

                // Insumos de servicios (BOM) → 5.2; productos vendidos → 5.1
                if (isset($itemsProductos[$consumo->item_id])) {
                    $costoMercaderiaProductos += $valor;
                } else {
                    $costoInsumosConsumidos += $valor;
                }
            }
        } else {
            // FALLBACK (rutas sin kárdex): costo real por lotes
            // (promedio de lotes abiertos, fallback último lote). Un solo
            // mapa evita el N+1. Los lotes viven en moneda base (C$), por lo
            // que el costo NO se multiplica por la tasa.
            $serviciosCargados = Servicio::with('formulas.articulo')
                ->whereIn('id', $sale->detalles->pluck('service_id')->filter()->unique()->all())
                ->get()
                ->keyBy('id');

            $idsArticulos = [];

            foreach ($sale->detalles as $detail) {
                if ($detail->item_id != null) {
                    $idsArticulos[] = $detail->item_id;
                }
            }

            foreach ($serviciosCargados as $servicio) {
                foreach ($servicio->formulas as $formula) {
                    if ($formula->item_id) {
                        $idsArticulos[] = $formula->item_id;
                    }
                }
            }

            $mapaCostos = Articulo::mapaCostosActuales($idsArticulos);

            foreach ($sale->detalles as $detail) {
                if ($detail->service_id == null) {
                    $costoUnitario = (float) ($mapaCostos[$detail->item_id]['costo_unitario'] ?? 0);
                    if ($costoUnitario > 0) {
                        $costoMercaderiaProductos += $costoUnitario * $detail->quantity;
                    }

                    continue;
                }

                $servicio = $serviciosCargados->get($detail->service_id);
                if ($servicio) {
                    foreach ($servicio->formulas as $formula) {
                        $item = $formula->articulo;
                        if (! $item) {
                            continue;
                        }

                        $costoUnitario = (float) ($mapaCostos[$item->id]['costo_unitario'] ?? 0);
                        if ($costoUnitario <= 0) {
                            continue;
                        }

                        if ($item->is_fractionable && (float) $item->total_volume > 0) {
                            $costoPorMl = $costoUnitario / (float) $item->total_volume;
                            $costoInsumosConsumidos += $costoPorMl * $formula->quantity_used * $detail->quantity;
                        } else {
                            $costoInsumosConsumidos += $costoUnitario * $formula->quantity_used * $detail->quantity;
                        }
                    }
                }
            }
        }

        $subtotalBrutoTotal = $subtotalBrutoServicios + $subtotalBrutoProductos;

        // Distribuir el descuento proporcionalmente entre servicios y productos
        $montoDescuentoNormalizado = round($sale->discount * $tasa, 2);
        $descuentoServicios = 0;
        $descuentoProductos = 0;

        if ($subtotalBrutoTotal > 0 && $montoDescuentoNormalizado > 0) {
            $descuentoServicios = round(($subtotalBrutoServicios / $subtotalBrutoTotal) * $montoDescuentoNormalizado, 2);
            $descuentoProductos = $montoDescuentoNormalizado - $descuentoServicios;
        }

        return [
            'servicios_bruto' => $subtotalBrutoServicios,
            'productos_bruto' => $subtotalBrutoProductos,
            'descuento_servicios' => $descuentoServicios,
            'descuento_productos' => $descuentoProductos,
            'costo_insumos' => $costoInsumosConsumidos,
            'costo_mercaderia' => $costoMercaderiaProductos,
            // Los mapas están en centavos: nunca se agrupa antes de resolver el artículo.
            'inventario_por_costo' => $modernos->isNotEmpty() ? $inventarioPorCosto : null,
        ];
    }

    /**
     * Líneas de HABER (ingresos netos 4.1 / 4.4) y DEBE de descuentos (4.5)
     * del asiento de ingreso de una venta. Compartido por venta cobrada y crédito.
     */
    protected function registrarLineasIngreso($asientoIngreso, array $d, int $monedaBase, $sale): void
    {
        // HABER: Ingreso BRUTO por Servicios (el descuento baja por 4.5 en DEBE)
        if ($d['servicios_bruto'] > 0) {
            DetalleAsiento::create([
                'asiento_id' => $asientoIngreso->id,
                'cuenta_id' => $this->cuentaId('ingreso_servicios'),
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => round($d['servicios_bruto'], 2),
                'descripcion' => 'Ingreso bruto por servicios brindados',
            ]);
        }

        // HABER: Ingreso BRUTO por Productos (el descuento baja por 4.5 en DEBE)
        if ($d['productos_bruto'] > 0) {
            DetalleAsiento::create([
                'asiento_id' => $asientoIngreso->id,
                'cuenta_id' => $this->cuentaId('ingreso_productos'),
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => round($d['productos_bruto'], 2),
                'descripcion' => 'Ingreso bruto por venta directa de productos',
            ]);
        }

        // DEBE: Descuento sobre Servicios (contra-ingreso 4.5)
        if ($d['descuento_servicios'] > 0) {
            DetalleAsiento::create([
                'asiento_id' => $asientoIngreso->id,
                'cuenta_id' => $this->cuentaId('descuentos_ventas'),
                'moneda_id' => $monedaBase,
                'debe' => $d['descuento_servicios'],
                'haber' => 0,
                'descripcion' => 'Descuento otorgado en servicios - factura #'.$sale->id,
            ]);
        }

        // DEBE: Descuento sobre Productos (contra-ingreso 4.5)
        if ($d['descuento_productos'] > 0) {
            DetalleAsiento::create([
                'asiento_id' => $asientoIngreso->id,
                'cuenta_id' => $this->cuentaId('descuentos_ventas'),
                'moneda_id' => $monedaBase,
                'debe' => $d['descuento_productos'],
                'haber' => 0,
                'descripcion' => 'Descuento otorgado en productos - factura #'.$sale->id,
            ]);
        }
    }

    /**
     * Asientos de costo asociados a una venta: insumos consumidos por fórmulas
     * (CST) y costo de mercadería vendida (CMV). Se crean sólo si hay monto.
     */
    protected function crearAsientosCostoVenta($sale, array $d, $periodo): void
    {
        $monedaBase = $this->getMonedaBaseId();

        // ASIENTO 2: COSTO DE INSUMOS (Servicios con fórmulas)
        if ($d['costo_insumos'] > 0) {
            $asientoCosto = AsientoContable::create([
                'numero_asiento' => 'CST-'.str_pad($sale->id, 5, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Costo de insumos consumidos en factura #'.$sale->id,
                'modulo_origen' => 'inventario',
                'referencia_id' => $sale->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asientoCosto->id,
                'cuenta_id' => $this->cuentaId('costo_insumos'),
                'moneda_id' => $monedaBase,
                'debe' => round($d['costo_insumos'], 2),
                'haber' => 0,
                'descripcion' => 'Costo de insumos en servicio',
            ]);

            $this->acreditarInventarioCosto($asientoCosto->id, $monedaBase,
                $d['inventario_por_costo']['insumos'] ?? null, $d['costo_insumos'], Cuentas::codigo('inventario_insumos'), 'Baja de inventario por consumo interno');

            $this->validarCuadre($asientoCosto->id);
        }

        // ASIENTO 3: COSTO DE MERCADERÍA (Productos físicos vendidos)
        if ($d['costo_mercaderia'] > 0) {
            $asientoCostoMercaderia = AsientoContable::create([
                'numero_asiento' => 'CMV-'.str_pad($sale->id, 5, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Costo de mercadería vendida en factura #'.$sale->id,
                'modulo_origen' => 'inventario',
                'referencia_id' => $sale->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asientoCostoMercaderia->id,
                'cuenta_id' => $this->cuentaId('costo_mercaderia'),
                'moneda_id' => $monedaBase,
                'debe' => round($d['costo_mercaderia'], 2),
                'haber' => 0,
                'descripcion' => 'Costo de productos vendidos',
            ]);

            $this->acreditarInventarioCosto($asientoCostoMercaderia->id, $monedaBase,
                $d['inventario_por_costo']['mercaderia'] ?? null, $d['costo_mercaderia'], Cuentas::codigo('inventario_mercaderia'), 'Baja de inventario de productos');

            $this->validarCuadre($asientoCostoMercaderia->id);
        }
    }

    private function acreditarInventarioCosto(int $asientoId, int $monedaId, ?array $porCuenta, float $costo, string $cuentaHeredada, string $descripcion): void
    {
        // La ruta heredada no se reclasifica al interpretar documentos anteriores.
        $centavos = \App\Support\InventoryDecimal::scaled(number_format($costo, 2, '.', ''), 2, 999999999999999);
        $porCuenta ??= [$cuentaHeredada => $centavos];
        if (array_sum($porCuenta) !== $centavos) {
            throw new ContabilidadException('COGS y créditos de inventario no coinciden.');
        }
        ksort($porCuenta, SORT_STRING);
        foreach ($porCuenta as $codigo => $monto) {
            if ($monto === 0) {
                continue;
            }
            if ($monto < 0 || ! in_array($codigo, [Cuentas::codigo('inventario_mercaderia'), Cuentas::codigo('inventario_insumos')], true)) {
                throw new ContabilidadException('Distribución de inventario inválida.');
            }
            DetalleAsiento::create([
                'asiento_id' => $asientoId, 'cuenta_id' => $this->getCuentaIdByCodigo($codigo),
                'moneda_id' => $monedaId, 'debe' => 0,
                'haber' => \App\Support\InventoryDecimal::text($monto), 'descripcion' => $descripcion,
            ]);
        }
    }

    /**
     * Cuenta de fondos para una línea de cobro del libro de pagos: efectivo USD 1.1.1.2 / efectivo NIO 1.1.1; tarjeta o
     * transferencia (fase 2a), la cuenta contable de la cuenta bancaria real que recibió el cobro (pagos.cuenta_bancaria_id,
     * asignada por método y moneda en metodo_pago_cuentas). Sin cuenta bancaria se rechaza: nunca un código por defecto.
     */
    protected function cuentaCobroPorLinea($pago): int
    {
        if (MetodoPagoCuenta::esBancario($pago->metodo)) {
            $cuenta = $pago->cuenta_bancaria_id ? CuentaBancaria::find($pago->cuenta_bancaria_id) : null;
            if (! $cuenta || ! $cuenta->cuenta_contable_id) {
                throw new ContabilidadException(
                    'El cobro '.strtoupper((string) $pago->metodo).' de la factura #'.$pago->venta_id
                    .' no tiene una cuenta bancaria con cuenta contable: no se asienta en otra cuenta por defecto.'
                );
            }

            return (int) $cuenta->cuenta_contable_id;
        }

        return $pago->moneda === 'usd' ? $this->cuentaId('caja_usd') : $this->cuentaId('caja');
    }

    /**
     * VENTA A CRÉDITO (estado "emitida"): el ingreso se reconoce de inmediato
     * pero el dinero aún no entra; queda documentado como Cuenta por Cobrar
     * al cliente (activo 1.1.3). El cobro posterior usa contabilizarCobroVenta().
     */
    public function contabilizarVentaCredito($sale)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo($sale->created_at);
        $monedaBase = $this->getMonedaBaseId();

        // Los precios del detalle y el total están en moneda base (NIO)
        $d = $this->desgloseIngresoVenta($sale, 1.00);
        $totalNeto = round((float) $sale->total, 2);

        DB::beginTransaction();
        try {
            $asientoIngreso = AsientoContable::create([
                'numero_asiento' => 'ING-'.str_pad($sale->id, 5, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Ingreso por venta a crédito, factura #'.$sale->id.' (CxC cliente)',
                'modulo_origen' => 'ventas',
                'referencia_id' => $sale->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            // DEBE: Cuentas por Cobrar Clientes (1.1.3)
            DetalleAsiento::create([
                'asiento_id' => $asientoIngreso->id,
                'cuenta_id' => $this->cuentaId('cxc_clientes'),
                'moneda_id' => $monedaBase,
                'debe' => $totalNeto,
                'haber' => 0,
                'descripcion' => 'Cuenta por cobrar generada - factura #'.$sale->id,
            ]);

            $this->registrarLineasIngreso($asientoIngreso, $d, $monedaBase, $sale);
            $this->validarCuadre($asientoIngreso->id);

            $this->crearAsientosCostoVenta($sale, $d, $periodo);

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * COBRO POSTERIOR de una venta emitida a crédito: el dinero entra a caja/banco
     * según las líneas del libro de pagos y se cancela la CxC (1.1.3).
     * El vuelto, si lo hay, sale de la caja de la moneda entregada.
     */
    public function contabilizarCobroVenta($sale)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo(Carbon::now());
        $monedaBase = $this->getMonedaBaseId();
        $totalNeto = round((float) $sale->total, 2);

        DB::beginTransaction();
        try {
            $asientoCobro = AsientoContable::create([
                'numero_asiento' => 'COB-'.str_pad($sale->id, 5, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Cobro de factura a crédito #'.$sale->id,
                'modulo_origen' => 'ventas',
                'referencia_id' => $sale->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            // DEBE: cada línea de pago entra a su cuenta de fondos
            foreach ($sale->pagos->where('tipo', 'pago') as $pago) {
                DetalleAsiento::create([
                    'asiento_id' => $asientoCobro->id,
                    'cuenta_id' => $this->cuentaCobroPorLinea($pago),
                    'moneda_id' => $monedaBase,
                    'debe' => round((float) $pago->valor_nio, 2),
                    'haber' => 0,
                    'descripcion' => 'Cobro '.strtoupper($pago->metodo).' ('.strtoupper($pago->moneda).') factura #'.$sale->id,
                ]);
                if (MetodoPagoCuenta::esBancario($pago->metodo)) {
                    app(CobroBancarioService::class)->ligarAsiento($pago, (int) $asientoCobro->id);
                }
            }

            // HABER puentes: vuelto por moneda + cancelación de la CxC
            foreach ($sale->pagos->where('tipo', 'vuelto')->groupBy('moneda') as $monedaVuelto => $vueltos) {
                $montoVuelto = round((float) $vueltos->sum('valor_nio'), 2);
                if ($montoVuelto <= 0) {
                    continue;
                }

                DetalleAsiento::create([
                    'asiento_id' => $asientoCobro->id,
                    'cuenta_id' => $monedaVuelto === 'usd'
                        ? $this->cuentaId('caja_usd')
                        : $this->cuentaId('caja'),
                    'moneda_id' => $monedaBase,
                    'debe' => 0,
                    'haber' => $montoVuelto,
                    'descripcion' => 'Vuelto/cambio entregado al cliente ('.strtoupper($monedaVuelto).') factura #'.$sale->id,
                ]);
            }

            DetalleAsiento::create([
                'asiento_id' => $asientoCobro->id,
                'cuenta_id' => $this->cuentaId('cxc_clientes'),
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => $totalNeto,
                'descripcion' => 'Cancelación de cuenta por cobrar - factura #'.$sale->id,
            ]);

            $this->validarCuadre($asientoCobro->id);

            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * REVERSIÓN CONTABLE (anulación de factura): por cada asiento original de la
     * venta (ingreso, cobro, costos) genera un asiento espejo REV- con DEBE y
     * HABER intercambiados. El documento original jamás se borra ni se edita.
     *
     * @return int Cantidad de asientos de reversión generados.
     */
    public function reversarVenta($venta, string $motivo, bool $conservarCostos = false): int
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Refund);
        $periodo = $this->resolverPeriodo(Carbon::now());
        $monedaBase = $this->getMonedaBaseId();

        $originales = AsientoContable::where('referencia_id', $venta->id)
            ->whereIn('modulo_origen', ['ventas', 'inventario'])
            ->where('numero_asiento', 'not like', 'REV-%')
            ->with(['detalles' => fn ($q) => $q->orderBy('id')->lockForUpdate()])
            ->orderBy('id')->lockForUpdate()
            ->get();

        if ($conservarCostos) {
            if (!CapturaConsumoService::activa() || DB::transactionLevel() === 0) throw new ContabilidadException('Reversión diferenciada fuera del contrato autorizado.');
            // AnulacionVentaService comprobó previamente cuentas e importes contra el kárdex.
            $originales = $originales->where('modulo_origen','ventas');
        }
        DB::beginTransaction();
        try {
            foreach ($originales as $original) {
                $reversa = AsientoContable::create([
                    'numero_asiento' => 'REV-'.$original->numero_asiento,
                    'fecha' => Carbon::now(),
                    'concepto' => 'Reversión por anulación de factura #'.$venta->id.': '.$motivo,
                    'modulo_origen' => 'ventas',
                    'referencia_id' => $venta->id,
                    'periodo_id' => $periodo->id,
                    'usuario_id' => auth()->id() ?? 1,
                ]);

                foreach ($original->detalles as $linea) {
                    DetalleAsiento::create([
                        'asiento_id' => $reversa->id,
                        'cuenta_id' => $linea->cuenta_id,
                        'moneda_id' => $monedaBase,
                        'debe' => $linea->haber,
                        'haber' => $linea->debe,
                        'descripcion' => 'Reversa: '.$linea->descripcion,
                    ]);
                }

                $this->validarCuadre($reversa->id, $original->id);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $originales->count();
    }

    public function contabilizarGasto($descripcion, $monto, $cuentaGastoId, $metodoPago, ?int $cuentaOrigenId = null)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        // 1. Identificar periodo
        $periodo = $this->resolverPeriodo(now());

        // 2. Extraer Cuentas
        $cuentaCaja = $this->cuentaId('caja');
        $monedaBase = $this->getMonedaBaseId();

        // Fase 3: la cuenta contable del origen real (caja o cuenta bancaria elegida, OrigenFondosService). Sin ella,
        // el mapeo anterior por método (solo para llamadores internos; la ruta siempre la indica).
        $cuentaOrigenFondos = $cuentaOrigenId ?? (($metodoPago == 'efectivo') ? $cuentaCaja : $this->getBancoIdPorMetodo($metodoPago));

        DB::beginTransaction();
        try {
            // 3. Crear Asiento
            app(AccountIntegrityService::class)->account((int)$cuentaGastoId,false,['gasto','costo']);
            $asiento = AsientoContable::create([
                'numero_asiento' => $this->provisional('GST'),
                'fecha' => Carbon::now(),
                'concepto' => $descripcion,
                'modulo_origen' => 'gastos',
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);
            $this->fijarNumeroPorAsiento($asiento, 'GST');

            // DEBE: El Gasto aumenta (Clase 6 o 7)
            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaGastoId,
                'moneda_id' => $monedaBase,
                'debe' => $monto,
                'haber' => 0,
                'descripcion' => 'Registro de gasto/egreso',
            ]);

            // HABER: El Activo disminuye (Sale dinero de Caja o Banco)
            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaOrigenFondos,
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => $monto,
                'descripcion' => 'Pago del gasto',
            ]);

            $this->validarCuadre($asiento->id);
            DB::commit();

            return $asiento;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * ARQ-<sesión>: diferencia del conteo al cerrar. Córdobas contra 1.1.1 y, si la hubo, la diferencia en dólares
     * contra 1.1.1.2 valorada al costo promedio de la caja ($ajusteUsdNio, con signo: positivo = sobrante).
     */
    public function contabilizarArqueo($cashSession, float $ajusteUsdNio = 0.0)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Close);
        if (app(CashDemoBoundary::class)->active()) {
            app(CashDemoBoundary::class)->requireContext(DB::connection(), \App\Support\CashDemoOperation::Close, (int) $cashSession->id);
            if (! CashRefundFunds::marked($cashSession) || (float) $cashSession->diferencia != 0) CashDemoBoundary::rejectLegacy();
        }

        return $this->asientoDiferenciaCaja(
            'ARQ-'.str_pad($cashSession->id, 5, '0', STR_PAD_LEFT),
            'Ajuste por arqueo de caja (Sesión #'.$cashSession->id.')',
            (int) $cashSession->id, (int) $cashSession->user_id, (float) $cashSession->diferencia, $ajusteUsdNio
        );
    }

    /**
     * ARQ-AP-<sesión>: diferencia entre lo contado al abrir un turno y el cierre que hereda (decisión 6). El responsable
     * de la diferencia es quien entregó la caja ($responsableId), no quien abre.
     */
    public function contabilizarArqueoApertura(SesionCaja $sesion, float $diferenciaNio, float $ajusteUsdNio, ?int $responsableId): ?AsientoContable
    {
        return $this->asientoDiferenciaCaja(
            'ARQ-AP-'.str_pad($sesion->id, 5, '0', STR_PAD_LEFT),
            'Diferencia al abrir la caja (Sesión #'.$sesion->id.($sesion->hereda_de_sesion_id ? ', hereda el cierre #'.$sesion->hereda_de_sesion_id : '').')',
            (int) $sesion->id, $responsableId ?? (int) $sesion->user_id, $diferenciaNio, $ajusteUsdNio
        );
    }

    /** Faltante a 7.4 / sobrante a 7.3 contra la caja de cada moneda. Sin diferencia no hay asiento. */
    protected function asientoDiferenciaCaja(string $numero, string $concepto, int $sesionId, int $usuarioId, float $diferenciaNio, float $ajusteUsdNio): ?AsientoContable
    {
        $lineas = [];
        foreach ([['caja', round($diferenciaNio, 2), ''], ['caja_usd', round($ajusteUsdNio, 2), ' (USD al costo promedio)']] as [$cuenta, $importe, $nota]) {
            if ($importe != 0) {
                $lineas[] = [$this->cuentaId($cuenta), $importe, $nota];
            }
        }
        if ($lineas === []) {
            return null;
        }

        $periodo = $this->resolverPeriodo(now());
        $monedaBase = DB::table('monedas')->where('es_base', true)->first()->id;

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => $numero,
                'fecha' => Carbon::now(),
                'concepto' => $concepto,
                'modulo_origen' => 'caja',
                'referencia_id' => $sesionId,
                'periodo_id' => $periodo->id,
                'usuario_id' => $usuarioId,
            ]);

            foreach ($lineas as [$cuentaCaja, $importe, $nota]) {
                $monto = abs($importe);
                if ($importe < 0) {
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('faltante_caja'), 'moneda_id' => $monedaBase,
                        'debe' => $monto, 'haber' => 0, 'descripcion' => 'Faltante de caja'.$nota,
                    ]);
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaCaja, 'moneda_id' => $monedaBase,
                        'debe' => 0, 'haber' => $monto, 'descripcion' => 'Salida de caja para cuadre físico'.$nota,
                    ]);
                } else {
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaCaja, 'moneda_id' => $monedaBase,
                        'debe' => $monto, 'haber' => 0, 'descripcion' => 'Entrada a caja por sobrante'.$nota,
                    ]);
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('sobrante_caja'), 'moneda_id' => $monedaBase,
                        'debe' => 0, 'haber' => $monto, 'descripcion' => 'Sobrante de caja'.$nota,
                    ]);
                }
            }
            $this->validarCuadre($asiento->id);
            DB::commit();

            return $asiento;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * ASIENTO DE COMPRA CORPORATIVO (COM-*), octubre 2026.
     *
     *   DEBE  1.1.4 / 1.1.5  Inventario al costo LANDED (reparto por tipo:
     *                        reventa no fraccionable → 1.1.4; insumos/fraccionables → 1.1.5)
     *   DEBE  1.1.7          IVA Crédito Fiscal (impuestos de la compra)
     *   HABER 2.1.1          Proveedores (compra a crédito) — o 1.1.1 / 1.1.2.1
     *                        si fue de contado (efectivo / transferencia)
     *
     * El descuento y los gastos de envío ya están capitalizados en el costo de
     * las líneas (landed cost), por lo que el DEBE de inventario es el valor
     * neto inventariable y el asiento cuadra con el TOTAL de la factura.
     */
    public function contabilizarFacturaCompra(FacturaCompra $factura, ?int $usuarioId = null, ?int $cuentaOrigenId = null): AsientoContable
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $factura->loadMissing('proveedor', 'lineas.articulo');
        $periodo = $this->resolverPeriodo($factura->fecha_factura ?? now());
        $monedaBase = $this->getMonedaBaseId();

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'COM-'.str_pad($factura->id, 5, '0', STR_PAD_LEFT),
                'fecha' => $factura->fecha_factura ?? Carbon::now(),
                'concepto' => 'Compra a '.($factura->proveedor->name ?? 'proveedor')
                    .($factura->numero_documento ? ' (Factura #'.$factura->numero_documento.')' : '')
                    .' (DOC '.$factura->id.')',
                'modulo_origen' => 'compras',
                'referencia_id' => $factura->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => $usuarioId ?? auth()->id() ?? 1,
            ]);

            // DEBE: inventario agrupado por cuenta contable del artículo
            $montosPorCuenta = [];
            foreach ($factura->lineas as $linea) {
                $codigo = $this->codigoInventarioArticulo($linea->articulo);
                $montosPorCuenta[$codigo] = round(($montosPorCuenta[$codigo] ?? 0) + $linea->valor_neto, 2);
            }

            foreach ($montosPorCuenta as $codigo => $monto) {
                if ($monto <= 0) {
                    continue;
                }
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $this->getCuentaIdByCodigo($codigo),
                    'moneda_id' => $monedaBase,
                    'debe' => $monto,
                    'haber' => 0,
                    'descripcion' => 'Ingreso de mercadería al inventario (costo landed)',
                ]);
            }

            // DEBE: IVA crédito fiscal de la compra
            if ((float) $factura->impuestos > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $this->cuentaId('iva_credito'),
                    'moneda_id' => $monedaBase,
                    'debe' => round($factura->impuestos, 2),
                    'haber' => 0,
                    'descripcion' => 'IVA crédito fiscal de la compra',
                ]);
            }

            // HABER: pasivo (CxP) o salida de fondos (contado)
            if ($factura->condicion_pago === 'credito') {
                $cuentaHaber = $this->cuentaId('proveedores');
                $descripcionHaber = 'CxP proveedor '.($factura->proveedor->name ?? '');
            } else {
                // Fase 3: la cuenta contable del origen real del pago (caja o cuenta bancaria elegida).
                $codigoOrigen = ($factura->metodo_pago_contado === 'banco') ? Cuentas::codigo('banco_lafise') : Cuentas::codigo('caja');
                $cuentaHaber = $cuentaOrigenId ?? $this->getCuentaIdByCodigo($codigoOrigen);
                $descripcionHaber = 'Pago de contado por compra de mercadería';
            }

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaHaber,
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => round($factura->total, 2),
                'descripcion' => $descripcionHaber,
            ]);

            $this->validarCuadre($asiento->id);
            DB::commit();

            return $asiento;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * ASIENTO DE ANULACIÓN DE COMPRA (espejo REINV-COM-*), §5.3.
     *   HABER inventario (1.1.4/1.1.5) + HABER 1.1.7 (IVA) devuelto al catálogo
     *   DEBE  2.1.1 (CxP revertida) o 1.1.1 / 1.1.2.1 (reembolso del contado)
     */
    public function contabilizarAnulacionCompra(FacturaCompra $factura, string $motivo, ?int $usuarioId = null, ?int $cuentaReembolsoId = null): AsientoContable
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $factura->loadMissing('proveedor', 'lineas.articulo');
        $periodo = $this->resolverPeriodo(now());
        $monedaBase = $this->getMonedaBaseId();

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'REINV-COM-'.str_pad($factura->id, 4, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Anulación de compra (DOC '.$factura->id.'): '.$motivo,
                'modulo_origen' => 'compras',
                'referencia_id' => $factura->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => $usuarioId ?? auth()->id() ?? 1,
            ]);

            // HABER: baja del inventario (espejo del ingreso)
            $montosPorCuenta = [];
            foreach ($factura->lineas as $linea) {
                $codigo = $this->codigoInventarioArticulo($linea->articulo);
                $montosPorCuenta[$codigo] = round(($montosPorCuenta[$codigo] ?? 0) + $linea->valor_neto, 2);
            }

            foreach ($montosPorCuenta as $codigo => $monto) {
                if ($monto <= 0) {
                    continue;
                }
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $this->getCuentaIdByCodigo($codigo),
                    'moneda_id' => $monedaBase,
                    'debe' => 0,
                    'haber' => $monto,
                    'descripcion' => 'Reversión de inventario por anulación de compra',
                ]);
            }

            if ((float) $factura->impuestos > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $this->cuentaId('iva_credito'),
                    'moneda_id' => $monedaBase,
                    'debe' => 0,
                    'haber' => round($factura->impuestos, 2),
                    'descripcion' => 'Reversión del IVA crédito fiscal de la compra',
                ]);
            }

            // DEBE: contrapartida del asiento original
            if ($factura->condicion_pago === 'credito') {
                $cuentaDebe = $this->cuentaId('proveedores');
                $descripcionDebe = 'Disminución de CxP por anulación de compra';
            } else {
                // Fase 3: el reembolso vuelve a la cuenta contable del origen del pago (la del asiento COM original).
                $codigoOrigen = ($factura->metodo_pago_contado === 'banco') ? Cuentas::codigo('banco_lafise') : Cuentas::codigo('caja');
                $cuentaDebe = $cuentaReembolsoId ?? $this->getCuentaIdByCodigo($codigoOrigen);
                $descripcionDebe = 'Reembolso del pago de contado';
            }

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaDebe,
                'moneda_id' => $monedaBase,
                'debe' => round($factura->total, 2),
                'haber' => 0,
                'descripcion' => $descripcionDebe,
            ]);

            $original = AsientoContable::where('modulo_origen','compras')->where('referencia_id',$factura->id)
                ->where('numero_asiento','COM-'.str_pad($factura->id,5,'0',STR_PAD_LEFT))->lockForUpdate()->first();
            if (!$original) throw new ContabilidadException('La compra no tiene un asiento original verificable.');
            $this->validarCuadre($asiento->id, $original->id);
            DB::commit();

            return $asiento;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Cuenta de inventario del artículo, con el mismo criterio que la salida
     * contable (CMV/CST/merma): fraccionables e internos → insumos 1.1.5;
     * producto de reventa no fraccionable → productos 1.1.4.
     */
    public function codigoInventarioArticulo($articulo): string
    {
        if (! $articulo) {
            return Cuentas::codigo('inventario_insumos');
        }

        if ($articulo->is_fractionable || $articulo->type !== 'producto_venta') {
            return Cuentas::codigo('inventario_insumos');
        }

        return Cuentas::codigo('inventario_mercaderia');
    }

    /** Devuelve el id del asiento PXP-PAGO-* (sin tipo de retorno declarado: los dobles de prueba H09 no lo devuelven). */
    public function contabilizarPagoProveedor($monto, $referenciaId, $metodoPago = 'efectivo', ?int $cuentaOrigenId = null)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo(now());

        $cuentaPasivo = $this->cuentaId('proveedores');
        $monedaBase = DB::table('monedas')->where('es_base', true)->first()->id;

        $cuentaCaja = $this->cuentaId('caja');
        $cuentaBanco = $this->cuentaId('banco_lafise');
        // Fase 3: la cuenta contable del origen real (caja o cuenta bancaria elegida); sin ella, el mapeo anterior.
        $cuentaOrigen = $cuentaOrigenId ?? (($metodoPago == 'banco') ? $cuentaBanco : $cuentaCaja);

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'PXP-PAGO-'.$referenciaId,
                'fecha' => Carbon::now(),
                'concepto' => 'Abono a proveedor (Recibo de Pago #'.$referenciaId.')',
                'modulo_origen' => 'pagos_proveedor',
                'referencia_id' => $referenciaId,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaPasivo,
                'moneda_id' => $monedaBase, 'debe' => $monto, 'haber' => 0,
                'descripcion' => 'Abono a cuenta por pagar',
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaOrigen,
                'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $monto,
                'descripcion' => 'Salida de fondos por pago a proveedor',
            ]);

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return (int) $asiento->id;
    }

    public function contabilizarGastoCajaChica($movimiento)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo(now());

        $monedaBase = DB::table('monedas')->where('es_base', true)->first()->id;
        $cuentaCaja = $this->cuentaId('caja');

        DB::beginTransaction();
        try {
            app(AccountIntegrityService::class)->account((int)$movimiento->tipoGasto->cuenta_contable_id,false,['gasto','costo']);
            $asiento = AsientoContable::create([
                'numero_asiento' => self::numeroPorId('CCH', (int) $movimiento->id),
                'fecha' => Carbon::now(),
                'concepto' => 'Pago por Caja Chica: '.$movimiento->descripcion,
                'modulo_origen' => 'caja_chica',
                'referencia_id' => $movimiento->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $movimiento->tipoGasto->cuenta_contable_id,
                'moneda_id' => $monedaBase,
                'debe' => $movimiento->monto,
                'haber' => 0,
                'descripcion' => $movimiento->descripcion,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaCaja,
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => $movimiento->monto,
                'descripcion' => 'Salida de efectivo por gasto menor',
            ]);

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return (int) $asiento->id;
    }

    /**
     * TRANSFERENCIAS CORPORATIVAS entre bóvedas de fondos:
     *  - Caja -> Banco (depósito), Banco -> Caja (retiro de fondos) y Banco -> Banco.
     *  - Soporta moneda extranjera: la subcuenta contable se resuelve desde la
     *    CuentaBancaria real (cuenta_contable_id), no por el nombre del banco.
     *  - La comisión bancaria va al gasto 6.9 "Comisiones y Cargos Bancarios"
     *    contra la cuenta bancaria que la cobra (origen si es banco, si no destino).
     *
     * @return int ID del asiento generado (para vincularlo al movimiento).
     */
    public function contabilizarTransferencia($transferencia, ?float $tasaValoracionUsd = null): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo($transferencia->fecha ?? now());

        $fondos = app(FondosService::class);
        $origen = $transferencia->origen;
        $destino = $transferencia->destino;

        if (! $origen || ! $destino) {
            throw new Exception('Transferencia incompleta: no se pudo resolver el origen o el destino de los fondos.');
        }

        $monedaBase = $this->getMonedaBaseId();
        $esUsd = $transferencia->moneda_id && (int) $transferencia->moneda_id !== (int) $monedaBase;

        if ($esUsd && is_null($tasaValoracionUsd)) {
            throw new Exception('Se requiere la tasa de valoración (costo promedio) para transferencias en dólares.');
        }

        // El registro guarda el monto en la moneda de la cuenta; el asiento
        // contable siempre se expresa en moneda base (NIO).
        $monto = round((float) $transferencia->monto, 2);
        $comision = round((float) ($transferencia->comision ?? 0), 2);
        $montoContable = $esUsd ? round($monto * $tasaValoracionUsd, 2) : $monto;
        $comisionContable = $esUsd ? round($comision * $tasaValoracionUsd, 2) : $comision;

        $cuentaOrigen = $origen instanceof CuentaBancaria
            ? $fondos->cuentaContableDeBanco($origen)
            : $this->getCuentaIdByCodigo(Cuentas::codigo($esUsd ? 'caja_usd' : 'caja'));

        $cuentaDestino = $destino instanceof CuentaBancaria
            ? $fondos->cuentaContableDeBanco($destino)
            : $this->getCuentaIdByCodigo(Cuentas::codigo($esUsd ? 'caja_usd' : 'caja'));

        if ($cuentaOrigen === $cuentaDestino) {
            throw new Exception('Transferencia inválida: el origen y el destino apuntan a la misma subcuenta contable.');
        }

        $etiquetaMoneda = $esUsd ? 'USD' : 'NIO';
        $nombreOrigen = $origen instanceof CuentaBancaria
            ? $origen->etiqueta()
            : 'Caja (Turno #'.$origen->id.')';
        $nombreDestino = $destino instanceof CuentaBancaria
            ? $destino->etiqueta()
            : 'Caja (Turno #'.$destino->id.')';

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'DEP-'.str_pad($transferencia->id, 5, '0', STR_PAD_LEFT),
                'fecha' => $transferencia->fecha ?? Carbon::now(),
                'concepto' => 'Transferencia de fondos '.($transferencia->concepto ? $transferencia->concepto.': ' : '')
                    .$nombreOrigen.' → '.$nombreDestino.' ('.$etiquetaMoneda.' '.number_format($monto, 2).')',
                'modulo_origen' => 'transferencias',
                'referencia_id' => $transferencia->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            // DEBE: Entra el dinero al destino (Aumenta Activo)
            DetalleAsiento::create([
                'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaDestino,
                'moneda_id' => $monedaBase, 'debe' => $montoContable, 'haber' => 0,
                'descripcion' => 'Ingreso de fondos en '.$nombreDestino,
            ]);

            // HABER: Sale el dinero del origen (Disminuye Activo)
            DetalleAsiento::create([
                'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaOrigen,
                'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $montoContable,
                'descripcion' => 'Salida de fondos de '.$nombreOrigen,
            ]);

            // COMISIÓN BANCARIA: gasto real del banco (6.9). Sale SIEMPRE del origen (decisión 2, CAJ-04): de la
            // cuenta bancaria de origen o, si el origen es una caja, de esa caja (1.1.1 / 1.1.1.2), que ya pagó monto
            // + comisión. Antes, con una caja de origen se acreditaba el banco destino sin bajar su saldo.
            if ($comisionContable > 0) {
                if (! ($origen instanceof CuentaBancaria) && ! ($destino instanceof CuentaBancaria)) {
                    throw new Exception('La comisión bancaria exige que el origen o el destino sea una cuenta bancaria.');
                }
                $cuentaBancoComision = $cuentaOrigen;

                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $this->cuentaId('gasto_bancario'),
                    'moneda_id' => $monedaBase, 'debe' => $comisionContable, 'haber' => 0,
                    'descripcion' => 'Comisión bancaria por transferencia #'.$transferencia->id,
                ]);

                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $cuentaBancoComision,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $comisionContable,
                    'descripcion' => 'Cobro de comisión bancaria (sale de '.$nombreOrigen.')',
                ]);
            }

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return $asiento->id;
    }

    /**
     * CARGOS/ABONOS BANCARIOS DIRECTOS (mantenimiento de cuenta, cheques
     * devueltos, intereses ganados, impuestos a remesas, etc.):
     *  - cargo  -> DEBE cuenta de gasto (default 6.9) | HABER Banco
     *  - abono  -> DEBE Banco | HABER cuenta de ingreso (default 4.7)
     *
     * @return int ID del asiento generado.
     */
    public function contabilizarMovimientoBancario($movimiento, int $cuentaContrapartidaId, ?\App\Support\AccountingSimulationPosting $simulation = null): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $simulationOperation=$simulation?->assertMovement($movimiento,$cuentaContrapartidaId);
        $periodo = $this->resolverPeriodo($movimiento->fecha ?? now());
        $monedaBase = $this->getMonedaBaseId();

        $cuentaBancaria = $movimiento->cuentaBancaria()->with('banco')->first();
        if (! $cuentaBancaria) {
            throw new Exception('El movimiento bancario no tiene una cuenta bancaria válida.');
        }

        $fondos = app(FondosService::class);
        $cuentaBanco = $simulation!==null?$simulation->fundsId:$fondos->cuentaContableDeBanco($cuentaBancaria);
        // Fase 2c: el movimiento guarda el monto en la moneda de la cuenta; el asiento va en córdobas. En una cuenta en
        // dólares se valora a la tasa oficial del día del movimiento (antes se asentaban los dólares como córdobas).
        $monto = round((float) $movimiento->monto, 2);
        if ($cuentaBancaria->esEnDolares()) {
            $monto = round($monto * $this->tasaOficialUsd($movimiento->fecha ?? now()), 2);
        }

        DB::beginTransaction();
        try {
            app(AccountIntegrityService::class)->account($cuentaContrapartidaId,false,$movimiento->tipo==='cargo'?['gasto','costo']:['ingreso']);
            $asiento = AsientoContable::create([
                'numero_asiento' => 'CBA-'.str_pad($movimiento->id, 5, '0', STR_PAD_LEFT),
                'fecha' => $movimiento->fecha ?? Carbon::now(),
                'concepto' => ($movimiento->tipo === 'cargo' ? 'Cargo' : 'Abono').' bancario: '.$movimiento->concepto
                    .' ('.$cuentaBancaria->etiqueta().')',
                'modulo_origen' => 'cargos_bancarios',
                'referencia_id' => $movimiento->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            if($simulationOperation!==null) {
                DB::table('asientos_contables')->where('id',$asiento->id)->update([
                    'accounting_policy_version_id'=>$simulationOperation->policy_version_id,
                    'accounting_policy_hash'=>$simulationOperation->policy_hash,
                    'accounting_authorization_id'=>$simulationOperation->authorization_id,
                ]);
            }

            if ($movimiento->tipo === 'cargo') {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaContrapartidaId,
                    'moneda_id' => $monedaBase, 'debe' => $monto, 'haber' => 0,
                    'descripcion' => 'Cargo bancario: '.$movimiento->concepto,
                ]);
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaBanco,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $monto,
                    'descripcion' => 'Débito del banco '.($cuentaBancaria->banco->nombre ?? ''),
                ]);
            } else {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaBanco,
                    'moneda_id' => $monedaBase, 'debe' => $monto, 'haber' => 0,
                    'descripcion' => 'Crédito del banco '.($cuentaBancaria->banco->nombre ?? ''),
                ]);
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaContrapartidaId,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $monto,
                    'descripcion' => 'Abono bancario: '.$movimiento->concepto,
                ]);
            }

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return $asiento->id;
    }

    /**
     * Tasa oficial USD -> NIO del día (tasa_venta del registro de la Mesa de Cambio, la misma que usan el arqueo y la
     * mesa). Valora en córdobas los dólares que salen o entran de una cuenta bancaria en dólares, que no lleva costo
     * promedio. Sin tasa de ese día se rechaza: nunca se asienta con una tasa supuesta.
     */
    public function tasaOficialUsd($fecha): float
    {
        $dia = Carbon::parse($fecha);
        $tasa = (float) (\App\Models\TipoCambio::oficialUsdDelDia($dia->toDateString())->tasa_venta ?? 0);
        if ($tasa <= 0) {
            throw new ContabilidadException('No hay tasa oficial del dólar registrada para el '.$dia->format('d/m/Y')
                .': regístrela en la Mesa de Cambio antes de registrar un movimiento de una cuenta en dólares.');
        }

        return $tasa;
    }

    public function contabilizarNomina($payroll, $metodoPago = 'efectivo')
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo(now());

        $monedaBase = DB::table('monedas')->where('es_base', true)->first()->id;

        // Cuentas del catálogo adaptado
        $cuentaSueldos = $this->cuentaId('gasto_sueldos'); // Sueldos y Salarios
        $cuentaComisiones = $this->cuentaId('gasto_comisiones'); // Comisiones Estilistas
        $cuentaAnticipos = $this->cuentaId('anticipos_empleados'); // Adelantos de Salario
        $cuentaRetenciones = $this->cuentaId('retenciones_por_pagar'); // Retenciones por Pagar (INSS/IR)

        $cuentaCaja = $this->cuentaId('caja');
        // CORRECCIÓN: 1.1.3 era "Cuentas por Cobrar". El banco por defecto es una subcuenta específica (Lafise).
        $cuentaBanco = $this->cuentaId('banco_lafise');
        $cuentaOrigen = ($metodoPago == 'banco') ? $cuentaBanco : $cuentaCaja;

        $asiento = AsientoContable::create([
            'numero_asiento' => 'NOM-'.time(),
            'fecha' => Carbon::now(),
            'concepto' => 'Liquidación de nómina empleado: '.$payroll->user->name,
            'modulo_origen' => 'nomina',
            'referencia_id' => $payroll->id,
            'periodo_id' => $periodo->id,
            'usuario_id' => auth()->id() ?? 1,
        ]);

        DB::beginTransaction();
        try {
            // 1. DEBE: Gasto por Salario Fijo
            if ($payroll->active_salary > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaSueldos,
                    'moneda_id' => $monedaBase, 'debe' => $payroll->active_salary, 'haber' => 0,
                    'descripcion' => 'Sueldo base devengado',
                ]);
            }

            // 2. DEBE: Gasto por Comisiones
            $totalComisiones = $payroll->services_commission + $payroll->products_commission;
            if ($totalComisiones > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaComisiones,
                    'moneda_id' => $monedaBase, 'debe' => $totalComisiones, 'haber' => 0,
                    'descripcion' => 'Comisiones por ventas devengadas',
                ]);
            }

            // 3. HABER: Retenciones por pagar (INSS + IR) - Pasivo 2.1.5
            $retenciones = $payroll->inss_empleado + $payroll->impuesto_renta;
            if ($retenciones > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('retenciones_por_pagar'),
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $retenciones,
                    'descripcion' => 'Retenciones INSS/IR nómina '.$payroll->user->name,
                ]);
            }

            // 4. HABER: Recuperación de Anticipos (El Activo 1.1.6 disminuye)
            if ($payroll->salary_advances > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaAnticipos,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $payroll->salary_advances,
                    'descripcion' => 'Recuperación de adelantos de salario (activo 1.1.6)',
                ]);
            }

            // 5. HABER: Salida del Dinero Neto (Caja/Banco) = total_to_pay (neto a pagar)
            if ($payroll->total_to_pay > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaOrigen,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $payroll->total_to_pay,
                    'descripcion' => 'Pago neto de nómina',
                ]);
            }

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * CONTABILIZACIÓN DE COLILLA DE NÓMINA (HRMS, octubre 2026).
     *
     * Estructura del asiento NOM-* por colilla:
     *   DEBE  6.7     Gasto de Sueldos y Salarios (base + extras - sin goce - tardanzas)
     *   DEBE  5.3     Gasto por Comisiones de Estilistas
     *   DEBE  2.1.6   Propinas por Pagar (se extingue el pasivo al liquidarlas)
     *   HABER 1.1.6   Anticipos a Empleados (disminuye el activo/CxC por adelantos)
     *   HABER 2.1.5   Retenciones por Pagar (INSS/IR retenidos al empleado)
     *   HABER 1.1.1.3 Propinas en Custodia (sale el dinero custodiado)
     *   HABER 1.1.1 / 1.1.2.x  Neto pagado desde caja/banco
     *
     * Si las deducciones laborales superan el devengado no propinas (ej. adelanto
     * grande), el remanente se absorbe de las propinas custodiadas (haber custodia
     * reducido); el asiento SIEMPRE cuadra a centavos exactos.
     *
     * @return int ID del asiento generado.
     */
    public function contabilizarColillaNomina($colilla, string $metodoPago = 'banco', ?int $cuentaFondoId = null): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $detalles = $colilla->detalles()->get();
        // Misma política HRMS, con cobertura exhaustiva y autoridad monetaria en centavos.
        $resumen = ConciliacionNomina::resumir($detalles, [
            'total_ingresos' => $colilla->total_ingresos,
            'total_deducciones' => $colilla->total_deducciones,
            'neto_pagar' => $colilla->neto_pagar,
        ]);
        $periodo = $this->resolverPeriodo(now());
        $monedaBase = $this->getMonedaBaseId();
        $gastoSueldos = D::text($resumen['sueldos']);
        $comisiones = D::text($resumen['comisiones']);
        $propinas = $haberCustodia = D::text($resumen['propinas']);
        $retenciones = D::text($resumen['retenciones']);
        $adelantos = D::text($resumen['adelantos']);
        $absorcionCaja = D::text($resumen['absorcion']);
        $haberFondo = D::text($resumen['fondo']);

        // Fase 3: la cuenta contable de la caja o cuenta bancaria real de donde sale el neto; sin ella, el mapeo anterior.
        $cuentaFondo = $cuentaFondoId ?? (($metodoPago === 'efectivo')
            ? $this->cuentaId('caja')
            : $this->getBancoIdPorMetodo($metodoPago));

        $nombreEmpleado = $colilla->empleado->nombre ?? 'Colaborador';

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'NOM-'.str_pad((string) $colilla->id, 6, '0', STR_PAD_LEFT),
                'fecha' => Carbon::now(),
                'concepto' => 'Liquidación de nómina '.$colilla->periodo_inicio->format('d/m').'-'.$colilla->periodo_fin->format('d/m/Y').': '.$nombreEmpleado,
                'modulo_origen' => 'nomina',
                'referencia_id' => $colilla->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            if ($gastoSueldos > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('gasto_sueldos'),
                    'moneda_id' => $monedaBase, 'debe' => $gastoSueldos, 'haber' => 0,
                    'descripcion' => 'Gasto de sueldos y salarios',
                ]);
            }

            if ($comisiones > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('gasto_comisiones'),
                    'moneda_id' => $monedaBase, 'debe' => $comisiones, 'haber' => 0,
                    'descripcion' => 'Gasto por comisiones devengadas',
                ]);
            }

            if ($propinas > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('propinas_por_pagar'),
                    'moneda_id' => $monedaBase, 'debe' => $propinas, 'haber' => 0,
                    'descripcion' => 'Pago de propinas acumuladas (extinción de pasivo)',
                ]);
            }

            if ($adelantos > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('anticipos_empleados'),
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $adelantos,
                    'descripcion' => 'Amortización de anticipos a empleados (activo 1.1.6)',
                ]);
            }

            if ($retenciones > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('retenciones_por_pagar'),
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $retenciones,
                    'descripcion' => 'Retenciones INSS/IR por pagar',
                ]);
            }

            if ($haberCustodia > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('caja_propinas_custodia'),
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $haberCustodia,
                    'descripcion' => 'Liberación de propinas custodiadas',
                ]);
            }

            // Déficit laboral absorbido: la caja recibe el remanente de la custodia
            if ($absorcionCaja > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('caja'),
                    'moneda_id' => $monedaBase, 'debe' => $absorcionCaja, 'haber' => 0,
                    'descripcion' => 'Absorción de déficit laboral con propinas custodiadas',
                ]);
            }

            if ($haberFondo > 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaFondo,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $haberFondo,
                    'descripcion' => 'Pago neto de nómina',
                ]);
            }

            $cuentas = ['fondo' => $cuentaFondo];
            foreach (ConciliacionNomina::asientoEsperado($resumen) as $codigo => $importe) {
                if ($codigo !== 'fondo') $cuentas[$codigo] = $this->getCuentaIdByCodigo($codigo);
            }
            ConciliacionNomina::validarAsiento($resumen, $asiento->detalles()->get(), $cuentas, $monedaBase);
            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $asiento->id;
    }

    /**
     * REVERSIÓN DE COLILLA DE NÓMINA: genera el asiento espejo REV-NOM-* con
     * DEBE y HABER intercambiados. El original jamás se borra ni se edita.
     */
    public function reversarColillaNomina($colilla, string $motivo): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo(Carbon::now());
        $monedaBase = $this->getMonedaBaseId();

        $original = AsientoContable::where('modulo_origen', 'nomina')
            ->where('referencia_id', $colilla->id)
            ->where('numero_asiento', 'not like', 'REV-%')
            ->with('detalles')
            ->first();

        if (! $original) {
            throw new Exception("No se encontró el asiento original de la colilla #{$colilla->id} para revertir.");
        }

        DB::beginTransaction();
        try {
            $reversa = AsientoContable::create([
                'numero_asiento' => 'REV-'.$original->numero_asiento,
                'fecha' => Carbon::now(),
                'concepto' => 'Reversión de nómina colilla #'.$colilla->id.': '.$motivo,
                'modulo_origen' => 'nomina',
                'referencia_id' => $colilla->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            foreach ($original->detalles as $linea) {
                DetalleAsiento::create([
                    'asiento_id' => $reversa->id,
                    'cuenta_id' => $linea->cuenta_id,
                    'moneda_id' => $monedaBase,
                    'debe' => $linea->haber,
                    'haber' => $linea->debe,
                    'descripcion' => 'Reversa: '.$linea->descripcion,
                ]);
            }

            $this->validarCuadre($reversa->id, $original->id);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $reversa->id;
    }

    /**
     * RECONOCIMIENTO DE PROPINAS EN CUSTODIA (HRMS): al registrar propinas que el
     * salón guarda para el colaborador, el dinero custodiado entra como activo
     * 1.1.1.3 contra el pasivo 2.1.6 Propinas por Pagar. El pago posterior se
     * liquida desde la colilla de nómina.
     *
     * @return int ID del asiento generado.
     */
    public function contabilizarRegistroPropinas(float $monto, string $descripcion, $fecha = null): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo($fecha ?? now());
        $monedaBase = $this->getMonedaBaseId();

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => $this->provisional('PRO'),
                'fecha' => Carbon::parse($fecha ?? now()),
                'concepto' => 'Reconocimiento de propinas en custodia: '.$descripcion,
                'modulo_origen' => 'propinas',
                'referencia_id' => null,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);
            $this->fijarNumeroPorAsiento($asiento, 'PRO');

            DetalleAsiento::create([
                'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('caja_propinas_custodia'),
                'moneda_id' => $monedaBase, 'debe' => $monto, 'haber' => 0,
                'descripcion' => 'Propinas recibidas en custodia',
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id, 'cuenta_id' => $this->cuentaId('propinas_por_pagar'),
                'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $monto,
                'descripcion' => 'Propinas por pagar al colaborador',
            ]);

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return $asiento->id;
    }

    /** Devuelve el id del asiento CXC-*. Fase 3: $cuentaFondosId es la cuenta contable de la caja o cuenta bancaria real. */
    public function contabilizarAdelantoCXC($advance, $metodoPago = 'efectivo', ?int $cuentaFondosId = null)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo($advance->date);

        $monedaBase = DB::table('monedas')->where('es_base', true)->first()->id;

        // Detectar el tipo de Deudor usando el catálogo adaptado
        if ($advance->user_id) {
            $cuentaDeuda = $this->cuentaId('anticipos_empleados'); // Anticipos a Empleados
        } else {
            // CORRECCIÓN: 1.1.3 es "Cuentas por Cobrar". Antes apuntaba a 1.1.4 (Inventario).
            $cuentaDeuda = $this->cuentaId('cxc_clientes'); // Cuentas por Cobrar Clientes
        }

        $cuentaCaja = $this->cuentaId('caja');
        // CORRECCIÓN: banco por subcuenta específica (Lafise), no 1.1.3 (CxC).
        $cuentaBanco = $this->cuentaId('banco_lafise');
        $cuentaFondos = $cuentaFondosId ?? (($metodoPago == 'banco') ? $cuentaBanco : $cuentaCaja);

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => self::numeroPorId('CXC', (int) $advance->id),
                'fecha' => Carbon::parse($advance->date),
                'concepto' => 'Movimiento CXC: '.$advance->description,
                'modulo_origen' => 'adelantos',
                'referencia_id' => $advance->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            if ($advance->type == 'debe') {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaDeuda,
                    'moneda_id' => $monedaBase, 'debe' => $advance->amount, 'haber' => 0,
                    'descripcion' => 'Incremento de deuda por adelanto/crédito',
                ]);
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaFondos,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $advance->amount,
                    'descripcion' => 'Salida de fondos',
                ]);
            } else {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaFondos,
                    'moneda_id' => $monedaBase, 'debe' => $advance->amount, 'haber' => 0,
                    'descripcion' => 'Ingreso de fondos por abono de deudor',
                ]);
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaDeuda,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $advance->amount,
                    'descripcion' => 'Disminución de saldo deudor',
                ]);
            }

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return (int) $asiento->id;
    }

    /**
     * Candado de seguridad: Verifica el principio de partida doble.
     * Debe ser llamado al final de cualquier método que genere un asiento.
     */
    /** Solo reversa histórica completa del arnés AC-04B2B3A, sin resolución vigente. */
    public function reversarCargoBancarioSimulado(int $documentId,object $movement,string $contract): int
    {
        $source=app(BankChargeRefundSimulation::class)->validateForPosting($documentId,$movement,$contract);
        $period=$this->resolverPeriodo($source['document']->recognition_date);
        $entry=AsientoContable::create(['numero_asiento'=>'RBC-SIM-'.$documentId,'fecha'=>$source['document']->recognition_date,
            'concepto'=>'SYNTHETIC devolución acreditada de cargo #'.$source['e']->id,'modulo_origen'=>'bank_charge_refunds','referencia_id'=>$documentId,
            'periodo_id'=>$period->id,'usuario_id'=>auth()->id()]);
        foreach($source['lines'] as $line)DetalleAsiento::create(['asiento_id'=>$entry->id,'cuenta_id'=>$line->cuenta_id,'moneda_id'=>$line->moneda_id,
            'centro_costo_id'=>$line->centro_costo_id,'tasa_cambio_id'=>$line->tasa_cambio_id,'debe'=>$line->haber,'haber'=>$line->debe,'descripcion'=>'Reversa histórica de detalle #'.$line->id]);
        $this->validarCuadre($entry->id,$source['e']->id);
        return $entry->id;
    }

    public function validarCuadre($asientoId, ?int $originalId = null)
    {
        app(AccountIntegrityService::class)->posting((int)$asientoId, $originalId);
        $totales = DB::table('detalle_asientos')
            ->where('asiento_id', $asientoId)
            ->selectRaw('SUM(debe) as total_debe, SUM(haber) as total_haber')
            ->first();

        // VALIDACIÓN ESTRICTA DE PARTIDA DOBLE a 2 decimales.
        // Se comparan los valores redondeados al centavo (enteros) para evitar
        // diferencias por precisión de punto flotante. NO se admite tolerancia:
        // el DEBE debe ser EXACTAMENTE igual al HABER.
        $debeCents = (int) round(((float) ($totales->total_debe ?? 0)) * 100);
        $haberCents = (int) round(((float) ($totales->total_haber ?? 0)) * 100);

        if ($debeCents !== $haberCents) {
            $diferencia = abs($debeCents - $haberCents) / 100;
            throw new Exception(
                "Error Crítico de Partida Doble: Asiento contable ID [{$asientoId}] descuadrado por C$ ".
                number_format($diferencia, 2, '.', '').
                '. (Debe: C$ '.number_format($debeCents / 100, 2, '.', '').
                ' | Haber: C$ '.number_format($haberCents / 100, 2, '.', '').').'
            );
        }
    }

    /**
     * MANDAMIENTO: Los retiros del propietario NUNCA son gastos operativos.
     * Se registran contra la contra-cuenta de Patrimonio 3.3 "Retiros del Propietario".
     *
     * DEBE  -> 3.3 Retiros del Propietario (incrementa el contra-capital, reduce el patrimonio)
     * HABER -> Caja (1.1.1) o Banco (1.1.2.1) según el método de pago
     */
    public function contabilizarRetiroPropietario($retiro, $metodoPago = 'efectivo', ?int $cuentaOrigenId = null, ?float $valorLibroNio = null): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo($retiro->fecha);

        $monedaBase = $this->getMonedaBaseId();
        $cuentaRetiros = $this->cuentaId('retiros_propietario');
        $cuentaCaja = $this->cuentaId('caja');
        $cuentaBanco = $this->cuentaId('banco_lafise');
        // Fase 3: la cuenta contable del origen real (caja o cuenta bancaria elegida); sin ella, el mapeo anterior.
        $cuentaOrigen = $cuentaOrigenId ?? (($metodoPago == 'banco') ? $cuentaBanco : $cuentaCaja);

        // Fase 3 (decisión 3 del arqueo): un retiro en USD va contra patrimonio a la tasa oficial del día (monto_nio);
        // los dólares salen del origen a su valor en libros (costo promedio de la caja; en banco, la misma tasa
        // oficial). La diferencia es cambiaria: ganancia 4.6 o pérdida 7.5. En córdobas, monto_nio = monto.
        $monto = round((float) ($retiro->monto_nio ?? $retiro->monto), 2);
        $salida = round((float) ($valorLibroNio ?? $monto), 2);
        $diferencial = round($monto - $salida, 2);

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'RET-'.str_pad($retiro->id, 5, '0', STR_PAD_LEFT),
                'fecha' => $retiro->fecha,
                'concepto' => 'Retiro de propietario: '.$retiro->concepto,
                'modulo_origen' => 'retiros',
                'referencia_id' => $retiro->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaRetiros,
                'moneda_id' => $monedaBase,
                'debe' => $monto,
                'haber' => 0,
                'descripcion' => 'Retiro de propietario (contra patrimonio)',
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaOrigen,
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => $salida,
                'descripcion' => 'Salida de fondos por retiro del propietario',
            ]);

            if ($diferencial != 0) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id,
                    'cuenta_id' => $this->cuentaId($diferencial > 0 ? 'ganancia_cambio' : 'perdida_cambio'),
                    'moneda_id' => $monedaBase,
                    'debe' => $diferencial < 0 ? abs($diferencial) : 0,
                    'haber' => $diferencial > 0 ? $diferencial : 0,
                    'descripcion' => 'Diferencial cambiario del retiro en dólares (tasa oficial frente a costo promedio)',
                ]);
            }

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return (int) $asiento->id;
    }

    /**
     * MANDAMIENTO DE MERMAS:
     * DEBE -> 6.8 Mermas y Desperdicios de Inventario
     * HABER -> Inventario de Insumos (1.1.5) o Productos (1.1.4) según el artículo
     */
    public function contabilizarMerma($merma, string $codigoInventario)
    {
        $periodo = $this->resolverPeriodo($merma->fecha);

        $monedaBase = $this->getMonedaBaseId();
        $cuentaMerma = $this->cuentaId('gasto_mermas');
        $cuentaInventario = $this->getCuentaIdByCodigo($codigoInventario);
        $monto = round((float) $merma->valor, 2);

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'MER-'.str_pad($merma->id, 5, '0', STR_PAD_LEFT),
                'fecha' => $merma->fecha,
                'concepto' => 'Merma de inventario: '.$merma->motivo,
                'modulo_origen' => 'mermas',
                'referencia_id' => $merma->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaMerma,
                'moneda_id' => $monedaBase,
                'debe' => $monto,
                'haber' => 0,
                'descripcion' => 'Gasto por merma / desperdicio de inventario',
            ]);

            DetalleAsiento::create([
                'asiento_id' => $asiento->id,
                'cuenta_id' => $cuentaInventario,
                'moneda_id' => $monedaBase,
                'debe' => 0,
                'haber' => $monto,
                'descripcion' => 'Baja física de inventario por merma',
            ]);

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * OPERACIÓN DE MESA DE CAMBIO con trazabilidad de bóvedas.
     *
     * Partida doble estricta (CORRECCIÓN AUDITORÍA: la versión anterior cargaba
     * el HABER de USD a la tasa de venta y sumaba el diferencial como línea
     * extra, descuadrando el asiento exactamente por el diferencial):
     *
     *  COMPRA de USD (entra USD, sale NIO):
     *    DEBE  cuenta USD de la bóveda de recepción  = USD × tasa negociada
     *    HABER cuenta NIO de la bóveda de entrega    = USD × tasa negociada
     *    (el costo promedio ponderado se recalcula en DivisaService)
     *
     *  VENTA de USD (sale USD, entra NIO):
     *    DEBE  cuenta NIO de la bóveda de recepción  = USD × tasa negociada
     *    HABER cuenta USD de la bóveda de entrega    = USD × costo promedio (valor libro)
     *    HABER 4.6 Ganancia cambiaria | DEBE 7.5 Pérdida cambiaria = diferencial
     *
     * contexto: [
     *   'ubicacion_entrega'  => modelo que entrega la moneda origen (obligatorio),
     *   'ubicacion_recepcion'=> modelo que recibe la moneda destino (obligatorio),
     *   'tasa_costo_usd'     => costo promedio del USD en la bóveda que entrega USD (venta),
     * ]
     *
     * @return int ID del asiento generado.
     */
    public function contabilizarOperacionCambio($operacion, array $contexto = []): int
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $periodo = $this->resolverPeriodo($operacion->fecha);
        $monedaBase = $this->getMonedaBaseId();
        $fondos = app(FondosService::class);

        $entrega = $contexto['ubicacion_entrega'] ?? $operacion->origenPago;
        $recepcion = $contexto['ubicacion_recepcion'] ?? $operacion->destinoPago;

        if (! $entrega || ! $recepcion) {
            throw new Exception('Operación de cambio incompleta: falta la bóveda de entrega o de recepción de fondos.');
        }

        $esCompra = $operacion->tipo === 'compra';

        // La cuenta contable depende de la moneda que sale/entra en cada bóveda.
        $cuentaMonedaEntregada = $esCompra
            ? $fondos->cuentaContableNio($entrega)      // compra: entregamos córdobas
            : $fondos->cuentaContableUsd($entrega);     // venta: entregamos dólares

        $cuentaMonedaRecibida = $esCompra
            ? $fondos->cuentaContableUsd($recepcion)    // compra: recibimos dólares
            : $fondos->cuentaContableNio($recepcion);   // venta: recibimos córdobas

        if ($cuentaMonedaEntregada === $cuentaMonedaRecibida) {
            throw new Exception('Operación de cambio inválida: la bóveda de entrega y la de recepción caen en la misma subcuenta contable.');
        }

        $montoUsd = $esCompra ? (float) $operacion->monto_origen : (float) $operacion->monto_destino;
        $valorNioNegociado = $esCompra ? (float) $operacion->monto_destino : (float) $operacion->monto_origen;

        $etiquetaEntrega = $entrega instanceof CuentaBancaria ? $entrega->etiqueta() : 'Caja (Turno #'.$entrega->id.')';
        $etiquetaRecepcion = $recepcion instanceof CuentaBancaria ? $recepcion->etiqueta() : 'Caja (Turno #'.$recepcion->id.')';

        DB::beginTransaction();
        try {
            $asiento = AsientoContable::create([
                'numero_asiento' => 'CAM-'.str_pad($operacion->id, 5, '0', STR_PAD_LEFT),
                'fecha' => Carbon::parse($operacion->fecha),
                'concepto' => 'Mesa de Cambio: '.($esCompra ? 'compra' : 'venta').' de USD '.number_format($montoUsd, 2)
                    .' a C$ '.rtrim(rtrim(number_format((float) $operacion->tasa_aplicada, 4, '.', ''), '0'), '.')
                    .' ('.$etiquetaEntrega.' → '.$etiquetaRecepcion.')',
                'modulo_origen' => 'mesa_cambio',
                'referencia_id' => $operacion->id,
                'periodo_id' => $periodo->id,
                'usuario_id' => auth()->id() ?? 1,
            ]);

            if ($esCompra) {
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaMonedaRecibida,
                    'moneda_id' => $monedaBase, 'debe' => $valorNioNegociado, 'haber' => 0,
                    'descripcion' => 'Ingreso de USD '.number_format($montoUsd, 2).' a '.$etiquetaRecepcion,
                ]);
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaMonedaEntregada,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $valorNioNegociado,
                    'descripcion' => 'Pago en córdobas desde '.$etiquetaEntrega,
                ]);

                $diferencial = 0;
            } else {
                $tasaCostoUsd = isset($contexto['tasa_costo_usd']) ? (float) $contexto['tasa_costo_usd'] : null;
                if (is_null($tasaCostoUsd) || $tasaCostoUsd <= 0) {
                    throw new Exception('No se registró el costo promedio del USD: imposible valorar la salida de divisas al precio de libro.');
                }

                $valorLibroUsd = round($montoUsd * $tasaCostoUsd, 2);
                $diferencial = round($valorNioNegociado - $valorLibroUsd, 2);

                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaMonedaRecibida,
                    'moneda_id' => $monedaBase, 'debe' => $valorNioNegociado, 'haber' => 0,
                    'descripcion' => 'Cobro en córdobas a '.$etiquetaRecepcion.' (tasa de calle)',
                ]);
                DetalleAsiento::create([
                    'asiento_id' => $asiento->id, 'cuenta_id' => $cuentaMonedaEntregada,
                    'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $valorLibroUsd,
                    'descripcion' => 'Salida de USD '.number_format($montoUsd, 2).' de '.$etiquetaEntrega.' (valor libro)',
                ]);

                if ($diferencial > 0) {
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id,
                        'cuenta_id' => $this->cuentaId('ganancia_cambio'),
                        'moneda_id' => $monedaBase, 'debe' => 0, 'haber' => $diferencial,
                        'descripcion' => 'Ganancia por diferencial cambiario (tasa de calle vs. costo promedio)',
                    ]);
                } elseif ($diferencial < 0) {
                    DetalleAsiento::create([
                        'asiento_id' => $asiento->id,
                        'cuenta_id' => $this->cuentaId('perdida_cambio'),
                        'moneda_id' => $monedaBase, 'debe' => abs($diferencial), 'haber' => 0,
                        'descripcion' => 'Pérdida por diferencial cambiario (tasa de calle vs. costo promedio)',
                    ]);
                }
            }

            $this->validarCuadre($asiento->id);
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return $asiento->id;
    }
}
