{{--
    Campo de texto de Inventario: etiqueta de 13px, input de 46px, ayuda y mensaje de error.
    `modelo` es la propiedad de Livewire; `class` va al contenedor y cualquier otro atributo
    (`inputmode`, `maxlength`…) al input. `unidad` dibuja la unidad de medida dentro del campo, a la derecha.
    `live` manda lo escrito al servidor (con espera) para que la vista previa se actualice.

    <x-inventario.campo modelo="nombre" etiqueta="Nombre" placeholder="Playera blanca algodón talla M" ayuda="Incluí talla, color…" />
--}}
@props(['modelo', 'etiqueta', 'placeholder' => null, 'ayuda' => null, 'unidad' => null, 'live' => false, 'id' => null])

@php
    $id ??= 'inv-'.str_replace(['.', '[', ']', '_'], '-', $modelo);
    $conError = $errors->has($modelo);
@endphp

<div {{ $attributes->only('class')->class('min-w-0 flex flex-col gap-[7px]') }}>
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <div class="relative flex items-center">
        <input id="{{ $id }}" type="text" @if ($live) wire:model.live.debounce.300ms="{{ $modelo }}" @else wire:model="{{ $modelo }}" @endif
               @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif autocomplete="off"
               {{ $attributes->except('class') }}
               aria-invalid="{{ $conError ? 'true' : 'false' }}"
               @if ($conError) aria-describedby="{{ $id }}-error" @elseif ($ayuda) aria-describedby="{{ $id }}-ayuda" @endif
               class="w-full h-[46px] box-border {{ $unidad ? 'pl-[13px] pr-[92px]' : 'px-[13px]' }} text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $conError ? 'border-error' : 'border-borde' }}">
        @if ($unidad)
            <span class="absolute right-[13px] text-[13.5px] text-gris pointer-events-none">{{ $unidad }}</span>
        @endif
    </div>
    <x-inventario.error :$modelo :id="$id.'-error'" />
    @if ($ayuda && ! $conError)
        <span id="{{ $id }}-ayuda" class="text-[12px] text-gris">{{ $ayuda }}</span>
    @endif
</div>
