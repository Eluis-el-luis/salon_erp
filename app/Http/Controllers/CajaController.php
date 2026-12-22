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

    /** Tope de un monto contado (las columnas son decimal(15,2)). */
    private const MONTO_MAXIMO = 999999999;

    public static function mensajeCajaYaAbierta(int $sesionId): string
    {
        return 'Ya tienes una caja abierta'.($sesionId > 0 ? ' (turno #'.$sesionId.')' : '').'. Ciérrala antes de abrir otra.';
    }

    /** ¿El conteo enviado cambia el primer conteo congelado de la sesión? Sin conteo previo, no. */
    protected function difiereDelConteo(SesionCaja $sesion, float $nio, float $usd): bool
    {
        if ($sesion->conteo_inicial === null) {
            return false;
        }

        return (int) round((float) $sesion->conteo_inicial * 100) !== (int) round($nio * 100)
            || (int) round((float) $sesion->conteo_inicial_usd * 100) !== (int) round($usd * 100);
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
            }
            // Caja ordinaria: el conteo es ciego (CAJ-01). La pantalla no muestra el esperado ni sus componentes; el
            // desglose queda en la bitácora del cierre y en el historial.
        }

        // Extraemos las últimas 10 cajas cerradas para la bitácora de auditoría
        $historial = SesionCaja::with('usuario')
                                ->where('estado', 'cerrada')
                                ->orderBy('fecha_cierre', 'desc')
                                ->take(10)
                                ->get();

        $prospectiva = $sesion && \App\Services\CashRefundFunds::marked($sesion);
        // CAJ-03: cuántas ventas de esta caja esperan aprobación (su efectivo está en el cajón; se cuenta con el resto).
        $retenidas = $sesion && ! $prospectiva
            ? Venta::where('sesion_caja_id', $sesion->id)->where('status', Venta::ESTADO_PENDIENTE_APROBACION)->count()
            : 0;

        // Desglose del cierre recién hecho (solo de quien cerró): se muestra después del conteo, nunca antes.
        $cierreReciente = session('desglose_sesion_id')
            ? SesionCaja::whereKey(session('desglose_sesion_id'))->where('user_id', auth()->id())->where('estado', 'cerrada')->whereNotNull('desglose_cierre')->first()
            : null;

        return view('cash.index', compact(
            'sesion', 'ventasEfectivo', 'historial',
            'puedeGestionarMontos', 'prospectiva', 'retenidas', 'cierreReciente'
        ));
    }

    // Abrir Turno (requiere doble confirmación con PIN propio o de supervisor)
    public function open(Request $request)
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Open);
        if (app(\App\Services\CashDemoBoundary::class)->active() && (int) $request->input('cash_refund_version') !== 1) {
            \App\Services\CashDemoBoundary::rejectLegacy();
        }
        // Decisión 6: todos cuentan al abrir, en córdobas y en dólares (la rama prospectiva conserva su propio flujo).
        $conteo = $request->exists('cash_refund_version') ? 'nullable' : 'required';
        $request->validate([
            'monto_apertura' => [$conteo, 'numeric', 'min:0', 'max:'.self::MONTO_MAXIMO],
            'monto_apertura_usd' => [$conteo, 'numeric', 'min:0', 'max:'.self::MONTO_MAXIMO],
            'motivo' => 'nullable|string|max:500',
        ], [
            'monto_apertura.required' => 'Cuenta los córdobas de la caja e ingresa el total (0 si no hay).',
            'monto_apertura_usd.required' => 'Cuenta los dólares de la caja e ingresa el total (0 si no hay).',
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
            // La caja es un recurso físico compartido: quien abre recibe el último cierre que nadie haya recibido y lo
            // cuenta sin verlo. Si no coincide, exige motivo, va al ARQ-AP-* y el responsable es quien entregó la caja.
            $arqueo = app(\App\Services\ArqueoCajaService::class);
            $origen = $arqueo->cierrePorHeredar();
            $usdOrigen = $origen ? $arqueo->saldoUsd($origen) : null;
            $heredadoNio = $origen ? round((float) $origen->monto_fisico, 2) : 0.0;
            $heredadoUsd = $usdOrigen ? round((float) $usdOrigen->saldo_actual, 2) : 0.0;
            $contadoNio = round((float) $request->monto_apertura, 2);
            $contadoUsd = round((float) $request->monto_apertura_usd, 2);
            $diferenciaNio = round($contadoNio - $heredadoNio, 2);
            $diferenciaUsd = round($contadoUsd - $heredadoUsd, 2);

            $motivo = trim((string) $request->input('motivo'));
            $minimo = (int) config('bitacora.motivo_minimo', 5);
            if (($diferenciaNio != 0 || $diferenciaUsd != 0) && mb_strlen($motivo) < $minimo) {
                DB::rollBack();

                // No se revela lo heredado: el conteo de apertura también es ciego.
                return back()->withInput()->withErrors([
                    'motivo' => 'El conteo no coincide con el cierre que recibes'
                        .($origen ? ' (turno #'.$origen->id.')' : ' (no hay un cierre por recibir: la caja debería estar vacía)')
                        .'. Vuelve a contar; si tu conteo es correcto, indica el motivo (mínimo '.$minimo.' caracteres).',
                ]);
            }

            $sesionNueva = SesionCaja::create([
                'user_id' => auth()->id(),
                'monto_apertura' => $contadoNio,
                'monto_apertura_usd' => $contadoUsd,
                'hereda_de_sesion_id' => $origen?->id,
                'monto_apertura_heredado' => $heredadoNio,
                'monto_apertura_usd_heredado' => $heredadoUsd,
                'costo_promedio_usd_heredado' => $usdOrigen ? (float) $usdOrigen->costo_promedio_ponderado : null,
                'diferencia_apertura' => $diferenciaNio,
                'diferencia_apertura_usd' => $diferenciaUsd,
                'estado' => 'abierta',
                'fecha_apertura' => Carbon::now(),
            ]);

            $ajusteUsd = $arqueo->recibirUsd($origen, $usdOrigen, $sesionNueva, $contadoUsd);
            $asiento = app(ContabilidadService::class)->contabilizarArqueoApertura($sesionNueva, $diferenciaNio, $ajusteUsd, $origen?->user_id);

            app(BitacoraService::class)->registrar('caja.abrir', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'sesion_caja',
                'documento_id' => $sesionNueva->id,
                'motivo' => $motivo !== '' ? $motivo : null,
                'despues' => [
                    'monto_apertura' => $contadoNio,
                    'monto_apertura_usd' => $contadoUsd,
                    'origen_monto' => 'contado',
                    'hereda_de_sesion_id' => $origen?->id,
                    'heredado' => $heredadoNio,
                    'heredado_usd' => $heredadoUsd,
                    'diferencia' => $diferenciaNio,
                    'diferencia_usd' => $diferenciaUsd,
                    'ajuste_usd_nio' => $ajusteUsd,
                    'asiento' => $asiento?->numero_asiento,
                    // Decisión 6: de una diferencia al abrir responde quien entregó la caja, no quien la abre.
                    'responsable_diferencia_id' => ($diferenciaNio != 0 || $diferenciaUsd != 0) ? $origen?->user_id : null,
                ],
            ]);

            DB::commit();

            return back()->with('success', 'Caja abierta con éxito. Fondo inicial: C$ '.number_format($contadoNio, 2)
                .($contadoUsd > 0 ? ' y US$ '.number_format($contadoUsd, 2) : '')
                .($asiento ? '. La diferencia con el cierre recibido quedó en '.$asiento->numero_asiento.'.' : '.'));
        } catch (\App\Exceptions\ContabilidadException $e) {
            DB::rollBack();

            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            if (str_contains($e->getMessage(), 'cash_sessions_una_abierta_por_usuario')) {
                $abierta = SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->value('id');

                return back()->withErrors(['error' => self::mensajeCajaYaAbierta((int) $abierta)]);
            }
            if (str_contains($e->getMessage(), 'cash_sessions_hereda_de_sesion_id_unique')) {
                return back()->withInput()->withErrors(['error' => 'Otro turno acaba de recibir ese cierre de caja. Vuelve a abrir para recibir el que corresponde.']);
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
        $previa = SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->first();
        $prospectiva = $previa && \App\Services\CashRefundFunds::marked($previa);

        // CAJ-01/09/15: conteo ciego y obligatorio para todos los roles (también Álvaro), en córdobas y en dólares.
        $conteo = $prospectiva ? 'nullable' : 'required';
        $request->validate([
            'monto_fisico' => [$conteo, 'numeric', 'min:0', 'max:'.self::MONTO_MAXIMO],
            'monto_fisico_usd' => [$conteo, 'numeric', 'min:0', 'max:'.self::MONTO_MAXIMO],
            // Obligatorio solo si el conteo difiere del esperado (se comprueba al calcular la diferencia).
            'motivo' => 'nullable|string|max:500',
            'motivo_reconteo' => 'nullable|string|max:500',
        ], [
            'monto_fisico.required' => 'Cuenta los córdobas de la caja e ingresa el total (0 si no hay).',
            'monto_fisico_usd.required' => 'Cuenta los dólares de la caja e ingresa el total (0 si no hay).',
        ]);
        $contadoNio = round((float) $request->input('monto_fisico'), 2);
        $contadoUsd = round((float) $request->input('monto_fisico_usd'), 2);

        // DOBLE CONFIRMACIÓN: cerrar arqueo exige PIN propio o de un autorizador
        $autorizacion = $this->autorizarAccion($request, 'caja.cerrar', ['documento_tipo' => 'sesion_caja']);

        // Conteo congelado: el primer conteo con diferencia queda guardado. Cambiarlo (error de tecleo) es un reconteo,
        // con PIN de un autorizador distinto de quien cierra (salvo Álvaro) y motivo; se guardan ambas cifras.
        $reconteo = null;
        if ($previa && ! $prospectiva && $this->difiereDelConteo($previa, $contadoNio, $contadoUsd)) {
            $minimo = (int) config('bitacora.motivo_minimo', 5);
            if (mb_strlen(trim((string) $request->input('motivo_reconteo'))) < $minimo) {
                return back()->withInput()->withErrors([
                    'motivo_reconteo' => 'Tu primer conteo quedó registrado (C$ '.number_format((float) $previa->conteo_inicial, 2)
                        .' y US$ '.number_format((float) $previa->conteo_inicial_usd, 2).'). Para cambiarlo pide un reconteo: '
                        .'el PIN de un autorizador distinto de ti y el motivo (mínimo '.$minimo.' caracteres).',
                ]);
            }
            $reconteo = $this->autorizarAccion($request, 'caja.reconteo', ['documento_tipo' => 'sesion_caja', 'documento_id' => $previa->id]);
        }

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

            // MANDAMIENTO: El esperado SIEMPRE lo calcula el backend, con el mismo cálculo que valida las salidas de
            // fondos (EfectivoTurnoService): cobros, vueltos, depósitos, transferencias, mesa de cambio y movimientos.
            $posicion = app(\App\Services\EfectivoTurnoService::class)->posicion($sesion);
            $montoTeorico = $posicion['nio'];
            $teoricoUsd = $posicion['usd'];
            $conteoInicial = $sesion->conteo_inicial === null ? null : [(float) $sesion->conteo_inicial, (float) $sesion->conteo_inicial_usd];

            if ($conteoInicial === null) {
                $sesion->update(['conteo_inicial' => $contadoNio, 'conteo_inicial_usd' => $contadoUsd, 'conteo_inicial_at' => Carbon::now()]);
            } elseif (! $reconteo && $this->difiereDelConteo($sesion, $contadoNio, $contadoUsd)) {
                DB::rollBack(); // otro cierre congeló un conteo distinto mientras tanto

                return back()->withInput()->withErrors(['motivo_reconteo' => 'El conteo de esta caja ya quedó registrado con otra cifra. Recarga la pantalla.']);
            }

            // CAJ-03: el efectivo de ventas retenidas está en el cajón pero no en el esperado; va en su propia línea.
            $retenido = app(\App\Services\EfectivoTurnoService::class)->retenido($sesion);
            $diferencia = round($contadoNio - $montoTeorico - $retenido['nio'], 2);
            $diferenciaUsd = round($contadoUsd - $teoricoUsd - $retenido['usd'], 2);

            // Un cierre con diferencia (faltante o sobrante, en cualquier moneda) exige el motivo. El primer conteo
            // queda congelado aunque falte el motivo; un reconteo sin motivo no guarda nada (puede repetirse).
            $motivo = trim((string) $request->input('motivo'));
            $minimo = (int) config('bitacora.motivo_minimo', 5);
            if (($diferencia != 0 || $diferenciaUsd != 0) && mb_strlen($motivo) < $minimo) {
                $reconteo ? DB::rollBack() : DB::commit();

                return back()->withInput()->withErrors([
                    'motivo' => 'El conteo difiere del esperado (C$ '.number_format($diferencia, 2)
                        .($diferenciaUsd != 0 ? '; US$ '.number_format($diferenciaUsd, 2) : '')
                        .'). Indique el motivo de la diferencia (mínimo '.$minimo.' caracteres).',
                ]);
            }

            $arqueo = app(\App\Services\ArqueoCajaService::class);
            // Los dólares retenidos siguen en el cajón y pasan al turno siguiente con el resto: entran al saldo físico
            // de la caja a la tasa con que se cobraron (sin asiento: la venta aún no es ingreso). Si la venta se aprueba
            // después, no se vuelven a ingresar; si se rechaza, salen de la caja que se elija para devolverlos.
            $arqueo->llevarUsdRetenido($sesion, $retenido['usd'], $retenido['usd_valor_nio']);
            $usd = $diferenciaUsd != 0
                ? $arqueo->ajustarUsdAlConteo($sesion, $diferenciaUsd)
                : ['ajuste_nio' => 0.0, 'costo' => (float) ($arqueo->saldoUsd($sesion)?->costo_promedio_ponderado ?? 0)];

            // Desglose por moneda para el historial: se calcula ya contado (el conteo es ciego hasta aquí).
            $desgloseCierre = app(\App\Services\EfectivoTurnoService::class)->desgloseCierre($sesion, $posicion, $retenido, $contadoNio, $contadoUsd);

            $sesion->update([
                'desglose_cierre' => $desgloseCierre,
                'fecha_cierre' => Carbon::now(),
                'monto_teorico' => $montoTeorico,
                'monto_fisico' => $contadoNio,
                'diferencia' => $diferencia,
                'monto_teorico_usd' => $teoricoUsd,
                'monto_fisico_usd' => $contadoUsd,
                'diferencia_usd' => $diferenciaUsd,
                'monto_retenido' => $retenido['nio'],
                'monto_retenido_usd' => $retenido['usd'],
                'costo_promedio_usd_cierre' => $contadoUsd > 0 ? $usd['costo'] : null,
                'reconteo_autorizado_por' => $reconteo?->paraBitacora()['autorizado_por'],
                'estado' => 'cerrada',
            ]);

            // Disparamos la contabilidad automática (el arqueo valida su propio cuadre)
            $asiento = (new ContabilidadService)->contabilizarArqueo($sesion, $usd['ajuste_nio']);

            if ($reconteo) {
                app(BitacoraService::class)->registrar('caja.reconteo', $reconteo->paraBitacora() + [
                    'documento_tipo' => 'sesion_caja',
                    'documento_id' => $sesion->id,
                    'motivo' => trim((string) $request->input('motivo_reconteo')),
                    'antes' => ['conteo' => $conteoInicial[0], 'conteo_usd' => $conteoInicial[1]],
                    'despues' => ['conteo' => $contadoNio, 'conteo_usd' => $contadoUsd],
                ]);
            }

            app(BitacoraService::class)->registrar('caja.cerrar', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'sesion_caja',
                'documento_id' => $sesion->id,
                'motivo' => $motivo !== '' ? $motivo : null,
                'antes' => ['estado' => 'abierta', 'monto_apertura' => round((float) $sesion->monto_apertura, 2), 'monto_apertura_usd' => round((float) $sesion->monto_apertura_usd, 2)],
                'despues' => [
                    'estado' => 'cerrada',
                    'calculo_version' => $posicion['version'],
                    'monto_teorico' => $montoTeorico,
                    'monto_fisico' => $contadoNio,
                    'diferencia' => $diferencia,
                    'monto_teorico_usd' => $teoricoUsd,
                    'monto_fisico_usd' => $contadoUsd,
                    'diferencia_usd' => $diferenciaUsd,
                    'retenido' => $retenido['nio'],
                    'retenido_usd' => $retenido['usd'],
                    'ventas_retenidas' => $retenido['ventas'],
                    'ajuste_usd_nio' => $usd['ajuste_nio'],
                    'desglose' => $posicion['desglose'],
                    'reconteo' => $reconteo !== null,
                    'asiento' => $asiento?->numero_asiento,
                ],
            ]);

            DB::commit();

            return back()->with('desglose_sesion_id', $sesion->id)->with('success', 'Arqueo realizado. Turno cerrado. Diferencia: C$ '.number_format($diferencia, 2)
                .($diferenciaUsd != 0 ? ' y US$ '.number_format($diferenciaUsd, 2) : '')
                .($retenido['ventas'] !== [] ? '. Efectivo de ventas por aprobar (pasa al turno siguiente): C$ '.number_format($retenido['nio'], 2)
                    .($retenido['usd'] != 0 ? ' y US$ '.number_format($retenido['usd'], 2) : '') : ''));
        } catch (\App\Exceptions\ContabilidadException $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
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
