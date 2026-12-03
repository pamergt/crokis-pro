{{--
    Clientes del taller: directorio con búsqueda y orden. Los datos llegan calculados en $pagina.
    Montos y saldos solo se dibujan si la persona los puede ver ($conMontos, $conSaldos).
--}}
@use('App\Services\Clientes\FormatoDeDinero')

@php
    // Columnas de la tabla: sin «Total gastado» cuando la persona no ve montos.
    $columnas = $conMontos
        ? 'grid-cols-[minmax(210px,1.5fr)_minmax(170px,1.2fr)_84px_130px_150px]'
        : 'grid-cols-[minmax(210px,1.5fr)_minmax(170px,1.2fr)_84px_150px]';
@endphp

<x-clientes.pagina>
    @if ($aviso)
        <x-alerta tipo="exito">{{ $aviso }}</x-alerta>
    @endif

    @if ($vacio)
        <div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
            <div class="relative size-28 flex items-center justify-center">
                <div class="absolute inset-0 rounded-full bg-superficie"></div>
                <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
                <svg class="relative" width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2"></path><path d="M10 10a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4M17 20v-2a4 4 0 0 0-2-3.4"></path></svg>
            </div>
            <div class="flex flex-col gap-2 max-w-[450px]">
                <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Todavía no tenés clientes guardados</h2>
                <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">Guardá a los que ya te compran y tené su historial a mano: qué pidieron, cuánto pagaron y con qué arte. Tu cartera es privada de tu taller.</p>
            </div>
            @if ($puedeAgregar)
                <a href="{{ route('taller.clientes.nuevo') }}"
                   class="inline-flex items-center min-h-12 px-[22px] bg-primario text-white hover:text-white border-0 rounded-[10px] no-underline text-[15px] font-semibold shadow-boton hover:brightness-[1.08]">Agregá tu primer cliente</a>
            @endif
        </div>
    @else
        <div class="flex flex-col gap-[14px]">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex-[1_1_250px] min-w-[200px] relative flex items-center">
                    <svg class="absolute left-[13px] pointer-events-none" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#667A7E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
                    <input type="text" wire:model.live.debounce.300ms="busqueda" maxlength="80" placeholder="Buscá por cliente, contacto o teléfono" aria-label="Buscar cliente"
                           class="w-full h-11 box-border pl-[38px] pr-[13px] text-[14.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco">
                </div>
                <select wire:model.live="orden" aria-label="Ordenar clientes"
                        class="h-11 box-border px-3 text-[13.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none focus:border-primario">
                    @foreach ($ordenes as $clave => $etiqueta)
                        <option value="{{ $clave }}">{{ $etiqueta }}</option>
                    @endforeach
                </select>
                @if ($puedeAgregar)
                    <a href="{{ route('taller.clientes.nuevo') }}"
                       class="flex items-center justify-center gap-[9px] min-h-11 w-full lg:w-auto px-[18px] bg-primario text-white hover:text-white border-0 rounded-[10px] no-underline text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        Agregar cliente
                    </a>
                @endif
            </div>
            <div class="flex items-center gap-[9px]">
                <svg class="flex-none" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>
                <span class="text-[12.5px] leading-normal text-gris text-pretty">Tu cartera es tuya: estos clientes y sus datos son privados de tu taller.</span>
            </div>
        </div>

        <div wire:loading.delay wire:target="busqueda,orden,verMas">
            <x-clientes.esqueleto-lista />
        </div>

        <div wire:loading.remove.delay wire:target="busqueda,orden,verMas" class="flex flex-col gap-[18px]">
            {{-- Escritorio: tabla --}}
            <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
                <div aria-hidden="true" class="min-w-[920px] grid {{ $columnas }} gap-[14px] px-[18px] py-3 bg-superficie border-b border-borde text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris">
                    <span>Cliente</span>
                    <span>Contacto</span>
                    <span class="text-right">Pedidos</span>
                    @if ($conMontos)
                        <span class="text-right">Total gastado</span>
                    @endif
                    <span class="text-right">Último pedido</span>
                </div>

                @foreach ($pagina->clientes as $resumen)
                    @php($cliente = $resumen->cliente)
                    <a wire:key="fila-{{ $cliente->uuid }}" href="{{ route('taller.clientes.detalle', $cliente->uuid) }}"
                       class="min-w-[920px] grid {{ $columnas }} gap-[14px] items-center px-[18px] py-[14px] border-b border-borde-suave no-underline text-tinta hover:text-tinta hover:bg-superficie-clara">
                        <span class="min-w-0 flex items-center gap-3">
                            <span class="size-[38px] flex-none rounded-[11px] bg-primario-suave flex items-center justify-center text-[13px] font-semibold text-primario">{{ $cliente->iniciales() }}</span>
                            <span class="min-w-0 flex flex-col gap-0.5">
                                <span class="text-[14px] font-semibold text-tinta leading-[1.3] overflow-hidden text-ellipsis whitespace-nowrap">{{ $cliente->nombre }}</span>
                                <span class="text-[12px] text-gris">{{ $cliente->tipoCliente()->etiqueta() }}</span>
                            </span>
                        </span>
                        <span class="min-w-0 flex flex-col gap-0.5">
                            <span class="text-[13px] text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $cliente->contacto ?? '—' }}</span>
                            <span class="text-[12px] text-gris tabular-nums">{{ $cliente->telefono }}</span>
                        </span>
                        <span class="text-[13px] text-tinta tabular-nums text-right">{{ $resumen->pedidos }}</span>
                        @if ($conMontos)
                            <span class="text-[13.5px] font-semibold text-tinta tabular-nums text-right">{{ FormatoDeDinero::entero($resumen->totalCentavos) }}</span>
                        @endif
                        <span class="min-w-0 flex flex-col gap-0.5 text-right">
                            <span class="text-[13px] text-tinta">{{ $resumen->ultimoPedido ?? 'Sin pedidos' }}</span>
                            @if ($conSaldos)
                                <span class="text-[12px] tabular-nums {{ $resumen->tieneSaldo() ? 'text-ambar-fuerte' : 'text-gris' }}">{{ $resumen->tieneSaldo() ? 'Saldo '.FormatoDeDinero::entero($resumen->saldoCentavos) : 'Sin saldo' }}</span>
                            @endif
                        </span>
                    </a>
                @endforeach

                @if ($pagina->clientes === [])
                    <div class="flex flex-col items-center gap-[6px] px-5 py-[38px] text-center">
                        <span class="text-[14.5px] font-semibold text-tinta">Ningún cliente coincide</span>
                        <span class="text-[13px] text-gris">Probá con otro nombre o borrá lo que escribiste en el buscador.</span>
                    </div>
                @endif
            </div>

            {{-- Móvil: tarjetas --}}
            <div class="lg:hidden flex flex-col gap-[10px]">
                @foreach ($pagina->clientes as $resumen)
                    @php($cliente = $resumen->cliente)
                    <a wire:key="tarjeta-{{ $cliente->uuid }}" href="{{ route('taller.clientes.detalle', $cliente->uuid) }}"
                       class="flex flex-col gap-[11px] p-[14px] border border-borde rounded-[14px] no-underline text-tinta hover:text-tinta">
                        <span class="flex items-center gap-3">
                            <span class="size-10 flex-none rounded-[11px] bg-primario-suave flex items-center justify-center text-[13.5px] font-semibold text-primario">{{ $cliente->iniciales() }}</span>
                            <span class="min-w-0 flex flex-col gap-0.5">
                                <span class="text-[14.5px] font-semibold text-tinta leading-[1.3]">{{ $cliente->nombre }}</span>
                                <span class="text-[12.5px] text-gris">{{ implode(' · ', array_filter([$cliente->contacto, $cliente->telefono])) }}</span>
                            </span>
                        </span>
                        <span class="flex items-center justify-between gap-[10px] pt-[10px] border-t border-borde-suave">
                            <span class="text-[12.5px] text-gris">{{ $resumen->pedidos === 1 ? '1 pedido' : $resumen->pedidos.' pedidos' }} · {{ $resumen->ultimoPedido ?? 'Sin pedidos' }}</span>
                            @if ($conMontos)
                                <span class="text-[13.5px] font-semibold text-tinta tabular-nums">{{ FormatoDeDinero::entero($resumen->totalCentavos) }}</span>
                            @endif
                        </span>
                    </a>
                @endforeach

                @if ($pagina->clientes === [])
                    <div class="flex flex-col items-center gap-[6px] px-4 py-8 border border-borde rounded-[14px] text-center">
                        <span class="text-[14.5px] font-semibold text-tinta">Ningún cliente coincide</span>
                        <span class="text-[13px] text-gris">Probá con otro nombre o borrá la búsqueda.</span>
                    </div>
                @endif
            </div>

            @if ($pagina->hayMas)
                <button type="button" wire:click="verMas"
                        class="self-center min-h-11 px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[13.5px] font-semibold hover:border-primario">Ver más clientes</button>
            @endif
        </div>
    @endif
</x-clientes.pagina>
