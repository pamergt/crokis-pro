{{--
    Panel lateral «Envío» del diseño: velo sobre la columna de contenido (el
    menú lateral queda a la vista) y un panel que entra por la derecha, a todo
    el ancho en el móvil. Encabezado, cuerpo con scroll y pie de botones.

    Se controla desde Livewire: existe en el HTML solo mientras el componente lo
    dibuja (envolvelo en `@if`). Enviar el formulario llama a `guardar`; el velo,
    la X y Escape llaman a `cerrar`.

    <x-entregas.panel id="envio" titulo="Colegio Belén" subtitulo="PD-1042 · Camisas" :guardable="true">
        …cuerpo…
    </x-entregas.panel>
--}}
@props(['id', 'titulo', 'subtitulo' => null, 'guardable' => true])

<div class="absolute inset-0 z-[70] leading-[normal]" x-data x-on:keydown.escape.window="$wire.cerrar()">
    <div class="absolute inset-0 bg-tinta/[.32]" wire:click="cerrar" aria-hidden="true"></div>

    <div role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" tabindex="-1"
         x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
         class="absolute top-0 right-0 bottom-0 w-full lg:w-[441px] flex flex-col bg-white border-l border-borde shadow-[-14px_0_40px_rgba(18,51,58,.16)] outline-none">
        <form wire:submit="guardar" novalidate class="contents">
            <div class="flex-none flex items-start gap-3 px-5 py-[17px] border-b border-borde">
                <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                    <h2 id="{{ $id }}-titulo" class="m-0 text-[17px] font-semibold tracking-[-.01em] leading-[1.3] [overflow-wrap:anywhere]">{{ $titulo }}</h2>
                    @if ($subtitulo)
                        <p class="m-0 text-[12.5px] text-gris [overflow-wrap:anywhere]">{{ $subtitulo }}</p>
                    @endif
                </div>
                <button type="button" wire:click="cerrar" aria-label="Cerrar"
                        class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                    <x-icono nombre="cerrar" tamano="16" trazo="2.2" />
                </button>
            </div>

            <div class="flex-1 min-h-0 overflow-auto px-5 py-[18px] flex flex-col gap-[18px]">
                {{ $slot }}
            </div>

            <div class="flex-none flex gap-[10px] px-5 py-[15px] border-t border-borde bg-white">
                @if ($guardable)
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                            class="flex-1 min-h-12 bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:opacity-70">Guardar envío</button>
                    <button type="button" wire:click="cerrar"
                            class="flex-none min-h-12 px-4 bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[13.5px] font-medium hover:border-primario">Cancelar</button>
                @else
                    <button type="button" wire:click="cerrar"
                            class="flex-1 min-h-12 bg-white text-tinta border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario">Cerrar</button>
                @endif
            </div>
        </form>
    </div>
</div>
