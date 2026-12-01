{{--
    Campo de texto de los modales del panel (44 px), enlazado a la propiedad
    Livewire `nombre`. Debajo sale el error del servidor.

    `problema` es una expresión de Alpine que avisa mientras se escribe, con
    `mensaje` como texto; cuando se cumple, tapa al error del servidor.
--}}
@props(['nombre', 'etiqueta', 'type' => 'text', 'problema' => null, 'mensaje' => null])

@php
    $id = 'interno-'.$nombre;
    $error = $errors->first($nombre);
    $borde = filled($error) ? 'border-error' : 'border-borde';
@endphp

<div class="flex flex-col gap-[6px]">
    <label for="{{ $id }}" class="text-[12.5px] font-medium text-tinta">{{ $etiqueta }}</label>

    <input id="{{ $id }}" type="{{ $type }}" wire:model="{{ $nombre }}"
           aria-invalid="{{ filled($error) ? 'true' : 'false' }}"
           @if (filled($error)) aria-describedby="{{ $id }}-error" @endif
           @if ($problema) x-bind:class="({{ $problema }}) ? 'border-error' : '{{ $borde }}'" @endif
           {{ $attributes->class([
               'w-full h-11 px-3 text-[14.5px] text-tinta bg-white border-[1.5px] rounded-[9px] outline-none',
               'placeholder:text-[#757575] focus:border-primario focus:shadow-foco',
               $borde => ! $problema,
           ]) }}>

    @if ($problema)
        <x-admin.error-de-campo x-cloak x-show="{{ $problema }}">{{ $mensaje }}</x-admin.error-de-campo>
    @endif

    @if (filled($error))
        <x-admin.error-de-campo id="{{ $id }}-error" :x-show="$problema ? '!('.$problema.')' : null">{{ $error }}</x-admin.error-de-campo>
    @endif
</div>
