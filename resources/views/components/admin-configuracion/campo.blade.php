{{--
    Campo de texto de Configuración: etiqueta, input de 42 px y su error. Sin
    `editable` queda de solo lectura, con el fondo apagado del diseño.
    <x-admin-configuracion.campo id="cf-nombre" etiqueta="Nombre" wire:model="nombre" :editable="$editando" :error="$errors->first('nombre')" />
    `ayuda` es la nota chica de abajo.
--}}
@props(['id', 'etiqueta', 'editable' => false, 'error' => null, 'ayuda' => null])

<div class="min-w-0 flex flex-col gap-[6px]">
    <label for="{{ $id }}" class="text-[12.5px] font-medium text-tinta">{{ $etiqueta }}</label>
    <input id="{{ $id }}" @readonly(! $editable)
           aria-invalid="{{ filled($error) ? 'true' : 'false' }}" @if (filled($error)) aria-describedby="{{ $id }}-error" @endif
           {{ $attributes->merge(['type' => 'text'])->class([
               'w-full h-[42px] box-border px-3 text-[14px] border-[1.5px] rounded-[9px] outline-none placeholder:text-[#757575]',
               'focus:border-primario focus:shadow-foco',
               $editable ? 'text-tinta bg-white' : 'text-tinta-suave bg-superficie-clara',
               filled($error) ? 'border-error' : 'border-borde',
           ]) }}>
    @if (filled($error))
        <span id="{{ $id }}-error" class="flex items-center gap-[6px] text-[11.5px] font-medium text-coral-fuerte">
            <svg class="flex-none" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v4M12 16h.01"></path></svg>
            {{ $error }}
        </span>
    @endif
    @if ($ayuda)
        <span class="text-[11px] leading-[1.45] text-gris text-pretty">{{ $ayuda }}</span>
    @endif
</div>
