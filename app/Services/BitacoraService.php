<?php

namespace App\Services;

use App\Models\BitacoraAccion;
use App\Support\LogSeguro;
use Illuminate\Validation\ValidationException;

/**
 * Escritor único de la bitácora (fase D).
 *
 * - Una acción ejecutada se registra DENTRO de la transacción de quien la ejecuta: si hay
 *   rollback, la fila desaparece con ella (no queda rastro de algo que no ocurrió).
 * - Un `pin_fallido` se registra ANTES de abrir la transacción, para que sobreviva (D9).
 * - Los valores antes/después los entrega el llamador (solo campos relevantes); aquí se
 *   enmascara cualquier PIN, contraseña o token (LogSeguro). Nunca se guarda un PIN.
 */
class BitacoraService
{
    public const RESULTADO_EJECUTADA = 'ejecutada';

    public const RESULTADO_PIN_FALLIDO = 'pin_fallido';

    public const MODOS = ['pin_autorizador', 'pin_propio', 'sin_pin_propietario', 'ninguno'];

    /**
     * @param  string  $accion  clave de config('bitacora.acciones')
     * @param  array{
     *     usuario_id?: ?int, autorizado_por?: ?int, modo?: string, resultado?: string,
     *     documento_tipo?: ?string, documento_id?: ?int, motivo?: ?string,
     *     antes?: ?array, despues?: ?array, pantalla?: ?string
     * }  $datos
     */
    public function registrar(string $accion, array $datos = []): BitacoraAccion
    {
        // Las claves llevan punto (venta.anular): se lee el arreglo completo, no config('...acciones.clave').
        $definicion = (config('bitacora.acciones') ?? [])[$accion] ?? null;
        if (! is_array($definicion)) {
            throw new \InvalidArgumentException("Acción de bitácora desconocida: {$accion}.");
        }

        $resultado = $datos['resultado'] ?? self::RESULTADO_EJECUTADA;
        if (! in_array($resultado, [self::RESULTADO_EJECUTADA, self::RESULTADO_PIN_FALLIDO], true)) {
            throw new \InvalidArgumentException("Resultado de bitácora inválido: {$resultado}.");
        }

        $modo = $datos['modo'] ?? 'ninguno';
        if (! in_array($modo, self::MODOS, true)) {
            throw new \InvalidArgumentException("Modo de autorización inválido: {$modo}.");
        }

        $motivo = isset($datos['motivo']) ? trim((string) $datos['motivo']) : null;
        $motivo = $motivo === '' ? null : $motivo;
        $minimo = (int) config('bitacora.motivo_minimo', 5);
        if ($resultado === self::RESULTADO_EJECUTADA && $definicion['motivo'] === 'si' && mb_strlen((string) $motivo) < $minimo) {
            throw ValidationException::withMessages([
                'motivo' => "Indique el motivo (mínimo {$minimo} caracteres) para: {$definicion['etiqueta']}.",
            ]);
        }

        $request = request();
        $ruta = $request->route();

        return $this->crearFila($accion, $definicion, $resultado, $modo, $motivo, $datos, $request, $ruta);
    }

    /**
     * Fila de una operación que mueve dinero o inventario (regla del 2026-12-22): una por operación, dentro de la
     * transacción de quien la ejecuta, con monto, moneda, tasa si aplica y enlace al documento que la originó.
     * Motivo solo se exige al anular, revertir o ajustar (lo dicta el catálogo).
     *
     * @param  array<string, mixed>  $extra  datos propios de la operación (origen, destino, estado, etc.); se guardan
     *                                       junto al monto en `despues`.
     */
    public function registrarOperacion(
        string $accion,
        string $documentoTipo,
        int $documentoId,
        string|float|int $monto,
        string $moneda,
        array $extra = [],
        string|float|int|null $tasa = null,
        ?string $motivo = null,
        array $datos = [],
    ): BitacoraAccion {
        $despues = ['monto' => number_format((float) $monto, 2, '.', ''), 'moneda' => strtoupper($moneda)];
        if ($tasa !== null) {
            $despues['tasa'] = number_format((float) $tasa, 6, '.', '');
        }

        return $this->registrar($accion, $datos + [
            'documento_tipo' => $documentoTipo,
            'documento_id' => $documentoId,
            'motivo' => $motivo,
            'despues' => $despues + $extra,
        ]);
    }

    private function crearFila(string $accion, array $definicion, string $resultado, string $modo, ?string $motivo, array $datos, $request, $ruta): BitacoraAccion
    {
        return BitacoraAccion::create([
            'accion' => $accion,
            'ambito' => $definicion['ambito'],
            'resultado' => $resultado,
            'usuario_id' => array_key_exists('usuario_id', $datos) ? $datos['usuario_id'] : auth()->id(),
            'autorizado_por' => $datos['autorizado_por'] ?? null,
            'modo_autorizacion' => $modo,
            'pantalla' => $datos['pantalla'] ?? ($ruta?->getName() ?: $request->path()),
            'metodo' => $request->method(),
            'ruta' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
            'documento_tipo' => $datos['documento_tipo'] ?? null,
            'documento_id' => $datos['documento_id'] ?? null,
            'motivo' => $motivo,
            'antes' => isset($datos['antes']) ? LogSeguro::datos($datos['antes']) : null,
            'despues' => isset($datos['despues']) ? LogSeguro::datos($datos['despues']) : null,
            'ip' => $request->ip(),
        ]);
    }
}
