{{--
    Campo de texto de Clientes: etiqueta de 13px, input de 46px y mensaje de error.
    `modelo` es la propiedad de Livewire; `class` va al contenedor (por ejemplo `col-span-2`) y
    cualquier otro atributo (`inputmode`, `min`…) al input.
    <x-clientes.campo modelo="nombre" etiqueta="Nombre o razón social" placeholder="Colegio Belén" />
--}}
@props(['modelo', 'etiqueta', 'tipo' => 'text', 'placeholder' => null, 'id' => null, 'live' => false])

@php
    $id ??= 'cl-'.str_replace(['.', '[', ']'], '-', $modelo);
    $conError = $errors->has($modelo);
@endphp

<div {{ $attributes->only(['class', 'wire:key'])->class('min-w-0 flex flex-col gap-[7px]') }}>
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <input id="{{ $id }}" type="{{ $tipo }}" @if ($live) wire:model.live.debounce.300ms="{{ $modelo }}" @else wire:model="{{ $modelo }}" @endif
           @if ($placeholder) placeholder="{{ $placeholder }}" @endif
           {{ $attributes->except(['class', 'wire:key']) }}
           aria-invalid="{{ $conError ? 'true' : 'false' }}" @if ($conError) aria-describedby="{{ $id }}-error" @endif
           class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $conError ? 'border-error' : 'border-borde' }}">
    <x-clientes.error :$modelo :id="$id.'-error'" />
</div>
