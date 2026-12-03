{{--
    Interruptor de 42×24 enlazado a un booleano de Livewire. Es un checkbox
    real (`role="switch"`): se maneja con teclado y su zona táctil llega a 44px.
    `bloqueado` lo muestra apagado para clics, con el tono atenuado del modo «viendo».
--}}
@props(['modelo', 'etiqueta', 'bloqueado' => false])

<label class="relative flex w-[42px] h-6 p-0.5 rounded-[99px] before:absolute before:-inset-x-px before:-inset-y-[10px] {{ $bloqueado ? 'cursor-not-allowed' : 'cursor-pointer' }}">
    <input type="checkbox" role="switch" wire:model.live="{{ $modelo }}" aria-label="{{ $etiqueta }}" @disabled($bloqueado) class="peer sr-only">
    <span aria-hidden="true" class="absolute inset-0 rounded-[99px] bg-primario-borde peer-checked:bg-primario peer-disabled:peer-checked:bg-[color-mix(in_srgb,var(--color-primario)_41%,white)] peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primario"></span>
    <span aria-hidden="true" class="relative size-5 rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)] peer-checked:translate-x-[18px]"></span>
</label>
