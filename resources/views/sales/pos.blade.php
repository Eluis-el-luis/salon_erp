@extends('layouts.app')

@section('content')

@php
    $cajaAbierta = \App\Models\SesionCaja::where('user_id', auth()->id())
                                          ->where('estado', 'abierta')
                                          ->exists();
@endphp

@if(!$cajaAbierta)
<div class="min-h-[65vh] flex flex-col items-center justify-center bg-gray-50 rounded-2xl border-2 border-dashed border-gray-300 mx-4 my-6">
        <div class="bg-white p-10 rounded-2xl shadow-xl text-center max-w-md w-full relative overflow-hidden">
            <!-- Barra decorativa roja arriba -->
            <div class="absolute top-0 left-0 right-0 h-2 bg-red-500"></div>
            
            <!-- Ícono de Candado -->
            <div class="w-24 h-24 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto mb-6 shadow-inner">
                <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
            </div>
            
            <h2 class="text-3xl font-black text-gray-900 mb-2">POS Bloqueado</h2>
            <p class="text-sm font-bold tracking-widest text-red-500 uppercase mb-4">Turno de Caja Cerrado</p>
            
            <p class="text-gray-600 mb-8 font-medium">
                Para poder procesar ventas y facturar, necesitas registrar tu fondo de caja inicial y abrir tu turno.
            </p>
            
            <a href="{{ url('/caja/arqueo') }}" class="flex items-center justify-center w-full bg-gray-900 hover:bg-gray-800 text-white font-bold py-4 px-4 rounded-xl shadow-md transition duration-200 text-lg">
                <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                Ir a Control de Caja
            </a>
        </div>
    </div>

@else
<div x-data="posSystem()" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    
    <!-- COLUMNA IZQUIERDA: Catálogo de Productos y Servicios (2 columnas de ancho) -->
    <div class="lg:col-span-2 bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-semibold text-gray-800 mb-4">Catálogo Rápido / Servicios</h2>
        
        <!-- Buscador rápido -->
        <div class="mb-4">
            <input type="text" placeholder="Buscar producto o servicio por nombre o código..." 
                   class="w-full shadow border rounded-lg py-2 px-4 text-gray-700 focus:outline-none focus:ring-2 focus:ring-emerald-500">
        </div>

        <!-- Grid de Tarjetas de Artículos (Actualizado con los datos reales del Seeder) -->
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
    
            <!-- Imprimir los Servicios (con variantes de precio y fórmulas) -->
            @foreach($servicios as $servicio)
            @php
                $rango = $servicio->rangoPrecios();
                $tieneVariantes = $rango !== null;
            @endphp
            <div @click="clicServicio({{ $servicio->id }})"
                class="bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg p-4 cursor-pointer transition shadow-sm">
                <span class="text-xs font-semibold text-emerald-600 uppercase">Servicio</span>
                <h3 class="font-bold text-gray-800 mt-1">{{ $servicio->name }}</h3>
                <p class="text-emerald-700 font-bold mt-2">
                    @if ($tieneVariantes)
                        Desde C$ {{ number_format($rango[0], 2) }}
                    @else
                        C$ {{ number_format($servicio->price, 2) }}
                    @endif
                </p>
                @if ($tieneVariantes)
                    <p class="text-[10px] text-emerald-600 font-bold uppercase mt-0.5">{{ $servicio->variantes->where('is_active', true)->count() }} variantes · haz clic para elegir</p>
                @endif
            </div>
            @endforeach

            <!-- Imprimir los Productos Físicos -->
            @foreach($productos as $producto)
            <div @click="addItem({ id: {{ $producto->id }}, producto: '{{ $producto->producto }}', precio_c: {{ $producto->precio_c }}, type: 'producto' })" 
                class="bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg p-4 cursor-pointer transition shadow-sm">
                <span class="text-xs font-semibold text-blue-600 uppercase">Producto</span>
                <h3 class="font-bold text-gray-800 mt-1">{{ $producto->producto }}</h3>
                <p class="text-blue-700 font-bold mt-2">C$ {{ number_format($producto->precio_c, 2) }}</p>
                <p class="text-xs text-gray-500 mt-1">Stock: {{ $producto->existencia_actual }}@if((int)$producto->inventory_representation_version === 2) envases cerrados; abierto: {{ $producto->current_volume }} {{ $producto->unit_measure }}@endif</p>
            </div>
            @endforeach

        </div>
    </div>

    <!-- COLUMNA DERECHA: El Ticket de Caja / Carrito -->
    <div class="bg-white rounded-lg shadow p-6 flex flex-col justify-between">
        <div>
            <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Caja / Facturación</h2>
            
            <!-- Lista de items en el carrito -->
            <div class="space-y-3 mb-4 max-h-48 overflow-y-auto pr-2">
                <template x-for="(item, index) in cart" :key="index">
                    <div class="flex justify-between items-center bg-gray-50 p-3 rounded-lg border border-gray-200">
                        <div>
                            <h4 class="font-bold text-sm text-gray-800" x-text="item.producto"></h4>
                            <p class="text-xs text-gray-500" x-text="'C$ ' + item.precio_c + ' x ' + item.quantity"></p>
                            <template x-if="sharedContract && item.type === 'servicio'">
                                <label class="block text-xs mt-1">Participantes (una receta por prestación)
                                    <select multiple x-model="item.participants" :disabled="!!cobroId || !!item.appointment_id">
                                        <template x-for="persona in sharedParticipants" :key="persona.id"><option :value="persona.id" x-text="persona.name"></option></template>
                                    </select>
                                </label>
                            </template>
                            <!-- BOM DINÁMICO: editor de consumo real de insumos -->
                            <button x-show="item.type === 'servicio' && servicioInfo(item.id) !== null"
                                    @click="abrirConsumo(index)" type="button"
                                    class="mt-1 text-[10px] font-bold rounded px-1.5 py-0.5 border transition"
                                    :class="item.consumo ? 'bg-blue-50 text-blue-700 border-blue-300' : 'bg-white text-gray-500 border-gray-300 hover:border-blue-300 hover:text-blue-600'"
                                    x-text="'Insumos' + (item.consumo ? ' ✓' : ' (estándar)')"></button>
                        </div>
                        <div class="flex items-center space-x-3">
                            <span class="font-bold text-sm text-gray-900" x-text="'C$ ' + (item.precio_c * item.quantity).toFixed(2)"></span>
                            <button @click="removeItem(index)" class="text-red-500 hover:text-red-700 bg-red-50 px-2 py-1 rounded font-bold text-xs transition">✕</button>
                        </div>
                    </div>
                </template>

                <div x-show="cart.length === 0" class="text-center py-8 text-gray-400 text-sm border-2 border-dashed border-gray-200 rounded-lg">
                    El carrito está vacío. Haz clic en un producto o servicio.
                </div>
            </div>

            <!-- SECCIÓN DE CLIENTE Y TOTALES -->
            <div class="border-t pt-4 space-y-3">
                <div class="mb-2">
                    <label class="block text-xs font-bold text-gray-700 mb-1">Asignar a Cliente (Opcional)</label>
                    <select x-model="clientId" class="w-full text-sm shadow-sm border border-gray-300 rounded py-1.5 px-2 text-gray-700 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                        <option value="" selected>-- Público en General --</option>
                        @foreach($clientes as $cliente)
                            <option value="{{ $cliente->id }}">{{ $cliente->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- CICLO DE VIDA: factura a crédito (emitida / por cobrar) -->
                <div x-show="!cobroId" class="mb-2">
                    <label class="flex items-center gap-2 text-xs font-bold text-gray-700 cursor-pointer">
                        <input type="checkbox" x-model="esCredito" class="rounded border-gray-300 text-amber-500 focus:ring-amber-500">
                        Venta a crédito <span class="text-amber-600 font-black">(Factura por cobrar)</span>
                    </label>
                    <p x-show="esCredito" class="text-[11px] text-amber-600 italic mt-1">Se descuenta inventario y se documenta la CxC del cliente. El cobro se registra después.</p>
                </div>

                <!-- Aviso cuando se está cobrando una factura emitida -->
                <div x-show="cobroId" class="mb-2 bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs text-amber-800 font-semibold">
                    Registrando el cobro de la factura a crédito #<span x-text="cobroId"></span>. El detalle no puede modificarse.
                </div>

                <div class="flex justify-between text-sm text-gray-600">
                    <span>Subtotal:</span>
                    <span class="font-bold" x-text="'C$ ' + calculateSubtotal()"></span>
                </div>

                <div class="flex justify-between items-center text-sm text-gray-600">
                    <span class="font-semibold text-emerald-700">Descuento (NIO):</span>
                    <input type="number" x-model.number="discount" min="0" step="0.50" :disabled="!!cobroId"
                           class="w-28 text-right shadow-sm border border-gray-300 rounded py-1 px-2 text-gray-800 font-bold focus:ring-2 focus:ring-emerald-500 disabled:bg-gray-100"
                           placeholder="0.00">
                </div>
                {{-- D7: un descuento manual exige motivo (y el PIN de un autorizador, salvo Álvaro) --}}
                <div x-show="parseFloat(discount) > 0 && !cobroId" x-cloak class="mt-1">
                    <input type="text" x-model="discountMotivo" maxlength="255"
                           class="w-full shadow-sm border border-amber-300 rounded py-1 px-2 text-sm text-gray-800 focus:ring-2 focus:ring-amber-500"
                           placeholder="Motivo del descuento (obligatorio, mín. 5 caracteres)">
                    <p class="text-[11px] text-gray-500 mt-1" x-show="requierePinDescuento">Al cobrar se pedirá el PIN de un autorizador (Álvaro o su delegado).</p>
                </div>

                <div class="flex justify-between text-xl font-black text-gray-900 border-t border-b py-3 my-2 bg-gray-50 px-2 rounded">
                    <span>TOTAL:</span>
                    <span class="text-emerald-600" x-text="'C$ ' + calculateTotal()"></span>
                </div>

                <!-- NUEVA SECCIÓN DE PAGO DETALLADO -->
                <div class="bg-blue-50/50 p-3 rounded-lg border border-blue-100 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Moneda de Pago</label>
                            <select x-model="currency" class="w-full text-sm shadow-sm border border-gray-300 rounded py-1.5 px-2 font-bold focus:ring-2 focus:ring-blue-500">
                                <option value="nio">Córdobas (C$)</option>
                                <option value="usd">Dólares (USD)</option>
                            </select>
                        </div>
                        <div x-show="currency === 'usd'">
                            <label class="block text-xs font-bold text-gray-700 mb-1">Tasa de Cambio</label>
                            <input type="number" x-model.number="exchangeRate" step="0.01" class="w-full text-sm shadow-sm border border-gray-300 rounded py-1.5 px-2 font-bold focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Destino de los Fondos (Método)</label>
                        <select x-model="paymentMethod" class="w-full text-sm shadow-sm border border-gray-300 rounded py-1.5 px-2 font-bold focus:ring-2 focus:ring-blue-500">
                            <option value="efectivo">Caja / Efectivo</option>
                            <option value="bac">Banco BAC (Tarjeta/Transferencia)</option>
                            <option value="lafise">Banco LAFISE (Tarjeta/Transferencia)</option>
                        </select>
                    </div>

                    <div x-show="currency === 'usd'" style="display: none;" class="pt-2 mt-2 border-t border-blue-200 flex justify-between text-lg font-black text-blue-700">
                        <span>Cobrar en USD:</span>
                        <span x-text="'$ ' + (calculateTotal() / (exchangeRate || 1)).toFixed(2)"></span>
                    </div>
                </div>
                
            </div>
        </div>

        <div class="flex gap-2 mt-4">
            <button @click="saveDraft()" x-show="!cobroId" :disabled="cart.length === 0"
                    class="flex-1 bg-white hover:bg-gray-100 disabled:bg-gray-100 disabled:text-gray-300 text-gray-700 border-2 border-gray-300 font-bold py-3.5 px-3 rounded-xl shadow transition text-sm"
                    title="Guardar como cotización sin afectar inventario ni contabilidad">
                Guardar Cotización
            </button>
            <button @click="onConfirmar()" :disabled="cart.length === 0"
                    class="flex-[2] bg-emerald-600 hover:bg-emerald-700 disabled:bg-gray-400 text-white font-bold py-3.5 px-4 rounded-xl shadow-lg transition text-lg"
                    x-text="cobroId ? 'Registrar Cobro' : (esCredito ? 'Emitir a Crédito' : 'Proceder al Pago')">
            </button>
        </div>
    </div>

    <!-- ===== MODAL DE CHECKOUT (PAGOS MIXTOS) ===== -->
    <div x-show="checkoutOpen" style="display: none;" class="fixed inset-0 z-[90] overflow-y-auto bg-gray-900/60 backdrop-blur-sm">
        <div class="flex items-center justify-center min-h-screen px-4 py-8">
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">

                <!-- Cabecera -->
                <div class="bg-emerald-800 text-white px-6 py-4 flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold">Proceder al Pago</h3>
                        <p class="text-emerald-200 text-xs">Total a cobrar: <span class="font-black">C$ <span x-text="calculateTotal()"></span></span></p>
                    </div>
                    <button @click="checkoutOpen = false" class="text-emerald-200 hover:text-white text-2xl leading-none cursor-pointer">&times;</button>
                </div>

                <div class="p-6 space-y-5">

                    <!-- Monto faltante -->
                    <div class="bg-gray-900 text-white p-4 rounded-xl flex items-center justify-between">
                        <span class="text-sm font-semibold text-gray-300">Monto faltante</span>
                        <span class="text-2xl font-black text-emerald-400">C$ <span x-text="faltante"></span></span>
                    </div>

                    <!-- Método y moneda -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label">Método de Pago</label>
                            <select x-model="curMetodo" class="input">
                                <option value="efectivo">Caja / Efectivo</option>
                                <option value="bac">Banco BAC</option>
                                <option value="lafise">Banco LAFISE</option>
                            </select>
                        </div>
                        <div>
                            <label class="label">Moneda</label>
                            <select x-model="curMoneda" class="input">
                                <option value="nio">Córdobas (C$)</option>
                                <option value="usd">Dólares (USD)</option>
                            </select>
                        </div>
                    </div>

                    <div x-show="curMoneda === 'usd'">
                        <label class="label">Tasa de Cambio</label>
                        <input type="number" x-model.number="curTasa" step="0.01" class="input">
                    </div>

                    <!-- Botones de denominación rápida -->
                    <div>
                        <label class="label">Denominaciones rápidas</label>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="d in (curMoneda === 'usd' ? denomUsd : denomNio)" :key="d">
                                <button type="button" @click="setDenom(d)"
                                        class="px-3 py-2 rounded-lg border text-sm font-bold transition cursor-pointer"
                                        :class="curMoneda === 'usd' ? 'border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100' : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'">
                                    <span x-text="curMoneda === 'usd' ? '$' : 'C$'"></span><span x-text="d"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Monto del pago a agregar -->
                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <label class="label">Monto recibido</label>
                            <input type="number" x-model.number="curMonto" step="0.01" min="0" class="input text-lg font-bold">
                        </div>
                        <button type="button" @click="addPayment()" class="btn btn-primary">Agregar Pago</button>
                    </div>
                    <p class="text-xs text-gray-400">Este pago equivale a: C$ <span x-text="valorCurPago.toFixed(2)"></span></p>

                    <!-- Pagos agregados -->
                    <div class="border border-gray-200 rounded-xl overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2 text-xs font-bold text-gray-500 uppercase">Pagos Registrados</div>
                        <template x-if="payments.length > 0">
                            <div class="divide-y divide-gray-100">
                                <template x-for="(p, i) in payments" :key="i">
                                    <div class="flex items-center justify-between px-4 py-2.5 text-sm">
                                        <div>
                                            <span class="font-bold text-gray-900" x-text="p.metodo.charAt(0).toUpperCase() + p.metodo.slice(1)"></span>
                                            <span class="text-gray-400" x-text="' · ' + p.moneda.toUpperCase()"></span>
                                        </div>
                                        <div class="flex items-center gap-3">
                                            <span class="font-bold" x-text="(p.moneda === 'usd' ? '$' : 'C$') + ' ' + Number(p.monto).toFixed(2)"></span>
                                            <button @click="removePayment(i)" class="text-red-500 hover:text-red-700 font-bold cursor-pointer">&times;</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <div x-show="payments.length === 0" class="px-4 py-6 text-center text-sm text-gray-400">Aún no agregas pagos.</div>
                    </div>

                    <!-- Vuelto -->
                    <div x-show="parseFloat(vuelto) > 0" class="bg-emerald-50 border border-emerald-200 p-4 rounded-xl space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-bold text-emerald-800">Vuelto a entregar</span>
                            <span class="text-2xl font-black text-emerald-700" x-text="vueltoMostrar"></span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <label class="text-xs font-bold text-emerald-700">Entregar el cambio en:</label>
                            <div class="flex gap-2">
                                <button type="button" @click="changeCurrency = 'nio'"
                                        class="px-3 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer"
                                        :class="changeCurrency === 'nio' ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-emerald-300 bg-white text-emerald-700 hover:bg-emerald-100'">
                                    Córdobas (C$)
                                </button>
                                <button type="button" @click="changeCurrency = 'usd'"
                                        class="px-3 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer"
                                        :class="changeCurrency === 'usd' ? 'bg-blue-600 border-blue-600 text-white' : 'border-blue-300 bg-white text-blue-700 hover:bg-blue-100'">
                                    Dólares (US$)
                                </button>
                            </div>
                        </div>
                        <p x-show="changeCurrency === 'usd'" class="text-[11px] text-emerald-700 italic">
                            Se descontarán dólares físicos de la caja. Requiere tener saldo USD disponible.
                        </p>
                    </div>

                </div>

                <!-- Acciones -->
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-row-reverse gap-3">
                    <button @click="checkout()" :disabled="procesando || payments.length === 0 || totalRecibidoNio < parseFloat(calculateTotal())"
                            class="btn btn-primary py-3 flex-1 disabled:opacity-50 disabled:cursor-not-allowed">
                        Confirmar Venta
                    </button>
                    <button @click="checkoutOpen = false" type="button" class="btn btn-secondary">Cancelar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== MODAL: SELECTOR DE VARIANTE (Fase 1 Administración) ===== -->
    <div x-show="modalVariante.open" style="display: none;" class="fixed inset-0 z-[85] overflow-y-auto bg-gray-900/60 backdrop-blur-sm">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
                <div class="bg-emerald-800 text-white px-6 py-4">
                    <h3 class="text-lg font-bold" x-text="modalVariante.servicio?.name"></h3>
                    <p class="text-emerald-200 text-xs">Elige la variante para el precio</p>
                </div>

                <div class="p-4 space-y-2">
                    <button type="button" @click="agregarBase()"
                            class="w-full flex items-center justify-between bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-lg px-4 py-3 transition">
                        <span class="font-bold text-sm text-gray-800">Precio base</span>
                        <span class="font-bold text-emerald-700" x-text="'C$ ' + parseFloat(modalVariante.servicio?.price || 0).toFixed(2)"></span>
                    </button>

                    <template x-for="variante in (modalVariante.servicio?.variantes || [])" :key="variante.id">
                        <button type="button" @click="agregarConVariante(variante)"
                                class="w-full flex items-center justify-between bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg px-4 py-3 transition">
                            <span class="font-bold text-sm text-gray-800" x-text="variante.name"></span>
                            <span class="font-bold text-emerald-700" x-text="'C$ ' + parseFloat(variante.price).toFixed(2)"></span>
                        </button>
                    </template>
                </div>

                <div class="px-6 py-3 bg-gray-50 border-t border-gray-100 text-right">
                    <button @click="modalVariante = { open: false, servicio: null }" type="button" class="btn btn-secondary">Cancelar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== MODAL: CONSUMO REAL DE INSUMOS (BOM dinámico) ===== -->
    <div x-show="modalConsumo.open" style="display: none;" class="fixed inset-0 z-[85] overflow-y-auto bg-gray-900/60 backdrop-blur-sm">
        <div class="flex items-center justify-center min-h-screen px-4 py-8">
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
                <div class="bg-blue-700 text-white px-6 py-4">
                    <h3 class="text-lg font-bold">Consumo Real de Insumos</h3>
                    <p class="text-blue-200 text-xs" x-text="modalConsumo.item?.producto || ''"></p>
                </div>

                <div class="p-5 space-y-3">
                    <p class="text-xs text-gray-500">
                        Ajusta cuánto producto <strong>realmente</strong> gastó el estilista. El inventario se descontará con estos valores exactos (la fórmula estándar queda como referencia).
                    </p>

                    <template x-for="(fila, i) in modalConsumo.filas" :key="fila.item_id">
                        <div class="flex items-center justify-between gap-3 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            <div class="flex-1">
                                <div class="text-sm font-bold text-gray-800" x-text="fila.producto"></div>
                                <div class="text-[11px] text-gray-400" x-text="'Estándar: ' + fila.estandar + ' ' + fila.unit_measure"></div>
                            </div>
                            <input type="text" inputmode="decimal" x-model="fila.real"
                                   class="w-24 text-center shadow-sm border border-gray-300 rounded py-1 px-2 text-sm font-bold text-blue-700">
                            <span class="text-xs text-gray-500" x-text="fila.unit_measure"></span>
                        </div>
                    </template>

                    <p x-show="modalConsumo.filas.length === 0" class="text-center text-sm text-gray-400 py-4">
                        Este servicio no tiene fórmula de insumos configurada.
                    </p>
                </div>

                <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-row-reverse gap-2">
                    <button @click="guardarConsumo()" type="button" class="btn btn-primary">Aplicar Consumo</button>
                    <button @click="modalConsumo = { open: false, index: null, item: null, filas: [] }" type="button" class="btn btn-secondary">Cancelar</button>
                </div>
            </div>
        </div>
    </div>
</div>

@php
    // Datos para Alpine: variantes de precio y fórmulas (BOM) por servicio.
    $serviciosData = $servicios->map(function ($servicio) {
        return [
            'id' => $servicio->id,
            'name' => $servicio->name,
            'composition_reference' => \App\Services\CapturaConsumoService::activa()
                ? app(\App\Services\CapturaConsumoService::class)->referenciaDisponible($servicio->id) : null,
            'price' => (float) $servicio->price,
            'variantes' => $servicio->variantes->where('is_active', true)->map(function ($variante) {
                return [
                    'id' => $variante->id,
                    'name' => $variante->name,
                    'price' => (float) $variante->price,
                ];
            })->values(),
            'formulas' => $servicio->formulas->map(function ($formula) {
                return [
                    'item_id' => $formula->item_id,
                    'producto' => $formula->articulo?->producto ?? '',
                    'unit_measure' => $formula->articulo?->unit_measure ?: 'ml',
                    'quantity_used' => (float) $formula->quantity_used,
                ];
            })->values(),
        ];
    })->values();
@endphp

<script>
    window.posServicios = @json($serviciosData);
    window.posSharedContract = @json($contratoCompartido ?? false);
    window.posSharedParticipants = @json($participantesCompartidos ?? []);
</script>

<script>
    function posSystem() {
        return {
            cart: [],
            sharedContract: window.posSharedContract === true,
            sharedParticipants: window.posSharedParticipants || [],
            creationKey: null,
            documentRevision: null,
            contractPayload() {
                if (!this.sharedContract) return {};
                this.creationKey ||= window.crypto.randomUUID();
                return { service_contract_version: 1, creation_key: this.creationKey, document_revision: this.documentRevision };
            },
            discount: 0,
            discountMotivo: '',
            // D7: Álvaro (propietario) solo escribe el motivo; los demás roles además teclean el PIN de un autorizador.
            requierePinDescuento: @json(auth()->user()->role !== 'alvaro'),
            /**
             * Devuelve los campos extra del envío ({} si no hay descuento manual), o null si se cancela/falta el motivo.
             * El PIN se pide con el modal global y nunca se guarda: viaja solo en este envío.
             */
            autorizarDescuento() {
                return new Promise((resolve) => {
                    if (this.cobroId || !(parseFloat(this.discount) > 0)) return resolve({});
                    const motivo = String(this.discountMotivo || '').trim();
                    if (motivo.length < 5) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: 'Escribe el motivo del descuento (mínimo 5 caracteres).' }));
                        return resolve(null);
                    }
                    if (!this.requierePinDescuento) return resolve({ motivo_descuento: motivo });
                    window.dispatchEvent(new CustomEvent('open-pin', { detail: {
                        mensaje: 'Un descuento manual requiere el PIN de un autorizador (Álvaro o su delegado).',
                        callback: (pin) => resolve({ motivo_descuento: motivo, pin_supervisor: pin }),
                    } }));
                });
            },
            mensajeDeError(data, base) {
                const primero = data && data.errors ? Object.values(data.errors).flat()[0] : null;
                return (data && data.error) || primero || base;
            },
            clientId: '',

            // FASE 1 ADMINISTRACIÓN: catálogo con variantes y fórmulas para el POS
            serviciosData: window.posServicios || [],
            modalVariante: { open: false, servicio: null },
            modalConsumo: { open: false, index: null, item: null, filas: [] },

            // CICLO DE VIDA DEL DOCUMENTO
            esCredito: false,
            draftId: null,   // cotización cargada (se transforma en venta al confirmar)
            cobroId: null,   // factura emitida en proceso de cobro (detalle bloqueado)

            // NUEVOS VALORES POR DEFECTO
            currency: 'nio',
            exchangeRate: 36.50,
            paymentMethod: 'efectivo',

            // Doble envío: cobro en curso y clave del cobro (se renueva al terminar o si el servidor lo rechaza)
            procesando: false,
            claveEnvio: null,

            // === CHECKOUT MODAL (PAGOS MIXTOS) ===
            checkoutOpen: false,
            payments: [],
            curMetodo: 'efectivo',
            curMoneda: 'nio',
            curTasa: 36.50,
            curMonto: 0,
            changeCurrency: 'nio',
            denomNio: [200, 500, 1000, 2000, 5000],
            denomUsd: [5, 10, 20, 50, 100],

            get faltante() {
                return Math.max(0, (parseFloat(this.calculateTotal()) - this.totalRecibidoNio)).toFixed(2);
            },
            get totalRecibidoNio() {
                return this.payments.reduce((sum, p) => sum + (p.moneda === 'usd' ? (p.monto * p.tasa) : p.monto), 0);
            },
            get vuelto() {
                let exceso = (this.totalRecibidoNio - parseFloat(this.calculateTotal()));
                return exceso > 0 ? exceso.toFixed(2) : '0.00';
            },
            // Tasa de referencia del vuelto: la del primer pago en USD o la tasa actual
            get tasaRef() {
                let pagoUsd = this.payments.find(p => p.moneda === 'usd');
                return pagoUsd ? pagoUsd.tasa : (this.curTasa || this.exchangeRate || 1);
            },
            get vueltoMostrar() {
                let v = parseFloat(this.vuelto);
                return this.changeCurrency === 'usd'
                    ? '$ ' + (v / this.tasaRef).toFixed(2)
                    : 'C$ ' + v.toFixed(2);
            },
            get valorCurPago() {
                return this.curMoneda === 'usd' ? (this.curMonto * this.curTasa) : this.curMonto;
            },

            openCheckout() {
                if (this.cart.length === 0) return;
                if (this.currency === 'usd' && (this.exchangeRate <= 0 || !this.exchangeRate)) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Debes ingresar una tasa de cambio válida.' }));
                    return;
                }
                this.payments = [];
                this.curMetodo = 'efectivo';
                this.curMoneda = 'nio';
                this.curTasa = this.exchangeRate || 36.50;
                this.curMonto = 0;
                this.changeCurrency = 'nio';
                this.checkoutOpen = true;
            },

            setDenom(val) {
                this.curMonto = val;
            },

            addPayment() {
                let monto = parseFloat(this.curMonto) || 0;
                if (monto <= 0) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Ingresa un monto o usa un botón de denominación.' }));
                    return;
                }
                this.payments.push({
                    metodo: this.curMetodo,
                    moneda: this.curMoneda,
                    monto: monto,
                    tasa: this.curMoneda === 'usd' ? (this.curTasa || 1) : 1
                });
                this.curMonto = 0;
            },

            removePayment(index) {
                this.payments.splice(index, 1);
            },

            async init() {
                const urlParams = new URLSearchParams(window.location.search);
                const appointmentId = urlParams.get('appointment_id');

                if (appointmentId) {
                    this.clientId = urlParams.get('client_id') || '';

                    // Multi-estilista: la agenda envía stylist_ids separados por coma.
                    // Se crea una línea por estilista dividiendo el precio del servicio,
                    // igual que el flujo histórico de facturación de citas.
                    const base = {
                        id: parseInt(urlParams.get('service_id')),
                        producto: urlParams.get('service_name'),
                        type: 'servicio',
                        quantity: 1,
                        appointment_id: parseInt(appointmentId),
                        composition_reference: this.servicioInfo(parseInt(urlParams.get('service_id')))?.composition_reference || null,
                    };
                    const price = parseFloat(urlParams.get('price'));
                    const stylistIds = (urlParams.get('stylist_ids') || urlParams.get('stylist_id') || '')
                        .split(',').map(Number).filter(n => n > 0);

                    if (this.sharedContract) {
                        this.cart.push({ ...base, precio_c: price, performance_key: window.crypto.randomUUID(), participants: stylistIds });
                    } else if (stylistIds.length > 0) {
                        const centavos = Math.round(price * 100);
                        stylistIds.forEach((sid, index) => this.cart.push({ ...base,
                            precio_c: (Math.floor(centavos / stylistIds.length) + (index < centavos % stylistIds.length ? 1 : 0)) / 100,
                            stylist_id: sid }));
                    } else {
                        this.cart.push({ ...base, precio_c: price });
                    }

                    window.history.replaceState(null, null, window.location.pathname);
                    return;
                }

                // CICLO DE VIDA: cargar una cotización o cobrar una factura emitida
                const draftId = urlParams.get('draft_id');
                const cobroId = urlParams.get('cobro_id');
                if (draftId || cobroId) {
                    await this.cargarDocumento(draftId || cobroId, !!cobroId);
                }
            },

            async cargarDocumento(id, esCobro) {
                try {
                    const r = await fetch('/ventas/' + id + '/documento', { headers: { 'Accept': 'application/json' } });
                    const doc = await r.json();
                    if (!r.ok) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: doc.error || 'No se pudo cargar el documento.' }));
                        return;
                    }
                    this.cart = doc.items;
                    this.sharedContract = doc.service_contract_version === 1;
                    this.creationKey = doc.creation_key || null;
                    this.documentRevision = doc.document_revision || null;
                    this.clientId = doc.client_id || '';
                    this.discount = doc.discount || 0;
                    if (esCobro) {
                        this.cobroId = doc.id;
                    } else {
                        this.draftId = doc.id;
                    }
                    window.dispatchEvent(new CustomEvent('notify', { detail: esCobro ? 'Factura #' + doc.id + ' lista para cobrar.' : 'Cotización #' + doc.id + ' cargada.' }));
                    window.history.replaceState(null, null, window.location.pathname);
                } catch (error) { console.error(error); }
            },

            onConfirmar() {
                if (this.cart.length === 0) return;
                // Venta a crédito: no hay modal de cobro, se emite directamente con CxC
                if (this.esCredito && !this.cobroId) {
                    if (!this.clientId) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: 'Asigna un cliente para facturar a crédito (se documenta su cuenta por cobrar).' }));
                        return;
                    }
                    this.enviarCredito();
                    return;
                }
                this.openCheckout();
            },

            async saveDraft() {
                if (this.cart.length === 0) return;
                try {
                    let response = await fetch('/sales', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                        },
                        body: JSON.stringify({
                            ...this.contractPayload(),
                            cart: this.cart,
                            discount: this.discount,
                            client_id: this.clientId !== '' ? this.clientId : null,
                            action: 'cotizar',
                            draft_id: this.draftId
                        })
                    });
                    let data = await response.json();
                    if (response.ok) {
                        window.dispatchEvent(new CustomEvent('notify', { detail: '¡Cotización #' + data.sale_id + ' guardada (sin afectar inventario).' }));
                        this.limpiarCaja();
                        window.open('/ventas/' + data.sale_id + '/ticket', '_blank');
                    } else {
                        window.dispatchEvent(new CustomEvent('notify', { detail: 'Error al guardar la cotización: ' + (data.error || 'Verifica los datos.') }));
                    }
                } catch (error) { console.error(error); }
            },

            async enviarCredito() {
                const autorizacion = await this.autorizarDescuento();
                if (autorizacion === null) return;
                try {
                    let response = await fetch('/sales', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                        },
                        body: JSON.stringify({
                            ...this.contractPayload(),
                            cart: this.cart,
                            discount: this.discount,
                            client_id: this.clientId,
                            action: 'credito',
                            draft_id: this.draftId,
                            ...autorizacion
                        })
                    });
                    let data = await response.json();
                    if (response.ok) {
                        // FLUJO DE PRE-APROBACIÓN: si la venta quedó retenida (raro en crédito pero posible)
                        if (data.pendiente_aprobacion) {
                            window.dispatchEvent(new CustomEvent('notify', { 
                                detail: 'Factura hecha con éxito, a espera de la confirmación del gerente para realizar la venta y guardarla en contabilidad.' 
                            }));
                            (data.notificaciones || []).forEach(function (n, i) {
                                setTimeout(function () {
                                    window.dispatchEvent(new CustomEvent('notify', { detail: n }));
                                }, 900 + (i * 1500));
                            });
                            this.limpiarCaja();
                            return;
                        }
                        window.dispatchEvent(new CustomEvent('notify', { detail: '¡Factura #' + data.sale_id + ' emitida a crédito (CxC)!' }));
                        (data.notificaciones || []).forEach(function (n, i) {
                            setTimeout(function () {
                                window.dispatchEvent(new CustomEvent('notify', { detail: n }));
                            }, 900 + (i * 1500));
                        });
                        this.limpiarCaja();
                        window.open('/ventas/' + data.sale_id + '/ticket', '_blank');
                    } else {
                        window.dispatchEvent(new CustomEvent('notify', { detail: 'Error: ' + this.mensajeDeError(data, 'Verifica los datos.') }));
                    }
                } catch (error) { console.error(error); }
            },

            nuevaClaveEnvio() {
                if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
                const b = window.crypto.getRandomValues(new Uint8Array(16));
                b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
                const h = Array.from(b, x => x.toString(16).padStart(2, '0')).join('');
                return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
            },

            limpiarCaja() {
                this.claveEnvio = null;
                this.cart = [];
                this.discount = 0;
                this.discountMotivo = '';
                this.clientId = '';
                this.currency = 'nio';
                this.payments = [];
                this.checkoutOpen = false;
                this.esCredito = false;
                this.draftId = null;
                this.creationKey = null;
                this.documentRevision = null;
                this.cobroId = null;
            },

            // =========================================================
            // FASE 1 ADMINISTRACIÓN: VARIANTES DE PRECIO Y CONSUMO REAL
            // =========================================================

            // Info del servicio (variantes/fórmulas); null para productos
            servicioInfo(id) {
                return this.serviciosData.find(s => s.id === id) || null;
            },

            clicServicio(id) {
                if (this.cobroId) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Al cobrar una factura a crédito el detalle no puede modificarse.' }));
                    return;
                }
                const servicio = this.servicioInfo(id);
                if (!servicio) return;

                // Servicio con variantes: primero se elige Corto/Medio/Largo
                if (servicio.variantes && servicio.variantes.length > 0) {
                    this.modalVariante = { open: true, servicio: servicio };
                    return;
                }

                this.addItem({ id: servicio.id, producto: servicio.name, precio_c: servicio.price, type: 'servicio' });
            },

            agregarBase() {
                const servicio = this.modalVariante.servicio;
                if (!servicio) return;
                this.addItem({ id: servicio.id, producto: servicio.name, precio_c: servicio.price, type: 'servicio' });
                this.modalVariante = { open: false, servicio: null };
            },

            agregarConVariante(variante) {
                const servicio = this.modalVariante.servicio;
                if (!servicio) return;
                this.addItem({
                    id: servicio.id,
                    producto: servicio.name + ' (' + variante.name + ')',
                    precio_c: variante.price,
                    type: 'servicio',
                    variant_id: variante.id
                });
                this.modalVariante = { open: false, servicio: null };
            },

            abrirConsumo(index) {
                if (this.cobroId) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Al cobrar una factura a crédito el detalle no puede modificarse.' }));
                    return;
                }
                const item = this.cart[index];
                const servicio = item ? this.servicioInfo(item.id) : null;

                if (!servicio || !servicio.formulas || servicio.formulas.length === 0) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Este servicio no tiene fórmula de insumos configurada.' }));
                    return;
                }

                // Precargar: consumos ya guardados (cotización cargada) o estándar
                const previos = item.consumo || [];
                this.modalConsumo = {
                    open: true,
                    index: index,
                    item: item,
                    filas: servicio.formulas.map(function (f) {
                        const previo = previos.find(c => c.item_id === f.item_id);
                        return {
                            item_id: f.item_id,
                            producto: f.producto,
                            unit_measure: f.unit_measure,
                            estandar: f.quantity_used,
                            real: previo ? previo.cantidad : f.quantity_used
                        };
                    })
                };
            },

            guardarConsumo() {
                const item = this.cart[this.modalConsumo.index];
                if (item) {
                    const rows = [];
                    for (const f of this.modalConsumo.filas) {
                        const raw = String(f.real ?? '').trim();
                        if (!/^\d+(?:\.\d{1,2})?$/.test(raw) || !Number.isFinite(Number(raw)) || Number(raw) > 99999999.99) {
                            window.dispatchEvent(new CustomEvent('notify', { detail: `${f.producto}: indique una cantidad válida, no negativa y con máximo dos decimales.` }));
                            return;
                        }
                        rows.push({ item_id: f.item_id, cantidad: raw });
                    }
                    item.consumo = rows;
                }
                this.modalConsumo = { open: false, index: null, item: null, filas: [] };
            },

            addItem(product) {
                if (this.cobroId) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Al cobrar una factura a crédito el detalle no puede modificarse.' }));
                    return;
                }
                // Dos líneas con misma variante se acumulan; variantes distintas son líneas separadas
                let existingItem = this.cart.find(item =>
                    item.id === product.id && item.type === product.type &&
                    (item.variant_id || null) === (product.variant_id || null) && (!this.sharedContract || product.type !== 'servicio')
                );
                if (existingItem) {
                    existingItem.quantity++;
                } else {
                    this.cart.push({
                        id: product.id,
                        producto: product.producto,
                        precio_c: product.precio_c,
                        type: product.type,
                        quantity: 1,
                        variant_id: product.variant_id || null,
                        consumo: product.consumo || null,
                        composition_reference: product.composition_reference || this.servicioInfo(product.id)?.composition_reference || null,
                        ...(this.sharedContract && product.type === 'servicio' ? { performance_key: window.crypto.randomUUID(), participants: [] } : {})
                    });
                }
            },

            removeItem(index) {
                if (this.sharedContract && this.draftId) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Para retirar una prestación guardada, anula explícitamente la propuesta sin efectos y crea otra. Los demás detalles se conservan.' }));
                    return;
                }
                if (this.cobroId) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Al cobrar una factura a crédito el detalle no puede modificarse.' }));
                    return;
                }
                this.cart.splice(index, 1);
            },

            calculateSubtotal() {
                return this.cart.reduce((sum, item) => sum + (item.precio_c * item.quantity), 0).toFixed(2);
            },

            calculateTotal() {
                let subtotal = this.cart.reduce((sum, item) => sum + (item.precio_c * item.quantity), 0);
                let finalTotal = subtotal - (this.discount || 0);
                return finalTotal > 0 ? finalTotal.toFixed(2) : '0.00';
            },

            async checkout() {
                if (this.cart.length === 0) return;

                // Requiere al menos un pago y que el saldo esté cubierto
                if (this.payments.length === 0) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Agrega al menos un método de pago.' }));
                    return;
                }
                if (this.totalRecibidoNio < parseFloat(this.calculateTotal())) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: 'Falta cubrir el monto: C$ ' + this.faltante }));
                    return;
                }

                // D7: descuento manual = motivo + PIN de autorizador (Álvaro solo motivo). Nada se envía sin ello.
                const autorizacion = await this.autorizarDescuento();
                if (autorizacion === null) return;

                // Doble clic o doble envío: un solo cobro en curso y una clave por cobro.
                if (this.procesando) return;
                this.procesando = true;
                if (!this.claveEnvio) this.claveEnvio = this.nuevaClaveEnvio();

                // Pago principal (legacy) derivado del primer pago
                let primario = this.payments[0];

                const payloadPagos = this.payments.map(p => ({
                    metodo: p.metodo,
                    moneda: p.moneda,
                    monto: p.monto,
                    tasa: p.moneda === 'usd' ? (p.tasa || this.exchangeRate) : 1
                }));
                const payloadVuelto = parseFloat(this.vuelto) > 0 ? this.changeCurrency : 'nio';

                // Cobro de factura a crédito: endpoint dedicado, el detalle ya existe
                const url = this.cobroId ? ('/ventas/' + this.cobroId + '/cobrar') : '/sales';
                const body = this.cobroId
                    ? { payments: payloadPagos, change_currency: payloadVuelto }
                    : {
                        ...this.contractPayload(),
                        cart: this.cart,
                        discount: this.discount,
                        client_id: this.clientId !== '' ? this.clientId : null,
                        action: 'pagar',
                        draft_id: this.draftId,
                        ...autorizacion,

                        // Doble envío: la misma clave hasta que el cobro termine; el servidor no crea dos ventas.
                        clave_envio: this.claveEnvio,

                        // PAGOS MIXTOS: arreglo de pagos
                        payments: payloadPagos,

                        // Vuelto multimoneda: moneda en la que se entrega el cambio
                        change_currency: payloadVuelto,

                        // Primary (compatibilidad)
                        payment_method: primario.metodo,
                        currency: primario.moneda,
                        exchange_rate: primario.moneda === 'usd' ? (primario.tasa || this.exchangeRate) : 1
                    };

                try {
                    let response = await fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                        },
                        body: JSON.stringify(body)
                    });

                    if (response.ok) {
                        let data = await response.json();

                        // FLUJO DE PRE-APROBACIÓN: si la venta quedó retenida, NO se abre ticket
                        if (data.pendiente_aprobacion) {
                            window.dispatchEvent(new CustomEvent('notify', { 
                                detail: 'Factura hecha con éxito, a espera de la confirmación del gerente para realizar la venta y guardarla en contabilidad.' 
                            }));
                            // Notificaciones del backend
                            (data.notificaciones || []).forEach(function (n, i) {
                                setTimeout(function () {
                                    window.dispatchEvent(new CustomEvent('notify', { detail: n }));
                                }, 900 + (i * 1500));
                            });
                            this.limpiarCaja();
                            this.checkoutOpen = false;
                            return;
                        }

                        // Venta aprobada directamente (supervisor o monto bajo): flujo normal
                        window.dispatchEvent(new CustomEvent('notify', { detail: '¡Factura procesada con éxito!' }));

                        // Notificaciones del backend (ej. periodo contable autogenerado)
                        (data.notificaciones || []).forEach(function (n, i) {
                            setTimeout(function () {
                                window.dispatchEvent(new CustomEvent('notify', { detail: n }));
                            }, 900 + (i * 1500));
                        });

                        // Limpiamos la caja y cerramos el modal
                        this.limpiarCaja();

                        window.open('/ventas/' + data.sale_id + '/ticket', '_blank');
                    } else {
                        // El servidor rechazó el cobro (no se creó la venta): el próximo intento lleva una clave nueva.
                        this.claveEnvio = null;
                        let data = await response.json();
                        window.dispatchEvent(new CustomEvent('notify', { detail: 'Error al guardar: ' + this.mensajeDeError(data, 'Verifica los datos.') }));
                    }
                } catch (error) {
                    // Sin respuesta (red): se conserva la clave para que reintentar no cree una segunda venta.
                    console.error('Error:', error);
                } finally {
                    this.procesando = false;
                }
            }
        }
    }
</script>

@endif

@endsection
