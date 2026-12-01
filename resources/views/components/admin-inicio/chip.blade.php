{{--
    Etiqueta de estado del dashboard del panel (a la derecha de una novedad, junto a la gráfica).
    tono: TonoDelPanel · tamano: chico (10.5px) | grande (11px)
--}}
@props(['tono', 'tamano' => 'chico'])

<span {{ $attributes->class([
    'px-2 py-[3px] rounded-full font-semibold whitespace-nowrap',
    'text-[10.5px]' => $tamano === 'chico',
    'text-[11px] tabular-nums' => $tamano === 'grande',
    match ($tono) {
        \App\Enums\TonoDelPanel::Ambar => 'bg-ambar-suave text-ambar-fuerte',
        \App\Enums\TonoDelPanel::Coral => 'bg-coral-suave text-coral-fuerte',
        \App\Enums\TonoDelPanel::Exito => 'bg-exito-suave text-exito',
        \App\Enums\TonoDelPanel::Primario => 'bg-primario-suave text-primario',
        \App\Enums\TonoDelPanel::Neutro => 'bg-superficie text-tinta-suave',
    },
]) }}>{{ $slot }}</span>
