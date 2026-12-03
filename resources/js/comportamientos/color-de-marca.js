/**
 * Configuración → Perfil: el campo «Color de la marca». El valor real es un
 * `#RRGGBB` (o vacío = el color de Crokis) enlazado a Livewire; acá solo se
 * decide qué color mostrar en la muestra y se pasa lo elegido en el selector
 * al campo de texto.
 *
 *   <div x-data="colorDeMarca($wire.$entangle('colorMarca'), '#0E7480')">
 *       <span x-bind:style="{ background: muestra }"></span>
 *       <input type="color" x-bind:value="vigente.toLowerCase()" x-on:input="elegir($event.target.value)">
 *       <input type="text" x-model="color">
 *   </div>
 */
const FORMATO = /^#[0-9A-Fa-f]{6}$/;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('colorDeMarca', (inicial = '', porDefecto = '#0E7480') => ({
        color: inicial,

        get valido() {
            return FORMATO.test(this.color);
        },

        /** El color que sirve: lo escrito si ya es un `#RRGGBB`; si no, el de Crokis. */
        get vigente() {
            return this.valido ? this.color : porDefecto;
        },

        /** Lo que dibuja la muestra: gris mientras lo escrito no sea un color, para no aparentar uno que no se va a guardar. */
        get muestra() {
            return this.valido || this.color.trim() === '' ? this.vigente : '#E3EAEA';
        },

        elegir(valor) {
            this.color = valor.toUpperCase();
        },
    }));
});
