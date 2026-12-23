<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Adelanto;
use App\Models\Usuario;
use App\Models\Cliente;
use Illuminate\Support\Facades\Validator;
use App\Exceptions\ContabilidadException;
use App\Services\BitacoraService;
use App\Services\ContabilidadService;
use App\Services\OrigenFondosService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdelantoController extends Controller
{
    public function index()
    {
        // Traemos todos los movimientos (Debe y Haber) con sus respectivos dueños
        $adelantos = Adelanto::with(['usuario', 'cliente'])->orderBy('date', 'desc')->get();

        // Movimientos que ya tienen su reversión: no se ofrecen para revertir otra vez.
        $revertidos = Adelanto::whereNotNull('reversa_de_id')->pluck('reversa_de_id')->map(fn ($v) => (int) $v)->all();

        // Listas para el formulario
        $empleados = Usuario::where('is_active', true)->orderBy('name', 'asc')->get();
        $clientes = Cliente::orderBy('name', 'asc')->get();
        
        return view('advances.index', compact('adelantos', 'empleados', 'clientes', 'revertidos'));
    }

    public function store(Request $request)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        $validator = Validator::make($request->all(), [
            'user_id' => 'nullable|exists:users,id',
            'client_id' => 'nullable|exists:clients,id',
            'type' => 'required|in:debe,haber',
            'date' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:255',
            // Fase 3: de dónde sale (debe) o adónde entra (haber) el dinero: una caja abierta (por defecto la propia) o
            // una cuenta bancaria en córdobas.
            'metodo_pago' => 'nullable|in:efectivo,banco',
            'sesion_caja_id' => 'nullable|integer|min:1',
            'cuenta_bancaria_id' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if (!$request->user_id && !$request->client_id) {
            return response()->json(['errors' => ['general' => 'Debes seleccionar un empleado o un cliente.']], 422);
        }

        $metodo = $request->input('metodo_pago') ?: 'efectivo';

        DB::beginTransaction();

        try {
            // 0. Origen (debe: salida, con fondos) o destino (haber: abono que entra) del dinero, bloqueado.
            $origenes = app(OrigenFondosService::class);
            $origen = $origenes->resolver($metodo, $request->filled('sesion_caja_id') ? (int) $request->sesion_caja_id : null,
                $request->filled('cuenta_bancaria_id') ? (int) $request->cuenta_bancaria_id : null, 'NIO', auth()->id());
            if ($request->type === 'debe') {
                $origenes->exigirFondos($origen, (float) $request->amount);
            }

            // 1. Guardar el movimiento (solo los campos del formulario: reversa_de_id no se recibe del cliente)
            $adelanto = Adelanto::create($request->only(['user_id', 'client_id', 'type', 'date', 'amount', 'description']));

            // 2. Disparar el motor contable, contra la cuenta contable de la caja o cuenta bancaria real
            $contabilidad = new ContabilidadService();
            $asientoId = $contabilidad->contabilizarAdelantoCXC($adelanto, $metodo, $origenes->cuentaContable($origen));
            $descripcionMov = 'Adelanto/CxC #'.$adelanto->id.': '.$adelanto->description;
            if ($adelanto->type === 'debe') {
                $origenes->registrarSalida($origen, (float) $adelanto->amount, 'adelanto', 'adelanto', (int) $adelanto->id, $asientoId, $descripcionMov, null, $adelanto->date);
            } else {
                $origenes->registrarEntrada($origen, (float) $adelanto->amount, 'abono_adelanto', 'adelanto', (int) $adelanto->id, $asientoId, $descripcionMov, $adelanto->date);
            }

            // 3. Bitácora (regla del 2026-12-22): una fila por movimiento, en la misma transacción; si falla, no queda
            // ni el movimiento ni su asiento. 'debe' es salida de fondos (adelanto o crédito); 'haber', ingreso por abono.
            // El asiento (CXC-<time()>) se enlaza por su origen, no por su número.
            app(BitacoraService::class)->registrarOperacion('adelanto.crear', 'adelanto', (int) $adelanto->id, $adelanto->amount, 'NIO', [
                'tipo' => $adelanto->type,
                'usuario_id' => $adelanto->user_id ? (int) $adelanto->user_id : null,
                'cliente_id' => $adelanto->client_id ? (int) $adelanto->client_id : null,
                'fecha' => (string) $adelanto->date,
                'descripcion' => $adelanto->description,
                'metodo_pago' => $metodo,
                'asiento_contable_id' => \App\Models\AsientoContable::where('modulo_origen', 'adelantos')->where('referencia_id', $adelanto->id)->value('id'),
                'origen' => $origen->paraBitacora(),
            ]);

            DB::commit();

            return response()->json(['message' => 'Movimiento registrado y contabilizado exitosamente']);

        } catch (ContabilidadException $e) {
            DB::rollBack();

            return response()->json(['errors' => ['general' => [$e->getMessage()]]], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error contable al registrar movimiento CxC', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);
            return response()->json(['errors' => ['general' => 'Error contable al registrar el movimiento. Contacte al administrador.']], 500);
        }
    }

    public function destroy(Request $request, $id)
    {
        \App\Services\CashDemoBoundary::rejectLegacy();
        // Revertir exige el motivo (queda en la bitácora). Se valida antes de tocar nada.
        // Respuesta JSON explícita: fuera de api/* el manejador de excepciones redirige en lugar de responder 422.
        $validator = Validator::make($request->all(), ['motivo' => 'required|string|min:5|max:500']);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $datos = $validator->validated();

        DB::beginTransaction();

        try {
            // El movimiento se bloquea: dos peticiones simultáneas se turnan y la segunda ve la reversión de la primera.
            $adelanto = Adelanto::whereKey($id)->lockForUpdate()->firstOrFail();

            // Una reversión no se revierte, y un movimiento se revierte una sola vez (también las reversiones
            // anteriores a la columna reversa_de_id, que solo se reconocen por su descripción).
            if ($adelanto->esReversion()) {
                DB::rollBack();

                return response()->json(['errors' => ['general' => ['Este movimiento ya es una reversión; no se puede revertir otra vez.']]], 422);
            }
            $yaRevertido = Adelanto::where('reversa_de_id', $adelanto->id)
                ->orWhere('description', 'like', Adelanto::PREFIJO_REVERSION.$adelanto->id.':%')
                ->exists();
            if ($yaRevertido) {
                DB::rollBack();

                return response()->json(['errors' => ['general' => ['Este movimiento ya fue revertido; no se puede revertir dos veces.']]], 422);
            }

            // 1. Determinar la naturaleza contraria para anular el efecto
            $tipoContrario = $adelanto->type == 'debe' ? 'haber' : 'debe';

            // 2. Crear el registro de reversión automático, vinculado al original (único por movimiento)
            $reversion = Adelanto::create([
                'user_id' => $adelanto->user_id,
                'client_id' => $adelanto->client_id,
                'date' => \Carbon\Carbon::now()->toDateString(), // Fecha en que se hace la anulación
                'amount' => $adelanto->amount,
                'type' => $tipoContrario,
                'description' => Adelanto::PREFIJO_REVERSION . $adelanto->id . ': ' . $adelanto->description,
                'reversa_de_id' => $adelanto->id,
            ]);

            // 3. Disparar el motor contable para que haga el asiento inverso, contra la misma cuenta de fondos del original
            // (fase 3), y devolver el dinero: un adelanto (debe) vuelve a su caja o cuenta; un abono (haber) sale de donde
            // entró, con fondos. Un movimiento anterior a la fase 3 no tiene rastro en caja ni banco: solo el asiento.
            $origenes = app(OrigenFondosService::class);
            $esSalida = $adelanto->type === 'debe';
            $cuentaFondos = $esSalida ? $origenes->cuentaContableDeSalida('adelanto', (int) $adelanto->id) : $origenes->cuentaContableDeEntrada('adelanto', (int) $adelanto->id);
            $contabilidad = new \App\Services\ContabilidadService();
            $asientoId = $contabilidad->contabilizarAdelantoCXC($reversion, 'efectivo', $cuentaFondos);
            $descripcionRev = 'Reversión del movimiento CxC #'.$adelanto->id;
            $devuelto = $esSalida
                ? $origenes->reintegrar('adelanto', (int) $adelanto->id, 'reverso_adelanto', $asientoId, $descripcionRev)
                : $origenes->revertirEntrada('adelanto', (int) $adelanto->id, 'reverso_adelanto', $asientoId, $descripcionRev);

            // 4. Bitácora, dentro de la misma transacción: si falla, no queda ni la reversión ni su asiento.
            app(BitacoraService::class)->registrar('adelanto.revertir', [
                'documento_tipo' => 'adelanto',
                'documento_id' => $adelanto->id,
                'motivo' => $datos['motivo'],
                'antes' => ['tipo' => $adelanto->type, 'monto' => (string) $adelanto->amount, 'usuario_id' => $adelanto->user_id, 'cliente_id' => $adelanto->client_id, 'fecha' => (string) $adelanto->date],
                'despues' => ['reversion_id' => $reversion->id, 'tipo' => $tipoContrario] + ($devuelto ? ['fondos' => $devuelto] : []),
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Se generó un movimiento de reversión automático para mantener el cuadre contable.'
            ]);

        } catch (ContabilidadException $e) {
            DB::rollBack();

            return response()->json(['errors' => ['general' => [$e->getMessage()]]], 422);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            Log::error('Error contable al revertir movimiento CxC', [
                'advance_id' => $id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'errors' => ['general' => 'Error contable al revertir el movimiento. Contacte al administrador.']
            ], 500);
        }
    }
}
