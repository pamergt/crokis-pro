{{--
    Modal del panel interno: un velo sobre la columna de contenido (el sidebar
    queda a la vista) y una tarjeta centrada con encabezado, cuerpo con scroll
    y pie de botones (slot `pie`).

    `enviar` y `cerrar` son acciones Livewire de la pantalla. Se cierra también
    con Escape o tocando el velo. `separacion` es el espacio entre los campos.
--}}
@props(['id', 'titulo', 'subtitulo' => null, 'enviar', 'cerrar', 'separacion' => 'gap-[14px]'])

<div {{ $attributes->merge(['x-data' => ''])->class('fixed inset-0 lg:left-[236px] z-[70] flex items-center justify-center p-5 leading-[normal]') }}
     x-on:keydown.escape.window="$wire.{{ $cerrar }}()">
    <div class="absolute inset-0 bg-[rgba(11,42,48,.44)]" wire:click="{{ $cerrar }}" aria-hidden="true"></div>

    <div role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" tabindex="-1"
         x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
         class="relative w-[452px] max-w-[calc(100%+2px)] max-h-[calc(100%+2px)] flex flex-col bg-white border border-borde rounded-[15px] shadow-[0_22px_54px_rgba(11,42,48,.28)] overflow-hidden outline-none">
        <form wire:submit="{{ $enviar }}" novalidate class="contents">
            <div class="flex-none flex items-start gap-3 px-[19px] py-[17px] border-b border-borde">
                <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                    <h2 id="{{ $id }}-titulo" class="m-0 text-[15.5px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $titulo }}</h2>
                    @if ($subtitulo)
                        <p class="m-0 text-[12px] leading-[1.45] text-gris text-pretty">{{ $subtitulo }}</p>
                    @endif
                </div>
                <button type="button" wire:click="{{ $cerrar }}" aria-label="Cerrar"
                        class="size-[34px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-lg text-tinta-suave hover:border-primario">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>
                </button>
            </div>

            <div class="flex-1 min-h-0 overflow-auto p-[19px] flex flex-col {{ $separacion }}">
                {{ $slot }}
            </div>

            <div class="flex-none flex gap-[9px] px-[19px] pt-[15px] pb-[19px] border-t border-borde">
                {{ $pie }}
            </div>
        </form>
    </div>
</div>
