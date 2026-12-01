{{--
    Botón chico de una acción de la sección (Enviar prueba, Cambiar logo…). En
    solo lectura queda apagado, con el tono gris del diseño.
--}}
@props(['habilitado' => false, 'tono' => 'primario'])

<button type="button" @disabled(! $habilitado)
        {{ $attributes->class([
            'flex-none min-h-[44px] lg:min-h-[34px] px-[11px] bg-white border-[1.5px] border-borde rounded-lg text-[12px] font-semibold whitespace-nowrap',
            'enabled:hover:border-primario disabled:cursor-not-allowed',
            'text-gris' => ! $habilitado,
            'text-primario' => $habilitado && $tono === 'primario',
            'text-coral-fuerte' => $habilitado && $tono === 'peligro',
        ]) }}>{{ $slot }}</button>
