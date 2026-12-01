{{--
    Selector de Inventario: etiqueta de 13px y lista de 46px.
    `opciones` es valor → texto. `live` manda el cambio al servidor al elegir.
    <x-inventario.selector modelo="categoria" etiqueta="Categoría" :opciones="$categorias" />
--}}
@props(['modelo', 'etiqueta', 'opciones', 'id' => null, 'live' => false])

@php
    $id ??= 'inv-'.str_replace(['.', '[', ']', '_'], '-', $modelo);
    $conError = $errors->has($modelo);
@endphp

<div {{ $attributes->only('class')->class('min-w-0 flex flex-col gap-[7px]') }}>
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <select id="{{ $id }}" @if ($live) wire:model.live="{{ $modelo }}" @else wire:model="{{ $modelo }}" @endif
            aria-invalid="{{ $conError ? 'true' : 'false' }}" @if ($conError) aria-describedby="{{ $id }}-error" @endif
            class="w-full h-[46px] box-border px-3 text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none focus:border-primario focus:shadow-foco {{ $conError ? 'border-error' : 'border-borde' }}">
        @foreach ($opciones as $valor => $texto)
            <option value="{{ $valor }}">{{ $texto }}</option>
        @endforeach
    </select>
    <x-inventario.error :$modelo :id="$id.'-error'" />
</div>
