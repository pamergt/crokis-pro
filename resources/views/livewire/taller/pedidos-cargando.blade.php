{{--
    Skeleton de Pedidos mientras llegan los datos (carga diferida de Livewire).
    No consulta nada: dibuja la barra y las filas (o las columnas) que va a ver la persona.
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]" aria-busy="true">
    <div class="w-full {{ $vista === 'lista' ? 'max-w-[1180px]' : 'max-w-full' }} mx-auto flex flex-col gap-[18px]">
        <span class="sr-only" role="status">Cargando los pedidos…</span>

        <x-pedidos.barra :$vista :$puedeCrear :$puedeVerEntregas :conteos="null" :filtros="null" :conFiltros="$vista !== 'entregas'" />

        @if ($vista === 'lista')
            <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
                <div class="min-w-[916px] grid grid-cols-[86px_minmax(150px,1.1fr)_minmax(180px,1.4fr)_62px_118px_130px] gap-3 px-[18px] py-3 bg-superficie border-b border-borde">
                    <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">N° pedido</span>
                    <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Cliente</span>
                    <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Producto y técnica</span>
                    <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Cant.</span>
                    <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Entrega</span>
                    <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-center">Estado</span>
                </div>
                @for ($fila = 0; $fila < 6; $fila++)
                    <div class="min-w-[916px] grid grid-cols-[86px_minmax(150px,1.1fr)_minmax(180px,1.4fr)_62px_118px_130px] gap-3 items-center px-[18px] py-[14px] border-b border-borde-suave">
                        @for ($celda = 0; $celda < 7; $celda++)
                            <x-esqueleto class="h-4" />
                        @endfor
                    </div>
                @endfor
            </div>

            <div class="lg:hidden flex flex-col gap-[10px]">
                @for ($fila = 0; $fila < 5; $fila++)
                    <div class="flex flex-col gap-[10px] p-[14px] border border-borde rounded-[14px]">
                        <x-esqueleto class="h-[52px] rounded-[9px]" />
                    </div>
                @endfor
            </div>
        @elseif ($vista === 'tablero')
            <div class="flex gap-3 overflow-x-auto pb-[6px] items-start">
                @foreach (\App\Enums\EstadoPedido::flujo() as $estado)
                    <div class="flex-none w-[277px] lg:w-[279px] flex flex-col gap-[10px] p-3 rounded-[14px] bg-superficie-clara border-[1.5px] border-borde min-h-[180px]">
                        <div class="flex items-center justify-between gap-2 px-0.5">
                            <span class="flex items-center gap-2">
                                <span class="size-2 rounded-full" style="background:{{ $estado->colores()['punto'] }}"></span>
                                <span class="text-[13px] font-semibold text-tinta">
                                    <span class="lg:hidden">{{ $estado->etiquetaCorta() }}</span><span class="hidden lg:inline">{{ $estado->etiqueta() }}</span>
                                </span>
                            </span>
                        </div>
                        <x-esqueleto class="h-[104px] rounded-xl" />
                        <x-esqueleto class="h-[104px] rounded-xl" />
                    </div>
                @endforeach
            </div>
        @else
            {{-- El skeleton propio de la pestaña Entregas. --}}
            @includeIf('livewire.taller.pedidos.entregas-cargando')
        @endif
    </div>
</div>
