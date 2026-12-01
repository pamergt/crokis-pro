{{--
    Pedidos → Entregas. Empieza justo debajo de las pestañas de Pedidos: cifras,
    tablero de siete fases y la nota. El panel «Envío» vive en su propio componente.
--}}
<div class="leading-[normal]">
    <div class="flex flex-col gap-4">
        @if ($aviso)
            <x-alerta tipo="error">{{ $aviso }}</x-alerta>
        @endif

        <div class="grid grid-cols-2 lg:grid-cols-[repeat(4,minmax(150px,1fr))] gap-[10px]">
            <x-entregas.indicador :valor="$tablero->porSalir" etiqueta="Por salir del taller" clases="bg-white border-borde text-tinta" />
            <x-entregas.indicador :valor="$tablero->enCamino" etiqueta="En camino con transportista" clases="bg-ambar-suave border-ambar-borde text-ambar-fuerte" />
            <x-entregas.indicador :valor="$tablero->nacionalesSinGuia" etiqueta="Envíos nacionales sin guía" clases="bg-[#FFFAF8] border-coral-borde text-coral-fuerte" />
            <x-entregas.indicador :valor="$tablero->cerradosEstaSemana" etiqueta="Cerrados esta semana" clases="bg-exito-suave border-exito-borde text-exito-fuerte" />
        </div>

        @if ($tablero->estaVacio())
            <div class="flex flex-col items-center gap-[14px] px-6 py-11 border border-borde rounded-2xl bg-superficie-clara text-center">
                <span class="size-[88px] rounded-full bg-superficie flex items-center justify-center text-primario">
                    <x-icono nombre="camion" tamano="40" trazo="1.7" />
                </span>
                <div class="flex flex-col gap-[7px] max-w-[430px]">
                    <span class="text-[19px] font-semibold tracking-[-.01em]">Ningún pedido va a domicilio</span>
                    <span class="text-[14px] leading-[1.6] text-gris text-pretty">Los pedidos que el cliente recoge en el taller se cierran en el tablero. Acá vas a ver los que salen con mensajero o transportista.</span>
                </div>
            </div>
        @endif

        <div class="flex gap-[11px] overflow-x-auto pb-[6px] items-start" @if ($puedeMover) x-data="tableroArrastrable('mover')" @endif>
            @foreach ($fases as $fase)
                @php($tarjetas = $tablero->columnas[$fase->value])
                <x-entregas.columna :fase="$fase" :cantidad="count($tarjetas)" :soltable="$puedeMover" wire:key="columna-{{ $fase->value }}">
                    @foreach ($tarjetas as $tarjeta)
                        <x-entregas.tarjeta :$tarjeta :$fases :arrastrable="$puedeMover" :$revision wire:key="entrega-{{ $tarjeta->pedido }}" />
                    @endforeach
                </x-entregas.columna>
            @endforeach
        </div>

        <div class="flex items-start gap-[11px] px-[15px] py-[13px] rounded-xl bg-primario-suave border border-primario-linea">
            <svg class="flex-none mt-px text-primario" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
            <span class="text-[13px] leading-normal text-primario-fuerte text-pretty">Acá solo caen los pedidos con entrega a domicilio. Los que el cliente recoge en el taller se cierran en el tablero, sin pasar por esta pestaña. El rastreo lo llevás vos: arrastrá la tarjeta a la fase en que va el paquete.</span>
        </div>
    </div>

    <livewire:taller.pedidos.entregas-envio />
</div>
