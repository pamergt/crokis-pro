/**
 * Medidor de «Mi cuenta → Seguridad»: cuatro requisitos y cuatro niveles.
 * Va anidado dentro de `fortalezaPassword`, que aporta la contraseña y las
 * tres reglas que valida el servidor; acá se suma «un símbolo», que no es
 * obligatorio: solo sube la fortaleza.
 *
 *   <div x-data="fortalezaPassword()">
 *       <div x-data="nivelDeFortaleza">
 *           <span x-text="nombreDelNivel"></span>
 *       </div>
 *   </div>
 */
document.addEventListener('alpine:init', () => {
    const NIVELES = [
        { nombre: 'Escribí una contraseña', tono: null },
        { nombre: 'Muy débil', tono: 'coral' },
        { nombre: 'Débil', tono: 'ambar' },
        { nombre: 'Aceptable', tono: 'ambar' },
        { nombre: 'Fuerte', tono: 'exito' },
    ];

    window.Alpine.data('nivelDeFortaleza', () => ({
        get tieneSimbolo() {
            return /[^A-Za-z0-9]/.test(this.password);
        },

        /** 0 sin contraseña; con algo escrito, de 1 a 4 según los requisitos cumplidos. */
        get nivel() {
            if (this.password.length === 0) return 0;

            return Math.max(1, this.puntaje + (this.tieneSimbolo ? 1 : 0));
        },

        get nombreDelNivel() {
            return NIVELES[this.nivel].nombre;
        },

        /** coral | ambar | exito, o null sin contraseña: la vista lo traduce a clases. */
        get tono() {
            return NIVELES[this.nivel].tono;
        },
    }));
});
