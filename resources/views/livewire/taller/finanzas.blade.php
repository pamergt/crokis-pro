{{--
    Finanzas: las tres cifras, la búsqueda con el rango de fechas, los filtros por estado de
    cobro y la tabla (escritorio) o las tarjetas (móvil). El panel «Registrar pago» es su
    propio componente y se monta solo mientras está abierto.
    Los colores de cada estado salen de EstadoDeCobro::colores() y por eso van en `style`.
--}}
@use('App\Enums\EstadoDeCobro')
@use('App\Services\Finanzas\Quetzal')

<x-finanzas.pagina>
    <x-finanzas.vistas actual="cobros" />

    @if ($pantalla === 'error')
        <x-finanzas.estado-error :$urlSoporte />
    @elseif ($pantalla === 'vacio')
        <x-finanzas.estado-vacio :$puedeRegistrar />
    @else
        @php
            $rangoEnTexto = mb_strtolower($rangoElegido->etiqueta());
            $atraso = $resumen->atrasados > 0;
            $conSaldo = $resumen->conSaldo;
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-[14px]">
            <x-finanzas.kpi tono="neutro" etiqueta="Ingresos del mes" :valor="Quetzal::compacto($resumen->facturadoCentavos)"
                            :pista="$resumen->pedidos.($resumen->pedidos === 1 ? ' pedido facturado' : ' pedidos facturados').' en '.$rangoEnTexto"
                            :pct="100" :trazos="['M4 17 10 11l4 4 6-6', 'M14 9h6v6']" />
            <x-finanzas.kpi tono="exito" etiqueta="Cobrado este mes" :valor="Quetzal::compacto($resumen->cobradoCentavos)"
                            :pista="$resumen->porcentajeCobrado().'% de lo facturado ya entró a caja'"
                            :pct="$resumen->porcentajeCobrado()" :trazos="['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18', 'M8.5 12.5 11 15l4.5-5']" />
            <x-finanzas.kpi :tono="$atraso ? 'alerta' : 'aviso'" etiqueta="Por cobrar" :valor="Quetzal::compacto($resumen->porCobrarCentavos)"
                            :pista="match (true) {
                                $atraso => $conSaldo.($conSaldo === 1 ? ' pedido con saldo' : ' pedidos con saldo').' · '.Quetzal::compacto($resumen->atrasadoCentavos).' ya pasó su fecha de entrega',
                                $conSaldo === 0 => 'Ningún pedido con saldo pendiente',
                                default => $conSaldo.($conSaldo === 1 ? ' pedido con saldo' : ' pedidos con saldo').', todos dentro de fecha',
                            }"
                            :pct="$resumen->porcentajePorCobrar()" :trazos="['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18', 'M12 7v5l3 2']" />
        </div>

        <div class="flex flex-col gap-[14px]">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex-[1_1_240px] min-w-[190px] relative flex items-center">
                    <svg class="absolute left-[13px] pointer-events-none" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#667A7E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
                    <input type="text" wire:model.live.debounce.300ms="busqueda" placeholder="Buscá por pedido o cliente" aria-label="Buscar pago" maxlength="80"
                           class="w-full h-11 box-border pl-[38px] pr-[13px] text-[14.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco">
                </div>
                <select wire:model.live="rango" aria-label="Filtrar por fecha"
                        class="h-11 box-border px-3 text-[13.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none focus:border-primario">
                    @foreach ($rangos as $valor => $texto)
                        <option value="{{ $valor }}" @selected($rangoElegido->value === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
                @if ($puedeRegistrar)
                    <button type="button" wire:click="abrirCobro"
                            class="flex items-center justify-center gap-[9px] min-h-11 w-full lg:w-auto px-[18px] bg-primario text-white rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        Registrar pago
                    </button>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-[10px]">
                @foreach ([null, ...EstadoDeCobro::cases()] as $opcion)
                    @php
                        $activo = $estadoElegido === $opcion;
                        $valorDelChip = $opcion?->value ?? 'todos';
                    @endphp
                    <button type="button" wire:click="$set('estado', '{{ $valorDelChip }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}" wire:key="chip-{{ $valorDelChip }}"
                            class="flex items-center gap-[7px] min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[13px] hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                        @if ($opcion)
                            <span class="size-2 rounded-full" style="background:{{ $opcion->colores()['punto'] }}"></span>
                        @endif
                        {{ $opcion?->etiqueta() ?? 'Todos' }}
                        <span class="text-[12px] {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $resumen->conteo($opcion) }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Escritorio --}}
        <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
            <div class="min-w-[940px] grid grid-cols-[120px_minmax(190px,1.4fr)_130px_150px_130px_240px] gap-[14px] px-[18px] py-3 bg-superficie border-b border-borde">
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Fecha y pedido</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Cliente</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Monto total</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Anticipo y abonos</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Saldo</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Estado del pago</span>
            </div>
            @foreach ($filas as $fila)
                @php($colores = $fila->estado->colores())
                <div wire:key="fila-{{ $fila->uuid }}"
                     class="min-w-[940px] grid grid-cols-[120px_minmax(190px,1.4fr)_130px_150px_130px_240px] gap-[14px] items-center px-[18px] py-[14px] border-b border-borde-suave {{ $fila->atrasado ? 'bg-[#FFFAF8]' : 'bg-white' }}">
                    <span class="min-w-0 flex flex-col gap-0.5">
                        <span class="text-[13px] text-tinta tabular-nums">{{ $fila->fecha }}</span>
                        <span class="text-[11.5px] font-semibold text-primario tabular-nums">{{ $fila->numero }}</span>
                    </span>
                    <span class="min-w-0 flex flex-col gap-0.5">
                        <span class="text-[13.5px] font-semibold text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->cliente }}</span>
                        <span class="text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->producto }}</span>
                    </span>
                    <span class="text-[13.5px] font-semibold text-tinta tabular-nums text-right">{{ Quetzal::exacto($fila->saldo->totalCentavos) }}</span>
                    <span class="min-w-0 flex flex-col gap-1 text-right">
                        <span class="text-[13px] text-tinta tabular-nums">{{ Quetzal::exacto($fila->saldo->abonadoCentavos) }}</span>
                        <span class="block h-[5px] rounded-full bg-[#E7EFEF] overflow-hidden" role="presentation">
                            <span class="block h-full rounded-full" style="width:{{ $fila->saldo->porcentaje() }}%;background:{{ $colores['punto'] }}"></span>
                        </span>
                        <span class="text-[11px] text-gris tabular-nums">{{ $fila->textoDeAbonos() }}</span>
                    </span>
                    <span class="text-[13.5px] font-semibold tabular-nums text-right {{ $fila->saldo->tieneSaldo() ? ($fila->atrasado ? 'text-coral-fuerte' : 'text-ambar-fuerte') : 'text-exito' }}">{{ Quetzal::exacto($fila->saldo->saldoCentavos()) }}</span>
                    <span class="flex items-center justify-end gap-[10px]">
                        <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" :punto="$colores['punto']" class="text-[11.5px]! [&>span]:size-[7px]">{{ $fila->estado->etiqueta() }}</x-pildora>
                        @if ($puedeRegistrar && $fila->saldo->tieneSaldo())
                            <button type="button" wire:click="abrirCobro('{{ $fila->uuid }}')"
                                    class="min-h-9 px-3 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold whitespace-nowrap hover:border-primario">Abonar</button>
                        @endif
                    </span>
                </div>
            @endforeach
            @if ($filas === [])
                <div class="flex flex-col items-center gap-[6px] px-5 py-[38px] text-center">
                    <span class="text-[14.5px] font-semibold text-tinta">Ningún pago coincide</span>
                    <span class="text-[13px] text-gris">Probá con otro estado o rango de fechas.</span>
                </div>
            @endif
        </div>

        {{-- Móvil --}}
        <div class="lg:hidden flex flex-col gap-[10px]">
            @foreach ($filas as $fila)
                @php($colores = $fila->estado->colores())
                <div wire:key="tarjeta-{{ $fila->uuid }}"
                     class="flex flex-col gap-[11px] p-[14px] border rounded-[14px] {{ $fila->atrasado ? 'bg-[#FFFAF8] border-coral-borde' : 'bg-white border-borde' }}">
                    <div class="flex items-start justify-between gap-[10px]">
                        <div class="min-w-0 flex flex-col gap-0.5">
                            <span class="text-[14.5px] font-semibold text-tinta leading-[1.3]">{{ $fila->cliente }}</span>
                            <span class="text-[12px] text-gris tabular-nums">{{ $fila->numero }} · {{ $fila->fecha }}</span>
                        </div>
                        <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" class="flex-none text-[11.5px]!">{{ $fila->estado->etiqueta() }}</x-pildora>
                    </div>
                    <div class="flex flex-col gap-[6px]">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-[12.5px] text-gris tabular-nums">{{ Quetzal::exacto($fila->saldo->abonadoCentavos) }} de {{ Quetzal::exacto($fila->saldo->totalCentavos) }}</span>
                            <span class="text-[14px] font-bold tabular-nums {{ $fila->saldo->tieneSaldo() ? ($fila->atrasado ? 'text-coral-fuerte' : 'text-ambar-fuerte') : 'text-exito' }}">{{ Quetzal::exacto($fila->saldo->saldoCentavos()) }}</span>
                        </div>
                        <span class="block h-[6px] rounded-full bg-[#E7EFEF] overflow-hidden" role="presentation">
                            <span class="block h-full rounded-full" style="width:{{ $fila->saldo->porcentaje() }}%;background:{{ $colores['punto'] }}"></span>
                        </span>
                    </div>
                    @if ($puedeRegistrar && $fila->saldo->tieneSaldo())
                        <button type="button" wire:click="abrirCobro('{{ $fila->uuid }}')"
                                class="min-h-[42px] bg-white text-primario border-[1.5px] border-primario rounded-[9px] text-[13.5px] font-semibold">Registrar abono</button>
                    @endif
                </div>
            @endforeach
            @if ($filas === [])
                <div class="flex flex-col items-center gap-[6px] px-4 py-8 border border-borde rounded-[14px] text-center">
                    <span class="text-[14.5px] font-semibold text-tinta">Ningún pago coincide</span>
                    <span class="text-[13px] text-gris">Probá con otro estado o rango de fechas.</span>
                </div>
            @endif
        </div>

        @if ($hayMas)
            <button type="button" wire:click="mostrarMas" wire:loading.attr="disabled" wire:target="mostrarMas"
                    class="self-center min-h-11 px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario hover:bg-superficie">Mostrar más pedidos</button>
        @endif
    @endif

    @if ($cobrando)
        <livewire:taller.finanzas-pago :pedido-inicial="$pedidoACobrar" wire:key="panel-cobro" />
    @endif
</x-finanzas.pagina>
