/**
 * Modales de «Usuarios internos» (invitar y editar): avisan mientras se
 * escribe, sin esperar al servidor, leyendo los campos `nombre`, `correo` y
 * `rol` del componente Livewire. El servidor valida de nuevo al enviar.
 *
 * `dominio` es el de los correos del equipo interno (vacío = cualquiera) y
 * `superAdmin`, la clave del rol que amerita una advertencia al invitarlo.
 */
const CORREO = /.+@.+\..+/;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('formularioInterno', ({ dominio = '', superAdmin = '' } = {}) => ({
        get correo() {
            return (this.$wire.correo ?? '').trim();
        },

        get nombre() {
            return (this.$wire.nombre ?? '').trim();
        },

        get correoValido() {
            return CORREO.test(this.correo);
        },

        get correoDudoso() {
            return this.correo !== '' && !this.correoValido;
        },

        get nombreValido() {
            return this.nombre.length > 2;
        },

        get nombreDudoso() {
            return this.nombre !== '' && !this.nombreValido;
        },

        get invitaSuperAdmin() {
            return this.$wire.rol === superAdmin;
        },

        get fueraDelDominio() {
            return dominio !== '' && this.correoValido && !this.correo.toLowerCase().endsWith(`@${dominio}`);
        },
    }));
});
