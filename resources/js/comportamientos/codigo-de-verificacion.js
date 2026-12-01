/**
 * Código de verificación en casillas de un dígito: avanza sola, retrocede
 * con borrar y acepta pegar el código completo.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('codigoDeVerificacion', (largo) => ({
        digitos: Array(largo).fill(''),
        enviando: false,

        get codigo() {
            return this.digitos.join('');
        },

        casilla(indice) {
            return this.$refs[`d${indice}`];
        },

        escribir(indice, evento) {
            const digito = evento.target.value.replace(/\D/g, '').slice(-1);

            this.digitos[indice] = digito;
            evento.target.value = digito;

            if (digito !== '' && indice < largo - 1) {
                this.casilla(indice + 1).focus();
            }
        },

        borrar(indice, evento) {
            if (evento.target.value === '' && indice > 0) {
                this.casilla(indice - 1).focus();
            }
        },

        pegar(evento) {
            const pegado = (evento.clipboardData?.getData('text') ?? '').replace(/\D/g, '').slice(0, largo);

            pegado.split('').forEach((digito, indice) => {
                this.digitos[indice] = digito;
            });

            this.casilla(Math.min(pegado.length, largo - 1))?.focus();
        },
    }));
});
