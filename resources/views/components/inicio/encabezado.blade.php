{{--
    Saludo según la hora del taller, renglón del día (slot; por defecto la
    fecha de hoy) y el acceso a «Nuevo pedido» para quien puede crear pedidos.
--}}
@props(['ahora', 'nombre', 'enlaces'])

@php
    $saludo = match (true) {
        $ahora->hour < 12 => 'Buenos días',
        $ahora->hour < 19 => 'Buenas tardes',
        default => 'Buenas noches',
    };
@endphp

<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-col gap-1">
        <span class="text-[18px] lg:text-[20px] font-semibold tracking-[-.01em]">{{ $saludo }}, {{ $nombre }}</span>
        <span class="text-[13.5px] text-gris">{{ $slot->isEmpty() ? ucfirst($ahora->translatedFormat('l j \d\e F')) : $slot }}</span>
    </div>

    @if (isset($enlaces['pedidos']))
        @can('pedidos.gestionar')
            <x-boton :href="$enlaces['pedidos']" class="w-full lg:w-auto">
                <x-icono nombre="mas" tamano="17" trazo="2.2" />
                Nuevo pedido
            </x-boton>
        @endcan
    @endif
</div>
