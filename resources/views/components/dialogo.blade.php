{{--
    DIÁLOGO ÚNICO DEL SISTEMA (resources/js/dialogo.js).
    Reemplaza a alert(), confirm(), prompt(), al modal de confirmación y al del PIN de supervisor.
    Modos: aviso, confirmar, motivo (texto con mínimo de caracteres) y pin.
--}}
<div x-data="dialogoSistema"
     @dialogo-abrir.window="encolar($event.detail)"
     @open-pin.window="encolar({ modo: 'pin', mensaje: $event.detail?.mensaje, form: $event.detail?.form, callback: $event.detail?.callback })"
     @open-confirm.window="confirmarLegado($event.detail)"
     @keydown.escape.window="cancelar()"
     x-cloak x-show="abierto" style="display: none;" class="fixed inset-0 z-[110] overflow-y-auto"
     role="dialog" aria-modal="true" :aria-label="titulo">
    <div class="flex items-center justify-center min-h-screen px-4 text-center">
        <div x-show="abierto" @click="cancelar()" class="fixed inset-0 bg-gray-900/70 backdrop-blur-sm"></div>
        <div x-show="abierto"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100" x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
             class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md z-10 overflow-hidden text-left">

            <div class="px-6 pt-6 pb-2">
                <div class="flex items-start gap-4">
                    <div class="flex-shrink-0 flex items-center justify-center h-11 w-11 rounded-full"
                         :class="modo === 'pin' ? 'bg-gray-900' : (tipo === 'error' || peligro ? 'bg-red-100' : (tipo === 'exito' ? 'bg-emerald-100' : 'bg-amber-100'))">
                        <svg x-show="modo === 'pin'" class="h-6 w-6 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                        <svg x-show="modo !== 'pin' && tipo === 'exito'" class="h-6 w-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <svg x-show="modo !== 'pin' && tipo !== 'exito'" class="h-6 w-6" :class="tipo === 'error' || peligro ? 'text-red-600' : 'text-amber-600'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-lg font-bold text-gray-900" x-text="titulo"></h3>
                        <p class="mt-1 text-sm text-gray-600 whitespace-pre-line break-words" x-text="mensaje"></p>
                    </div>
                </div>
            </div>

            <form @submit.prevent="aceptar()">
                <div class="px-6 py-3" x-show="modo === 'motivo' || modo === 'pin'">
                    <template x-if="modo === 'motivo'">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1 uppercase tracking-wide">Motivo</label>
                            <textarea x-ref="campo" x-model="valor" rows="3" maxlength="500"
                                      class="w-full shadow-sm border border-gray-300 rounded-xl py-2 px-3 text-sm focus:ring-2 focus:ring-gray-900 focus:border-gray-900"
                                      placeholder="Escriba el motivo"
                                      @keydown.enter.prevent="if (!$event.shiftKey) aceptar()"></textarea>
                            <p class="text-[11px] text-gray-400 mt-1" x-text="'Obligatorio, mínimo ' + minimo + ' caracteres. Queda registrado en la bitácora.'"></p>
                        </div>
                    </template>
                    <template x-if="modo === 'pin'">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1 uppercase tracking-wide">PIN de autorización</label>
                            <input x-ref="campo" x-model="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="6"
                                   placeholder="••••"
                                   class="w-full text-center text-2xl font-black tracking-[0.5em] shadow-sm border border-gray-300 rounded-xl py-3 px-3 focus:ring-2 focus:ring-gray-900 focus:border-gray-900">
                            <p class="text-[11px] text-gray-400 mt-1">El mensaje de arriba indica qué PIN vale en esta acción. Cada uso queda registrado en la bitácora.</p>
                        </div>
                    </template>
                    <p class="text-xs text-red-600 font-semibold mt-2" x-show="error" x-text="error" x-cloak></p>
                </div>

                <div class="px-6 py-4 mt-2 flex flex-row-reverse gap-3 bg-gray-50 border-t border-gray-100">
                    <button type="submit" x-ref="ok"
                            :class="claseOk()" class="flex-1" x-text="textoOk"></button>
                    <button type="button" x-show="modo !== 'aviso'" @click="cancelar()" class="btn btn-secondary">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>
