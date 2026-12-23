<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\DetalleVenta;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\ClienteGrupo;
use App\Models\ConsumoVenta;
use App\Models\FormulaServicio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\ComisionGenerada;
use App\Models\Usuario;
use App\Models\SesionCaja;
use App\Services\InventarioService;
use App\Services\DivisaService;
use App\Services\AprobacionService;
use App\Services\ComisionService;
use App\Services\LibroPagosService;
use App\Services\NotificationService;
use App\Services\AgendaService;
use App\Services\CarritoVentaService;
use App\Services\PrestacionCompartidaService;
use App\Traits\AutorizaPinSupervisor;
use App\Traits\Notificable;

class VentaController extends Controller
{
    use AutorizaPinSupervisor, Notificable;

    public function __construct(private NotificationService $notifications) {}
    public function facturarCita(Request $request, $id)
    {
        if (PrestacionCompartidaService::solicitada($request->all())) return $this->facturarCompartida($request, (int)$id);
        \Illuminate\Support\Facades\Log::info('facturarCita called', ['user_id' => auth()->id()]);

        $cajaAbierta = \App\Models\SesionCaja::where('user_id', auth()->id())
                                              ->where('estado', 'abierta')
                                              ->exists();
        
        if (!$cajaAbierta) {
            return response()->json(['error' => 'ACCESO DENEGADO: Por seguridad, debes abrir tu turno de caja antes de facturar esta cita.'], 403);
        }

        $finito = function ($atributo, $valor, $fallar) {
            if (!is_numeric($valor) || !is_finite((float)$valor)) $fallar('El importe o tasa debe ser finito.');
        };
        $request->validate([
            'discount' => CarritoVentaService::reglas()['discount'],
            'payment_method' => 'nullable|string|in:efectivo,bac,lafise',
            'currency' => 'nullable|string|in:nio,usd',
            'exchange_rate' => 'nullable|numeric|min:1',
            'payments' => 'nullable|array|list',
            'payments.*.metodo' => 'required|in:efectivo,bac,lafise',
            'payments.*.moneda' => 'required|in:nio,usd',
            'payments.*.monto' => ['required', 'numeric', 'min:0.01', $finito],
            'payments.*.tasa' => ['required', 'numeric', 'min:1', $finito],
            'change_currency' => 'nullable|in:nio,usd',
        ]);

        // El total del servicio es NIO, no una declaración de dólares recibidos.
        if ($request->currency === 'usd' && ! $request->input('payments')) {
            return response()->json(['error' => 'Para cobrar USD indique payments con el importe realmente recibido y su tasa, o utilice el POS.'], 422);
        }

        // D7: descuento manual = motivo + PIN de autorizador (Álvaro exento), antes de abrir la transacción.
        $autorizacionDescuento = $this->autorizarDescuentoManual($request);

        \Illuminate\Support\Facades\DB::beginTransaction();

        try {
            $cita = app(AgendaService::class)->validarParaFacturar([(int)$id])->get((int)$id);
            $cita->load('servicio');
            if (!$cita->servicio || !$cita->servicio->is_active) {
                throw new \App\Exceptions\ContabilidadException('El servicio no está disponible para venta.');
            }
            $totales = CarritoVentaService::totales(
                CarritoVentaService::centavos($cita->servicio->getRawOriginal('price')), $request->discount ?? '0'
            );
            $subtotal = $totales['subtotal'];
            $descuento = $totales['discount'];
            $total = $totales['total'];
            $pagosRaw = $request->input('payments') ?: [[
                'metodo' => $request->payment_method ?? 'efectivo', 'moneda' => 'nio',
                'monto' => $total, 'tasa' => 1,
            ]];
            $primario = $pagosRaw[0];
            // Fase 2a: tarjeta o transferencia exigen la cuenta bancaria asignada a su método y moneda.
            \App\Services\CobroBancarioService::exigirCuentas($pagosRaw);

            // FLUJO DE PRE-APROBACIÓN: facturas sensibles (monto sobre el umbral
            // o flag explícito) se RETIENEN sin contabilidad, inventario, divisas
            // ni comisiones hasta que un supervisor las apruebe.
            $requiereAprobacion = app(AprobacionService::class)->requiereAprobacionVenta(
                (float) max(0, $total),
                auth()->user()->role ?? null,
                $request->boolean('requiere_aprobacion')
            );

            $venta = \App\Models\Venta::create([
                'cashier_id' => auth()->id() ?? 1,
                'client_id' => $cita->client_id,
                'subtotal' => $subtotal,
                'discount' => $descuento,
                'total' => $total > 0 ? $total : 0,
                
                // NUEVOS CAMPOS ADAPTADOS (sin tasa fija: se valida desde el request)
                'currency' => $primario['moneda'],
                'exchange_rate' => $primario['tasa'],
                'payment_method' => $primario['metodo'],
                'appointment_id' => $cita->id,
                
                'status' => $requiereAprobacion ? \App\Models\Venta::ESTADO_PENDIENTE_APROBACION : \App\Models\Venta::ESTADO_PAGADA
            ]);

            $this->registrarDescuentoManual($autorizacionDescuento, $venta, $subtotal, $descuento, $total);

            // Soporte multi-estilista: un detalle de venta por estilista,
            // dividiendo el precio del servicio entre todos los estilistas asignados.
            $estilistas = $cita->estilistas;
            $cantidadEstilistas = $estilistas->count();

            if ($cantidadEstilistas > 0) {
                $precios = CarritoVentaService::repartir(CarritoVentaService::centavos($subtotal), $cantidadEstilistas);
                foreach ($estilistas->values() as $posicion => $estilista) {
                    \App\Models\DetalleVenta::create([
                        'sale_id' => $venta->id,
                        'service_id' => $cita->service_id,
                        'item_id' => null,
                        'stylist_id' => $estilista->id,
                        'quantity' => 1,
                        'unit_price' => \App\Support\InventoryDecimal::text($precios[$posicion]),
                    ]);
                }
            } else {
                // Sin estilista asignado: un único detalle sin estilista.
                \App\Models\DetalleVenta::create([
                    'sale_id' => $venta->id,
                    'service_id' => $cita->service_id,
                    'item_id' => null,
                    'stylist_id' => null,
                    'quantity' => 1,
                    'unit_price' => $subtotal,
                ]);
            }

            // PRE-APROBACIÓN: solo el documento se persiste. La cita se completa,
            if (\App\Services\CapturaConsumoService::activa()) {
                foreach($venta->detalles()->get() as $detail) app(\App\Services\CapturaConsumoService::class)->guardar($detail,
                    ['type'=>'servicio','id'=>$detail->service_id,'quantity'=>$detail->quantity]);
            }
            // el inventario se descuenta y el asiento se genera al aprobar.
            if ($requiereAprobacion) {
                $venta->update([
                    'payload_aprobacion' => [
                        'payments' => $pagosRaw,
                        'change_currency' => $request->input('change_currency'),
                    ],
                    // CAJ-03: el efectivo retenido queda en esta caja hasta que se apruebe o rechace.
                    'sesion_caja_id' => SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id'),
                ]);

                // NOTIFICACIÓN: venta de cita pendiente de aprobación (usa trait Notificable)
                $this->notifyVentaPendiente($venta);

                $this->registrarOperacionVenta('venta.crear', $venta, $pagosRaw, ['origen' => 'cita', 'retenida' => true]);

                \Illuminate\Support\Facades\DB::commit();

                return response()->json([
                    'message' => 'Factura retenida para aprobación de un supervisor. No afecta contabilidad hasta su aprobación.',
                    'sale_id' => $venta->id,
                    'notificaciones' => [],
                ], 201);
            }

            app(AgendaService::class)->completarDesdeVenta([$cita->id], $venta->id);

            $venta->load('detalles');

            // Consumo de insumos fraccionados del servicio facturado (fórmulas)
            (new InventarioService())->descontarPorVenta($venta);

            // Mismo libro y movimiento de divisas que POS/aprobación; total siempre NIO.
            app(LibroPagosService::class)->registrar($venta, (float) $total, $pagosRaw,
                (float) $primario['tasa'], $request->input('change_currency'));
            $venta->load('pagos');

            $contabilidad = new \App\Services\ContabilidadService();
            $contabilidad->contabilizarVenta($venta);
            app(ComisionService::class)->registrarPorVenta($venta);
            $notificaciones = $contabilidad->notificaciones();

            $this->registrarOperacionVenta('venta.crear', $venta, $pagosRaw, ['origen' => 'cita', 'retenida' => false]);

            \Illuminate\Support\Facades\DB::commit();

            return response()->json([
                'message' => 'Factura generada y contabilizada con éxito',
                'notificaciones' => $notificaciones,
            ]);

        } catch (\App\Exceptions\ContabilidadException $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::warning('Venta rechazada por regla contable', ['exception' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::error('Error al facturar cita', [
                'appointment_id' => $id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Error al generar la factura. Contacte al administrador.'], 500);
        }
    }

    public function store(Request $request)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Sale);
        if (app(\App\Services\CashDemoBoundary::class)->active() && (int) $request->input('cash_refund_version') !== 1) {
            \App\Services\CashDemoBoundary::rejectLegacy();
        }
        $compartida = null;
        if (PrestacionCompartidaService::solicitada($request->all())) {
            try { $compartida = app(PrestacionCompartidaService::class)->entrada($request->all(), $request->attributes->get('h06_direct_intent')); }
            catch (\Illuminate\Validation\ValidationException $e) { return response()->json(['errors' => $e->errors()], 422); }
            catch (\App\Exceptions\ContabilidadException $e) { return response()->json(['error' => $e->getMessage()], 422); }
        }
        \Illuminate\Support\Facades\Log::info('Venta store llamada', [
            'user_id' => auth()->id(),
            'ruta' => $request->path(),
        ]);

        $cajaAbierta = \App\Models\SesionCaja::where('user_id', auth()->id())
                                              ->where('estado', 'abierta')
                                              ->exists();
        
        if (!$cajaAbierta) {
            return response()->json(['error' => 'ACCESO DENEGADO: Por seguridad, debes abrir tu turno de caja inicializando el fondo antes de poder cobrar.'], 403);
        }

        try { $request->validate([
            ...CarritoVentaService::reglas(),
            'cart.*.appointment_id' => 'nullable|integer|exists:appointments,id',
            // PAGOS MIXTOS: arreglo de pagos. Si no viene, se usa el pago único legacy.
            'payments' => 'nullable|array',
            'payments.*.metodo' => 'required|in:efectivo,bac,lafise',
            'payments.*.moneda' => 'required|in:nio,usd',
            'payments.*.monto' => 'required|numeric|min:0.01',
            'payments.*.tasa' => 'required|numeric|min:1',
            // Legacy (un solo pago)
            'payment_method' => 'nullable|string|in:efectivo,bac,lafise',
            'currency' => 'nullable|string|in:nio,usd',
            'exchange_rate' => 'nullable|numeric|min:1',
            // Vuelto multimoneda: moneda en la que se entrega el cambio al cliente
            'change_currency' => 'nullable|in:nio,usd',
            'client_id' => 'nullable|integer|exists:clients,id',
            // CICLO DE VIDA: pagar (mostrador) | cotizar (borrador sin efectos) | credito (emitida CxC)
            'action' => 'nullable|in:pagar,cotizar,credito',
            // Transformar/actualizar una cotización existente (mismo documento, trazable)
            'draft_id' => 'nullable|integer|exists:sales,id',
            // PRE-APROBACIÓN: fuerza la retención de la venta para supervisión
            'requiere_aprobacion' => 'nullable|boolean',
            // Doble envío: el POS manda una clave por cobro; repetirla devuelve la misma venta (índice único).
            'clave_envio' => 'nullable|uuid',
        ]); } catch (\Illuminate\Validation\ValidationException $e) {
            if($request->expectsJson())return response()->json(['message'=>'Revise los datos de la venta.','errors'=>$e->errors()],422);
            throw $e;
        }

        $claveEnvio = $request->filled('clave_envio') ? strtolower((string) $request->input('clave_envio')) : null;
        if ($claveEnvio && ($repetida = $this->respuestaEnvioRepetido($claveEnvio))) {
            return $repetida;
        }

        $accion = $request->action ?? 'pagar';

        if ($accion === 'credito' && !$request->client_id) {
            return response()->json([
                'error' => 'Una venta a crédito (por cobrar) requiere asignar un cliente para documentar la CxC.',
            ], 422);
        }

        // D7: un descuento manual exige motivo y, salvo Álvaro, el PIN de un autorizador. Se resuelve ANTES de
        // abrir la transacción para que un PIN fallido quede en la bitácora. Una cotización no tiene efectos.
        $autorizacionDescuento = null;
        if ($accion !== 'cotizar') {
            try { $autorizacionDescuento = $this->autorizarDescuentoManual($request); }
            catch (\Illuminate\Validation\ValidationException $e) {
                if ($request->expectsJson()) return response()->json(['message' => 'Revise los datos de la venta.', 'errors' => $e->errors()], 422);
                throw $e;
            }
        }

        // PAGOS MIXTOS: normalizamos el arreglo de pagos (compatibilidad con pago único legacy)
        $pagosRaw = ($request->has('payments') && is_array($request->payments) && count($request->payments) > 0)
            ? $request->payments
            : [[
                'metodo' => $request->payment_method ?? 'efectivo',
                'moneda' => $request->currency ?? 'nio',
                'monto' => 0, // se completa tras calcular el total
                'tasa' => $request->exchange_rate ?? 1,
            ]];

        $primario = $pagosRaw[0];
        $paymentMethod = $primario['metodo'];
        $currency = $primario['moneda'];
        $exchangeRate = (float) $primario['tasa'];

        $nivelInicial = $compartida ? DB::transactionLevel() : 0;
        \Illuminate\Support\Facades\DB::beginTransaction();

        try {
            $refundSession = $request->exists('cash_refund_version') ? app(\App\Services\CashRefundService::class)->prepareCreation($request) : null;
            if ($compartida) {
                app(PrestacionCompartidaService::class)->bloquearContexto($compartida);
                if ($replay = app(PrestacionCompartidaService::class)->repeticion($compartida)) {
                    DB::commit();
                    return response()->json(app(PrestacionCompartidaService::class)->respuestaRepeticion($replay));
                }
                app(PrestacionCompartidaService::class)->exigirAplicacion();
            }
            // Antes de clientes/ventas: adquirir todos los mutex de agenda en orden.
            $citasDelCarrito = collect($request->cart)->pluck('appointment_id')->filter()->map(fn($id) => (int)$id)->all();
            $citasValidadas = $citasDelCarrito;
            if ($request->draft_id) {
                $citaDelBorrador = Venta::whereKey($request->draft_id)->value('appointment_id');
                if ($citaDelBorrador) $citasValidadas[] = (int)$citaDelBorrador;
            }
            // sales conserva UN appointment_id: no perder vínculos que luego
            // deban protegerse al cancelar o aprobar el documento.
            if (count(array_unique($citasValidadas)) > 1) {
                throw new \App\Exceptions\ContabilidadException('Una venta solo puede vincularse a una cita. Facture las citas por separado.');
            }
            if ($accion !== 'cotizar') app(AgendaService::class)->validarParaFacturar($citasValidadas);
            else app(AgendaService::class)->validarVinculosDocumentales($citasValidadas);
            $preparado = app(CarritoVentaService::class)->preparar(
                $request->cart, $request->input('discount'), $request->client_id ? (int) $request->client_id : null
            );
            $cart = $preparado['cart'];
            if ($compartida) app(PrestacionCompartidaService::class)->validarCarrito($cart, $compartida);
            $subtotal = $preparado['subtotal'];
            $descuento = $preparado['discount'];
            $total = $preparado['total'];

            // FLUJO DE PRE-APROBACIÓN: ventas de mostrador sensibles (monto sobre
            // el umbral de config('salon.aprobaciones') o flag explícito) creadas
            // por un cajero NO supervisor se RETIENEN: documento sin contabilidad,
            // sin inventario, sin libro de pagos y sin comisiones hasta que un
            // supervisor (Álvaro/Administrador) las apruebe o rechace.
            $requiereAprobacion = $accion === 'pagar' && app(AprobacionService::class)->requiereAprobacionVenta(
                (float) max(0, $total),
                auth()->user()->role ?? null,
                $request->boolean('requiere_aprobacion')
            );

            $nuevoEstado = match ($accion) {
                'cotizar' => Venta::ESTADO_BORRADOR,
                'credito' => Venta::ESTADO_EMITIDA,
                default => $requiereAprobacion ? Venta::ESTADO_PENDIENTE_APROBACION : Venta::ESTADO_PAGADA,
            };

            // Fase 2a: un cobro con tarjeta o transferencia exige la cuenta bancaria asignada a su método y moneda, también
            // al retener la venta (no se retiene lo que no se podría aprobar).
            if ($accion === 'pagar') {
                \App\Services\CobroBancarioService::exigirCuentas($pagosRaw);
            }

            $unitInventory = $request->exists('unit_inventory_version');
            if ($unitInventory) app(\App\Services\UnitInventoryService::class)->validateCreation($request, $cart, $nuevoEstado, $compartida !== null);

            // REGLA DE CxC (Fase 1 Administración): una factura a crédito se
            // bloquea si el cliente excede su límite o tiene facturas vencidas.
            // Se evalúa con lockForUpdate DENTRO de la transacción para evitar
            // carreras entre cajas simultáneas.
            if ($nuevoEstado === Venta::ESTADO_EMITIDA && $request->client_id) {
                $cliente = Cliente::where('id', $request->client_id)->lockForUpdate()->firstOrFail();

                if ($motivo = $cliente->motivoBloqueoCredito((float) $total)) {
                    throw new \App\Exceptions\ContabilidadException($motivo);
                }
            }

            $appointmentId = collect($cart)->pluck('appointment_id')->filter()->first();

            if ($request->draft_id) {
                // Transformar una cotización guardada: se reutiliza el MISMO documento
                // para conservar la trazabilidad (la cotización se convierte en venta).
                $venta = Venta::lockForUpdate()->findOrFail($request->draft_id);

                if (\App\Services\UnitInventoryService::marked($venta)) throw new \App\Exceptions\ContabilidadException('La venta prospectiva de unidades no se convierte desde cotización.');

                if ($venta->appointment_id && !in_array((int)$venta->appointment_id, $citasValidadas, true)) {
                    throw new \App\Exceptions\ContabilidadException('El vínculo de la cita cambió. Vuelva a consultar la venta.');
                }

                if ($venta->status !== Venta::ESTADO_BORRADOR) {
                    throw new \App\Exceptions\ContabilidadException(
                        'El documento #' . $venta->id . ' ya fue procesado y no puede reutilizarse como cotización.'
                    );
                }

                if ($compartida) app(PrestacionCompartidaService::class)->validarEdicion($venta, $compartida);
                elseif (PrestacionCompartidaService::nueva($venta)) throw new \App\Exceptions\ContabilidadException('La propuesta compartida requiere su contrato y revisión; no se convierte a legacy.');

                if ($venta->appointment_id && (int)$appointmentId !== (int)$venta->appointment_id) {
                    throw new \App\Exceptions\ContabilidadException('La cotización vinculada debe conservar su cita en el carrito. No se puede facturar otro contenido dejando ese vínculo en la cabecera.');
                }

                if(\App\Services\CapturaConsumoService::activa())foreach($venta->detalles as $d) {
                    if(($d->consumption_snapshot['version']??null)!==2)throw new \App\Exceptions\ContabilidadException('Cotización heredada sin composición verificable: requiere conciliación.');
                }
            }
            // Conservar venta -> usuarios/artículos al editar borradores, sin escribir antes de validar.
            $composiciones = (new InventarioService)->bloquearCarrito($cart);
            if ($request->draft_id) {
                if (!$compartida) $venta->detalles()->delete();
                $venta->update([
                    'client_id' => $request->client_id,
                    'subtotal' => $subtotal,
                    'discount' => $descuento,
                    'total' => $total > 0 ? $total : 0,
                    'currency' => $currency,
                    'exchange_rate' => $exchangeRate,
                    'payment_method' => $paymentMethod,
                    'status' => $nuevoEstado,
                ]);
                if ($compartida) { $venta->document_revision = (int)$venta->getRawOriginal('document_revision') + 1; $venta->save(); }
            } else {
                $venta = \App\Models\Venta::create([
                    'cashier_id' => auth()->id() ?? 1,
                    'client_id' => $request->client_id,
                    'appointment_id' => $appointmentId,
                    'subtotal' => $subtotal,
                    'discount' => $descuento,
                    'total' => $total > 0 ? $total : 0,

                    // Método principal derivado del primer pago
                    'currency' => $currency,
                    'exchange_rate' => $exchangeRate,
                    'payment_method' => $paymentMethod,

                    'status' => $nuevoEstado,
                    'clave_envio' => $claveEnvio,
                ]);
                if ($compartida) { foreach (app(PrestacionCompartidaService::class)->metadatos($compartida) as $key => $value) $venta->$key = $value; $venta->save(); }
                if ($unitInventory) app(\App\Services\UnitInventoryService::class)->markNew($venta);
            if ($refundSession) app(\App\Services\CashRefundService::class)->markNew($venta, $refundSession);
            }

            $this->registrarDescuentoManual($autorizacionDescuento, $venta, $subtotal, $descuento, $total);

            $detallesCreados = [];
            foreach ($cart as $index => $cartItem) {
                $esServicio = $cartItem['type'] === 'servicio';

                $variantId = $cartItem['variant_id'];

                $atributosDetalle = [
                    'sale_id' => $venta->id,
                    'service_id' => $esServicio ? $cartItem['id'] : null,
                    'item_id' => $esServicio ? null : $cartItem['id'],
                    'service_variant_id' => $variantId,
                    'stylist_id' => isset($cartItem['stylist_id']) ? $cartItem['stylist_id'] : null,
                    'quantity' => $cartItem['quantity'],
                    'unit_price' => $cartItem['precio_c']
                ];
                $detallesCreados[$index] = $compartida
                    ? app(PrestacionCompartidaService::class)->guardarDetalle($venta, $atributosDetalle, $cartItem,
                        $compartida['cart'][$index] + ['draft_id' => $compartida['draft_id']])
                    : \App\Models\DetalleVenta::create($atributosDetalle);

                if (isset($cartItem['appointment_id']) && $accion !== 'cotizar' && !$requiereAprobacion) {
                    app(AgendaService::class)->completarDesdeVenta([(int)$cartItem['appointment_id']], $venta->id);
                }
            }

            // BOM DINÁMICO: persistir el consumo real editado por recepción
            // (fuente de verdad del descuento de inventario y su reversión).
            $this->registrarConsumosReales($cart, $detallesCreados,$composiciones);

            $venta->load('detalles');

            // CICLO DE VIDA - BORRADOR: la cotización NO afecta inventario,
            // contabilidad, divisas, comisiones ni la agenda. Solo documenta
            // la propuesta al cliente (ej. paquete de boda).
            if ($accion === 'cotizar') {
                \Illuminate\Support\Facades\DB::commit();

                return response()->json([
                    'message' => 'Cotización guardada con éxito. No afecta inventario ni contabilidad.',
                    'sale_id' => $venta->id,
                    'notificaciones' => [],
                ], 201);
            }

            // CICLO DE VIDA - PENDIENTE DE APROBACIÓN: la venta queda retenida
            // como documento. El libro de pagos original se conserva en
            // payload_aprobacion y se ejecuta íntegro cuando el supervisor
            // aprueba (AprobacionService), que genera entonces el asiento.
            if ($requiereAprobacion) {
                $venta->update([
                    'payload_aprobacion' => [
                        'payments' => $pagosRaw,
                        'change_currency' => $request->input('change_currency'),
                    ],
                    // CAJ-03: el efectivo retenido queda en esta caja hasta que se apruebe o rechace.
                    'sesion_caja_id' => SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id'),
                ]);

                // NOTIFICACIÓN: venta pendiente de aprobación (usa trait Notificable)
                $this->notifyVentaPendiente($venta);

                $this->registrarOperacionVenta('venta.crear', $venta, $pagosRaw, ['origen' => 'pos', 'accion' => $accion, 'retenida' => true, 'desde_cotizacion_id' => $request->draft_id ? (int) $request->draft_id : null]);

                \Illuminate\Support\Facades\DB::commit();

                return response()->json([
                    'message' => 'Venta retenida para aprobación de un supervisor. El asiento contable se generará al aprobar.',
                    'sale_id' => $venta->id,
                    'pendiente_aprobacion' => true,
                    'notificaciones' => [],
                ], 201);
            }

            if ($compartida) app(ComisionService::class)->prepararParticipaciones($venta);
            // Descuento de inventario (insumos fraccionados por fórmulas + productos físicos)
            $stockCritico = (new InventarioService())->descontarPorVenta($venta);

            // CICLO DE VIDA - EMITIDA (crédito): afecta inventario y reconoce el
            // ingreso como CxC del cliente (1.1.3). No hay libro de pagos aún;
            // el cobro posterior usa el endpoint /ventas/{id}/cobrar.
            if ($accion === 'credito') {
                $contabilidad = new \App\Services\ContabilidadService();
                $contabilidad->contabilizarVentaCredito($venta);
                if (\App\Services\UnitInventoryService::marked($venta)) app(\App\Services\UnitInventoryService::class)->verifyAppliedAccounting($venta);
                app(ComisionService::class)->registrarPorVenta($venta);
                $notificaciones = $contabilidad->notificaciones();

                $this->registrarOperacionVenta('venta.crear', $venta, [], ['origen' => 'pos', 'accion' => $accion, 'retenida' => false, 'desde_cotizacion_id' => $request->draft_id ? (int) $request->draft_id : null]);

                \Illuminate\Support\Facades\DB::commit();

                return response()->json([
                    'message' => 'Factura emitida a crédito (CxC) y contabilizada con éxito',
                    'sale_id' => $venta->id,
                    'notificaciones' => $notificaciones,
                ], 201);
            }

            // PAGOS MIXTOS: libro de pagos, vuelto multimoneda y divisas físicas
            app(LibroPagosService::class)->registrar(
                $venta,
                $total > 0 ? (float) $total : 0,
                $pagosRaw,
                $exchangeRate,
                $request->input('change_currency')
            );

            $venta->load('detalles', 'pagos');

            $contabilidad = new \App\Services\ContabilidadService();
            $contabilidad->contabilizarVenta($venta);
            if (\App\Services\UnitInventoryService::marked($venta)) app(\App\Services\UnitInventoryService::class)->verifyAppliedAccounting($venta);
            app(ComisionService::class)->registrarPorVenta($venta);
            $notificaciones = $contabilidad->notificaciones();

            $this->registrarOperacionVenta('venta.crear', $venta, $pagosRaw, ['origen' => 'pos', 'accion' => $accion, 'retenida' => false, 'desde_cotizacion_id' => $request->draft_id ? (int) $request->draft_id : null]);

            \Illuminate\Support\Facades\DB::commit();

            return response()->json([
                'message' => 'Venta registrada y contabilizada con éxito',
                'sale_id' => $venta->id,
                'notificaciones' => $notificaciones,
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            $compartida ? DB::rollBack($nivelInicial) : DB::rollBack();
            return response()->json(['message' => 'Revise los datos de la venta.', 'errors' => $e->errors()], 422);
        } catch (\App\Exceptions\ContabilidadException $e) {
            $compartida ? DB::rollBack($nivelInicial) : DB::rollBack();
            Log::warning('Venta rechazada por regla contable', ['exception' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], $e->getCode() === 409 ? 409 : 422);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            $compartida ? DB::rollBack($nivelInicial) : DB::rollBack();
            // Dos envíos simultáneos con la misma clave: el segundo choca con el índice único y recibe la venta del primero.
            if ($claveEnvio && ($repetida = $this->respuestaEnvioRepetido($claveEnvio))) {
                return $repetida;
            }
            if ($compartida) {
                try {
                    if ($replay = app(PrestacionCompartidaService::class)->repeticion($compartida, false)) return response()->json(app(PrestacionCompartidaService::class)->respuestaRepeticion($replay));
                } catch (\App\Exceptions\ContabilidadException $conflict) { return response()->json(['error' => $conflict->getMessage()], 409); }
            }
            return response()->json(['error' => 'Conflicto de identidad; vuelva a consultar el documento.'], 409);
        } catch (\Throwable $e) {
            $compartida ? DB::rollBack($nivelInicial) : DB::rollBack();
            Log::error('Error al guardar la venta', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);
            return response()->json(['error' => 'Error al guardar la venta. Contacte al administrador.'], 500);
        }
    }

    /**
     * Doble envío del POS: si ya existe una venta con esta clave, se responde con ella sin repetir ningún efecto
     * (inventario, pagos, asiento, bitácora). Una clave de otro cajero es un conflicto, no una repetición.
     */
    protected function respuestaEnvioRepetido(string $clave): ?\Illuminate\Http\JsonResponse
    {
        $venta = Venta::where('clave_envio', $clave)->first();
        if (! $venta) {
            return null;
        }
        if ((int) $venta->cashier_id !== (int) auth()->id()) {
            return response()->json(['error' => 'La clave de envío ya pertenece a otra venta. Recargue el punto de venta.'], 409);
        }
        $retenida = $venta->status === Venta::ESTADO_PENDIENTE_APROBACION;

        return response()->json([
            'message' => 'Esta venta ya se había registrado (factura #'.$venta->id.'); no se registró dos veces.',
            'sale_id' => $venta->id,
            'repetida' => true,
            'notificaciones' => [],
        ] + ($retenida ? ['pendiente_aprobacion' => true] : []), 200);
    }

    /** Adaptador nuevo: una línea de servidor; la aplicación permanece en store. */
    protected function facturarCompartida(Request $request, int $id)
    {
        $service = app(PrestacionCompartidaService::class);
        try {
            $service->exigirAplicacion();
            $request->validate(['creation_key' => 'required|uuid', 'performance_key' => 'required|uuid', 'variant_id' => 'nullable|integer|min:1']);
            $intent = $request->only(['service_contract_version','creation_key','performance_key','variant_id','discount','payments','payment_method','currency','exchange_rate','change_currency','consumo','requiere_aprobacion']);
            $intent['direct_appointment_id'] = $id;
            $data = ['creation_key' => strtolower($request->creation_key), 'hash' => PrestacionCompartidaService::huella($intent), 'draft_id' => null];
            if ($replay = $service->repeticion($data, false)) return response()->json($service->respuestaRepeticion($replay));
        } catch (\Illuminate\Validation\ValidationException $e) { return response()->json(['errors' => $e->errors()], 422); }
        catch (\App\Exceptions\ContabilidadException $e) { return response()->json(['error' => $e->getMessage()], $e->getCode() === 409 ? 409 : 422); }
        // D7: se autoriza el descuento manual antes de la transacción; store() reutiliza el resultado
        // (el replace() de abajo descarta motivo y PIN del request).
        try { $request->attributes->set('descuento_autorizacion', $this->autorizarDescuentoManual($request)); }
        catch (\Illuminate\Validation\ValidationException $e) { return response()->json(['errors' => $e->errors()], 422); }
        $level = DB::transactionLevel(); DB::beginTransaction();
        try {
            $cita = app(AgendaService::class)->bloquearCitas([$id])->get($id);
            if ($replay = $service->repeticion($data)) { DB::commit(); return response()->json($service->respuestaRepeticion($replay)); }
            $cita->load('servicio');
            if (!$cita->servicio || !$cita->servicio->is_active) throw new \App\Exceptions\ContabilidadException('El servicio no está disponible.');
            $variant = $request->variant_id ? \App\Models\ServicioVariante::findOrFail($request->variant_id) : null;
            $line = ['type' => 'servicio', 'id' => (int)$cita->service_id, 'quantity' => 1,
                'precio_c' => $variant?->getRawOriginal('price') ?? $cita->servicio->getRawOriginal('price'),
                'variant_id' => $request->variant_id, 'appointment_id' => $id, 'performance_key' => $request->performance_key,
                'participants' => $cita->estilistas->modelKeys()];
            if ($request->exists('consumo')) $line['consumo'] = $request->input('consumo');
            // USD sin monto real sigue siendo ambiguo, igual que en H06-R.
            if ($request->currency === 'usd' && !$request->payments) throw new \App\Exceptions\ContabilidadException('Declare payments con USD realmente recibidos.');
            $request->attributes->set('h06_direct_intent', $intent);
            $request->replace($request->only(['service_contract_version','creation_key','payments','payment_method','currency','exchange_rate','change_currency','requiere_aprobacion'])
                + ['cart' => [$line], 'client_id' => $cita->client_id, 'discount' => $request->input('discount', '0'), 'action' => 'pagar']);
            $response = $this->store($request);
            if ($response->getStatusCode() < 300) DB::commit(); else DB::rollBack($level);
            return $response;
        } catch (\Throwable $e) {
            DB::rollBack($level);
            return response()->json(['error' => $e instanceof \App\Exceptions\ContabilidadException ? $e->getMessage() : 'No se pudo aplicar la prestación.'], $e->getCode() === 409 ? 409 : 422);
        }
    }

    /**
     * Vista: Mis ventas pendientes de aprobación (para cajeros/recepción).
     * Muestra solo las ventas del usuario actual que están en estado pendiente_aprobacion,
     * pagada (aprobada) o anulada (rechazada).
     */
    public function misAprobaciones()
    {
        $misVentasPendientes = Venta::with(['cliente', 'cajero'])
            ->where('cashier_id', auth()->id())
            ->whereIn('status', [
                Venta::ESTADO_PENDIENTE_APROBACION,
                Venta::ESTADO_PAGADA,
                Venta::ESTADO_ANULADA,
            ])
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('sales.mis-aprobaciones', compact('misVentasPendientes'));
    }

    /**
     * BOM DINÁMICO (Fase 1): persiste el consumo REAL de insumos editado por
     * recepción antes de facturar. Cada registro guarda también el consumo de
     * la fórmula estándar (quantity_standard) para auditar la desviación.
     * Solo se aceptan insumos que pertenecen a la fórmula del servicio;
     * InventarioService usará estos valores como fuente de verdad para
     * descontar inventario y revertirlo exactamente al anular.
     */
    protected function registrarConsumosReales(array $cart, array $detalles,array $composiciones=[]): void
    {
        foreach ($cart as $index => $cartItem) {
            if ($detalles[$index]->performance_key) {
                app(PrestacionCompartidaService::class)->exigirAplicacion();
                if (!$detalles[$index]->wasRecentlyCreated) $detalles[$index]->consumos()->delete(); // Revisión explícita de captura de propuesta sin efectos.
                app(\App\Services\CapturaConsumoService::class)->guardar($detalles[$index], $cartItem, $composiciones[$index] ?? null);
                continue;
            }
            if (\App\Services\CapturaConsumoService::activa()) {
                app(\App\Services\CapturaConsumoService::class)->guardar($detalles[$index],$cartItem,$composiciones[$index]??null);
                continue;
            }
            $consumos = $cartItem['consumo'] ?? null;

            if (($cartItem['type'] ?? null) !== 'servicio' || !is_array($consumos) || count($consumos) === 0) {
                continue;
            }

            $detalle = $detalles[$index] ?? null;

            if (!$detalle || !$detalle->service_id) {
                continue;
            }

            $formulas = FormulaServicio::where('service_id', $detalle->service_id)
                ->withTrashed()
                ->get()
                ->keyBy('item_id');

            foreach ($consumos as $consumo) {
                $itemId = (int) ($consumo['item_id'] ?? 0);
                $formula = $formulas->get($itemId);

                if (!$formula) {
                    throw new \App\Exceptions\ContabilidadException(
                        'El insumo seleccionado no pertenece a la fórmula del servicio facturado. No se puede registrar el consumo real.'
                    );
                }

                ConsumoVenta::create([
                    'sale_detail_id' => $detalle->id,
                    'item_id' => $itemId,
                    'quantity_standard' => (float) $formula->quantity_used,
                    'quantity_actual' => round((float) ($consumo['cantidad'] ?? 0), 2),
                ]);
            }
        }
    }

    /**
     * COBRO DE FACTURA EMITIDA (crédito): registra el libro de pagos, mueve las
     * divisas físicas, cancela la CxC contable y marca la venta como pagada.
     */
    public function cobrar(Request $request, $id)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $cajaAbierta = SesionCaja::where('user_id', auth()->id())
                                    ->where('estado', 'abierta')
                                    ->exists();

        if (!$cajaAbierta) {
            return response()->json(['error' => 'ACCESO DENEGADO: debes abrir tu turno de caja antes de registrar un cobro.'], 403);
        }

        $request->validate([
            'payments' => 'required|array|min:1',
            'payments.*.metodo' => 'required|in:efectivo,bac,lafise',
            'payments.*.moneda' => 'required|in:nio,usd',
            'payments.*.monto' => 'required|numeric|min:0.01',
            'payments.*.tasa' => 'required|numeric|min:1',
            'change_currency' => 'nullable|in:nio,usd',
        ]);

        \Illuminate\Support\Facades\DB::beginTransaction();

        try {
            $venta = Venta::where('id', $id)->lockForUpdate()->firstOrFail();
            if (PrestacionCompartidaService::nueva($venta)) app(PrestacionCompartidaService::class)->exigirHabilitado();

            if ($venta->status !== Venta::ESTADO_EMITIDA) {
                throw new \App\Exceptions\ContabilidadException(
                    'La factura #' . $venta->id . ' no está pendiente de cobro (estado: ' . $venta->status . ').'
                );
            }

            $pagosRaw = $request->payments;
            $primario = $pagosRaw[0];
            $exchangeRate = (float) $primario['tasa'];

            app(LibroPagosService::class)->registrar(
                $venta,
                (float) $venta->total,
                $pagosRaw,
                $exchangeRate,
                $request->input('change_currency')
            );

            // Método principal (informativo) y cambio de estado del documento
            $venta->update([
                'status' => Venta::ESTADO_PAGADA,
                'payment_method' => $primario['metodo'],
                'currency' => $primario['moneda'],
                'exchange_rate' => $exchangeRate,
            ]);

            $venta->load('pagos');

            $contabilidad = new \App\Services\ContabilidadService();
            $contabilidad->contabilizarCobroVenta($venta);
            $notificaciones = $contabilidad->notificaciones();

            $this->registrarOperacionVenta('venta.cobrar', $venta, $pagosRaw, ['cobro_de_credito' => true]);

            \Illuminate\Support\Facades\DB::commit();

            return response()->json([
                'message' => 'Cobro registrado. La factura #' . $venta->id . ' quedó pagada.',
                'sale_id' => $venta->id,
                'notificaciones' => $notificaciones,
            ]);
        } catch (\App\Exceptions\ContabilidadException $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::warning('Cobro rechazado por regla contable', ['exception' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::error('Error al cobrar factura a crédito', [
                'sale_id' => $id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Error al registrar el cobro. Contacte al administrador.'], 500);
        }
    }

    /**
     * ANULACIÓN DE FACTURA (doble confirmación con PIN de supervisor): el
     * documento NO se borra. Cambia a estado anulada, revierte el inventario
     * físico, devuelve los dólares cobrados al cliente y genera asientos de
     * reversión contable. Un cajero puede intentar la anulación, pero SOLO se
     * ejecuta con el PIN de un rol supervisor (Álvaro/Administrador); el PIN
     * propio del cajero no basta (modo estricto del trait).
     */
    public function anular(Request $request, $id)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Refund);
        if (app(\App\Services\CashDemoBoundary::class)->active() && (int) $request->input('cash_refund_version') !== 1) {
            \App\Services\CashDemoBoundary::rejectLegacy();
        }
        $request->validate([
            'motivo' => 'required|string|min:5|max:255',
            // Fase 3: caja abierta de donde se devuelve el efectivo si la caja del cobro ya cerró (por defecto, la del
            // cajero original o la de quien anula).
            'caja_devolucion_id' => 'nullable|integer|min:1',
        ]);

        // DOBLE CONFIRMACIÓN: exige el PIN de un supervisor antes de tocar datos
        $autorizacion = $this->autorizarAccion($request, 'venta.anular', ['documento_tipo' => 'venta', 'documento_id' => (int) $id]);
        $supervisor = $autorizacion->autorizador; // venta.anular nunca es exento: siempre hay autorizador

        \Illuminate\Support\Facades\DB::beginTransaction();

        try {
            if ($request->exists('cash_refund_version')) {
                $antesReembolso = Venta::whereKey($id)->first(['status', 'total'])?->only(['status', 'total']);
                $receipt = app(\App\Services\CashRefundService::class)->annul((int) $id, $request, (int) $supervisor->id);
                $this->registrarAnulacion($autorizacion, (int) $id, trim($request->motivo), $antesReembolso, ['via' => 'reembolso_documentado']);
                DB::commit();
                return back()->with('success', 'Anulación y reembolso sintético documentados. Comprobante #'.$receipt->id.'. No acredita entrega empresarial.');
            }
            $venta = app(AgendaService::class)->bloquearVenta((int)$id, false);
            if (PrestacionCompartidaService::nueva($venta)) app(PrestacionCompartidaService::class)->validarDocumento($venta->load('detalles'));
            $venta->load(['detalles', 'pagos']);
            if (\App\Services\CapturaConsumoService::activa()) {
                // La venta es exclusiva; sus fotografías inmutables solo requieren lectura actual compartida.
                $venta->setRelation('detalles', $venta->detalles()->orderBy('id')->sharedLock()->get());
                foreach ($venta->detalles as $detalle) $detalle->setRelation('consumos', $detalle->consumos()->orderBy('id')->sharedLock()->get());
            }

            if ($venta->status === Venta::ESTADO_ANULADA) {
                throw new \App\Exceptions\ContabilidadException('La factura #' . $venta->id . ' ya está anulada.');
            }

            // Candado de nómina: si las comisiones de esta venta ya se pagaron,
            // anularla rompería la trazabilidad financiera del pago de planilla.
            $comisionPagada = ComisionGenerada::where('venta_id', $venta->id)
                ->where('estado', 'pagada')
                ->exists();

            if ($comisionPagada) {
                throw new \App\Exceptions\ContabilidadException(
                    'No se puede anular: las comisiones de esta factura ya fueron pagadas en una nómina. ' .
                    'Regulariza primero la nómina correspondiente.'
                );
            }

            $motivo = trim($request->motivo);
            // Bitácora: estado y total ANTES de anular (los pasos siguientes cambian el documento).
            $antesVenta = ['status' => $venta->status, 'total' => (float) $venta->total];

            // Fase 3: el efectivo en córdobas vuelve al cliente desde su caja (abierta) o desde una caja abierta elegida
            // (si la del cobro ya cerró); sin caja o sin fondos no se anula. Las cajas se bloquean antes que el inventario.
            $cajaDevolucionId = $request->filled('caja_devolucion_id') ? (int) $request->caja_devolucion_id : null;
            $planDevolucion = (! in_array($venta->status, [Venta::ESTADO_BORRADOR, Venta::ESTADO_PENDIENTE_APROBACION], true)
                && ! \App\Services\UnitInventoryService::marked($venta))
                ? app(\App\Services\DevolucionEfectivoService::class)->prepararNio($venta, $cajaDevolucionId)
                : [];

            (new InventarioService)->bloquearEfectosVenta($venta);
            $venta->setRelation('pagos', $venta->pagos()->orderBy('id')->lockForUpdate()->get());

            // Estado y evidencia actual: una retención/cotización no autoriza reversas.
            $asientosOriginales = \App\Models\AsientoContable::where('referencia_id', $venta->id)
                ->whereIn('modulo_origen', ['ventas', 'inventario'])->where('numero_asiento', 'not like', 'REV-%')->orderBy('id')->lockForUpdate()->get()->isNotEmpty();
            $sinEfectos = in_array($venta->status, [Venta::ESTADO_BORRADOR, Venta::ESTADO_PENDIENTE_APROBACION], true);
            if ($sinEfectos && ($asientosOriginales || $venta->pagos->isNotEmpty()
                || ComisionGenerada::where('venta_id', $venta->id)->orderBy('id')->lockForUpdate()->get()->isNotEmpty()
                || \App\Models\StockLedger::where('referencia_tipo', 'venta')->where('referencia_id', $venta->id)->orderBy('id')->lockForUpdate()->get()->isNotEmpty())) {
                throw new \App\Exceptions\ContabilidadException('El documento retenido o borrador presenta efectos registrados. Requiere conciliación antes de anular.');
            }

            // Contrato prospectivo explícito: nunca cae a legado ni a fraccionables.
            if (\App\Services\UnitInventoryService::marked($venta)) {
                app(\App\Services\UnitInventoryService::class)->annul($venta, $request, $supervisor->id);
                $this->registrarAnulacion($autorizacion, (int) $venta->id, $motivo, $antesVenta, ['via' => 'restitucion_documentada']);
                DB::commit();
                return back()->with('success', 'Venta anulada con restitución documentada y reversa contable. No acredita desembolso de reembolso.');
            }

            // Las cotizaciones no generaron efectos: solo cambian de estado
            $evidence = \App\Services\CapturaConsumoService::activa()
                ? app(\App\Services\AnulacionVentaService::class)->preparar($venta, $request, $supervisor->id, $sinEfectos) : null;
            if (! $sinEfectos) {
                // 1. El inventario físico regresa (unidades y mililitros)
                if ($evidence !== null) {
                    if ($evidence['inventory_intent'] !== 'sin_restitucion') app(\App\Services\InventarioFraccionableService::class)->restituirVenta($venta, $evidence);
                } else (new InventarioService())->revertirPorVenta($venta);

                // 2. Divisas: se devuelven al cliente los USD cobrados y reingresa
                //    el vuelto USD entregado. Se usa la caja del cobro si sigue abierta;
                //    si ya cerró, la caja elegida (fase 3), el turno abierto del cajero
                //    original o el de quien anula.
                $pagosUsd = $venta->pagos->where('moneda', 'usd')->where('metodo', 'efectivo');
                if ($pagosUsd->count() > 0) {
                    $cajaCobroUsd = SesionCaja::whereKey($pagosUsd->first()->sesion_caja_id)->where('estado', 'abierta')->first();
                    $sesionDivisas = $cajaCobroUsd
                        ?? ($cajaDevolucionId ? SesionCaja::whereKey($cajaDevolucionId)->where('estado', 'abierta')->first() : null)
                        ?? SesionCaja::where('user_id', $venta->cashier_id)->where('estado', 'abierta')->first()
                        ?? SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->first();

                    if (!$sesionDivisas) {
                        throw new \App\Exceptions\ContabilidadException(
                            'La factura tiene cobros en dólares y no hay un turno de caja abierto ' .
                            'para devolver las divisas físicas. Abre un turno antes de anular.'
                        );
                    }

                    $divisaService = new DivisaService();
                    foreach ($pagosUsd as $pagoUsd) {
                        try {
                            if ($pagoUsd->tipo === 'pago') {
                                $divisaService->egresarDivisas('USD', 'App\Models\SesionCaja', $sesionDivisas->id, (float) $pagoUsd->monto, (float) $pagoUsd->tasa);
                            } else {
                                $divisaService->ingresarDivisas('USD', 'App\Models\SesionCaja', $sesionDivisas->id, (float) $pagoUsd->monto, (float) $pagoUsd->tasa);
                            }
                        } catch (\Exception $e) {
                            throw new \App\Exceptions\ContabilidadException(
                                'No hay suficientes dólares físicos en caja para devolver al cliente. ' .
                                'Regulariza el efectivo USD antes de anular la factura.'
                            );
                        }
                    }
                }

                // 3. Las comisiones pendientes de esta venta quedan anuladas
                ComisionGenerada::where('venta_id', $venta->id)
                    ->where('estado', 'pendiente')
                    ->update(['estado' => 'anulada']);

                // 4. Reversión contable espejo de todos los asientos de la venta
                $contabilidad = new \App\Services\ContabilidadService();
                if ($asientosOriginales) $contabilidad->reversarVenta($venta, $motivo, $evidence !== null && $evidence['inventory_intent'] === 'sin_restitucion');

                // 4b. Fase 2a: los cobros con tarjeta o transferencia se devuelven desde la misma cuenta bancaria
                //     (rechazo si no tiene fondos), ligados al asiento REV-.
                $devolucionesBancarias = app(\App\Services\CobroBancarioService::class)->devolverPorAnulacion($venta, $motivo);

                // 4c. Fase 3: devolución del efectivo en córdobas (salida de la caja abierta elegida si la del cobro cerró).
                $asientoReversion = \App\Models\AsientoContable::where('referencia_id', $venta->id)->where('modulo_origen', 'ventas')
                    ->where('numero_asiento', 'like', 'REV-%')->orderBy('id')->value('id');
                $devolucionesEfectivo = app(\App\Services\DevolucionEfectivoService::class)->ejecutarNio($venta, $planDevolucion, $asientoReversion ? (int) $asientoReversion : null);

                // 5. La cita asociada vuelve a pendiente para permitir refacturar
                if ($venta->appointment_id) {
                    app(AgendaService::class)->restaurarTrasAnulacion((int)$venta->appointment_id, $evidence);
                }
            }

            if ($evidence !== null) $venta->annulment_evidence = $evidence;
            $venta->update([
                'status' => Venta::ESTADO_ANULADA,
                'anulada_at' => now(),
                'anulada_por' => auth()->id(),
                'motivo_anulacion' => $motivo,
                'payload_aprobacion' => null,
            ]);

            $this->registrarAnulacion($autorizacion, (int) $venta->id, $motivo, $antesVenta, [
                'asientos_reversion' => \App\Models\AsientoContable::where('referencia_id', $venta->id)
                    ->where('numero_asiento', 'like', 'REV-%')->orderBy('id')->pluck('numero_asiento')->all(),
                'sin_efectos' => $sinEfectos,
                'devoluciones_bancarias' => $devolucionesBancarias ?? [],
                'devoluciones_efectivo' => $devolucionesEfectivo ?? [],
            ]);

            \Illuminate\Support\Facades\DB::commit();

            return back()->with('success', $sinEfectos
                ? 'Factura #'.$venta->id.' anulada sin movimientos de devolución; no tenía efectos aplicados.'
                : 'Factura #' . $venta->id . ' anulada correctamente. El documento y su reversión quedaron registrados para auditoría.');
        } catch (\App\Exceptions\ContabilidadException $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return back()->with('error', $e->getMessage());
        } catch (\Illuminate\Validation\ValidationException $e) {
            // El PIN inválido debe llegar a la vista como error de validación
            \Illuminate\Support\Facades\DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::error('Error al anular factura', [
                'sale_id' => $id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->with('error', 'Error al anular la factura. Contacte al administrador.');
        }
    }

    /**
     * D7: un `discount` explícito mayor que cero es un descuento manual: exige `motivo_descuento` (mín. 5) y el
     * PIN de un autorizador; Álvaro queda exento del PIN pero no del motivo. El descuento automático del grupo
     * (discount null) y el descuento 0 no cuentan. Devuelve null si no hay descuento manual.
     */
    private function autorizarDescuentoManual(Request $request): ?\App\Support\Autorizacion
    {
        if ($request->attributes->has('descuento_autorizacion')) {
            return $request->attributes->get('descuento_autorizacion');
        }
        $valor = $request->input('discount');
        if (! is_numeric($valor) || (float) $valor <= 0) {
            return null;
        }
        $request->validate(['motivo_descuento' => 'required|string|min:5|max:255']);
        // El motivo viaja en un atributo: facturarCompartida() hace replace() del request antes de llegar a store().
        $request->attributes->set('descuento_motivo', trim((string) $request->input('motivo_descuento')));

        return $this->autorizarAccion($request, 'descuento.manual', ['documento_tipo' => 'venta']);
    }

    /** D7/D3: deja el descuento manual en la bitácora, dentro de la transacción de la venta. */
    private function registrarDescuentoManual(?\App\Support\Autorizacion $autorizacion, Venta $venta, $subtotal, $descuento, $total): void
    {
        if ($autorizacion === null) {
            return;
        }
        app(\App\Services\BitacoraService::class)->registrar('descuento.manual', $autorizacion->paraBitacora() + [
            'documento_tipo' => 'venta',
            'documento_id' => $venta->id,
            'motivo' => request()->attributes->get('descuento_motivo'),
            'antes' => ['discount' => '0.00', 'total' => (string) $subtotal],
            'despues' => ['discount' => (string) $descuento, 'subtotal' => (string) $subtotal, 'total' => (string) $total],
        ]);
    }

    /** Fase D: registra la anulación en la bitácora, dentro de la transacción de anular(). */
    /**
     * Rastro de una venta o de un cobro (dinero e inventario), en la MISMA transacción: el total del documento es NIO;
     * la tasa se guarda solo si algún pago fue en USD. Con los pagos ya registrados se guardan los reales (valor NIO
     * incluido); en una venta retenida o a crédito aún no los hay y se guarda lo solicitado.
     */
    private function registrarOperacionVenta(string $accion, Venta $venta, array $pagosSolicitados, array $extra = []): void
    {
        $pagos = $venta->relationLoaded('pagos') && $venta->pagos->isNotEmpty()
            ? $venta->pagos->map(fn ($p) => [
                'metodo' => $p->metodo, 'moneda' => $p->moneda, 'tipo' => $p->tipo,
                'monto' => number_format((float) $p->monto, 2, '.', ''),
                'tasa' => number_format((float) $p->tasa, 6, '.', ''),
                'valor_nio' => number_format((float) $p->valor_nio, 2, '.', ''),
            ])->values()->all()
            : collect($pagosSolicitados)->map(fn ($p) => [
                'metodo' => $p['metodo'] ?? null, 'moneda' => $p['moneda'] ?? null,
                'monto' => number_format((float) ($p['monto'] ?? 0), 2, '.', ''),
                'tasa' => number_format((float) ($p['tasa'] ?? 1), 6, '.', ''),
            ])->values()->all();

        $tasaUsd = collect($pagos)->first(fn ($p) => strtolower((string) $p['moneda']) === 'usd')['tasa'] ?? null;

        app(\App\Services\BitacoraService::class)->registrarOperacion($accion, 'venta', (int) $venta->id, (string) $venta->total, 'NIO', [
            'estado' => $venta->status,
            'subtotal' => number_format((float) $venta->subtotal, 2, '.', ''),
            'descuento' => number_format((float) $venta->discount, 2, '.', ''),
            'cliente_id' => $venta->client_id ? (int) $venta->client_id : null,
            'cita_id' => $venta->appointment_id ? (int) $venta->appointment_id : null,
            'pagos' => $pagos,
        ] + $extra, $tasaUsd);
    }

    private function registrarAnulacion(\App\Support\Autorizacion $autorizacion, int $ventaId, string $motivo, ?array $antes, array $extra = []): void
    {
        app(\App\Services\BitacoraService::class)->registrar('venta.anular', $autorizacion->paraBitacora() + [
            'documento_tipo' => 'venta',
            'documento_id' => $ventaId,
            'motivo' => $motivo,
            'antes' => $antes,
            'despues' => ['status' => Venta::ESTADO_ANULADA] + $extra,
        ]);
    }

    /**
     * Documento JSON para hidratar el POS: carga una cotización (borrador) o una
     * factura emitida pendiente de cobro en el carrito del punto de venta.
     * Permite borrador, emitida, pagada y anulada para visualización en "Mis Aprobaciones".
     */
    public function documento($id)
    {
        $venta = Venta::with([
            'detalles.servicio', 'detalles.articulo', 'detalles.consumos.articulo', 'detalles.variante', 'detalles.estilista',
            'cliente', 'cajero', 'pagos', 'anuladaPor', 'aprobadaPor', 'asientosContables.detalles'
        ])->findOrFail($id);

        // Permitir ver detalles de cualquier estado
        $estadosVisibles = [Venta::ESTADO_BORRADOR, Venta::ESTADO_EMITIDA, Venta::ESTADO_PAGADA, Venta::ESTADO_ANULADA];
        if (PrestacionCompartidaService::nueva($venta)) $estadosVisibles[] = Venta::ESTADO_PENDIENTE_APROBACION;
        
        if (!in_array($venta->status, $estadosVisibles)) {
            abort(404, 'Estado de venta no válido para visualización.');
        }

        // Si es petición API (Accept: application/json), retorna JSON para el POS
        if (request()->wantsJson()) {
            return response()->json([
                ...app(PrestacionCompartidaService::class)->presentar($venta),
                'id' => $venta->id,
                'status' => $venta->status,
                'client_id' => $venta->client_id,
                'discount' => (float) $venta->discount,
                'total' => (float) $venta->total,
                'items' => $venta->detalles->map(function ($d) {
                    return [
                        'id' => $d->service_id ?? $d->item_id,
                        'producto' => $d->nombreComercial(),
                        'precio_c' => (float) $d->unit_price,
                        'type' => $d->service_id ? 'servicio' : 'producto',
                        'quantity' => (int) $d->quantity,
                        'stylist_id' => $d->stylist_id,
                        'detail_id' => $d->id,
                        ...($d->performance_key ? ['performance_key' => $d->performance_key, 'appointment_id' => $d->appointment_id,
                            'participants' => $d->participantes->pluck('user_id')->all(), 'participants_display' => $d->participantes->map(fn ($p) => $p->usuario?->name)->all()] : []),
                        'variant_id' => $d->service_variant_id,
                        'composition_reference' => $d->consumption_snapshot['reference'] ?? null,
                        'consumo' => ($d->consumption_snapshot && $d->consumption_snapshot['mode']!=='complete') ? null : $d->consumos->map(fn ($c) => [
                            'item_id' => $c->item_id,
                            'cantidad' => (float) $c->quantity_actual,
                        ])->values(),
                    ];
                })->values(),
            ]);
        }

        // Petición web: retorna vista Blade completa
        return view('sales.documento', compact('venta'));
    }

    public function index(Request $request)
    {
        $ventas = Venta::with(['cliente', 'cajero'])
            ->withCount(['pagos as pagos_cobro_count' => function ($q) {
                $q->where('tipo', 'pago');
            }])
            ->when($request->estado && in_array($request->estado, Venta::ESTADOS), function ($q) use ($request) {
                $q->where('status', $request->estado);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        // El botón Anular abre el modal con doble confirmación por PIN: los
        // roles con acceso a la ruta pueden intentar; el PIN supervisor decide.
        // D5: el contador ve el historial pero no anula (igual que la ruta).
        $puedeAnular = in_array(auth()->user()->role, ['admin', 'alvaro', 'recepcion']);
        $puedeAprobar = in_array(auth()->user()->role, ['alvaro', 'admin']);

        return view('sales.index', compact('ventas', 'puedeAnular', 'puedeAprobar'));
    }

    public function ticket($id)
    {
        $venta = Venta::with(['cliente', 'cajero', 'detalles.servicio', 'detalles.articulo', 'detalles.estilista', 'pagos', 'anuladaPor'])->findOrFail($id);
        return view('sales.ticket', compact('venta'));
    }
}
