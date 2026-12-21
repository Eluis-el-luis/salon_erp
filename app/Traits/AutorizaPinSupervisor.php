<?php

namespace App\Traits;

use App\Models\AccionAutorizador;
use App\Models\Usuario;
use App\Services\BitacoraService;
use App\Support\Autorizacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * DOBLE CONFIRMACIÓN POR PIN (Supervisor Override).
 *
 * Trait reutilizable para validar el PIN de autorización en acciones
 * críticas de caja y finanzas: abrir/cerrar arqueo, salidas de caja chica,
 * anulaciones y aprobaciones. El PIN (4-6 dígitos) se define en el perfil
 * del usuario y se guarda hasheado en users.pin_seguridad.
 *
 * Reglas de autorización:
 *  - Modo estándar: vale el PIN del propio usuario autenticado O el de
 *    cualquier rol supervisor (config('salon.seguridad.roles_supervisor')).
 *  - Modo estricto (soloSupervisor = true): SOLO vale el PIN de un rol
 *    supervisor; el propio PIN de un cajero NO desbloquea la acción
 *    (ej. anulación de facturas).
 *
 * Cada intento fallido alimenta un limitador (5 por minuto por usuario)
 * y cada uso exitoso queda registrado en el log de aplicación para auditoría.
 */
trait AutorizaPinSupervisor
{
    /**
     * Valida el PIN enviado en 'pin_supervisor' y devuelve el usuario que
     * autoriza la acción. Lanza ValidationException si no es válido.
     */
    protected function autorizarPin(Request $request, bool $soloSupervisor = false): Usuario
    {
        $pin = trim((string) $request->input('pin_supervisor'));

        if ($pin === '') {
            throw ValidationException::withMessages([
                'pin_supervisor' => $soloSupervisor
                    ? 'Esta acción requiere el PIN de autorización de un supervisor ('.implode(' / ', config('salon.seguridad.roles_supervisor', ['alvaro', 'admin'])).').'
                    : 'Confirma esta acción con tu PIN de seguridad o el PIN de un supervisor.',
            ]);
        }

        if (! preg_match('/^\d{4,6}$/', $pin)) {
            throw ValidationException::withMessages([
                'pin_supervisor' => 'El PIN de autorización debe tener entre 4 y 6 dígitos.',
            ]);
        }

        $claveLimite = 'pin-supervisor:'.auth()->id();

        if (RateLimiter::tooManyAttempts($claveLimite, 5)) {
            throw ValidationException::withMessages([
                'pin_supervisor' => 'Demasiados intentos fallidos. Espera '.RateLimiter::availableIn($claveLimite).' segundos antes de reintentar.',
            ]);
        }

        $rolesSupervisor = config('salon.seguridad.roles_supervisor', ['alvaro', 'admin']);

        $candidatos = Usuario::query()
            ->where('is_active', true)
            ->whereNotNull('pin_seguridad')
            ->whereIn('role', $rolesSupervisor)
            ->when(! $soloSupervisor && auth()->check(), function ($q) {
                // Modo estándar: también se acepta el PIN propio del usuario
                $q->orWhere('id', auth()->id());
            })
            ->get();

        foreach ($candidatos as $candidato) {
            if (Hash::check($pin, $candidato->pin_seguridad)) {
                $esSupervisor = in_array($candidato->role, $rolesSupervisor, true);
                $esPropio = ! $soloSupervisor && $candidato->id === (int) auth()->id();

                if ($esSupervisor || $esPropio) {
                    RateLimiter::clear($claveLimite);

                    Log::info('Acción crítica autorizada con PIN de supervisor', [
                        'usuario_accion' => auth()->id(),
                        'rol_usuario_accion' => auth()->user()->role ?? null,
                        'autorizado_por' => $candidato->id,
                        'rol_autorizador' => $candidato->role,
                        'modo' => $soloSupervisor ? 'solo_supervisor' : 'estandar',
                        'ruta' => $request->path(),
                    ]);

                    return $candidato;
                }
            }
        }

        RateLimiter::hit($claveLimite, 60);

        throw ValidationException::withMessages([
            'pin_supervisor' => 'PIN de autorización incorrecto. La acción no fue ejecutada.',
        ]);
    }

    /**
     * Fase D: autoriza una acción según su política en config('bitacora.pin') (D7, D8, D10).
     *
     *  - Autorizadores de la acción: los roles de config('salon.seguridad.roles_supervisor')
     *    (hoy solo Álvaro, siempre) más los delegados de `accion_autorizadores`.
     *  - `propio` permite además el PIN del solicitante; `exento_alvaro` ahorra el PIN a Álvaro.
     *  - Un PIN nunca eleva permisos: el permiso de la ruta (role:) ya se evaluó antes.
     *  - Un PIN equivocado registra `pin_fallido` en la bitácora ANTES de lanzar la excepción;
     *    llamar este método antes de abrir la transacción para que el rastro sobreviva al rollback (D9).
     *
     * @param  array{documento_tipo?: ?string, documento_id?: ?int}  $contexto
     */
    protected function autorizarAccion(Request $request, string $accion, array $contexto = []): Autorizacion
    {
        $politica = config('bitacora.pin')[$accion] ?? null;
        if ($politica === null) {
            throw new \InvalidArgumentException("La acción {$accion} no tiene política de PIN.");
        }

        $actor = auth()->user();
        $rolesSupervisor = config('salon.seguridad.roles_supervisor', ['alvaro']);

        if ($politica['exento_alvaro'] && in_array($actor->role, $rolesSupervisor, true)) {
            return new Autorizacion($actor, null, 'sin_pin_propietario');
        }

        $etiqueta = config('bitacora.acciones')[$accion]['etiqueta'] ?? $accion;
        $pin = trim((string) $request->input('pin_supervisor'));

        if ($pin === '') {
            throw ValidationException::withMessages([
                'pin_supervisor' => $politica['propio']
                    ? "{$etiqueta}: confirma con tu PIN de seguridad o el PIN de un autorizador."
                    : "{$etiqueta}: requiere el PIN de un autorizador (Álvaro o su delegado).",
            ]);
        }

        if (! preg_match('/^\d{4,6}$/', $pin)) {
            throw ValidationException::withMessages([
                'pin_supervisor' => 'El PIN de autorización debe tener entre 4 y 6 dígitos.',
            ]);
        }

        $claveLimite = 'pin-supervisor:'.$actor->id;
        if (RateLimiter::tooManyAttempts($claveLimite, 5)) {
            throw ValidationException::withMessages([
                'pin_supervisor' => 'Demasiados intentos fallidos. Espera '.RateLimiter::availableIn($claveLimite).' segundos antes de reintentar.',
            ]);
        }

        $delegados = AccionAutorizador::where('accion', $accion)->pluck('user_id')->all();
        $candidatos = Usuario::query()
            ->where('is_active', true)
            ->whereNotNull('pin_seguridad')
            ->where(function ($q) use ($rolesSupervisor, $delegados, $politica, $actor) {
                $q->whereIn('role', $rolesSupervisor)->orWhereIn('id', $delegados);
                if ($politica['propio']) {
                    $q->orWhere('id', $actor->id);
                }
            })
            ->get();

        foreach ($candidatos as $candidato) {
            if (! Hash::check($pin, $candidato->pin_seguridad)) {
                continue;
            }
            $esAutorizador = in_array($candidato->role, $rolesSupervisor, true) || in_array($candidato->id, $delegados, true);
            if (! $esAutorizador && ! ($politica['propio'] && $candidato->id === $actor->id)) {
                continue;
            }

            RateLimiter::clear($claveLimite);
            Log::info('Acción crítica autorizada con PIN', [
                'accion' => $accion,
                'usuario_accion' => $actor->id,
                'autorizado_por' => $candidato->id,
                'modo' => $esAutorizador ? 'pin_autorizador' : 'pin_propio',
                'ruta' => $request->path(),
            ]);

            return new Autorizacion($actor, $candidato, $esAutorizador ? 'pin_autorizador' : 'pin_propio');
        }

        RateLimiter::hit($claveLimite, 60);
        app(BitacoraService::class)->registrar($accion, [
            'usuario_id' => $actor->id,
            'resultado' => BitacoraService::RESULTADO_PIN_FALLIDO,
            'documento_tipo' => $contexto['documento_tipo'] ?? null,
            'documento_id' => $contexto['documento_id'] ?? null,
        ]);

        throw ValidationException::withMessages([
            'pin_supervisor' => 'PIN de autorización incorrecto. La acción no fue ejecutada.',
        ]);
    }
}
