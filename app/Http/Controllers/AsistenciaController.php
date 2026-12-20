<?php

namespace App\Http\Controllers;

use App\Models\Asistencia;
use App\Models\Ausencia;
use App\Models\Empleado;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Control de Asistencia HRMS: registro de entrada y salida contra el turno
 * vigente del colaborador, cálculo automático de minutos de tardanza (fuera de
 * tolerancia) y horas extra sobre la jornada estándar.
 */
class AsistenciaController extends Controller
{
    /** Roles que registran la asistencia de otros colaboradores (S4). */
    protected const ROLES_MARCAN_A_OTROS = ['alvaro', 'admin', 'recepcion'];

    // Mostrar la lista de empleados para marcar asistencia del día (+ resumen del mes)
    public function index(Request $request)
    {
        $hoy = $request->filled('fecha')
            ? Carbon::parse($request->fecha)->toDateString()
            : Carbon::today()->toDateString();

        // Empleados activos con su expediente y turno vigente
        $empleados = Empleado::with(['usuario', 'asignacionesTurno.turno'])
            ->whereHas('usuario', fn ($q) => $q->where('is_active', true))
            ->whereIn('estado_laboral', ['activo', 'vacaciones', 'licencia'])
            ->orderBy('codigo_empleado')
            ->get()
            ->map(function ($empleado) use ($hoy) {
                $empleado->asistencia_hoy = Asistencia::where('user_id', $empleado->user_id)->where('date', $hoy)->first();
                $empleado->turno_actual = $empleado->turnoVigente();

                return $empleado;
            });

        // Resumen mensual por colaborador
        $inicioMes = Carbon::parse($hoy)->startOfMonth()->toDateString();
        $finMes = Carbon::parse($hoy)->endOfMonth()->toDateString();

        $resumenMes = collect();
        foreach ($empleados as $empleado) {
            $asistenciasMes = Asistencia::where('user_id', $empleado->user_id)
                ->whereBetween('date', [$inicioMes, $finMes])
                ->get();

            $resumenMes->push([
                'empleado' => $empleado,
                'dias' => $asistenciasMes->count(),
                'tardanzas' => $asistenciasMes->where('minutos_tardanza', '>', 0)->count(),
                'minutos_tardanza' => (int) $asistenciasMes->sum('minutos_tardanza'),
                'horas_extras' => round((float) $asistenciasMes->sum('horas_extras'), 2),
                'ausencias' => Ausencia::where('employee_id', $empleado->id)
                    ->where('estado', 'aprobada')
                    ->whereDate('fecha_inicio', '<=', $finMes)
                    ->whereDate('fecha_fin', '>=', $inicioMes)
                    ->sum('dias'),
            ]);
        }

        return view('attendances.index', compact('empleados', 'hoy', 'resumenMes'));
    }

    // Registrar (o actualizar) la ENTRADA del día con cálculo de tardanza
    public function store(Request $request)
    {
        $request->validate([
            'time_in' => 'required|date_format:H:i',
            'aseo' => 'boolean',
            'uniforme' => 'boolean',
        ]);

        // S4 (SEG-04): quién puede marcar a quién. Los roles de la lista marcan a
        // cualquier colaborador ACTIVO; el resto solo la propia (se ignora el
        // user_id del formulario y se toma el del usuario autenticado).
        $actor = auth()->user();
        $destinoId = $this->resolverDestino($request, $actor);
        if ($destinoId instanceof JsonResponse) {
            return $destinoId;
        }

        $hoy = Carbon::today()->toDateString();
        $empleado = Empleado::where('user_id', $destinoId)->first();
        $turno = $empleado?->turnoVigente();

        $asistencia = Asistencia::updateOrCreate(
            ['user_id' => $destinoId, 'date' => $hoy],
            [
                'registrado_por' => $actor->id,
                'time_in' => $request->time_in,
                'shift_id' => $turno?->id,
                'aseo' => $request->boolean('aseo', true),
                'uniforme' => $request->boolean('uniforme', true),
            ],
        );

        // Tardanza: minutos de exceso sobre (hora_entrada + tolerancia)
        $tardanza = 0;
        if ($turno) {
            $limite = Carbon::parse($hoy.' '.$turno->hora_entrada)->addMinutes($turno->tolerancia_minutos);
            $entrada = Carbon::parse($hoy.' '.$request->time_in);
            $tardanza = $entrada->gt($limite) ? $entrada->diffInMinutes($limite) : 0;
        }

        $asistencia->update([
            'minutos_tardanza' => $tardanza,
            'estado' => $tardanza > 0 ? 'tardanza' : 'asistio',
        ]);

        $this->recalcularHoras($asistencia->refresh());

        return response()->json([
            'message' => $tardanza > 0
                ? "Asistencia registrada con {$tardanza} minutos de tardanza."
                : 'Asistencia registrada con éxito (puntual).',
            'tardanza' => $tardanza,
            'estado' => $asistencia->estado,
        ]);
    }

    // Registrar la SALIDA del día y calcular horas trabajadas / extras
    public function salida(Request $request)
    {
        // Se responde 422 JSON de forma explícita: fuera de /api y /panel/api el manejador de
        // excepciones no renderiza JSON y $request->validate() redirigiría (302) al fetch() de la vista.
        $validador = Validator::make($request->all(), ['time_out' => 'required|date_format:H:i']);
        if ($validador->fails()) {
            return response()->json([
                'message' => $validador->errors()->first(),
                'errors' => $validador->errors(),
            ], 422);
        }

        // Misma regla de actor que store() (S4 / SEG-04 / SEG-06).
        $destinoId = $this->resolverDestino($request, auth()->user());
        if ($destinoId instanceof JsonResponse) {
            return $destinoId;
        }

        $hoy = Carbon::today()->toDateString();

        $asistencia = Asistencia::where('user_id', $destinoId)->where('date', $hoy)->first();
        if (! $asistencia) {
            return response()->json(['message' => 'El colaborador no tiene entrada registrada hoy.'], 422);
        }

        // La salida debe ser posterior a la entrada del día (cruce de medianoche no soportado:
        // salón diurno). Si no lo es, 422 y no se guarda ni se recalcula nada.
        if ($asistencia->time_in
            && Carbon::parse($hoy.' '.$request->time_out)->lte(Carbon::parse($hoy.' '.$asistencia->time_in))) {
            $mensaje = 'La hora de salida debe ser posterior a la hora de entrada ('.substr((string) $asistencia->time_in, 0, 5).').';

            return response()->json([
                'message' => $mensaje,
                'errors' => ['time_out' => [$mensaje]],
            ], 422);
        }

        $asistencia->time_out = $request->time_out;
        // time_out se persiste dentro de recalcularHoras() (update() guarda también los atributos sucios).
        $this->recalcularHoras($asistencia);

        return response()->json([
            'message' => 'Salida registrada: '.$asistencia->horas_trabajadas.' h trabajadas'
                .($asistencia->horas_extras > 0 ? " (+{$asistencia->horas_extras} h extra)" : '').'.',
            'horas_trabajadas' => $asistencia->horas_trabajadas,
            'horas_extras' => $asistencia->horas_extras,
        ]);
    }

    /**
     * S4 (SEG-04): quién puede marcar a quién. Los roles de ROLES_MARCAN_A_OTROS marcan a
     * cualquier colaborador ACTIVO (el user_id debe existir); el resto solo la propia (se
     * ignora el user_id recibido). Devuelve el id destino o la respuesta 422.
     */
    private function resolverDestino(Request $request, Usuario $actor): int|JsonResponse
    {
        if (! in_array($actor->role, self::ROLES_MARCAN_A_OTROS, true)) {
            return $actor->id;
        }

        $destino = Usuario::find((int) $request->input('user_id'));
        if (! $destino || ! $destino->is_active) {
            return response()->json([
                'message' => 'El colaborador no existe o está inactivo.',
                'errors' => ['user_id' => ['El colaborador no existe o está inactivo.']],
            ], 422);
        }

        return $destino->id;
    }

    /**
     * Recalcula horas trabajadas y extras a partir de entrada/salida.
     * Horas extra = excedente sobre la jornada estándar (config salon.nomina).
     */
    protected function recalcularHoras(Asistencia $asistencia): void
    {
        if (! $asistencia->time_in || ! $asistencia->time_out) {
            return;
        }

        $fecha = Carbon::parse($asistencia->date)->toDateString();
        $entrada = Carbon::parse($fecha.' '.$asistencia->time_in);
        $salida = Carbon::parse($fecha.' '.$asistencia->time_out);

        if ($salida->lte($entrada)) {
            return; // salida inválida (cruce de medianoche no soportado: salón diurno)
        }

        $minutos = $entrada->diffInMinutes($salida);
        $horas = round($minutos / 60, 2);
        $jornada = (float) config('salon.nomina.jornada_horas_diarias', 8);

        $asistencia->update([
            'horas_trabajadas' => $horas,
            'horas_extras' => round(max(0, $horas - $jornada), 2),
        ]);
    }
}
