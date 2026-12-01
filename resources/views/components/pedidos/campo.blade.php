{{--
    Campo de texto de Crear pedido: etiqueta de 13 px, input de 46 px y su mensaje.
    Los atributos (wire:model, type, placeholder…) van al input.
    <x-pedidos.campo id="pd-producto" etiqueta="Descripción para el cliente" wire:model="descripcion" :error="$errors->first('descripcion')" />
--}}
@props(['id', 'etiqueta', 'error' => null, 'ayuda' => null, 'bloqueado' => false])

<div class="min-w-0 flex flex-col gap-[7px]">
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <input id="{{ $id }}" @readonly($bloqueado)
           aria-invalid="{{ filled($error) ? 'true' : 'false' }}"
           @if (filled($error)) aria-describedby="{{ $id }}-mensaje" @elseif ($ayuda) aria-describedby="{{ $id }}-mensaje" @endif
           {{ $attributes->merge(['type' => 'text'])->class([
               'w-full h-[46px] box-border px-[13px] text-[15px] border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575]',
               'focus:border-primario focus:shadow-foco',
               $bloqueado ? 'text-tinta-suave bg-superficie-clara tabular-nums font-medium' : 'text-tinta bg-white',
               filled($error) ? 'border-error' : 'border-borde',
           ]) }}>
    @if (filled($error))
        <p id="{{ $id }}-mensaje" class="m-0 text-[12.5px] leading-[1.4] text-error">{{ $error }}</p>
    @elseif ($ayuda)
        <p id="{{ $id }}-mensaje" class="m-0 text-[12px] text-gris">{{ $ayuda }}</p>
    @endif
</div>
