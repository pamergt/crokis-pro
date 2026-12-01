{{--
    Detalle de un cliente. Los datos llegan calculados en $ficha; montos y saldos solo se
    dibujan si la persona los puede ver ($conMontos, $conSaldos). «Editar datos» y «Nuevo pedido»
    abren su propio componente sobre la pantalla.
--}}
@use('App\Services\Clientes\FormatoDeDinero')

@php
    $cliente = $ficha->cliente();
    $resumen = $ficha->resumen;
    $contacto = implode(' · ', array_filter([$cliente->contacto, $cliente->puesto]));
    $datosDeContacto = [
        ['Contacto', 'persona', $contacto],
        ['Teléfono', 'tel', $cliente->telefono],
        ['Correo', 'mail', $cliente->correo],
        ['NIT', 'nit', $cliente->nit],
        ['Dirección', 'mapa', $cliente->direccion],
        ['Forma de pago', 'pago', $cliente->formaDePago()->etiqueta()],
    ];
@endphp

<x-clientes.pagina>
    @if ($aviso)
        <x-alerta tipo="exito">{{ $aviso }}</x-alerta>
    @endif

    <div class="flex flex-col gap-4">
        {{-- Encabezado --}}
        <div class="flex flex-wrap items-start justify-between gap-[14px] pb-4 border-b border-borde">
            <div class="min-w-0 flex flex-col gap-[10px]">
                <x-clientes.volver :href="route('taller.clientes')" />
                <div class="flex items-center gap-[13px]">
                    <span class="size-[52px] flex-none rounded-[14px] bg-primario-suave flex items-center justify-center text-[17px] font-semibold text-primario">{{ $cliente->iniciales() }}</span>
                    <div class="min-w-0 flex flex-col gap-1">
                        <div class="flex flex-wrap items-center gap-[9px]">
                            <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $cliente->nombre }}</h2>
                            <span class="inline-flex px-[10px] py-1 rounded-full bg-superficie text-[11.5px] font-semibold text-tinta-suave">{{ $cliente->tipoCliente()->etiqueta() }}</span>
                        </div>
                        <span class="text-[13px] text-gris">Cliente desde {{ $cliente->created_at->translatedFormat('F Y') }} · {{ $resumen->pedidos === 1 ? '1 pedido' : $resumen->pedidos.' pedidos' }}</span>
                    </div>
                </div>
            </div>
            @if ($puedePedir || $puedeEditar)
                <div class="flex flex-wrap gap-[10px] w-full lg:w-auto">
                    @if ($puedePedir)
                        <button type="button" wire:click="abrirPedido"
                                class="min-h-11 flex-[1_1_45%] lg:flex-none px-[18px] bg-primario text-white border-0 rounded-[10px] text-[14px] font-semibold hover:brightness-[1.08]">Nuevo pedido</button>
                    @endif
                    @if ($puedeEditar)
                        <button type="button" wire:click="abrirEdicion"
                                class="min-h-11 flex-[1_1_45%] lg:flex-none px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario">Editar datos</button>
                    @endif
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] gap-4 items-start">
            <div class="min-w-0 flex flex-col gap-4">

                {{-- Historial de pedidos --}}
                <div class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[15px] font-semibold">Historial de pedidos</span>
                        <span class="text-[12.5px] text-gris">{{ count($ficha->historial) }} de {{ $resumen->pedidos }} {{ $resumen->pedidos === 1 ? 'pedido' : 'pedidos' }}</span>
                    </div>

                    <div class="flex flex-col">
                    @forelse ($ficha->historial as $pedido)
                        @php
                            $url = $urlsDePedidos[$pedido->uuid] ?? null;
                            $fila = $url ? 'a' : 'div';
                        @endphp
                        <{{ $fila }} @if ($url) href="{{ $url }}" @endif wire:key="pedido-{{ $pedido->uuid }}"
                            class="flex flex-wrap items-center gap-3 py-[13px] {{ $loop->last ? '' : 'border-b border-borde-suave' }} {{ $url ? 'no-underline text-tinta hover:text-tinta hover:bg-superficie-clara' : '' }}">
                            <span class="flex-none w-[74px] text-[12.5px] font-semibold text-primario tabular-nums">{{ $pedido->numero }}</span>
                            <span class="flex-1 min-w-[150px] flex flex-col gap-0.5">
                                <span class="text-[13.5px] font-medium text-tinta leading-[1.35]">{{ $pedido->producto }}</span>
                                <span class="text-[12px] text-gris">{{ implode(' · ', array_filter([$pedido->tecnica, $pedido->fecha])) }}</span>
                            </span>
                            <x-clientes.estado :estado="$pedido->estado" />
                            @if ($pedido->montoCentavos !== null)
                                <span class="flex-none w-24 text-right text-[13.5px] font-semibold text-tinta tabular-nums">{{ FormatoDeDinero::exacto($pedido->montoCentavos) }}</span>
                            @endif
                        </{{ $fila }}>
                    @empty
                        <p class="m-0 py-2 text-[13.5px] text-gris">Todavía no tiene pedidos.@if ($puedePedir) Registrá el primero con «Nuevo pedido».@endif</p>
                    @endforelse
                    </div>

                    @if ($urlPedidos)
                        <a href="{{ $urlPedidos }}" class="text-[13px] font-medium no-underline">Ver todos los pedidos de {{ $cliente->nombreCorto() }}</a>
                    @endif
                </div>

                {{-- Notas internas --}}
                <div class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                    <div class="flex flex-col gap-[3px]">
                        <span class="text-[15px] font-semibold">Notas internas</span>
                        <span class="text-[12.5px] leading-[1.45] text-gris">Solo las ve tu equipo. El cliente nunca las lee.</span>
                    </div>
                    @if ($puedeEditar)
                        <form wire:submit="guardarNota" novalidate class="flex flex-col gap-[10px]">
                            <x-clientes.area modelo="nota" aria-label="Nueva nota interna" placeholder="Ej. Siempre pide 10% extra de tallas grandes. Paga contra entrega." />
                            <button type="submit" wire:loading.attr="disabled" wire:target="guardarNota"
                                    class="self-start min-h-[42px] px-4 bg-white text-primario border-[1.5px] border-primario rounded-[9px] text-[13.5px] font-semibold hover:bg-primario-suave disabled:opacity-60">Guardar nota</button>
                        </form>
                    @endif
                    <div class="flex flex-col gap-[10px]">
                        @forelse ($ficha->notas as $nota)
                            <div class="flex gap-[11px] px-[14px] py-[13px] rounded-[11px] bg-superficie-clara border border-borde">
                                <span class="size-[30px] flex-none rounded-[9px] bg-primario-suave flex items-center justify-center text-[11px] font-semibold text-primario">{{ $nota->iniciales }}</span>
                                <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                                    <span class="text-[13.5px] leading-normal text-tinta text-pretty whitespace-pre-line [overflow-wrap:anywhere]">{{ $nota->texto }}</span>
                                    <span class="text-[11.5px] text-gris">{{ $nota->meta }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="m-0 text-[13px] text-gris">Todavía no hay notas de este cliente.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="min-w-0 flex flex-col gap-4">
                {{-- Contacto --}}
                <div class="flex flex-col gap-[13px] p-[18px] border border-borde rounded-2xl">
                    <span class="text-[15px] font-semibold">Contacto</span>
                    <div class="flex flex-col gap-[11px]">
                        @foreach ($datosDeContacto as [$etiqueta, $icono, $valor])
                            <div class="flex items-start gap-[11px]">
                                <span class="size-[30px] flex-none rounded-[9px] bg-superficie flex items-center justify-center text-primario">
                                    <x-icono :nombre="$icono" tamano="15" trazo="1.9" />
                                </span>
                                <div class="flex-1 min-w-0 flex flex-col gap-px">
                                    <span class="text-[11.5px] text-gris">{{ $etiqueta }}</span>
                                    <span class="text-[13.5px] font-medium text-pretty [overflow-wrap:anywhere] {{ filled($valor) ? 'text-tinta' : 'text-gris-suave' }}">{{ filled($valor) ? $valor : '—' }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Resumen --}}
                <div class="flex flex-col gap-[13px] p-[18px] border border-borde rounded-2xl">
                    <span class="text-[15px] font-semibold">Resumen</span>
                    <div class="grid grid-cols-2 gap-[14px]">
                        <div class="flex flex-col gap-0.5">
                            <span class="text-[11.5px] text-gris">Pedidos</span>
                            <span class="text-[16px] font-bold text-tinta tabular-nums">{{ $resumen->pedidos }}</span>
                        </div>
                        @if ($conMontos)
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[11.5px] text-gris">Total gastado</span>
                                <span class="text-[16px] font-bold text-tinta tabular-nums">{{ FormatoDeDinero::entero($resumen->totalCentavos) }}</span>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[11.5px] text-gris">Ticket promedio</span>
                                <span class="text-[16px] font-bold text-primario tabular-nums">{{ $resumen->ticketCentavos() === null ? '—' : FormatoDeDinero::entero($resumen->ticketCentavos()) }}</span>
                            </div>
                        @endif
                        @if ($conSaldos)
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[11.5px] text-gris">Saldo pendiente</span>
                                <span class="text-[16px] font-bold tabular-nums {{ $resumen->tieneSaldo() ? 'text-ambar-fuerte' : 'text-exito' }}">{{ $resumen->tieneSaldo() ? FormatoDeDinero::entero($resumen->saldoCentavos) : 'Q 0' }}</span>
                            </div>
                        @endif
                    </div>
                    <div class="flex flex-col gap-2 pt-[13px] border-t border-borde-suave">
                        <span class="text-[12.5px] text-gris">Lo que más te pide</span>
                        <div class="flex flex-wrap gap-2">
                            @forelse ($ficha->loQueMasPide as $servicio)
                                <span class="inline-flex px-[11px] py-[5px] rounded-full bg-superficie border border-borde text-[12.5px] text-tinta-suave">{{ $servicio }}</span>
                            @empty
                                <span class="text-[12.5px] text-gris-suave">Todavía no te pidió nada.</span>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($panel === $this::PANEL_EDICION)
        <livewire:taller.clientes.edicion :uuid="$uuid" wire:key="panel-edicion" />
    @elseif ($panel === $this::PANEL_PEDIDO)
        <livewire:taller.clientes.nuevo-pedido :uuid="$uuid" wire:key="panel-pedido" />
    @endif
</x-clientes.pagina>
