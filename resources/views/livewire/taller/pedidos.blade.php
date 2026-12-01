{{--
    Pedidos: barra, y debajo la vista elegida (lista, tablero o la pestaña Entregas).
    `bodyMax` del diseño: 1180 px en la lista, a todo el ancho en el tablero y Entregas.
    Los colores de cada estado salen de EstadoPedido::colores() y por eso van en `style`.
--}}
@php
    $mostrarContenido = ! ($error ?? false) && ! ($vacio ?? false);
@endphp

<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
    <div class="w-full {{ $vista === 'lista' ? 'max-w-[1180px]' : 'max-w-full' }} mx-auto flex flex-col gap-[18px]">

        <x-pedidos.barra :$vista :$puedeCrear :$puedeVerEntregas :conteos="$conteos ?? null" :filtros="$filtros ?? null" :clienteFiltrado="$clienteFiltrado ?? null"
                         :conFiltros="$vista !== 'entregas' && $mostrarContenido" />

        @if ($vista === 'entregas')
            <livewire:taller.pedidos.entregas />
        @elseif ($error)
            <x-pedidos.estado-error :$urlSoporte />
        @elseif ($vacio)
            <x-pedidos.estado-vacio :$puedeCrear />
        @elseif ($vista === 'lista')
            @include('livewire.taller.pedidos.lista')
        @else
            @include('livewire.taller.pedidos.tablero')
        @endif
    </div>
</div>
