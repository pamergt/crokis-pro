{{--
    Campo de las pantallas de crear o editar: etiqueta, control (slot) y, debajo,
    el error del servidor o la ayuda. El control debe llevar `id="{{ $id }}"`.
    Para campos que no son una propiedad del formulario, no pases `nombre`.
--}}
@props(['id', 'etiqueta', 'nombre' => null, 'ayuda' => null, 'sinSaltos' => false])

@php($error = $nombre ? $errors->first($nombre) : '')

<div {{ $attributes->class('min-w-0 flex flex-col gap-[6px]') }}>
    <label for="{{ $id }}" class="text-[12.5px] font-medium text-tinta {{ $sinSaltos ? 'whitespace-nowrap' : '' }}">{{ $etiqueta }}</label>
    {{ $slot }}
    @if (filled($error))
        <x-admin.error-de-campo id="{{ $id }}-error">{{ $error }}</x-admin.error-de-campo>
    @elseif ($ayuda)
        <span class="text-[11px] text-gris">{{ $ayuda }}</span>
    @endif
</div>
