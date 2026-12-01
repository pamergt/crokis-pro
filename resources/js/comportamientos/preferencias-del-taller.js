/**
 * Configuración → Preferencias: el ejemplo de formatos y el editor de
 * plantillas de mensajes (insertar una variable donde quedó el cursor y
 * vista previa con datos de muestra). El estado vive en Livewire (`$wire`);
 * acá solo se calcula lo que se ve.
 *
 *   <div x-data="preferenciasDelTaller({ etiquetas, fijas, fechas, saldos })">
 *       <label x-text="titulo"></label>
 *       <textarea x-ref="texto" x-model="$wire.plantillas[clave]" x-on:blur="recordarCursor($el)"></textarea>
 *       <button x-on:click="insertar('{cliente}', 600)">{cliente}</button>
 *       <span x-text="vistaPrevia"></span>
 *   </div>
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('preferenciasDelTaller', (muestras) => ({
        // Dónde quedó el cursor la última vez que la persona estuvo en el texto.
        cursor: null,

        get clave() {
            return this.$wire.plantillaActual;
        },

        get titulo() {
            return `Mensaje de "${muestras.etiquetas[this.clave] ?? ''}"`;
        },

        get texto() {
            return this.$wire.plantillas[this.clave] ?? '';
        },

        get ejemplo() {
            return `Q ${this.$wire.formatoNumero} · ${muestras.fechas[this.$wire.formatoFecha] ?? ''}`;
        },

        get vistaPrevia() {
            const valores = {
                ...muestras.fijas,
                fecha: muestras.fechas[this.$wire.formatoFecha],
                saldo: muestras.saldos[this.$wire.formatoNumero],
            };

            return this.texto.replace(/\{(\w+)\}/g, (variable, nombre) => valores[nombre] ?? variable);
        },

        recordarCursor(campo) {
            this.cursor = { clave: this.clave, inicio: campo.selectionStart, fin: campo.selectionEnd };
        },

        /**
         * Pone la variable donde estaba el cursor; si la persona todavía no
         * tocó este texto, al final.
         */
        insertar(variable, largoMaximo) {
            const texto = this.texto;
            const cursor = this.cursor?.clave === this.clave ? this.cursor : null;
            const separador = texto === '' || /\s$/.test(texto) ? '' : ' ';
            const nuevo = cursor
                ? texto.slice(0, cursor.inicio) + variable + texto.slice(cursor.fin)
                : texto + separador + variable;

            if (nuevo.length > largoMaximo) {
                return;
            }

            const posicion = cursor ? cursor.inicio + variable.length : nuevo.length;

            this.$wire.plantillas[this.clave] = nuevo;
            this.cursor = { clave: this.clave, inicio: posicion, fin: posicion };

            this.$nextTick(() => {
                this.$refs.texto.focus();
                this.$refs.texto.setSelectionRange(posicion, posicion);
            });
        },
    }));
});
