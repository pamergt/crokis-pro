{{--
    Campo del editor de servicios: etiqueta, el control (slot), ayuda y error.
    <x-catalogo.campo for="cat-nombre" etiqueta="Nombre" ayuda="…" :error="$errors->first('nombre')">
        <x-catalogo.entrada id="cat-nombre" … />
    </x-catalogo.campo>
--}}
@props(['for', 'etiqueta', 'ayuda' => null, 'error' => null])

<div {{ $attributes->class('min-w-0 flex flex-col gap-[7px]') }}>
    <label for="{{ $for }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>

    {{ $slot }}

    @if ($ayuda)
        <span id="{{ $for }}-ayuda" class="text-[12px] text-gris">{{ $ayuda }}</span>
    @endif

    <x-catalogo.error :mensaje="$error" :id="$for.'-error'" />
</div>
