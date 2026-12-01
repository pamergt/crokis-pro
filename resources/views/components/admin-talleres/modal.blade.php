{{--
    Modal de la ficha de un taller (suspender, cambiar plan, entrar como): un
    velo sobre la columna de contenido (el menú lateral queda a la vista) y una
    tarjeta de 440 px con un ícono, título, cuerpo y botones.

    <x-admin-talleres.modal id="suspender" icono="pausa" tono="peligro" titulo="Suspender …" subtitulo="…"
                            enviar="suspender" cerrar="cerrarModal">
        …cuerpo…
        <x-slot:pie> <x-admin-talleres.modal-boton …>…</x-admin-talleres.modal-boton> </x-slot:pie>
    </x-admin-talleres.modal>

    `enviar` y `cerrar` son acciones Livewire. Escape y el velo cierran.
    tono: noche (botón y cuadrado oscuros) | peligro (coral) | primario (teal).
--}}
@props(['id', 'icono', 'titulo', 'subtitulo' => null, 'enviar', 'cerrar', 'tono' => 'noche'])

@php
    $cuadrado = match ($tono) {
        'peligro' => 'bg-coral-suave text-coral-fuerte',
        'primario' => 'bg-primario-suave text-primario',
        default => 'bg-primario-noche text-white',
    };
@endphp

<div {{ $attributes->merge(['x-data' => ''])->class('fixed inset-0 lg:left-[236px] z-[70] flex items-center justify-center p-5 leading-[normal]') }}
     x-on:keydown.escape.window="$wire.{{ $cerrar }}()">
    <div class="absolute inset-0 bg-[rgba(11,42,48,.5)]" wire:click="{{ $cerrar }}" aria-hidden="true"></div>

    <div role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-titulo" tabindex="-1"
         x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
         class="relative w-[440px] max-w-full max-h-full flex flex-col bg-white border border-borde rounded-[15px] shadow-[0_22px_54px_rgba(11,42,48,.3)] overflow-hidden outline-none">
        <form wire:submit="{{ $enviar }}" novalidate class="contents">
            <div class="flex-none flex items-start gap-3 px-[19px] py-[18px] border-b border-borde">
                <span class="size-[38px] flex-none flex items-center justify-center rounded-[10px] {{ $cuadrado }}">
                    <x-icono :nombre="$icono" tamano="19" trazo="2" />
                </span>
                <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                    <h2 id="{{ $id }}-titulo" class="m-0 text-[15.5px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $titulo }}</h2>
                    @if ($subtitulo)
                        <p class="m-0 text-[12px] leading-[1.45] text-gris text-pretty">{{ $subtitulo }}</p>
                    @endif
                </div>
            </div>

            <div class="flex-1 min-h-0 overflow-auto p-[19px] flex flex-col gap-3">
                {{ $slot }}
            </div>

            <div class="flex-none flex gap-[9px] px-[19px] pb-[19px]">
                {{ $pie }}
            </div>
        </form>
    </div>
</div>
