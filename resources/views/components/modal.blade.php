{{--
    Modal del diseño: velo sobre la columna de contenido (el menú lateral queda
    a la vista), tarjeta centrada con encabezado, cuerpo con scroll y pie de botones.

    Se controla desde Livewire: el modal existe en el HTML solo mientras la
    propiedad que lo abre tiene valor (envolvelo en `@if ($modal === 'x')`).
    `enviar` y `cerrar` son acciones del componente. Escape y el velo cierran.

    <x-modal id="invitar" titulo="Invitar a una persona" subtitulo="…" enviar="invitar" cerrar="cerrarModal">
        …campos…
        <x-slot:pie> …botones… </x-slot:pie>
    </x-modal>

    ancho:      clase de ancho de la tarjeta (el diseño usa entre 452 y 520 px)
    separacion: espacio entre los campos del cuerpo
--}}
@props(['id', 'titulo', 'subtitulo' => null, 'enviar', 'cerrar', 'ancho' => 'w-[472px]', 'separacion' => 'gap-[14px]'])

<div class="absolute inset-0 z-[70] flex items-center justify-center p-5 leading-[normal]"
     x-data x-on:keydown.escape.window="$wire.{{ $cerrar }}()">
    <div class="absolute inset-0 bg-tinta/40" wire:click="{{ $cerrar }}" aria-hidden="true"></div>

    <div role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" tabindex="-1"
         x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
         class="relative max-w-[calc(100%+2px)] max-h-[calc(100%+2px)] flex flex-col bg-white border border-borde rounded-2xl shadow-[0_22px_54px_rgba(18,51,58,.22)] overflow-hidden outline-none {{ $ancho }}">
        <form wire:submit="{{ $enviar }}" novalidate class="contents">
            <div class="flex-none flex items-start gap-3 px-5 py-[18px] border-b border-borde">
                <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                    <h2 id="{{ $id }}-titulo" class="m-0 text-[16px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $titulo }}</h2>
                    @if ($subtitulo)
                        <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">{{ $subtitulo }}</p>
                    @endif
                </div>
                <button type="button" wire:click="{{ $cerrar }}" aria-label="Cerrar"
                        class="size-9 flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                    <x-icono nombre="cerrar" tamano="16" trazo="2.2" />
                </button>
            </div>

            <div class="flex-1 min-h-0 overflow-auto p-5 flex flex-col {{ $separacion }}">
                {{ $slot }}
            </div>

            @isset($pie)
                <div class="flex-none flex gap-[9px] px-5 pt-[15px] pb-5 border-t border-borde">
                    {{ $pie }}
                </div>
            @endisset
        </form>
    </div>
</div>
