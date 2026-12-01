/**
 * Máscara de dinero «centavos primero» del diseño: se escribe 1 y muestra
 * Q 0.01; 150 muestra Q 1.50; 15000 muestra Q 150.00. El valor real es un
 * entero en centavos, que es lo que viaja al servidor.
 *
 *   <div x-data="dinero(@entangle('precioCentavos'))">
 *       <input type="text" inputmode="numeric" x-bind:value="texto" x-on:input="escribir($event)">
 *   </div>
 */
export function formatearCentavos(centavos, prefijo = 'Q ') {
    const entero = Math.max(0, Math.trunc(Number(centavos) || 0));
    const unidades = Math.floor(entero / 100).toLocaleString('en-US');
    const decimales = String(entero % 100).padStart(2, '0');

    return `${prefijo}${unidades}.${decimales}`;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dinero', (inicial = 0, maximo = 99_999_999_99) => ({
        centavos: inicial,

        get texto() {
            return formatearCentavos(this.centavos);
        },

        escribir(evento) {
            const digitos = evento.target.value.replace(/\D/g, '');

            this.centavos = Math.min(Number(digitos || 0), maximo);
            evento.target.value = this.texto;
        },
    }));
});
