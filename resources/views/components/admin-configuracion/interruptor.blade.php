{{--
    Interruptor de encender y apagar. Es un botón que llama a la acción de
    Livewire que se le pase (`wire:click`); sin `habilitado` queda apagado y
    quieto, con el tono tenue del diseño.
    <x-admin-configuracion.interruptor :encendido="$on" :habilitado="$editando" etiqueta="Reportes v2" wire:click="alternar('reportes.v2')" />
--}}
@props(['encendido', 'habilitado' => false, 'etiqueta'])

<button type="button" role="switch" aria-checked="{{ $encendido ? 'true' : 'false' }}" aria-label="{{ $etiqueta }}" @disabled(! $habilitado)
        {{ $attributes->class([
            'w-10 h-[23px] flex-none p-0.5 border-0 rounded-full flex',
            'justify-end' => $encendido,
            'justify-start' => ! $encendido,
            'bg-primario-borde' => ! $encendido,
            'bg-primario' => $encendido && $habilitado,
            'bg-[#9CC6CB]' => $encendido && ! $habilitado,
            'cursor-pointer' => $habilitado,
            'cursor-not-allowed' => ! $habilitado,
        ]) }}>
    <span class="size-[19px] rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
</button>
