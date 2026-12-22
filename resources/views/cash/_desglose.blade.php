{{-- Desglose del cierre por moneda (cash_sessions.desglose_cierre). Solo se muestra de turnos ya cerrados. --}}
@php
    $etiquetas = [
        'apertura' => 'Apertura',
        'ventas_efectivo' => 'Ventas en efectivo',
        'cobros_credito' => 'Cobros de facturas a crédito',
        'cobros_efectivo' => 'Cobros en efectivo',
        'vueltos' => 'Vueltos entregados',
        'transferencias_recibidas' => 'Transferencias recibidas',
        'transferencias_enviadas' => 'Transferencias y depósitos enviados (con comisión)',
        'cambio_ventas_usd' => 'Mesa de cambio: ventas de USD',
        'cambio_compras_usd' => 'Mesa de cambio: compras de USD',
        'otros_movimientos' => 'Otros movimientos',
        'ajustes' => 'Ajustes y otros (saldo físico)',
    ];
    $nombre = function ($clave) use ($etiquetas) {
        if (isset($etiquetas[$clave])) {
            return $etiquetas[$clave];
        }
        if (str_contains($clave, ':')) {
            [$sentido, $tipo] = explode(':', $clave, 2);
            return ($sentido === 'entrada' ? 'Entrada: ' : 'Salida: ').str_replace('_', ' ', $tipo);
        }
        return str_replace('_', ' ', $clave);
    };
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4" data-desglose-cierre="{{ $turnoDesglose->id }}">
    @foreach(['nio' => 'C$', 'usd' => 'US$'] as $moneda => $simbolo)
        @php $parte = $turnoDesglose->desglose_cierre[$moneda] ?? null; @endphp
        @if($parte)
            <table class="min-w-full text-sm border border-gray-100 rounded">
                <thead class="bg-gray-50">
                    <tr><th colspan="2" class="px-3 py-2 text-left text-xs font-bold uppercase text-gray-600">{{ $moneda === 'nio' ? 'Córdobas' : 'Dólares' }}</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($parte['lineas'] ?? [] as $clave => $monto)
                        @if($clave !== 'apertura' && (float) $monto == 0)
                            @continue
                        @endif
                        <tr><td class="px-3 py-1 text-gray-600">{{ $nombre($clave) }}</td><td class="px-3 py-1 text-right">{{ $simbolo }} {{ number_format($monto, 2) }}</td></tr>
                    @endforeach
                    <tr class="font-bold"><td class="px-3 py-1">Esperado</td><td class="px-3 py-1 text-right">{{ $simbolo }} {{ number_format($parte['esperado'], 2) }}</td></tr>
                    @if((float) ($parte['retenido'] ?? 0) != 0)
                        <tr><td class="px-3 py-1 text-gray-600">Ventas por aprobar (retenido)</td><td class="px-3 py-1 text-right">{{ $simbolo }} {{ number_format($parte['retenido'], 2) }}</td></tr>
                    @endif
                    <tr><td class="px-3 py-1">Contado</td><td class="px-3 py-1 text-right">{{ $simbolo }} {{ number_format($parte['contado'], 2) }}</td></tr>
                    <tr class="font-bold {{ (float) $parte['diferencia'] < 0 ? 'text-red-700' : ((float) $parte['diferencia'] > 0 ? 'text-blue-700' : 'text-emerald-700') }}">
                        <td class="px-3 py-1">Diferencia</td><td class="px-3 py-1 text-right">{{ $simbolo }} {{ number_format($parte['diferencia'], 2) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif
    @endforeach
</div>
