{{--
    Barra al pie de cada sección editable: una nota y los botones del modo edición.
    Los botones llaman a `editar`, `cancelar` y `guardar` del componente Livewire.
    `talleres` es a cuántos talleres alcanzan los cambios (se avisa al editar).
--}}
@props(['editando', 'puedeGestionar', 'talleres'])

<div {{ $attributes->class('flex flex-wrap items-center gap-[9px] px-[14px] py-[13px] rounded-[12px] bg-superficie-clara border border-borde') }}>
    <span class="flex-1 min-w-[160px] text-[11.5px] leading-[1.45] text-gris text-pretty">
        @if ($editando)
            <span wire:loading.remove wire:target="guardar">Cuidado: estos ajustes afectan a los {{ $talleres }} {{ $talleres === 1 ? 'taller' : 'talleres' }} de la plataforma.</span>
            <span wire:loading wire:target="guardar">No cierres la pantalla mientras guardamos.</span>
        @else
            Solo un super-admin puede cambiar la configuración global.
        @endif
    </span>

    @if ($editando)
        <button type="button" wire:click="cancelar"
                class="flex-none min-h-[44px] lg:min-h-[42px] px-[14px] bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[13px] font-medium hover:border-primario">Cancelar</button>
        <button type="button" wire:click="guardar" wire:loading.attr="disabled" wire:target="guardar"
                class="flex-none flex items-center justify-center gap-2 min-h-[44px] lg:min-h-[42px] px-[18px] bg-primario text-white rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08] disabled:bg-[#66B2BC] disabled:cursor-progress disabled:hover:brightness-100">
            <span wire:loading wire:target="guardar" class="box-content size-[15px] flex-none rounded-full border-[2.5px] border-white/45 border-t-white animate-girar [animation-duration:.8s]"></span>
            <span wire:loading.remove wire:target="guardar">Guardar</span>
            <span wire:loading wire:target="guardar">Guardando…</span>
        </button>
    @elseif ($puedeGestionar)
        <button type="button" wire:click="editar"
                class="flex-none min-h-[44px] lg:min-h-[42px] px-[18px] bg-primario text-white border-0 rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08]">Editar</button>
    @endif
</div>
