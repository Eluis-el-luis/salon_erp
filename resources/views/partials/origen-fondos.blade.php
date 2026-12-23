{{--
    Fase 3: de dónde sale el dinero. Efectivo: una caja abierta (la propia preseleccionada). Banco: una cuenta bancaria
    activa de la moneda de la salida. El servidor usa la que corresponde al método elegido y rechaza sin fondos.
    Parámetros opcionales: $monedaOrigen ('NIO' por defecto; null = cuentas de ambas monedas), $claseCampo.
--}}
@php
    $monedaOrigen = array_key_exists('monedaOrigen', get_defined_vars()) ? $monedaOrigen : 'NIO';
    $claseCampo = $claseCampo ?? 'mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-emerald-500 focus:ring-emerald-500';
    $cajasOrigen = \App\Models\SesionCaja::with('usuario')->where('estado', 'abierta')->orderBy('id')->get();
    $cuentasOrigen = \App\Models\CuentaBancaria::with(['banco', 'moneda'])->where('activa', true)->orderBy('banco_id')->get()
        ->filter(fn ($c) => $monedaOrigen === null || ($monedaOrigen === 'USD' ? $c->esEnDolares() : ! $c->esEnDolares()));
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4" data-origen-fondos>
    <div>
        <label class="block text-sm font-bold text-gray-700">Si es efectivo, sale de la caja</label>
        <select name="sesion_caja_id" class="{{ $claseCampo }}">
            <option value="">— Mi caja abierta —</option>
            @foreach($cajasOrigen as $c)
                <option value="{{ $c->id }}" @selected((int) old('sesion_caja_id') === (int) $c->id || (! old('sesion_caja_id') && (int) $c->user_id === (int) auth()->id()))>Caja #{{ $c->id }} — {{ $c->usuario->name ?? 'Turno' }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-sm font-bold text-gray-700">Si es banco, sale de la cuenta</label>
        <select name="cuenta_bancaria_id" class="{{ $claseCampo }}">
            <option value="">— Elija la cuenta —</option>
            @foreach($cuentasOrigen as $c)
                <option value="{{ $c->id }}" @selected((int) old('cuenta_bancaria_id') === (int) $c->id)>{{ $c->etiqueta() }} (saldo {{ $c->esEnDolares() ? 'US$' : 'C$' }} {{ number_format((float) $c->saldo_actual, 2) }})</option>
            @endforeach
        </select>
    </div>
</div>
