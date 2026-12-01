{{--
    Botón principal de los modales de la ficha de un taller; ocupa el ancho que
    deja «Cancelar». Se deshabilita mientras se envía.
    tono: noche | peligro | primario.
--}}
@props(['tono' => 'noche'])

<button type="submit" wire:loading.attr="disabled"
        {{ $attributes->class([
            'flex-1 min-h-[46px] text-white border-0 rounded-[9px] text-[14px] font-semibold disabled:opacity-60',
            match ($tono) {
                'peligro' => 'bg-coral-fuerte hover:brightness-110',
                'primario' => 'bg-primario hover:brightness-[1.08]',
                default => 'bg-primario-noche hover:brightness-125',
            },
        ]) }}>{{ $slot }}</button>
