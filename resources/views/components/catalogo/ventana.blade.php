{{--
    Ventana modal del Catálogo: velo sobre la columna de contenido (el menú
    lateral queda a la vista), tarjeta centrada y encabezado con título,
    descripción y botón de cerrar; el cuerpo y los botones van en el slot.
    Existe en el HTML solo mientras la propiedad que la abre tiene valor
    (envolvela en un @if). `cerrar` es la acción de Livewire que la cierra
    (velo, botón y tecla Escape). Con el slot `icono`, el encabezado lleva un
    recuadro con ese ícono.
--}}
@props(['id', 'titulo', 'descripcion', 'cerrar', 'ancho' => 'w-[480px]'])

<div class="absolute inset-0 z-[70] flex items-center justify-center p-5 leading-[normal]"
     x-data x-on:keydown.escape.window="$wire.{{ $cerrar }}()">
    <div class="absolute inset-0 bg-tinta/38" wire:click="{{ $cerrar }}" aria-hidden="true"></div>

    <div role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" tabindex="-1"
         x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
         class="relative box-content max-w-full max-h-full flex flex-col bg-white border border-borde rounded-2xl shadow-[0_22px_54px_rgba(18,51,58,.22)] overflow-hidden outline-none {{ $ancho }}">
        <div class="flex-none flex items-start gap-3 px-5 py-[18px] border-b border-borde">
            @isset($icono)
                <span class="size-9 flex-none rounded-[10px] bg-primario-suave flex items-center justify-center text-primario">{{ $icono }}</span>
            @endisset
            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                <h2 id="{{ $id }}-titulo" class="m-0 text-[16px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $titulo }}</h2>
                <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">{{ $descripcion }}</p>
            </div>
            <button type="button" wire:click="{{ $cerrar }}" aria-label="Cerrar"
                    class="size-9 flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                <x-icono nombre="cerrar" tamano="16" trazo="2.2" />
            </button>
        </div>

        {{ $slot }}
    </div>
</div>
