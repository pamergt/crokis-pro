/**
 * Los resultados del buscador de la barra superior flotan sobre la pantalla:
 * el campo vive en el shell, fuera del componente que dibuja los resultados.
 * Cada vez que el campo avisa con `shell-buscar` (y al cambiar el tamaño de
 * la ventana) se mide dónde quedó y se dejan sus medidas en variables CSS de
 * la raíz, que los resultados usan para alinearse con él:
 *
 *   left-[var(--buscador-izquierda)] top-[var(--buscador-arriba)] w-[var(--buscador-ancho)]
 */
const SEPARACION = 6;

function ubicar() {
    const campo = document.querySelector('header [role="search"]');

    if (!campo) {
        return;
    }

    const medidas = campo.getBoundingClientRect();
    const raiz = document.documentElement.style;

    raiz.setProperty('--buscador-izquierda', `${medidas.left}px`);
    raiz.setProperty('--buscador-arriba', `${medidas.bottom + SEPARACION}px`);
    raiz.setProperty('--buscador-ancho', `${medidas.width}px`);
}

window.addEventListener('shell-buscar', ubicar);
window.addEventListener('resize', ubicar);
