/**
 * Índice «En esta página» de un documento largo: marca la sección que se
 * está leyendo y lleva a una sección con desplazamiento suave.
 *
 *   <div x-data="indiceDocumento('introduccion')">
 *       <a href="#uso" x-on:click.prevent="ir('uso')" x-bind:class="activa === 'uso' && '…'">
 *       <div x-ref="lienzo" x-on:scroll.passive="seguir()"> <section id="uso"> … </div>
 *   </div>
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('indiceDocumento', (primera) => ({
        activa: primera,
        enCamino: null,

        secciones() {
            return [...this.$refs.lienzo.querySelectorAll('section[id]')];
        },

        ir(id) {
            document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            this.activa = id;

            // Mientras dura el desplazamiento manda la sección elegida, no las que pasan de largo.
            clearTimeout(this.enCamino);
            this.enCamino = setTimeout(() => (this.enCamino = null), 900);
        },

        seguir() {
            if (this.enCamino !== null) {
                return;
            }

            const lienzo = this.$refs.lienzo;
            const borde = lienzo.getBoundingClientRect().top;
            const secciones = this.secciones();

            // Al llegar al final se marca la última, aunque no alcance el borde superior.
            if (lienzo.scrollTop + lienzo.clientHeight >= lienzo.scrollHeight - 2) {
                this.activa = secciones.at(-1)?.id ?? this.activa;

                return;
            }

            const leidas = secciones.filter((seccion) => seccion.getBoundingClientRect().top - borde <= 32);

            this.activa = (leidas.at(-1) ?? secciones[0])?.id ?? this.activa;
        },
    }));
});
