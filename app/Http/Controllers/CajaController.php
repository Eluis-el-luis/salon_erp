<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SesionCaja;
use App\Models\Venta;
use App\Services\BitacoraService;
use App\Services\ContabilidadService;
use App\Traits\AutorizaPinSupervisor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class CajaController extends Controller
{
    use AutorizaPinSupervisor;

    /**
     * MANDAMIENTO: Solo el Administrador y el Contador gestionan los montos
     * de apertura y cierre de forma manual. El resto se calcula automáticamente.
     */
    protected function puedeGestionarMontos(): bool
    {
        return in_array(auth()->user()->role, ['admin', 'contador']);
    }

    public static function mensajeCajaYaAbierta(int $sesionId): string
    {
        return 'Ya tienes una caja abierta'.($sesionId > 0 ? ' (turno #'.$sesionId.')' : '').'. Ciérrala antes de abrir otra.';
    }

    // Mostrar la pantalla de Caja
    public function index()
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Position);
        $puedeGestionarMontos = $this->puedeGestionarMontos();

        // Cargamos la sesión actual incluyendo los datos del usuario responsable
        $sesion = SesionCaja::with('usuario')
                              ->where('user_id', auth()->id())
                              ->where('estado', 'abierta')
                              ->first();

        $ventasEfectivo = 0;
        if ($sesion) {
            if (\App\Services\CashRefundFunds::marked($sesion)) {
                $ventasEfectivo = DB::transaction(function () use ($sesion) {
                    $funds = app(\App\Services\CashRefundFunds::class);
                    $locked = $funds->lock((int) $sesion->id, [auth()->id()]);
                    return ($funds->position($locked)['cents'] - \App\Support\CashRefundMath::cents($locked->getRawOriginal('monto_apertura'))) / 100; // Display boundary only.
                });
            } else {
                // Libro histórico: efectivo NIO neto del cajero durante este turno.
                $ventasEfectivo = Venta::efectivoNioNeto(
                    Venta::where('status', Venta::ESTADO_PAGADA)
                        ->where('cashier_id', auth()->id())
                        ->where('created_at', '>=', $sesion->fecha_apertura)
                );
            }
        }

        // Monto automático de apertura: el cierre de la última sesión de CUALQUIER usuario.
        // La caja es un recurso físico compartido; el fondo inicial debe ser el último
        // arqueo cerrado por cualquier cajero, no por el usuario actual.
        // (Solo relevante para usuarios no privilegiados.)
        $autoApertura = 0;
        if (!$puedeGestionarMontos && !$sesion) {
            $ultimaCerrada = SesionCaja::ultimaCerradaTradicional();
            $autoApertura = $ultimaCerrada ? (float) $ultimaCerrada->monto_fisico : 0;
        }

        // Extraemos las últimas 10 cajas cerradas para la bitácora de auditoría
        $historial = SesionCaja::with('usuario')
                                ->where('estado', 'cerrada')
                                ->orderBy('fecha_cierre', 'desc')
                                ->take(10)
                                ->get();

        return view('cash.index', compact(
            'sesion', 'ventasEfectivo', 'historial',
            'puedeGestionarMontos', 'autoApertura'
        ));
    }

    // Abrir Turno (requiere doble confirmación con PIN propio o de supervisor)
    public function open(Request $request)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Open);
        if (app(\App\Services\CashDemoBoundary::class)->active() && (int) $request->input('cash_refund_version') !== 1) {
            \App\Services\CashDemoBoundary::rejectLegacy();
        }
        $privilegiado = $this->puedeGestionarMontos();

        $request->validate([
            // Solo el privilegiado envía el monto manual; los demás van oculto.
            'monto_apertura' => 'nullable|numeric|min:0',
        ]);

        // DOBLE CONFIRMACIÓN (D7): abrir caja exige SIEMPRE el PIN de un autorizador; también Álvaro teclea el suyo.
        $autorizacion = $this->autorizarAccion($request, 'caja.abrir', ['documento_tipo' => 'sesion_caja']);

        DB::beginTransaction();

        try {
            \App\Models\Usuario::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $openSessions = SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->lockForUpdate()->get();
            if ($openSessions->contains(fn ($s) => \App\Services\CashRefundFunds::marked($s))) throw new \App\Exceptions\ContabilidadException('Existe un fondo prospectivo abierto; no se abre un turno paralelo.');
            // Una sola caja abierta por usuario (doble clic o dos pestañas abrían dos sesiones). El índice único
            // `cash_sessions_una_abierta_por_usuario` lo garantiza también si dos peticiones llegan a la vez.
            if ($openSessions->isNotEmpty()) {
                throw new \App\Exceptions\ContabilidadException(self::mensajeCajaYaAbierta((int) $openSessions->first()->id));
            }
            if ($request->exists('cash_refund_version')) {
                $fund = app(\App\Services\CashRefundFunds::class)->open($request);
                app(BitacoraService::class)->registrar('caja.abrir', $autorizacion->paraBitacora() + [
                    'documento_tipo' => 'sesion_caja', 'documento_id' => $fund->id,
                    'despues' => ['fondo_prospectivo' => true],
                ]);
                DB::commit();
                return back()->with('success', 'Fondo sintético prospectivo abierto #'.$fund->id.'.');
            }
            if ($privilegiado) {
                $montoApertura = round((float) ($request->monto_apertura ?? 0), 2);
            } else {
                // Automático: se hereda el monto con el que se cerró la última sesión de CUALQUIER usuario.
                // La caja es un recurso físico compartido.
                $ultimaCerrada = SesionCaja::ultimaCerradaTradicional();
                $montoApertura = $ultimaCerrada ? round((float) $ultimaCerrada->monto_fisico, 2) : 0;
            }

            $sesionNueva = SesionCaja::create([
                'user_id' => auth()->id(),
                'monto_apertura' => $montoApertura,
                'estado' => 'abierta',
                'fecha_apertura' => Carbon::now(),
            ]);

            app(BitacoraService::class)->registrar('caja.abrir', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'sesion_caja',
                'documento_id' => $sesionNueva->id,
                'despues' => ['monto_apertura' => $montoApertura, 'origen_monto' => $privilegiado ? 'manual' : 'heredado'],
            ]);

            DB::commit();

            return back()->with('success', 'Caja abierta con éxito. Fondo inicial: C$ ' . number_format($montoApertura, 2));
        } catch (\App\Exceptions\ContabilidadException $e) {
            DB::rollBack();

            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            if (str_contains($e->getMessage(), 'cash_sessions_una_abierta_por_usuario')) {
                $abierta = SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id');

                return back()->withErrors(['error' => self::mensajeCajaYaAbierta((int) $abierta)]);
            }
            Log::error('Error al abrir turno de caja', [
                'exception' => $e->getMessage(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);

            return back()->withErrors(['error' => 'Error al abrir la caja. Contacte al administrador.']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al abrir turno de caja', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);
            return back()->withErrors(['error' => 'Error al abrir la caja. Contacte al administrador.']);
        }
    }

    // Cerrar Turno (Arqueo, con doble confirmación por PIN)
    public function close(Request $request)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Close);
        $privilegiado = $this->puedeGestionarMontos();

        $request->validate([
            // Solo el privilegiado envía el monto físico; los demás se auto-calculan.
            'monto_fisico' => 'nullable|numeric|min:0',
            // Obligatorio solo si el conteo difiere del teórico (se comprueba al calcular la diferencia).
            'motivo' => 'nullable|string|max:500',
        ]);

        // DOBLE CONFIRMACIÓN: cerrar arqueo exige PIN propio o de un autorizador
        $autorizacion = $this->autorizarAccion($request, 'caja.cerrar', ['documento_tipo' => 'sesion_caja']);

        DB::beginTransaction();

        try {
            (new \App\Services\InventarioService)->bloquearUsuarios([auth()->id()]);
            $sesion = SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->lockForUpdate()->firstOrFail();
            if (app(\App\Services\CashDemoBoundary::class)->active() && ! \App\Services\CashRefundFunds::marked($sesion)) {
                \App\Services\CashDemoBoundary::rejectLegacy();
            }
            if (\App\Services\CashRefundFunds::marked($sesion)) {
                $funds = app(\App\Services\CashRefundFunds::class);
                $sesion = $funds->lock((int) $sesion->id, [auth()->id()]);
                $cents = $funds->position($sesion)['cents'];
                $physical = $privilegiado ? \App\Support\CashRefundMath::cents($request->input('monto_fisico')) : $cents;
                \App\Services\CashRefundFunds::requireExactClose($cents, $physical);
                $sesion->update(['fecha_cierre' => now(), 'monto_teorico' => \App\Support\InventoryDecimal::text($cents), 'monto_fisico' => \App\Support\InventoryDecimal::text($physical), 'diferencia' => \App\Support\InventoryDecimal::text($physical - $cents), 'estado' => 'cerrada']);
                app(ContabilidadService::class)->contabilizarArqueo($sesion);

                // Fase D: la rama prospectiva también deja rastro (siempre cierre exacto: no hay diferencia ni motivo).
                $motivoProspectivo = trim((string) $request->input('motivo'));
                app(BitacoraService::class)->registrar('caja.cerrar', $autorizacion->paraBitacora() + [
                    'documento_tipo' => 'sesion_caja',
                    'documento_id' => $sesion->id,
                    'motivo' => $motivoProspectivo !== '' ? $motivoProspectivo : null,
                    'antes' => ['estado' => 'abierta', 'monto_apertura' => round((float) $sesion->monto_apertura, 2), 'fondo_prospectivo' => true],
                    'despues' => [
                        'estado' => 'cerrada',
                        'fondo_prospectivo' => true,
                        'monto_teorico' => \App\Support\InventoryDecimal::text($cents),
                        'monto_fisico' => \App\Support\InventoryDecimal::text($physical),
                        'diferencia' => \App\Support\InventoryDecimal::text($physical - $cents),
                    ],
                ]);

                DB::commit();
                return back()->with('success', 'Turno prospectivo cerrado usando su libro operativo una sola vez.');
            }

            // MANDAMIENTO: El monto teórico SIEMPRE lo calcula el backend.
            // PAGOS MIXTOS: se lee del libro de pagos (efectivo NIO neto de vuelto).
            $ventasEfectivoTurno = Venta::efectivoNioNeto(
                Venta::where('status', Venta::ESTADO_PAGADA)
                    ->where('cashier_id', auth()->id())
                    ->where('created_at', '>=', $sesion->fecha_apertura)
            );

            $montoTeorico = round((float) $sesion->monto_apertura + (float) $ventasEfectivoTurno, 2);

            if ($privilegiado) {
                // Admin/Contador registran el arqueo físico real (manual).
                $montoFisico = round((float) $request->monto_fisico, 2);
            } else {
                // Automático: se asume que el arqueo coincide con el teórico.
                $montoFisico = $montoTeorico;
            }

            $diferencia = round($montoFisico - $montoTeorico, 2);

            // Fase D: un cierre con diferencia (faltante o sobrante) exige el motivo. Nada se guardó aún.
            $motivo = trim((string) $request->input('motivo'));
            $minimo = (int) config('bitacora.motivo_minimo', 5);
            if ($diferencia != 0 && mb_strlen($motivo) < $minimo) {
                DB::rollBack();

                return back()->withInput()->withErrors([
                    'motivo' => 'El conteo difiere del teórico (C$ '.number_format($diferencia, 2).'). Indique el motivo de la diferencia (mínimo '.$minimo.' caracteres).',
                ]);
            }

            $sesion->update([
                'fecha_cierre' => Carbon::now(),
                'monto_teorico' => $montoTeorico,
                'monto_fisico' => $montoFisico,
                'diferencia' => $diferencia,
                'estado' => 'cerrada'
            ]);

            // Disparamos la contabilidad automática (el arqueo valida su propio cuadre)
            $contabilidad = new ContabilidadService();
            $contabilidad->contabilizarArqueo($sesion);

            app(BitacoraService::class)->registrar('caja.cerrar', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'sesion_caja',
                'documento_id' => $sesion->id,
                'motivo' => $diferencia != 0 ? $motivo : ($motivo !== '' ? $motivo : null),
                'antes' => ['estado' => 'abierta', 'monto_apertura' => round((float) $sesion->monto_apertura, 2)],
                'despues' => [
                    'estado' => 'cerrada',
                    'monto_teorico' => $montoTeorico,
                    'monto_fisico' => $montoFisico,
                    'diferencia' => $diferencia,
                    'asiento' => 'ARQ-'.str_pad($sesion->id, 5, '0', STR_PAD_LEFT),
                ],
            ]);

            DB::commit();

            return back()->with('success', 'Arqueo realizado. Turno cerrado. Diferencia: C$ ' . number_format($diferencia, 2));
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al cerrar arqueo de caja', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);
            return back()->withErrors(['error' => 'Error al realizar el arqueo. Contacte al administrador.']);
        }
    }
}
