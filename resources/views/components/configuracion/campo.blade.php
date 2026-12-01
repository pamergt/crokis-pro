{{--
    Campo de texto de Configuración: etiqueta, input de 46 px y su error.
    Sin `editable` queda de solo lectura, con el fondo apagado del diseño.
    <x-configuracion.campo id="cf-nombre" etiqueta="Nombre del taller" wire:model="nombre" :editable="$editando" :error="$errors->first('nombre')" />
--}}
@props(['id', 'etiqueta', 'editable' => false, 'error' => null])

<div class="min-w-0 flex flex-col gap-[7px]">
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <input id="{{ $id }}" @readonly(! $editable)
           aria-invalid="{{ filled($error) ? 'true' : 'false' }}" @if (filled($error)) aria-describedby="{{ $id }}-error" @endif
           {{ $attributes->merge(['type' => 'text'])->class([
               'w-full h-[46px] box-border px-[13px] text-[15px] border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575]',
               'focus:border-primario focus:shadow-foco',
               $editable ? 'text-tinta bg-white' : 'text-tinta-suave bg-superficie-clara',
               filled($error) ? 'border-error' : 'border-borde',
           ]) }}>
    <x-configuracion.error-campo :mensaje="$error" id="{{ $id }}-error" />
</div>
