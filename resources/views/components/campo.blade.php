{{--
    Campo de formulario del diseño: etiqueta, input de 48px y mensaje de error.
    <x-campo nombre="correo" etiqueta="Correo electrónico" type="email" placeholder="nombre@taller.com" />
    Con `revelable` agrega el botón Mostrar/Ocultar de las contraseñas.
--}}
@props([
    'nombre',
    'etiqueta',
    'type' => 'text',
    'valor' => null,
    'revelable' => false,
    'error' => null,
    'ayuda' => null,
    'invalido' => false,
])

@php
    $id = $attributes->get('id', 'campo-'.str_replace(['.', '[', ']'], '-', $nombre));
    $mensaje = $error ?? $errors->first($nombre);
    $conError = $invalido || filled($mensaje);
@endphp

<div class="flex flex-col gap-[7px]" @if ($revelable) x-data="{ visible: false }" @endif>
    <label for="{{ $id }}" class="text-[13.5px] font-medium text-tinta">{{ $etiqueta }}</label>

    <div class="relative flex items-center">
        <input
            id="{{ $id }}"
            name="{{ $nombre }}"
            @if ($revelable) x-bind:type="visible ? 'text' : 'password'" @endif
            type="{{ $type }}"
            @if ($type !== 'password') value="{{ old($nombre, $valor) }}" @endif
            aria-invalid="{{ $conError ? 'true' : 'false' }}"
            @if (filled($mensaje)) aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->except('id')->class([
                'w-full h-12 box-border pl-[14px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none',
                'transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-gris-suave',
                'focus:border-primario focus:shadow-foco disabled:bg-superficie',
                $revelable ? 'pr-[84px]' : 'pr-[14px]',
                $conError ? 'border-error' : 'border-borde',
            ]) }}
        >

        @if ($revelable)
            <button type="button" x-on:click="visible = !visible"
                    x-bind:aria-label="visible ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                    class="absolute right-[6px] h-10 min-w-11 px-[10px] flex items-center justify-center bg-transparent border-0 rounded-lg text-[12.5px] font-semibold text-primario hover:bg-superficie"
                    x-text="visible ? 'Ocultar' : 'Mostrar'">Mostrar</button>
        @endif
    </div>

    @if (filled($mensaje))
        <div id="{{ $id }}-error" class="flex items-start gap-[6px]">
            <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $mensaje }}</p>
        </div>
    @elseif ($ayuda)
        <p class="m-0 text-[12.5px] leading-[1.45] text-gris">{{ $ayuda }}</p>
    @endif
</div>
