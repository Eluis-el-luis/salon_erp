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

        return view('aprobaciones.index', compact('pendientes'));
    }

    /** D3: deja la decisión (aprobar o rechazar) en la bitácora, dentro de la transacción de la operación. */
    private function registrarDecision(\App\Support\Autorizacion $autorizacion, string $accion, string $documento, int $id, ?string $antes, ?string $despues, ?string $motivo): void
    {
        app(\App\Services\BitacoraService::class)->registrar($accion, $autorizacion->paraBitacora() + [
            'documento_tipo' => $documento,
            'documento_id' => $id,
            'motivo' => $motivo,
            'antes' => ['status' => $antes],
            'despues' => ['status' => $despues, 'decision' => $motivo === null ? 'aprobada' : 'rechazada'],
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
        ]);

        try {
            $venta = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $request, $autorizacion) {
                $estadoAntes = \App\Models\Venta::whereKey($id)->value('status');
                $venta = $this->aprobaciones->rechazarVenta((int) $id, trim($request->motivo), auth()->id());
                $this->registrarDecision($autorizacion, 'aprobacion.venta', 'venta', (int) $venta->id, $estadoAntes, $venta->status, trim($request->motivo));

                return $venta;
            });

            return back()->with('success', 'Factura #'.$venta->id.' rechazada. Quedó registrada como anulada con el motivo.');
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

        try {
            $factura = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $autorizacion) {
                $estadoAntes = \App\Models\FacturaCompra::whereKey($id)->value('estado');
                $factura = $this->aprobaciones->aprobarCompra((int) $id, auth()->id());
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
