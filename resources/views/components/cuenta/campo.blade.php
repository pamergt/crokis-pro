{{--
    Campo de «Mi cuenta»: etiqueta, input de 46px enlazado a una propiedad de
    Livewire y, debajo, el error de validación o la ayuda.
    `bloqueado` lo deja de solo lectura (modo «viendo»). El slot `accion` va a
    la derecha de la etiqueta y el slot por defecto, bajo el input. Con
    `:error="false"` el campo no pinta el error del servidor: lo hace quien lo usa.
--}}
@props(['id', 'modelo', 'etiqueta', 'type' => 'text', 'bloqueado' => false, 'ayuda' => null, 'accion' => null, 'error' => null])

@php
    $mensaje = $error === false ? null : $errors->first($modelo);
    $conError = filled($mensaje);
@endphp

<div {{ $attributes->only('class')->class('min-w-0 flex flex-col gap-[7px]') }}>
    @if ($accion)
        <div class="flex items-baseline justify-between gap-2">
            <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
            {{ $accion }}
        </div>
    @else
        <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    @endif

    <input id="{{ $id }}" type="{{ $type }}" wire:model="{{ $modelo }}" @readonly($bloqueado)
           aria-invalid="{{ $conError ? 'true' : 'false' }}"
           @if ($conError) aria-describedby="{{ $id }}-error" @elseif ($ayuda) aria-describedby="{{ $id }}-ayuda" @endif
           {{ $attributes->except('class')->class([
               'w-full h-[46px] box-border px-[13px] text-[15px] border-[1.5px] rounded-[10px] outline-none',
               'placeholder:text-[#757575] focus:border-primario focus:shadow-foco',
               $bloqueado ? 'text-tinta-suave bg-superficie-clara' : 'text-tinta bg-white',
               $conError ? 'border-error' : 'border-borde',
           ]) }}>

    @if ($conError)
        <x-cuenta.error id="{{ $id }}-error">{{ $mensaje }}</x-cuenta.error>
    @elseif ($ayuda)
        <span id="{{ $id }}-ayuda" class="text-[12px] text-gris">{{ $ayuda }}</span>
    @endif

    {{ $slot }}
</div>
