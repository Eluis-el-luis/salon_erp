@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="card p-6">
        <h2 class="page-title">Control de Caja</h2>
        <p class="page-subtitle">Apertura, cierre y arqueo físico del turno actual.</p>
    </div>

    @if(isset($errors) && $errors->any())
        <div class="card p-4 bg-red-50 border-red-200">
            @foreach($errors->all() as $error)
                <p class="text-sm text-red-700 font-semibold">{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if(!$sesion)
        <!-- ===== APERTURA DE TURNO ===== -->
        <div class="card p-8 max-w-md mx-auto">
            <div class="flex items-center gap-4 mb-6">
                <div class="p-3 rounded-full bg-emerald-100 text-emerald-700">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"></path></svg>
                </div>
                <div>
                    <h3 class="text-xl font-bold text-gray-900">Abrir Turno</h3>
                    <p class="text-sm text-gray-500">Inicia tu sesión de caja para comenzar a cobrar.</p>
                </div>
            </div>

            <form action="{{ url('/caja/abrir') }}" method="POST" class="space-y-4">
                @csrf

                {{-- Decisión 6: todos cuentan al abrir, sin ver lo que entregó el turno anterior. --}}
                <p class="text-sm text-gray-600">Cuenta el efectivo que recibes en la caja. Si no coincide con el cierre anterior, se pedirá el motivo.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="monto_apertura">Córdobas contados (C$)</label>
                        <input id="monto_apertura" type="number" name="monto_apertura" step="0.01" min="0" required value="{{ old('monto_apertura') }}" class="input text-lg font-bold" inputmode="decimal">
                    </div>
                    <div>
                        <label class="label" for="monto_apertura_usd">Dólares contados (US$)</label>
                        <input id="monto_apertura_usd" type="number" name="monto_apertura_usd" step="0.01" min="0" required value="{{ old('monto_apertura_usd') }}" class="input text-lg font-bold" inputmode="decimal">
                    </div>
                </div>
                <div>
                    <label class="label" for="motivo_apertura">Motivo de la diferencia</label>
                    <input id="motivo_apertura" type="text" name="motivo" maxlength="500" value="{{ old('motivo') }}" placeholder="Solo si tu conteo no coincide con el cierre anterior" class="input">
                </div>

                {{-- DOBLE CONFIRMACIÓN: abrir turno exige PIN propio o de supervisor --}}
                <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-pin', { detail: { mensaje: 'Abrir un turno de caja requiere el PIN de un autorizador (Álvaro o su delegado).', form: this.closest('form') } }))" class="btn btn-primary w-full py-3">Iniciar Turno de Caja</button>
            </form>
        </div>

    @else
        <!-- ===== ARQUEO Y CIERRE ===== -->
        @php
            $montoTeorico = round($sesion->monto_apertura + $ventasEfectivo, 2);
            $conteoCongelado = !$prospectiva && $sesion->conteo_inicial !== null;
        @endphp

        <div class="bg-blue-50 border-l-4 border-blue-500 p-4 rounded-r-lg">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-blue-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path></svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-blue-700 font-medium">
                        Turno abierto por <span class="font-black">{{ $sesion->usuario->name }}</span> el
                        <span class="font-black">{{ \Carbon\Carbon::parse($sesion->fecha_apertura)->format('d/m/Y') }}</span> a las
                        <span class="font-black">{{ \Carbon\Carbon::parse($sesion->fecha_apertura)->format('h:i A') }}</span>.
                    </p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @if($prospectiva)
            <!-- Resumen del Sistema (solo fondo prospectivo; la caja ordinaria se cuenta a ciegas) -->
            <div class="bg-gray-900 text-white p-6 rounded-xl shadow relative overflow-hidden">
                <div class="absolute top-0 right-0 bg-emerald-500 text-xs font-black px-3 py-1 rounded-bl-lg uppercase tracking-widest">Turno Activo</div>
                <h3 class="text-lg font-bold text-gray-400 uppercase tracking-wider mb-6">Resumen del Sistema</h3>
                <div class="space-y-3">
                    <div class="flex justify-between border-b border-gray-700 pb-2">
                        <span>Fondo Inicial:</span>
                        <span class="font-bold">C$ {{ number_format($sesion->monto_apertura, 2) }}</span>
                    </div>
                    <div class="flex justify-between border-b border-gray-700 pb-2">
                        <span>Ventas en Efectivo del Turno:</span>
                        <span class="font-bold text-emerald-400">+ C$ {{ number_format($ventasEfectivo, 2) }}</span>
                    </div>
                    <div class="flex justify-between pt-3 text-xl">
                        <span class="font-black text-gray-300">TOTAL TEÓRICO:</span>
                        <span class="font-black text-white">C$ {{ number_format($montoTeorico, 2) }}</span>
                    </div>
                </div>
            </div>
            @else
            <div class="card p-6 space-y-2">
                <h3 class="text-lg font-bold text-gray-900">Conteo a ciegas</h3>
                <p class="text-sm text-gray-600">Cuenta los billetes y monedas de la caja, córdobas y dólares por separado, e ingresa lo que contaste. El sistema compara con lo esperado al cerrar.</p>
                @if($retenidas > 0)
                    <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded px-3 py-2">Tienes {{ $retenidas }} {{ $retenidas === 1 ? 'venta' : 'ventas' }} esperando aprobación. Su efectivo está en el cajón: cuéntalo junto con el resto. El arqueo lo separa en su propia línea.</p>
                @endif
                <p class="text-sm text-gray-600">Fondo con que abriste: <span class="font-bold">C$ {{ number_format($sesion->monto_apertura, 2) }}</span>@if((float) $sesion->monto_apertura_usd > 0) y <span class="font-bold">US$ {{ number_format($sesion->monto_apertura_usd, 2) }}</span>@endif.</p>
            </div>
            @endif

            <!-- Formulario de Arqueo -->
            <div class="card p-6">
                <h3 class="text-xl font-bold text-gray-900 mb-2">Arqueo y Cierre</h3>

                <form action="{{ url('/caja/cerrar') }}" method="POST" class="space-y-4">
                    @csrf

                    @if(!$prospectiva)
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="label" for="monto_fisico">Córdobas contados (C$)</label>
                                <input id="monto_fisico" type="number" name="monto_fisico" step="0.01" min="0" required value="{{ old('monto_fisico', $conteoCongelado ? $sesion->conteo_inicial : null) }}" class="input text-xl font-black text-center" inputmode="decimal">
                            </div>
                            <div>
                                <label class="label" for="monto_fisico_usd">Dólares contados (US$)</label>
                                <input id="monto_fisico_usd" type="number" name="monto_fisico_usd" step="0.01" min="0" required value="{{ old('monto_fisico_usd', $conteoCongelado ? $sesion->conteo_inicial_usd : null) }}" class="input text-xl font-black text-center" inputmode="decimal">
                            </div>
                        </div>
                        <div>
                            <label class="label" for="motivo">Motivo de la diferencia</label>
                            <input id="motivo" type="text" name="motivo" maxlength="500" value="{{ old('motivo') }}" placeholder="Obligatorio si el conteo no coincide con lo esperado" class="input">
                        </div>
                        @if($conteoCongelado)
                            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 space-y-3">
                                <p class="text-sm text-amber-800">Tu primer conteo quedó registrado: <span class="font-bold">C$ {{ number_format($sesion->conteo_inicial, 2) }}</span> y <span class="font-bold">US$ {{ number_format($sesion->conteo_inicial_usd, 2) }}</span>. Si te equivocaste al teclear, cambia las cifras y pide un reconteo: el PIN de un autorizador distinto de ti y el motivo.</p>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="label" for="pin_reconteo">PIN del autorizador</label>
                                        <input id="pin_reconteo" type="password" name="pin_reconteo" inputmode="numeric" autocomplete="off" maxlength="6" class="input">
                                    </div>
                                    <div>
                                        <label class="label" for="motivo_reconteo">Motivo del reconteo</label>
                                        <input id="motivo_reconteo" type="text" name="motivo_reconteo" maxlength="500" value="{{ old('motivo_reconteo') }}" class="input">
                                    </div>
                                </div>
                            </div>
                        @endif
                    @elseif($puedeGestionarMontos)
                        <div>
                            <label class="label" for="monto_fisico">Total Físico Contado (C$)</label>
                            <input id="monto_fisico" type="number" name="monto_fisico" step="0.01" min="0" value="{{ $montoTeorico }}" class="input text-2xl font-black text-center">
                            <p class="text-xs text-gray-400 mt-1">Teórico: C$ {{ number_format($montoTeorico, 2) }}</p>
                        </div>
                        <div>
                            <label class="label" for="motivo">Motivo de la diferencia</label>
                            <input id="motivo" type="text" name="motivo" maxlength="500" value="{{ old('motivo') }}" placeholder="Obligatorio si el conteo no coincide con el teórico" class="input">
                        </div>
                    @else
                        <input type="hidden" name="monto_fisico" value="{{ $montoTeorico }}">
                        <div class="flex items-center justify-between bg-emerald-50 border border-emerald-200 rounded-lg px-4 py-3">
                            <span class="text-sm text-gray-600 font-medium">Monto de cierre calculado</span>
                            <span class="text-lg font-black text-emerald-700">C$ {{ number_format($montoTeorico, 2) }}</span>
                        </div>
                        <p class="text-xs text-gray-400">Se cerrará al total teórico sin diferencia.</p>
                    @endif

                    {{-- DOBLE CONFIRMACIÓN: cerrar arqueo exige PIN propio o de supervisor --}}
                    <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-pin', { detail: { mensaje: 'Cerrar el turno y realizar el arqueo requiere confirmación con PIN de seguridad.', form: this.closest('form') } }))" class="btn btn-danger w-full py-3">
                        Cerrar Turno y Arqueo
                    </button>
                </form>
            </div>
        </div>
    @endif

    @if($cierreReciente)
        <!-- DESGLOSE DEL CIERRE RECIÉN HECHO (después del conteo ciego) -->
        <div class="card mb-6">
            <div class="card-header bg-gray-50">
                <h3 class="text-lg font-bold text-gray-900">Desglose del cierre del turno #{{ $cierreReciente->id }}</h3>
            </div>
            <div class="p-4">
                @include('cash._desglose', ['turnoDesglose' => $cierreReciente])
            </div>
        </div>
    @endif

    <!-- BITÁCORA DE TURNOS CERRADOS -->
    <div class="card overflow-hidden">
        <div class="card-header bg-gray-50">
            <h3 class="text-lg font-bold text-gray-900">Bitácora de Turnos Pasados</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="bg-white">
                    <tr>
                        <th class="px-6 py-3 text-left font-bold tracking-wider uppercase text-xs text-gray-500">Cajero</th>
                        <th class="px-6 py-3 text-left font-bold tracking-wider uppercase text-xs text-gray-500">Apertura</th>
                        <th class="px-6 py-3 text-left font-bold tracking-wider uppercase text-xs text-gray-500">Cierre</th>
                        <th class="px-6 py-3 text-right font-bold tracking-wider uppercase text-xs text-gray-500">Fondo</th>
                        <th class="px-6 py-3 text-right font-bold tracking-wider uppercase text-xs text-gray-500">Diferencia</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse($historial as $turno)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-3 font-bold text-gray-900">{{ $turno->usuario->name }}</td>
                            <td class="px-6 py-3 text-gray-600">
                                {{ \Carbon\Carbon::parse($turno->fecha_apertura)->format('d/m/y') }}<br>
                                <span class="text-xs font-bold">{{ \Carbon\Carbon::parse($turno->fecha_apertura)->format('h:i A') }}</span>
                            </td>
                            <td class="px-6 py-3 text-gray-600">
                                {{ \Carbon\Carbon::parse($turno->fecha_cierre)->format('d/m/y') }}<br>
                                <span class="text-xs font-bold">{{ \Carbon\Carbon::parse($turno->fecha_cierre)->format('h:i A') }}</span>
                            </td>
                            <td class="px-6 py-3 text-right text-gray-900 font-semibold">
                                C$ {{ number_format($turno->monto_fisico ?? 0, 2) }}
                                @if($turno->monto_fisico_usd !== null)<br><span class="text-xs">US$ {{ number_format($turno->monto_fisico_usd, 2) }}</span>@endif
                            </td>
                            <td class="px-6 py-3 text-right space-y-1">
                                @foreach([['C$', $turno->diferencia], ['US$', $turno->diferencia_usd]] as [$simbolo, $dif])
                                    @if($simbolo === 'US$' && ($dif === null || $dif == 0))
                                        @continue
                                    @endif
                                    @if($dif == 0)
                                        <span class="bg-emerald-100 text-emerald-800 px-2 py-1 rounded text-xs font-bold">Cuadre Exacto</span>
                                    @elseif($dif < 0)
                                        <span class="bg-red-100 text-red-800 px-2 py-1 rounded text-xs font-bold">Faltante: {{ $simbolo }} {{ number_format(abs($dif), 2) }}</span>
                                    @else
                                        <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs font-bold">Sobrante: {{ $simbolo }} {{ number_format(abs($dif), 2) }}</span>
                                    @endif
                                @endforeach
                                @if((float) $turno->monto_retenido != 0 || (float) $turno->monto_retenido_usd != 0)
                                    <div class="text-xs text-gray-600">Ventas por aprobar: C$ {{ number_format($turno->monto_retenido, 2) }}@if((float) $turno->monto_retenido_usd != 0) / US$ {{ number_format($turno->monto_retenido_usd, 2) }}@endif</div>
                                @endif
                                @if($turno->conteo_inicial !== null && $turno->reconteo_autorizado_por)
                                    <div class="text-xs text-amber-700">Reconteo (primer conteo C$ {{ number_format($turno->conteo_inicial, 2) }} / US$ {{ number_format($turno->conteo_inicial_usd, 2) }})</div>
                                @endif
                            </td>
                        </tr>
                        @if($turno->desglose_cierre)
                            <tr class="bg-white">
                                <td colspan="5" class="px-6 pb-3">
                                    <details>
                                        <summary class="cursor-pointer text-xs font-bold text-gray-600">Ver desglose del cierre</summary>
                                        <div class="mt-2">@include('cash._desglose', ['turnoDesglose' => $turno])</div>
                                    </details>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-6 text-center text-gray-500">No hay turnos cerrados registrados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@if(session('success'))
<script>
    document.addEventListener('DOMContentLoaded', function() {
        window.dispatchEvent(new CustomEvent('notify', { detail: '{{ session('success') }}' }));
    });
</script>
@endif
@endsection