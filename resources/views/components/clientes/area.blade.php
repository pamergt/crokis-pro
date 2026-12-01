{{--
    Cuadro de texto de varias líneas de Clientes. Con `etiqueta` lleva su label de 13px;
    sin ella, pasá `aria-label`. `class` va al contenedor.
    <x-clientes.area modelo="nota" etiqueta="Nota interna" placeholder="Cómo paga…" />
--}}
@props(['modelo', 'etiqueta' => null, 'placeholder' => null, 'id' => null, 'filas' => 3])

@php
    $id ??= 'cl-'.str_replace(['.', '[', ']'], '-', $modelo);
    $conError = $errors->has($modelo);
@endphp

<div {{ $attributes->only('class')->class('min-w-0 flex flex-col gap-[7px]') }}>
    @if ($etiqueta)
        <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    @endif
    <textarea id="{{ $id }}" wire:model="{{ $modelo }}" rows="{{ $filas }}"
              @if ($placeholder) placeholder="{{ $placeholder }}" @endif
              {{ $attributes->except('class') }}
              aria-invalid="{{ $conError ? 'true' : 'false' }}" @if ($conError) aria-describedby="{{ $id }}-error" @endif
              class="w-full box-border px-[13px] py-3 text-[14.5px] leading-normal text-tinta bg-white border-[1.5px] rounded-[10px] outline-none resize-y placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $conError ? 'border-error' : 'border-borde' }}"></textarea>
    <x-clientes.error :$modelo :id="$id.'-error'" />
</div>
