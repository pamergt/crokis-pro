{{--
    Selector de Crear pedido: etiqueta de 13 px y select de 46 px. Las opciones van en el slot.
    <x-pedidos.selector id="pd-cliente" etiqueta="Cliente" wire:model.live="clienteUuid" :error="$errors->first('clienteUuid')">…</x-pedidos.selector>
--}}
@props(['id', 'etiqueta', 'error' => null])

<div class="min-w-0 flex flex-col gap-[7px]">
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <select id="{{ $id }}" aria-invalid="{{ filled($error) ? 'true' : 'false' }}" @if (filled($error)) aria-describedby="{{ $id }}-mensaje" @endif
            {{ $attributes->class([
                'w-full h-[46px] box-border px-3 text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none',
                'focus:border-primario focus:shadow-foco',
                filled($error) ? 'border-error' : 'border-borde',
            ]) }}>
        {{ $slot }}
    </select>
    @if (filled($error))
        <p id="{{ $id }}-mensaje" class="m-0 text-[12.5px] leading-[1.4] text-error">{{ $error }}</p>
    @endif
</div>
