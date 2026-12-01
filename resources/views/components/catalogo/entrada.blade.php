{{--
    Campo de texto del editor de servicios, con las medidas del diseño.
    `compacto`: el de las filas de escalas y el buscador (44 px).
    `error`: marca el borde en rojo. Lo demás (id, wire:model…) pasa al <input>.
--}}
@props(['compacto' => false, 'error' => false])

<input type="text" aria-invalid="{{ $error ? 'true' : 'false' }}"
       {{ $attributes->class([
           'w-full box-border bg-white text-tinta border-[1.5px] outline-none',
           'placeholder:text-[#757575] focus:border-primario focus:shadow-foco',
           'disabled:bg-superficie-clara disabled:text-tinta-suave',
           'h-[46px] px-[13px] text-[15px] rounded-[10px]' => ! $compacto,
           'h-11 px-3 text-[14.5px] rounded-[9px] tabular-nums' => $compacto,
           'border-error' => $error,
           'border-borde' => ! $error,
       ]) }}>
