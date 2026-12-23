<?php

namespace App\Http\Controllers;

use App\Exceptions\ContabilidadException;
use App\Services\AprobacionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Traits\AutorizaPinSupervisor;

/**
 * MESA DE APROBACIONES (gobernanza, octubre 2026).
 *
 * El rol Álvaro (y el Administrador) auditan y despachan las transacciones
 * retenidas: al aprobar se ejecutan los efectos físicos y el asiento contable;
 * al rechazar, el documento se marca 'anulada' con motivo de auditoría
 * (nunca tuvo efectos, no hay reversión).
 *
 * DOBLE CONFIRMACIÓN: aprobar/rechazar transacciones retenidas exige PIN de
 * supervisor (modo estricto: solo roles 'alvaro'/'admin').
 */
class AprobacionController extends Controller
{
    use AutorizaPinSupervisor;

    public function __construct(private AprobacionService $aprobaciones) {}

    public function index()
    {
        $pendientes = $this->aprobaciones->pendientes();

        // Decisión 4: si la caja de una venta retenida ya cerró, quien rechaza elige la caja abierta de donde se
        // devuelve el efectivo (por defecto, la del cajero original).
        $cajasAbiertas = \App\Models\SesionCaja::with('usuario')->where('estado', 'abierta')->whereNull('cash_refund_version')->orderBy('id')->get();
        $devoluciones = [];
        $turno = app(\App\Services\EfectivoTurnoService::class);
        foreach (\App\Models\Venta::where('status', \App\Models\Venta::ESTADO_PENDIENTE_APROBACION)->whereNotNull('sesion_caja_id')
            ->whereHas('sesionCaja', fn ($q) => $q->where('estado', '!=', 'abierta'))->get() as $venta) {
            try {
                $neto = $turno->efectivoDeRetenida($venta);
            } catch (ContabilidadException) {
                $neto = null;
            }
            if ($neto !== null) {
                $devoluciones[$venta->id] = $neto + ['caja_por_defecto' => $cajasAbiertas->firstWhere('user_id', $venta->cashier_id)?->id];
            }
        }

        return view('aprobaciones.index', compact('pendientes', 'cajasAbiertas', 'devoluciones'));
    }

    /** D3: deja la decisión (aprobar o rechazar) en la bitácora, dentro de la transacción de la operación. */
    private function registrarDecision(\App\Support\Autorizacion $autorizacion, string $accion, string $documento, int $id, ?string $antes, ?string $despues, ?string $motivo, array $extra = []): void
    {
        app(\App\Services\BitacoraService::class)->registrar($accion, $autorizacion->paraBitacora() + [
            'documento_tipo' => $documento,
            'documento_id' => $id,
            'motivo' => $motivo,
            'antes' => ['status' => $antes],
            'despues' => ['status' => $despues, 'decision' => $motivo === null ? 'aprobada' : 'rechazada'] + $extra,
        ]);
    }

    public function aprobarVenta(Request $request, $id)
    {
        // DOBLE CONFIRMACIÓN: aprobar venta retenida exige PIN de un autorizador (D3: queda en la bitácora)
        $autorizacion = $this->autorizarAccion($request, 'aprobacion.venta', ['documento_tipo' => 'venta', 'documento_id' => (int) $id]);

        try {
            $venta = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $autorizacion) {
                $estadoAntes = \App\Models\Venta::whereKey($id)->value('status');
                $venta = $this->aprobaciones->aprobarVenta((int) $id, auth()->id());
                $this->registrarDecision($autorizacion, 'aprobacion.venta', 'venta', (int) $venta->id, $estadoAntes, $venta->status, null);

                return $venta;
            });

            return back()->with('success', 'Factura #'.$venta->id.' aprobada: inventario, libro de pagos, comisiones y asiento contable ejecutados.');
        } catch (ContabilidadException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Error al aprobar venta retenida', [
                'sale_id' => $id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->with('error', 'Error al aprobar la venta. Contacte al administrador.');
        }
    }

    public function rechazarVenta(Request $request, $id)
    {
        // DOBLE CONFIRMACIÓN: rechazar venta retenida exige PIN de un autorizador (D3: queda en la bitácora)
        $autorizacion = $this->autorizarAccion($request, 'aprobacion.venta', ['documento_tipo' => 'venta', 'documento_id' => (int) $id]);

        $request->validate([
            'motivo' => 'required|string|min:5|max:255',
            // Decisión 4: caja abierta de donde se devuelve el efectivo si la caja de la venta ya cerró.
            'caja_devolucion_id' => 'nullable|integer|exists:cash_sessions,id',
        ]);

        try {
            $venta = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $request, $autorizacion) {
                $estadoAntes = \App\Models\Venta::whereKey($id)->value('status');
                $venta = $this->aprobaciones->rechazarVenta((int) $id, trim($request->motivo), auth()->id(), $request->integer('caja_devolucion_id') ?: null);
                $devolucion = $this->aprobaciones->devolucionDeRetenida;
                $this->registrarDecision($autorizacion, 'aprobacion.venta', 'venta', (int) $venta->id, $estadoAntes, $venta->status, trim($request->motivo),
                    $devolucion ? ['devolucion_efectivo' => $devolucion] : []);

                return $venta;
            });
            $devolucion = $this->aprobaciones->devolucionDeRetenida;

            return back()->with('success', 'Factura #'.$venta->id.' rechazada. Quedó registrada como anulada con el motivo.'
                .($devolucion ? ' Devuelve al cliente C$ '.number_format($devolucion['nio'], 2)
                    .($devolucion['usd'] != 0 ? ' y US$ '.number_format($devolucion['usd'], 2) : '').' de la caja #'.$devolucion['caja_id'].'.' : ''));
        } catch (ContabilidadException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Error al rechazar venta retenida', [
                'sale_id' => $id,
                'exception' => $e->getMessage(),
            ]);

            return back()->with('error', 'Error al rechazar la venta. Contacte al administrador.');
        }
    }

    public function aprobarCompra(Request $request, $id)
    {
        // DOBLE CONFIRMACIÓN: aprobar compra retenida exige PIN de un autorizador (D3: queda en la bitácora)
        $autorizacion = $this->autorizarAccion($request, 'aprobacion.compra', ['documento_tipo' => 'compra', 'documento_id' => (int) $id]);

        // Fase 3: el pago de contado de la compra sale de la caja o cuenta que indica quien aprueba (por defecto, su caja).
        $request->validate(['sesion_caja_id' => 'nullable|integer|min:1', 'cuenta_bancaria_id' => 'nullable|integer|min:1']);
        $origenDatos = [
            'sesion_caja_id' => $request->filled('sesion_caja_id') ? (int) $request->sesion_caja_id : null,
            'cuenta_bancaria_id' => $request->filled('cuenta_bancaria_id') ? (int) $request->cuenta_bancaria_id : null,
        ];

        try {
            $factura = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $autorizacion, $origenDatos) {
                $estadoAntes = \App\Models\FacturaCompra::whereKey($id)->value('estado');
                $factura = $this->aprobaciones->aprobarCompra((int) $id, auth()->id(), $origenDatos);
                $this->registrarDecision($autorizacion, 'aprobacion.compra', 'compra', (int) $factura->id, $estadoAntes, $factura->estado, null);

                return $factura;
            });

            return back()->with('success', 'Compra #'.$factura->id.' aprobada: inventario, lotes, kárdex, CxP y asiento COM-* ejecutados.');
        } catch (\Throwable $e) {
            Log::error('Error al aprobar compra retenida', [
                'purchase_invoice_id' => $id,
                'exception' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }
    }

    public function rechazarCompra(Request $request, $id)
    {
        // DOBLE CONFIRMACIÓN: rechazar compra retenida exige PIN de un autorizador (D3: queda en la bitácora)
        $autorizacion = $this->autorizarAccion($request, 'aprobacion.compra', ['documento_tipo' => 'compra', 'documento_id' => (int) $id]);

        $request->validate([
            'motivo' => 'required|string|min:5|max:255',
        ]);

        try {
            $factura = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $request, $autorizacion) {
                $estadoAntes = \App\Models\FacturaCompra::whereKey($id)->value('estado');
                $factura = $this->aprobaciones->rechazarCompra((int) $id, trim($request->motivo), auth()->id());
                $this->registrarDecision($autorizacion, 'aprobacion.compra', 'compra', (int) $factura->id, $estadoAntes, $factura->estado, trim($request->motivo));

                return $factura;
            });

            return back()->with('success', 'Compra #'.$factura->id.' rechazada. Quedó registrada como anulada con el motivo.');
        } catch (\Throwable $e) {
            Log::error('Error al rechazar compra retenida', [
                'purchase_invoice_id' => $id,
                'exception' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }
    }
}
