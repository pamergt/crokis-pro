{{--
    Campo de texto del editor de máquinas: etiqueta y casilla de 46 px.
    <x-maquinas.entrada id="mq-piezas" etiqueta="Piezas por hora" wire:model.live.debounce.300ms="piezas" campo="piezas" />
    `campo` es la propiedad cuyo error se muestra debajo.
--}}
@props(['id', 'etiqueta', 'campo'])

<div class="flex flex-col gap-[7px]">
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>
    <input id="{{ $id }}" type="text" aria-invalid="{{ $errors->has($campo) ? 'true' : 'false' }}"
           @if ($errors->has($campo)) aria-describedby="{{ $id }}-error" @endif
           {{ $attributes->class([
               'w-full h-[46px] box-border px-[13px] text-[15px] tabular-nums text-tinta bg-white border-[1.5px] rounded-[10px] outline-none',
               'transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-gris-suave focus:border-primario focus:shadow-foco',
               'border-error' => $errors->has($campo),
               'border-borde' => ! $errors->has($campo),
           ]) }}>
    <x-maquinas.error :campo="$campo" :id="$id.'-error'" />
</div>
