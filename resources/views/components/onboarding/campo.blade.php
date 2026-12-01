{{--
    Campo del asistente: etiqueta, control y mensaje de error.
    tamano:  grande (48 px, «Datos del taller») | normal (46 px, el resto de pasos)
    select:  dibuja un <select> con las <option> del slot en vez de un <input>
    unidad:  texto fijo a la derecha del input («piezas», «cm»)
    con-icono: el error lleva el ícono rojo delante (solo «Datos del taller»)
    invalido:  marca el campo en rojo aunque el mensaje se dibuje en otro lado
    error-compacto: interlineado 1.4 del mensaje (el de «Capacidad»); sin él, el normal de la fuente
    Los atributos (wire:model, placeholder, type…) van al control.
--}}
@props([
    'id',
    'etiqueta',
    'tamano' => 'normal',
    'opcional' => false,
    'unidad' => null,
    'error' => null,
    'conIcono' => false,
    'select' => false,
    'invalido' => false,
    'errorCompacto' => false,
])

@php
    $grande = $tamano === 'grande';
    $conError = $invalido || filled($error);
    $clases = [
        'w-full box-border text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none',
        'transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-[#757575]',
        'focus:border-primario focus:shadow-foco',
        $grande ? 'h-12' : 'h-[46px]',
        $select ? 'px-3' : ($grande ? 'px-[14px]' : 'pl-[13px]'),
        ! $select && ! $grande ? ($unidad ? 'pr-[68px]' : 'pr-[13px]') : '',
        $conError ? 'border-error' : 'border-borde',
    ];
@endphp

<div class="flex flex-col gap-[7px]">
    <label for="{{ $id }}" class="{{ $grande ? 'text-[13.5px]' : 'text-[13px]' }} font-medium text-tinta">{{ $etiqueta }}@if ($opcional) <span class="font-normal text-gris-suave">· opcional</span>@endif</label>

    <div class="relative flex items-center">
        @if ($select)
            <select id="{{ $id }}" aria-invalid="{{ $conError ? 'true' : 'false' }}" @if (filled($error)) aria-describedby="{{ $id }}-error" @endif
                    {{ $attributes->class($clases) }}>{{ $slot }}</select>
        @else
            <input id="{{ $id }}" aria-invalid="{{ $conError ? 'true' : 'false' }}" @if (filled($error)) aria-describedby="{{ $id }}-error" @endif
                   {{ $attributes->class($clases) }}>
        @endif

        @if ($unidad)
            <span class="absolute right-[13px] text-[12.5px] text-gris-suave pointer-events-none">{{ $unidad }}</span>
        @endif
    </div>

    @if (filled($error))
        @if ($conIcono)
            <div id="{{ $id }}-error" class="flex items-start gap-[6px]">
                <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $error }}</p>
            </div>
        @else
            <p id="{{ $id }}-error" class="m-0 text-[12.5px] text-error {{ $errorCompacto ? 'leading-[1.4]' : '' }}">{{ $error }}</p>
        @endif
    @endif
</div>
