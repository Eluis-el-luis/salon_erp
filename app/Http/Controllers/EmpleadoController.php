<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\EsquemaComision;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\BitacoraService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class EmpleadoController extends Controller
{
    // Roles válidos del sistema (deben coincidir con el enum de users.role)
    protected const ROLES_VALIDOS = ['alvaro', 'admin', 'estilista', 'recepcion', 'contador'];

    // Tipos de contrato del expediente RRHH
    protected const TIPOS_CONTRATO = ['indefinido', 'plazo_fijo', 'obra_labor', 'servicios_profesionales'];

    // Mostrar la lista de empleados
    public function index()
    {
        // Traemos a los empleados junto con su esquema de comisión actual vigente y su expediente RRHH
        $empleados = Usuario::with(['esquemaActual', 'empleado'])->orderBy('name', 'asc')->get();

        return view('employees.index', compact('empleados'));
    }

    /**
     * Solo el propietario (rol 'alvaro') puede gestionar usuarios 'alvaro' o
     * asignar ese rol. Evita que un administrador escale privilegios (S2/SEG-01).
     */
    protected function actorEsPropietario(): bool
    {
        return auth()->user()?->role === 'alvaro';
    }

    protected function prohibidoSoloPropietario()
    {
        return response()->json([
            'error' => 'Solo el propietario puede gestionar usuarios con rol Álvaro (Propietario).',
        ], 403);
    }

    // Guardar un nuevo empleado
    public function store(Request $request)
    {
        if ($request->input('role') === 'alvaro' && ! $this->actorEsPropietario()) {
            return $this->prohibidoSoloPropietario();
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|string|in:'.implode(',', self::ROLES_VALIDOS),
            'salario_fijo' => 'nullable|numeric|min:0',
            'comision_servicio' => 'nullable|numeric|min:0|max:100',
            'comision_producto' => 'nullable|numeric|min:0|max:100',
            'phone' => 'nullable|string|max:30',
            'fecha_ingreso' => 'nullable|date|before_or_equal:today',
            'tipo_contrato' => 'nullable|string|in:'.implode(',', self::TIPOS_CONTRATO),
            'cargo' => 'nullable|string|max:120',
            'documento_identidad' => 'nullable|string|max:50',
            'nss' => 'nullable|string|max:50',
            'pin_seguridad' => 'nullable|string|min:4|max:6|regex:/^\d{4,6}$/',
        ], $this->mensajesValidacion(), $this->atributos());

        if ($validator->fails()) {
            return response()->json([
                'error' => 'Datos del colaborador inválidos.',
                'errors' => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $data = [
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => $request->role,
                'role_id' => $this->resolverRoleId($request->role),
                'salario_fijo' => $request->salario_fijo ?? 0,
                'comision_servicio' => $request->comision_servicio ?? 0,
                'comision_producto' => $request->comision_producto ?? 0,
                'phone' => $request->phone,
                'is_active' => true,
            ];

            // PIN de seguridad (se guarda hasheado)
            if ($request->filled('pin_seguridad')) {
                $data['pin_seguridad'] = Hash::make($request->pin_seguridad);
            }

            $usuario = Usuario::create($data);

            // HRMS: expediente Employee (ciclo de vida) separado del User (acceso)
            Empleado::crearParaUsuario($usuario, [
                'tipo_contrato' => $request->tipo_contrato ?? 'indefinido',
                'fecha_ingreso' => $request->fecha_ingreso ?? Carbon::today()->toDateString(),
                'cargo' => $request->cargo,
                'documento_identidad' => $request->documento_identidad,
                'nss' => $request->nss,
            ]);

            // Crear el Esquema de Comisión inicial si tiene comisión por servicio
            if ($request->comision_servicio > 0) {
                EsquemaComision::create([
                    'empleado_id' => $usuario->id,
                    'porcentaje_comision' => $request->comision_servicio,
                    'vigente_desde' => Carbon::today(),
                ]);
            }

            // Fase D: el alta queda en la bitácora. Nunca se guarda la contraseña ni el PIN, solo que se asignaron.
            app(BitacoraService::class)->registrar('usuario.crear', [
                'documento_tipo' => 'usuario',
                'documento_id' => $usuario->id,
                'motivo' => $request->input('motivo'),
                'antes' => null,
                'despues' => $this->camposRastreados($usuario) + ['pin_asignado' => $request->filled('pin_seguridad')],
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Empleado registrado exitosamente',
                'empleado_id' => $usuario->id,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->errorDetallado($e, 'No se pudo registrar el colaborador');
        }
    }

    // Actualizar datos o salario
    public function update(Request $request, $id)
    {
        try {
            $empleado = Usuario::with('esquemaActual')->find($id);

            if (! $empleado) {
                return response()->json([
                    'error' => 'Colaborador no encontrado.',
                    'detalle' => "No existe un usuario con ID {$id}.",
                ], 404);
            }

            // S2: ni editar a un 'alvaro' ni asignar ese rol sin ser propietario.
            if (! $this->actorEsPropietario()
                && ($empleado->role === 'alvaro' || $request->input('role') === 'alvaro')) {
                return $this->prohibidoSoloPropietario();
            }

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255|unique:users,email,'.$empleado->id,
                'role' => 'required|string|in:'.implode(',', self::ROLES_VALIDOS),
                'salario_fijo' => 'nullable|numeric|min:0',
                'comision_servicio' => 'nullable|numeric|min:0|max:100',
                'comision_producto' => 'nullable|numeric|min:0|max:100',
                'phone' => 'nullable|string|max:30',
                'password' => 'nullable|string|min:8',
                'fecha_ingreso' => 'nullable|date|before_or_equal:today',
                'tipo_contrato' => 'nullable|string|in:'.implode(',', self::TIPOS_CONTRATO),
                'cargo' => 'nullable|string|max:120',
                'documento_identidad' => 'nullable|string|max:50',
                'nss' => 'nullable|string|max:50',
                'pin_seguridad' => 'nullable|string|min:4|max:6|regex:/^\d{4,6}$/',
            ], $this->mensajesValidacion(), $this->atributos());

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Datos del colaborador inválidos.',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // Fase D: qué cambia exactamente (sin contraseña ni PIN, solo que se cambiaron) y, si toca rol, correo,
            // sueldo, comisiones, contraseña o PIN, el motivo es obligatorio. Se evalúa antes de abrir la transacción.
            $cambio = $this->cambiosDeUsuario($this->camposRastreados($empleado), $request);
            $motivo = trim((string) $request->input('motivo'));
            $minimo = (int) config('bitacora.motivo_minimo', 5);
            if ($cambio['sensible'] && mb_strlen($motivo) < $minimo) {
                return response()->json([
                    'error' => 'Un cambio de rol, correo, sueldo, comisiones, contraseña o PIN exige el motivo.',
                    'errors' => ['motivo' => ["Indique el motivo del cambio (mínimo {$minimo} caracteres)."]],
                ], 422);
            }

            DB::beginTransaction();

            // 1. Verificar si el porcentaje de comisión cambió
            $comisionActual = $empleado->esquemaActual ? $empleado->esquemaActual->porcentaje_comision : $empleado->comision_servicio;
            $nuevaComision = $request->comision_servicio;

            if (floatval($comisionActual) !== floatval($nuevaComision)) {
                // Cerrar el esquema actual (venció ayer)
                if ($empleado->esquemaActual) {
                    $empleado->esquemaActual->update([
                        'vigente_hasta' => Carbon::yesterday(),
                    ]);
                }

                // Crear el nuevo esquema (vigente desde hoy)
                EsquemaComision::create([
                    'empleado_id' => $empleado->id,
                    'porcentaje_comision' => $nuevaComision,
                    'vigente_desde' => Carbon::today(),
                ]);
            }

            // 2. Actualizar los demás datos del usuario
            // Campos explícitos: nunca todo el request (evita fijar is_active, role_id, etc.).
            $data = $request->only(['name', 'email', 'role', 'salario_fijo', 'comision_servicio', 'comision_producto', 'phone']);
            $data['role_id'] = $this->resolverRoleId($request->role);

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            // PIN de seguridad (se guarda hasheado, solo si se envía)
            if ($request->filled('pin_seguridad')) {
                $data['pin_seguridad'] = Hash::make($request->pin_seguridad);
            } else {
                // No sobrescribir el PIN si no se envía
                unset($data['pin_seguridad']);
            }

            $empleado->update($data);

            // HRMS: sincronizar el expediente Employee (salario base y lifecycle)
            $expediente = Empleado::firstOrCreate(
                ['user_id' => $empleado->id],
                ['codigo_empleado' => Empleado::siguienteCodigo($empleado->id)],
            );
            $expediente->update([
                'salario_base' => $request->salario_fijo ?? $expediente->salario_base,
                'tipo_contrato' => $request->tipo_contrato ?? $expediente->tipo_contrato,
                'fecha_ingreso' => $request->fecha_ingreso ?? $expediente->fecha_ingreso,
                'cargo' => $request->cargo,
                'documento_identidad' => $request->documento_identidad,
                'nss' => $request->nss,
            ]);

            if ($cambio['antes'] !== [] || $cambio['despues'] !== []) {
                app(BitacoraService::class)->registrar('usuario.editar', [
                    'documento_tipo' => 'usuario',
                    'documento_id' => $empleado->id,
                    'motivo' => $motivo !== '' ? $motivo : null,
                    'antes' => $cambio['antes'] + ['usuario' => $cambio['referencia']],
                    'despues' => $cambio['despues'],
                ]);
            }

            DB::commit();

            return response()->json(['message' => 'Datos del empleado actualizados correctamente']);
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->errorDetallado($e, 'No se pudo actualizar el colaborador');
        }
    }

    // Desactivar un empleado (En ERPs no se borran para no quebrar las facturas viejas)
    public function destroy(Request $request, $id)
    {
        try {
            $empleado = Usuario::find($id);

            if (! $empleado) {
                return response()->json([
                    'error' => 'Colaborador no encontrado.',
                    'detalle' => "No existe un usuario con ID {$id}.",
                ], 404);
            }

            if ($empleado->role === 'alvaro' && ! $this->actorEsPropietario()) {
                return $this->prohibidoSoloPropietario();
            }

            // Fase D: la baja de un usuario exige motivo y queda en la bitácora.
            $validator = Validator::make($request->all(), ['motivo' => 'required|string|min:5|max:255']);
            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Indique el motivo de la baja (mínimo 5 caracteres).',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::transaction(function () use ($empleado, $request) {
                $estabaActivo = (bool) $empleado->is_active;
                $empleado->update(['is_active' => false]);

                // HRMS: cierra el ciclo de vida del expediente (fecha de salida)
                $expediente = Empleado::where('user_id', $empleado->id)->first();
                $expediente?->update([
                    'estado_laboral' => 'retirado',
                    'fecha_salida' => Carbon::today()->toDateString(),
                ]);

                // Repetir la baja de un usuario ya inactivo no cambia nada: no se duplica el rastro.
                if ($estabaActivo) {
                    app(BitacoraService::class)->registrar('usuario.baja', [
                        'documento_tipo' => 'usuario',
                        'documento_id' => $empleado->id,
                        'motivo' => $request->input('motivo'),
                        'antes' => ['usuario' => $empleado->name, 'role' => $empleado->role, 'is_active' => true],
                        'despues' => ['is_active' => false],
                    ]);
                }
            });

            return response()->json(['message' => 'Empleado dado de baja del sistema']);
        } catch (\Throwable $e) {
            return $this->errorDetallado($e, 'No se pudo dar de baja al colaborador');
        }
    }

    /** Campos del usuario que se rastrean en la bitácora (nunca contraseña ni PIN). */
    protected function camposRastreados(Usuario $usuario): array
    {
        return [
            'name' => (string) $usuario->name,
            'email' => (string) $usuario->email,
            'role' => (string) $usuario->role,
            'phone' => (string) $usuario->phone,
            'salario_fijo' => round((float) $usuario->salario_fijo, 2),
            'comision_servicio' => round((float) $usuario->comision_servicio, 2),
            'comision_producto' => round((float) $usuario->comision_producto, 2),
        ];
    }

    /**
     * Compara los campos rastreados con la petición. Devuelve solo lo que cambia, los indicadores
     * `password_cambiada` / `pin_cambiado` (sin valores) y si el cambio es sensible (exige motivo).
     *
     * @return array{antes: array, despues: array, sensible: bool, referencia: string}
     */
    protected function cambiosDeUsuario(array $actual, Request $request): array
    {
        $numericos = ['salario_fijo', 'comision_servicio', 'comision_producto'];
        $antes = [];
        $despues = [];

        foreach ($actual as $campo => $valor) {
            if (! $request->has($campo)) {
                continue;
            }
            if (in_array($campo, $numericos, true)) {
                $nuevo = round((float) $request->input($campo), 2);
                $igual = (float) $valor === $nuevo;
            } else {
                $nuevo = (string) $request->input($campo);
                $igual = (string) $valor === $nuevo;
            }
            if (! $igual) {
                $antes[$campo] = $valor;
                $despues[$campo] = $nuevo;
            }
        }
        if ($request->filled('password')) {
            $despues['password_cambiada'] = true;
        }
        if ($request->filled('pin_seguridad')) {
            $despues['pin_cambiado'] = true;
        }

        $sensibles = ['role', 'email', 'salario_fijo', 'comision_servicio', 'comision_producto', 'password_cambiada', 'pin_cambiado'];

        return [
            'antes' => $antes,
            'despues' => $despues,
            'sensible' => array_intersect(array_keys($despues), $sensibles) !== [],
            'referencia' => $actual['name'],
        ];
    }

    /**
     * Mensajes de validación detallados y en español.
     */
    protected function mensajesValidacion(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'email' => 'El campo :attribute debe ser un correo electrónico válido.',
            'unique' => 'El :attribute ya está registrado en el sistema.',
            'numeric' => 'El campo :attribute debe ser un número.',
            'in' => 'El valor de :attribute no es válido. Roles permitidos: '.implode(', ', self::ROLES_VALIDOS).'.',
            'min' => [
                'string' => 'El campo :attribute debe tener al menos :min caracteres.',
                'numeric' => 'El campo :attribute debe ser como mínimo :min.',
            ],
            'max' => [
                'string' => 'El campo :attribute no debe superar :max caracteres.',
                'numeric' => 'El campo :attribute no debe ser mayor que :max.',
            ],
            'regex' => 'El :attribute debe tener entre 4 y 6 dígitos numéricos.',
        ];
    }

    /**
     * Nombres legibles de los campos para los mensajes.
     */
    protected function atributos(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo',
            'password' => 'contraseña',
            'role' => 'rol',
            'salario_fijo' => 'salario fijo',
            'comision_servicio' => 'comisión por servicios',
            'comision_producto' => 'comisión por productos',
            'phone' => 'teléfono',
            'fecha_ingreso' => 'fecha de ingreso',
            'tipo_contrato' => 'tipo de contrato',
            'cargo' => 'cargo',
            'documento_identidad' => 'documento de identidad',
            'nss' => 'número INSS',
            'pin_seguridad' => 'PIN de seguridad',
        ];
    }

    /**
     * Traduce el rol (string del sistema) al role_id válido de la tabla roles.
     * Crea el rol si no existe para evitar romper la FK role_id.
     */
    protected function resolverRoleId(string $role): int
    {
        $mapa = [
            'admin' => 'Administrador',
            'recepcion' => 'Recepción / Caja',
            'estilista' => 'Estilista',
            'contador' => 'Contador',
        ];

        $nombre = $mapa[$role] ?? ucfirst($role);

        return Rol::firstOrCreate(['name' => $nombre])->id;
    }

    /**
     * Respuesta de error detallada (con log) para dar indicios claros de la falla.
     */
    protected function errorDetallado(\Throwable $e, string $contexto, int $status = 500)
    {
        Log::error($contexto, [
            'exception' => $e->getMessage(),
            'tipo' => get_class($e),
            'trace' => $e->getTraceAsString(),
            'request' => \App\Support\LogSeguro::peticion(),
        ]);

        return response()->json([
            'error' => $contexto.'.',
            'detalle' => $e->getMessage(),
            'tipo' => class_basename($e),
        ], $status);
    }
}
