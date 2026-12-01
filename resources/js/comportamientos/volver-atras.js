/**
 * «Volver» de las páginas de error y de la página legal: regresa a la
 * pantalla anterior si la pestaña tiene historial; si no (enlace abierto en
 * una pestaña nueva), deja que el enlace siga a su `href`.
 *
 *   <a href="/" x-data x-on:click="$volverAtras($event)">Volver</a>
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.magic('volverAtras', () => (evento) => {
        if (window.history.length > 1) {
            evento.preventDefault();
            window.history.back();
        }
    });
});
