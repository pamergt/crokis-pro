{{--
    Cajón lateral del diseño: velo sobre la columna de contenido (con la barra superior), panel
    de 520 px a la derecha (de ancho completo en móvil) con encabezado, cuerpo con scroll y pie.

    Se controla desde Livewire: el cajón existe en el HTML solo mientras su componente está
    montado. `enviar` y `cerrar` son acciones del componente; Escape y el velo cierran.

    <x-clientes.cajon id="editar" titulo="Editar datos" subtitulo="…" enviar="guardar" cerrar="cerrar">
        …campos…
        <x-slot:pie> …botones… </x-slot:pie>
    </x-clientes.cajon>
--}}
@props(['id', 'titulo', 'subtitulo' => null, 'enviar', 'cerrar'])

<div class="absolute inset-0 z-[60] flex justify-end leading-[normal]" x-data x-on:keydown.escape.window="$wire.{{ $cerrar }}()">
    <div class="absolute inset-0 bg-tinta/[.34]" wire:click="{{ $cerrar }}" aria-hidden="true"></div>

    <form wire:submit="{{ $enviar }}" novalidate role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" tabindex="-1"
          x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
          class="relative w-full lg:w-[520px] max-w-full h-full flex flex-col bg-white border-l border-borde shadow-[-18px_0_44px_rgba(18,51,58,.18)] outline-none">
        <div class="flex-none flex items-start gap-3 px-[22px] py-5 border-b border-borde">
            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                <h2 id="{{ $id }}-titulo" class="m-0 text-[18px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
                @if ($subtitulo)
                    <p class="m-0 text-[12.5px] leading-[1.45] text-gris [overflow-wrap:anywhere]">{{ $subtitulo }}</p>
                @endif
            </div>
            <button type="button" wire:click="{{ $cerrar }}" aria-label="Cerrar"
                    class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[10px] text-tinta-suave hover:border-primario">
                <x-icono nombre="cerrar" tamano="17" trazo="2.2" />
            </button>
        </div>

        <div class="flex-1 min-h-0 overflow-auto px-[22px] py-5">
            {{ $slot }}
        </div>

        <div class="flex-none flex gap-[10px] px-[22px] pt-4 pb-5 border-t border-borde">
            {{ $pie }}
        </div>
    </form>
</div>
