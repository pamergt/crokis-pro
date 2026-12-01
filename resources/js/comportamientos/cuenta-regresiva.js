/**
 * Cuenta regresiva en mm:ss. Con `recargarAlTerminar`, vuelve a pedir la
 * página cuando llega a cero (por ejemplo, al terminar un bloqueo).
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('cuentaRegresiva', (segundosIniciales, recargarAlTerminar = false) => ({
        segundos: Math.max(0, Math.floor(segundosIniciales)),
        temporizador: null,

        get reloj() {
            const minutos = Math.floor(this.segundos / 60);
            const resto = String(this.segundos % 60).padStart(2, '0');

            return `${minutos}:${resto}`;
        },

        init() {
            if (this.segundos <= 0) {
                return;
            }

            this.temporizador = setInterval(() => {
                this.segundos -= 1;

                if (this.segundos <= 0) {
                    clearInterval(this.temporizador);

                    if (recargarAlTerminar) {
                        window.location.reload();
                    }
                }
            }, 1000);
        },

        destroy() {
            clearInterval(this.temporizador);
        },
    }));
});
