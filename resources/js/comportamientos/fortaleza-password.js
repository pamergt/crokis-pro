/**
 * Medidor de contraseña del diseño: tres reglas (8 caracteres, una
 * mayúscula, un número) y la confirmación. Las mismas reglas se validan en
 * el servidor con App\Rules\PasswordSegura.
 *
 *   <div x-data="fortalezaPassword()">
 *       <input x-model="password"> <input x-model="confirmacion">
 *       <span x-text="etiqueta" x-bind:style="{ color }"></span>
 *   </div>
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('fortalezaPassword', () => ({
        password: '',
        confirmacion: '',

        get tieneLargo() {
            return this.password.length >= 8;
        },

        get tieneMayuscula() {
            return /[A-ZÁÉÍÓÚÑ]/.test(this.password);
        },

        get tieneNumero() {
            return /[0-9]/.test(this.password);
        },

        get puntaje() {
            return [this.tieneLargo, this.tieneMayuscula, this.tieneNumero].filter(Boolean).length;
        },

        get color() {
            if (this.puntaje >= 3) return '#2E9E6B';

            return this.puntaje === 2 ? '#F3A712' : '#E5484D';
        },

        get etiqueta() {
            if (this.password.length === 0) return 'Escribí una contraseña';
            if (this.puntaje >= 3) return 'Contraseña segura';

            return this.puntaje === 2 ? 'Contraseña media' : 'Contraseña débil';
        },

        get noCoinciden() {
            return this.confirmacion.length > 0 && this.password !== this.confirmacion;
        },

        get coinciden() {
            return this.confirmacion.length > 0 && this.password === this.confirmacion;
        },

        get valida() {
            return this.puntaje >= 3 && this.coinciden;
        },
    }));
});
