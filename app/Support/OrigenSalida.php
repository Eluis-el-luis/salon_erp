<?php

namespace App\Support;

use App\Models\CuentaBancaria;
use App\Models\SesionCaja;

/**
 * Origen ya resuelto y bloqueado de una salida de dinero (fase 3 del arqueo): una caja abierta o una cuenta bancaria
 * activa, y la moneda en que sale. Lo crea OrigenFondosService::resolver().
 */
final class OrigenSalida
{
    public const CAJA = 'caja';

    public const BANCO = 'banco';

    public function __construct(
        public readonly string $tipo,
        public readonly ?SesionCaja $caja,
        public readonly ?CuentaBancaria $cuenta,
        public readonly string $moneda,
    ) {}

    public function esCaja(): bool
    {
        return $this->tipo === self::CAJA;
    }

    public function etiqueta(): string
    {
        return $this->esCaja() ? 'la caja #'.$this->caja->id : 'la cuenta '.$this->cuenta->etiqueta();
    }

    public function simbolo(): string
    {
        return $this->moneda === 'USD' ? 'US$ ' : 'C$ ';
    }

    /** @return array{tipo: string, id: int, moneda: string} para la bitácora */
    public function paraBitacora(): array
    {
        return ['tipo' => $this->tipo, 'id' => (int) ($this->esCaja() ? $this->caja->id : $this->cuenta->id), 'moneda' => $this->moneda];
    }
}
