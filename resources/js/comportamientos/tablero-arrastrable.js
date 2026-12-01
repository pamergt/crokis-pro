import Sortable from 'sortablejs';

/**
 * Tablero con tarjetas que se arrastran entre columnas (Pedidos y Entregas).
 *
 *   <div x-data="tableroArrastrable('mover')">
 *       <div data-columna="recibido"> <div data-tarjeta="{{ $uuid }}">…</div> </div>
 *       <div data-columna="aprobado"> … </div>
 *   </div>
 *
 * Al soltar una tarjeta en otra columna se llama a la acción de Livewire
 * `mover(tarjeta, columna)`. El navegador NO decide nada: la tarjeta vuelve a
 * su lugar y es el servidor quien valida la transición y vuelve a dibujar el
 * tablero, de modo que un movimiento no permitido simplemente no se nota.
 * Cada tarjeta debe ofrecer además un control de teclado (por ejemplo un
 * `<select>`), porque arrastrar no es accesible.
 *
 * Atributos opcionales: `data-fijas` en una columna impide soltar tarjetas ahí.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('tableroArrastrable', (accion = 'mover') => ({
        listas: [],

        init() {
            this.crear();

            // Livewire redibuja las columnas: se vuelven a enlazar solo las nuevas.
            this.$wire.$hook?.('morphed', () => this.crear());
        },

        crear() {
            this.$root.querySelectorAll('[data-columna]').forEach((columna) => {
                if (Sortable.get(columna)) {
                    return;
                }

                this.listas.push(
                    Sortable.create(columna, {
                        group: { name: 'tablero', put: () => !columna.hasAttribute('data-fijas') },
                        draggable: '[data-tarjeta]',
                        animation: 150,
                        delay: 120,
                        delayOnTouchOnly: true,
                        ghostClass: 'opacity-40',
                        onEnd: (evento) => {
                            if (evento.from === evento.to) {
                                return;
                            }

                            const tarjeta = evento.item.dataset.tarjeta;
                            const destino = evento.to.dataset.columna;

                            // Vuelve a su sitio: el estado real lo fija el servidor.
                            const hermano = evento.from.children[evento.oldIndex] ?? null;
                            evento.from.insertBefore(evento.item, hermano);

                            this.$wire[accion](tarjeta, destino);
                        },
                    }),
                );
            });
        },

        destroy() {
            this.listas.forEach((lista) => lista.destroy());
        },
    }));
});
