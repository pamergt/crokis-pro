{{--
    Campo del formulario de «Crear taller» y de los modales de la ficha: etiqueta,
    control de 44 px enlazado a la propiedad Livewire `nombre` y el error del servidor.

    <x-admin-talleres.campo nombre="correo" etiqueta="Correo" type="email" />
    <x-admin-talleres.campo nombre="departamento" etiqueta="Departamento" opcional tipo="select"> …<option>… </x-admin-talleres.campo>

    `problema` es una expresión de Alpine que avisa mientras se escribe, con
    `mensaje` como texto; cuando se cumple, tapa al error del servidor.
    `tipo`: input (por defecto) | select | textarea.
--}}
@props(['nombre', 'etiqueta', 'opcional' => false, 'tipo' => 'input', 'type' => 'text', 'problema' => null, 'mensaje' => null, 'ayuda' => null, 'modelo' => 'wire:model'])

@php
    $id = 'talleres-'.$nombre;
    $error = $errors->first($nombre);
    $conError = filled($error);
    $clases = 'w-full text-[14.5px] text-tinta bg-white border-[1.5px] rounded-[9px] outline-none focus:border-primario focus:shadow-foco';
    $borde = $conError ? 'border-error' : 'border-borde';
@endphp

<div class="min-w-0 flex flex-col gap-[6px]">
    <label for="{{ $id }}" class="text-[12.5px] font-medium text-tinta @if ($opcional) whitespace-nowrap @endif">
        {{ $etiqueta }}@if ($opcional) <span class="font-normal text-gris">· opcional</span>@endif
    </label>

    @if ($tipo === 'select')
        <select id="{{ $id }}" {{ $modelo }}="{{ $nombre }}" @if ($conError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                {{ $attributes->class([$clases, 'h-11 px-[11px]', $borde]) }}>{{ $slot }}</select>
    @elseif ($tipo === 'textarea')
        <textarea id="{{ $id }}" {{ $modelo }}="{{ $nombre }}" rows="3" @if ($conError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                  {{ $attributes->class([$clases, 'px-3 py-[10px] leading-[1.45] resize-none', $borde]) }}></textarea>
    @else
        <input id="{{ $id }}" type="{{ $type }}" {{ $modelo }}="{{ $nombre }}"
               @if ($conError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
               @if ($problema) x-bind:class="({{ $problema }}) ? 'border-error' : '{{ $borde }}'" @endif
               {{ $attributes->class([$clases, 'h-11 px-3 placeholder:text-[#757575]', $borde => ! $problema]) }}>
    @endif

    @if ($problema)
        <x-admin.error-de-campo x-cloak x-show="{{ $problema }}">{{ $mensaje }}</x-admin.error-de-campo>
    @endif

    @if ($conError)
        <x-admin.error-de-campo id="{{ $id }}-error" :x-show="$problema ? '!('.$problema.')' : null">{{ $error }}</x-admin.error-de-campo>
    @elseif ($ayuda)
        <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">{{ $ayuda }}</span>
    @endif
</div>
