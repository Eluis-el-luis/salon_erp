/**
 * DIÁLOGO ÚNICO DEL SISTEMA.
 *
 * Un solo modal (resources/views/components/dialogo.blade.php) reemplaza a alert(), confirm(), prompt(),
 * al antiguo modal de confirmación del layout y al modal del PIN de supervisor. No cambia ninguna
 * validación del servidor: solo pide el dato (motivo, confirmación o PIN) con el diseño del sistema.
 *
 * API global (todas devuelven una Promesa; si hay un diálogo abierto, los siguientes esperan su turno):
 *   Dialogo.aviso(mensaje, { titulo, tipo: 'error' | 'info' | 'exito' })  -> Promise<void>
 *   Dialogo.confirmar(mensaje, { titulo, textoOk, peligro })                 -> Promise<boolean>
 *   Dialogo.motivo(mensaje, { titulo, minimo = 5, textoOk })                -> Promise<string|null>
 *   Dialogo.pin({ mensaje, form, callback })                                 -> (sin retorno; ver abajo)
 *
 * Eventos de ventana que se conservan por compatibilidad:
 *   'open-confirm' { message, action }  confirma y ejecuta action()
 *   'open-pin'     { mensaje, form?, callback? }
 *       con `form`: inserta el input oculto `pin_supervisor` y envía el formulario;
 *       con `callback`: entrega el PIN al flujo que abrió el modal (fetch/JSON).
 *
 * Formularios declarativos (sin JavaScript en la vista): al enviarlos, el diálogo pide primero el motivo
 * y después la confirmación, copia el motivo al campo y envía.
 *   <form data-dialogo-motivo="Motivo de la reversión" data-dialogo-confirmar="¿Cerrar el periodo?" ...>
 *     <input type="hidden" name="motivo">
 *   atributos opcionales: data-dialogo-campo (nombre del campo, por defecto "motivo"),
 *   data-dialogo-titulo, data-dialogo-peligro (sin valor: botón rojo).
 *
 * El PIN lo valida siempre el servidor (App\Traits\AutorizaPinSupervisor). Aquí solo se comprueba la forma.
 */
const MOTIVO_MINIMO = 5;

const abrir = (detalle) => new Promise((resolve) => {
    window.dispatchEvent(new CustomEvent('dialogo-abrir', { detail: { ...detalle, resolve } }));
});

export const Dialogo = {
    aviso: (mensaje, opciones = {}) => abrir({ modo: 'aviso', mensaje, tipo: 'info', ...opciones }),
    confirmar: (mensaje, opciones = {}) => abrir({ modo: 'confirmar', mensaje, ...opciones }),
    motivo: (mensaje, opciones = {}) => abrir({ modo: 'motivo', mensaje, minimo: MOTIVO_MINIMO, ...opciones }),
    pin: (detalle = {}) => { abrir({ modo: 'pin', ...detalle }); },
};

/** Alpine: estado del único modal. Una cola evita que dos diálogos se pisen. */
export default () => ({
    abierto: false,
    modo: 'aviso',
    tipo: 'info',
    titulo: '',
    mensaje: '',
    textoOk: 'Aceptar',
    peligro: false,
    minimo: MOTIVO_MINIMO,
    valor: '',
    pin: '',
    error: '',
    actual: null,
    cola: [],

    encolar(detalle) {
        this.cola.push(detalle);
        if (!this.abierto) this.siguiente();
    },

    /** Evento antiguo 'open-confirm' { message, action }: confirma y ejecuta action(). */
    confirmarLegado(d) {
        this.encolar({
            modo: 'confirmar',
            mensaje: d.message,
            resolve: (ok) => { if (ok && typeof d.action === 'function') d.action(); },
        });
    },

    claseOk() {
        if (this.modo === 'pin') return 'btn bg-gray-900 hover:bg-black text-white font-bold';
        return this.peligro ? 'btn btn-danger' : 'btn btn-primary';
    },

    siguiente() {
        const d = this.cola.shift();
        if (!d) {
            this.abierto = false;
            this.actual = null;
            return;
        }
        this.actual = d;
        this.modo = d.modo;
        this.tipo = d.tipo || 'info';
        this.mensaje = d.mensaje || '';
        this.peligro = !!d.peligro;
        this.minimo = d.minimo || MOTIVO_MINIMO;
        this.valor = '';
        this.pin = '';
        this.error = '';
        this.titulo = d.titulo || ({
            aviso: this.tipo === 'error' ? 'No se pudo completar' : 'Aviso',
            confirmar: 'Confirmar acción',
            motivo: 'Motivo requerido',
            pin: 'Autorización de supervisor',
        }[d.modo]);
        if (d.modo === 'pin' && !d.mensaje) this.mensaje = 'Esta acción requiere autorización con PIN de supervisor.';
        this.textoOk = d.textoOk || ({ aviso: 'Entendido', confirmar: 'Sí, continuar', motivo: 'Continuar', pin: 'Autorizar' }[d.modo]);
        this.abierto = true;
        this.$nextTick(() => {
            const campo = this.$refs.campo;
            if (campo && this.modo !== 'aviso' && this.modo !== 'confirmar') campo.focus();
            else if (this.$refs.ok) this.$refs.ok.focus();
        });
    },

    /** Cierra el diálogo actual entregando `resultado` a quien lo abrió y pasa al siguiente de la cola. */
    terminar(resultado) {
        const d = this.actual;
        this.actual = null;
        this.abierto = false;
        if (d && typeof d.resolve === 'function') d.resolve(resultado);
        // Solo avanza si ya había otro esperando. Un diálogo que quien llamó abra al recibir el resultado
        // (motivo y luego confirmación) entra por encolar(), que lo muestra al estar libre; avanzar en un
        // temporizador lo cerraría apenas abierto.
        if (this.cola.length) this.siguiente();
    },

    aceptar() {
        this.error = '';

        if (this.modo === 'motivo') {
            const texto = (this.valor || '').trim();
            if (texto.length < this.minimo) {
                this.error = 'El motivo debe tener al menos ' + this.minimo + ' caracteres.';
                return;
            }
            return this.terminar(texto);
        }

        if (this.modo === 'pin') {
            if (!/^\d{4,6}$/.test(this.pin || '')) {
                this.error = 'El PIN debe tener entre 4 y 6 dígitos.';
                return;
            }
            const d = this.actual;
            const pin = this.pin;
            if (d && d.form) {
                let input = d.form.querySelector('input[name="pin_supervisor"]');
                if (!input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'pin_supervisor';
                    d.form.appendChild(input);
                }
                input.value = pin;
                this.actual = null;
                this.abierto = false;
                d.form.submit();
                if (this.cola.length) this.siguiente();
                return;
            }
            if (d && typeof d.callback === 'function') {
                this.terminar(null);
                d.callback(pin);
                return;
            }
            return this.terminar(null);
        }

        return this.terminar(this.modo === 'confirmar' ? true : undefined);
    },

    cancelar() {
        if (!this.abierto) return;
        this.terminar(this.modo === 'confirmar' ? false : (this.modo === 'motivo' ? null : undefined));
    },
});

/** Formularios con data-dialogo-*: pide motivo y/o confirmación antes de enviarlos. */
export function enlazarFormularios() {
    document.addEventListener('submit', async (evento) => {
        const form = evento.target;
        if (!(form instanceof HTMLFormElement)) return;
        const pideMotivo = form.dataset.dialogoMotivo;
        const pideConfirmar = form.dataset.dialogoConfirmar;
        if (pideMotivo === undefined && pideConfirmar === undefined) return;
        if (form.dataset.dialogoListo === '1') return; // ya pasó por los diálogos

        evento.preventDefault();
        const titulo = form.dataset.dialogoTitulo || undefined;
        const peligro = form.hasAttribute('data-dialogo-peligro');

        if (pideMotivo !== undefined) {
            const motivo = await Dialogo.motivo(pideMotivo, { titulo });
            if (motivo === null) return;
            const campo = form.elements[form.dataset.dialogoCampo || 'motivo'];
            if (campo) campo.value = motivo;
        }
        if (pideConfirmar !== undefined) {
            if (!(await Dialogo.confirmar(pideConfirmar, { titulo, peligro }))) return;
        }
        form.dataset.dialogoListo = '1';
        form.submit();
    }, true);
}

window.Dialogo = Dialogo;
