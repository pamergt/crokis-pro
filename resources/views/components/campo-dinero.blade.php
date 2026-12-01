{{--
    Campo de dinero con la máscara del diseño: «centavos primero».
    Se escribe 1 y muestra Q 0.01; 150 muestra Q 1.50; 15000 muestra Q 150.00.
    El valor real es un entero en centavos, enlazado a una propiedad de Livewire
    (`wire:model` del componente), que es lo que se guarda: nunca el texto.

    <x-campo-dinero modelo="precioCentavos" etiqueta="Precio unitario" />

    Mismas medidas que <x-campo> de acceso (48px) salvo que se pase `class`.
--}}
@props(['modelo', 'etiqueta' => null, 'id' => null, 'ayuda' => null, 'bloqueado' => false, 'maximo' => 99_999_999_99])

@php
    $id ??= 'dinero-'.str_replace(['.', '[', ']'], '-', $modelo);
    $mensaje = $errors->first($modelo);
    $conError = filled($mensaje);
@endphp

<div class="flex flex-col gap-[7px]" x-data="dinero($wire.$entangle('{{ $modelo }}'), {{ $maximo }})">
    @if ($etiqueta)
        <label for="{{ $id }}" class="text-[13.5px] font-medium text-tinta">{{ $etiqueta }}</label>
    @endif

    <input id="{{ $id }}" type="text" inputmode="numeric" autocomplete="off"
           x-bind:value="texto" x-on:input="escribir($event)" @readonly($bloqueado)
           aria-invalid="{{ $conError ? 'true' : 'false' }}"
           @if ($conError) aria-describedby="{{ $id }}-error" @elseif ($ayuda) aria-describedby="{{ $id }}-ayuda" @endif
           {{ $attributes->class([
               'w-full h-12 box-border px-[14px] text-[15px] font-medium tabular-nums border-[1.5px] rounded-[10px] outline-none',
               'focus:border-primario focus:shadow-foco',
               $bloqueado ? 'text-tinta-suave bg-superficie-clara' : 'text-tinta bg-white',
               $conError ? 'border-error' : 'border-borde',
           ]) }}>

    @if ($conError)
        <p id="{{ $id }}-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $mensaje }}</p>
    @elseif ($ayuda)
        <p id="{{ $id }}-ayuda" class="m-0 text-[12.5px] leading-[1.45] text-gris">{{ $ayuda }}</p>
    @endif
</div>
