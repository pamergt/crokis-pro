/**
 * Aviso de «sin conexión»: aparece cuando el navegador pierde la red y se va
 * solo cuando vuelve. Mientras dura, lo que se haga no llega al servidor, así
 * que el aviso lo dice claro en vez de dejar botones que parecen no responder.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('sinConexion', () => ({
        sinConexion: typeof navigator !== 'undefined' && navigator.onLine === false,

        init() {
            window.addEventListener('offline', () => {
                this.sinConexion = true;
            });
            window.addEventListener('online', () => {
                this.sinConexion = false;
            });
        },
    }));
});
