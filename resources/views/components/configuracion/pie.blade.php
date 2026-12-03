{{--
    Barra al pie de cada sección: una nota y los botones del modo edición.
    `editando` nulo = sección sin formulario (Usuarios, Plan): solo la nota.
    Los botones llaman a `editar`, `cancelar` y `guardar` del componente Livewire.
    (No se usa `wire:submit`: al terminar la petición Livewire rehabilita todos
    los campos del formulario, también los que deben quedar de solo lectura.)
--}}
@props(['editando' => null, 'conErrores' => false, 'guardar' => 'Guardar cambios'])

@php
    $nota = match (true) {
        $editando === true && $conErrores => 'Corregí lo marcado en rojo y volvé a guardar.',
        $editando === true => 'Los cambios afectan a todo el taller y a lo que ve tu equipo.',
        default => 'Solo el dueño y los administradores pueden editar esta configuración.',
    };
@endphp

<div {{ $attributes->class('flex flex-wrap items-center gap-[10px] px-4 py-[15px] rounded-[14px] bg-superficie-clara border border-borde') }}>
    <span class="flex-1 min-w-[170px] text-[12.5px] leading-[1.45] text-gris text-pretty">
        @if ($editando === true)
            <span wire:loading.remove wire:target="guardar">{{ $nota }}</span>
            <span wire:loading wire:target="guardar">No cierres la pantalla mientras guardamos.</span>
        @else
            {{ $nota }}
        @endif
    </span>

    @if ($editando === true)
        <button type="button" wire:click="cancelar"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14px] font-medium hover:border-primario">Cancelar</button>
        <button type="button" wire:click="guardar" wire:loading.attr="disabled" wire:target="guardar"
                class="flex-none flex items-center justify-center gap-[9px] min-h-[46px] px-5 bg-primario text-white rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] disabled:bg-primario-claro disabled:cursor-progress disabled:hover:brightness-100">
            <span wire:loading wire:target="guardar" class="box-content size-4 flex-none rounded-full border-[2.5px] border-white/45 border-t-white animate-girar [animation-duration:.8s]"></span>
            <span wire:loading.remove wire:target="guardar">{{ $guardar }}</span>
            <span wire:loading wire:target="guardar">Guardando…</span>
        </button>
    @elseif ($editando === false)
        @can('taller.editar')
            <x-boton wire:click="editar" class="flex-none">Editar</x-boton>
        @endcan
    @endif
</div>
