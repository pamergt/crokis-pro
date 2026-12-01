{{--
    Cajón «Escribir a soporte»: velo sobre la columna de contenido (con la barra superior)
    y panel a la derecha (440 px más el borde, como el diseño, que usa `content-box`; de ancho completo en móvil) con encabezado,
    cuerpo con scroll y pie de botones. Existe en el HTML solo mientras su componente lo
    pinta. `enviar` y `cerrar` son acciones del componente; Escape y el velo cierran.

    <x-ayuda.panel titulo="…" subtitulo="…" enviar="enviar" cerrar="cerrar">
        …campos…
        <x-slot:pie> …botones… </x-slot:pie>
    </x-ayuda.panel>
--}}
@props(['titulo', 'subtitulo' => null, 'enviar', 'cerrar'])

<div class="absolute inset-0 z-50 flex justify-end leading-[normal]" x-data x-on:keydown.escape.window="$wire.{{ $cerrar }}()">
    <div class="absolute inset-0 bg-tinta/[.32]" wire:click="{{ $cerrar }}" aria-hidden="true"></div>

    <form wire:submit="{{ $enviar }}" novalidate role="dialog" aria-modal="true" aria-labelledby="ayuda-panel-titulo" tabindex="-1"
          x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
          class="relative box-content flex-none w-full lg:w-[440px] h-full flex flex-col bg-white border-l border-borde shadow-[-14px_0_40px_rgba(18,51,58,.16)] outline-none">
        <div class="flex-none flex items-start gap-3 px-5 py-[17px] border-b border-borde">
            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                <h2 id="ayuda-panel-titulo" class="m-0 text-[17px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
                @if ($subtitulo)
                    <p class="m-0 text-[12.5px] text-gris [overflow-wrap:anywhere]">{{ $subtitulo }}</p>
                @endif
            </div>
            <button type="button" wire:click="{{ $cerrar }}" aria-label="Cerrar"
                    class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                <x-icono nombre="cerrar" tamano="16" trazo="2.2" />
            </button>
        </div>

        <div class="flex-1 min-h-0 overflow-auto px-5 py-[18px] flex flex-col gap-4">
            {{ $slot }}
        </div>

        <div class="flex-none flex gap-[10px] px-5 py-[15px] border-t border-borde bg-white">
            {{ $pie }}
        </div>
    </form>
</div>
