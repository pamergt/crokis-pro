{{--
    Pie de una sección de «Mi cuenta»: la nota del estado y «Editar», o
    «Cancelar» y «Guardar cambios» (que envía el formulario de la sección).
--}}
@props(['editando' => false, 'conError' => false])

@php($nota = 'flex-1 min-w-[170px] text-[12.5px] leading-[1.45] text-gris text-pretty')

<div class="flex flex-wrap items-center gap-[10px] px-4 py-[15px] rounded-[14px] bg-superficie-clara border border-borde">
    @if ($editando)
        <span wire:loading.remove.delay wire:target="guardar" class="{{ $nota }}">{{ $conError ? 'Corregí lo marcado en rojo y volvé a guardar.' : 'Estos cambios son solo de tu cuenta.' }}</span>
        <span wire:loading.delay wire:target="guardar" class="{{ $nota }}">No cierres la pantalla mientras guardamos.</span>

        <button type="button" wire:click="cancelar"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14px] font-medium hover:border-primario">Cancelar</button>

        <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                class="flex-none flex items-center justify-center gap-[9px] min-h-[46px] px-5 bg-primario text-white border-0 rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] disabled:bg-primario-claro disabled:cursor-progress">
            <span wire:loading.delay wire:target="guardar" class="box-content size-4 flex-none rounded-full border-[2.5px] border-white/45 border-t-white animate-[crokis-girar_.8s_linear_infinite]"></span>
            <span wire:loading.remove.delay wire:target="guardar">Guardar cambios</span>
            <span wire:loading.delay wire:target="guardar">Guardando…</span>
        </button>
    @else
        <span class="{{ $nota }}">Tocá Editar para cambiar tus datos.</span>

        <button type="button" wire:click="editar"
                class="flex-none min-h-[46px] px-5 bg-primario text-white border-0 rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08]">Editar</button>
    @endif
</div>
