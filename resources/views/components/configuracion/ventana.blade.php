{{--
    Ventana modal del diseño: velo sobre la columna de contenido (no tapa el
    menú lateral), encabezado con título y botón de cerrar, y el cuerpo en el slot.
    `abierta` y `cerrar` son expresiones de Alpine: la condición que la muestra
    y lo que se ejecuta al cerrarla (velo, botón o tecla Escape).
--}}
@props(['id', 'titulo', 'descripcion', 'abierta', 'cerrar'])

<div x-show="{{ $abierta }}" x-cloak x-on:keydown.escape.window="if ({{ $abierta }}) { {{ $cerrar }} }"
     class="absolute inset-0 z-[70] flex items-center justify-center p-5">
    <div x-on:click="{{ $cerrar }}" class="absolute inset-0 bg-tinta/38"></div>

    <div role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" x-trap="{{ $abierta }}"
         class="relative w-[472px] max-w-[calc(100%+2px)] max-h-[calc(100%+2px)] box-border flex flex-col bg-white border border-borde rounded-2xl shadow-[0_22px_54px_rgba(18,51,58,.22)] overflow-hidden">
        <div class="flex-none flex items-start gap-3 px-5 py-[18px] border-b border-borde">
            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                <h2 id="{{ $id }}-titulo" class="m-0 text-[16px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
                <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">{{ $descripcion }}</p>
            </div>
            <button type="button" x-on:click="{{ $cerrar }}" aria-label="Cerrar"
                    class="size-9 flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>
            </button>
        </div>

        {{ $slot }}
    </div>
</div>
