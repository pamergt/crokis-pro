{{--
    Sucursales: el periodo, el aviso de qué cuentan los totales, la franja de totales del
    grupo, las ventas por sucursal y una tarjeta por sucursal. Los datos llegan calculados
    en $consolidado (App\Services\Sucursales\Consolidado); nulo es el estado de error.
    Al cambiar de periodo se dibuja el skeleton mientras llega el nuevo cálculo.
--}}
@use('App\Services\Clientes\FormatoDeDinero')

<x-reportes.pagina>
    @if ($consolidado === null)
        <x-sucursales.error :$urlSoporte />
    @else
        @php
            $totales = $consolidado->totales;
            $conVentas = $consolidado->conVentas();
            $plural = static fn (int $cantidad, string $uno, string $varios): string => $cantidad === 1 ? $uno : $cantidad.' '.$varios;
            $notaDeVariacion = static fn (?int $variacion): string => $variacion === null ? 'Sin periodo anterior' : ($variacion > 0 ? '+' : '').$variacion.'% vs. anterior';
            $tonoDeVariacion = static fn (?int $variacion): string => match (true) {
                $variacion === null || $variacion === 0 => 'neutro',
                $variacion > 0 => 'exito',
                default => 'aviso',
            };
        @endphp

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div role="group" aria-label="Periodo de las cifras" class="flex p-[3px] bg-superficie border border-borde rounded-[10px] gap-[3px]">
                @foreach ($rangos as $opcion)
                    @php($activo = $opcion === $elegido)
                    <button type="button" wire:click="elegirRango('{{ $opcion->value }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                            class="min-h-[38px] px-[14px] border-0 rounded-lg text-[13px] font-semibold {{ $activo ? 'bg-white text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'bg-transparent text-gris' }}">{{ $opcion->etiqueta() }}</button>
                @endforeach
            </div>

            <span class="text-[12.5px] text-gris whitespace-nowrap">{{ $consolidado->periodo->texto() }}</span>
        </div>

        <div wire:loading.remove wire:target="elegirRango" class="flex flex-col gap-[18px]">
            @if ($consolidado->parcial)
                <div class="flex items-start gap-[10px] p-[13px] rounded-xl bg-superficie-clara border border-primario-linea">
                    <svg class="flex-none mt-px text-primario" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
                    <span class="text-[12.5px] leading-[1.45] text-tinta-suave text-pretty">Los totales cuentan solo las sucursales y los datos que podés ver. Lo que tu rol no permite en una sucursal, o una sucursal pausada, queda en «—» y no se suma.</span>
                </div>
            @endif

            {{-- Totales del grupo --}}
            <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(178px,1fr))] gap-3">
                <x-sucursales.total etiqueta="Ventas" icono="dinero" :valor="$totales->ventasCentavos === null ? null : FormatoDeDinero::entero($totales->ventasCentavos)"
                                    :tono="$totales->ventasCentavos === null ? 'neutro' : $tonoDeVariacion($totales->variacionDeVentas())">
                    {{ $totales->ventasCentavos === null ? 'Ninguna sucursal te las muestra' : $notaDeVariacion($totales->variacionDeVentas()) }}
                </x-sucursales.total>

                <x-sucursales.total etiqueta="Pedidos completados" icono="check" :valor="$totales->completados === null ? null : number_format($totales->completados)"
                                    :tono="$totales->completados === null ? 'neutro' : $tonoDeVariacion($totales->variacionDeCompletados())">
                    {{ $totales->completados === null ? 'Ninguna sucursal te los muestra' : $notaDeVariacion($totales->variacionDeCompletados()) }}
                </x-sucursales.total>

                <x-sucursales.total etiqueta="Pedidos activos" icono="pedidos" :valor="$totales->activos === null ? null : number_format($totales->activos)">
                    {{ $totales->activos === null ? 'Ninguna sucursal te los muestra' : 'Sin entregar todavía' }}
                </x-sucursales.total>

                <x-sucursales.total etiqueta="Atrasados" icono="atraso" :valor="$totales->atrasados === null ? null : number_format($totales->atrasados)"
                                    :tono="($totales->atrasados ?? 0) > 0 ? 'peligro' : 'neutro'">
                    @if ($totales->atrasados === null)
                        Ninguna sucursal te los muestra
                    @elseif ($totales->atrasados > 0)
                        En {{ $plural($totales->sucursalesConAtrasos, '1 sucursal', 'sucursales') }}
                    @else
                        Todo va a tiempo
                    @endif
                </x-sucursales.total>

                <x-sucursales.total etiqueta="Por cobrar" icono="pago" :valor="$totales->porCobrarCentavos === null ? null : FormatoDeDinero::entero($totales->porCobrarCentavos)">
                    {{ $totales->porCobrarCentavos === null ? 'Ninguna sucursal te lo muestra' : 'Saldo de todo el historial' }}
                </x-sucursales.total>

                <x-sucursales.total etiqueta="Stock bajo" icono="alertaMaterial" :valor="$totales->stockBajo === null ? null : number_format($totales->stockBajo)"
                                    :tono="($totales->stockBajo ?? 0) > 0 ? 'aviso' : 'neutro'">
                    @if ($totales->stockBajo === null)
                        Ninguna sucursal te lo muestra
                    @elseif ($totales->stockBajo > 0)
                        {{ $totales->stockBajo === 1 ? 'Insumo' : 'Insumos' }} por reponer
                    @else
                        Sin alertas de stock
                    @endif
                </x-sucursales.total>
            </div>

            {{-- Ventas por sucursal --}}
            <x-reportes.panel titulo="Ventas por sucursal" subtitulo="Cuánto aporta cada una a las ventas del grupo, contra el periodo anterior">
                @if ($conVentas === [] || $totales->ventasCentavos === 0)
                    <p class="m-0 text-[13px] leading-[1.5] text-gris text-pretty">
                        {{ $totales->ventasCentavos === null ? 'Ninguna de tus sucursales te muestra sus ventas: hace falta ver reportes y precios, y que el plan incluya reportes.' : 'Todavía no hay ventas en este periodo.' }}
                    </p>
                @else
                    <div class="flex flex-col gap-[13px]">
                        @foreach ($conVentas as $fila)
                            <div class="flex flex-col gap-[6px]">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-[10px] gap-y-1">
                                    <span class="min-w-0 text-[13px] text-tinta">{{ $fila->nombre }}</span>
                                    <span class="flex flex-wrap items-center justify-end gap-x-[10px] gap-y-1 tabular-nums">
                                        <span class="text-[13px] font-semibold text-tinta">{{ FormatoDeDinero::entero($fila->cifras->ventasCentavos) }}</span>
                                        <span class="text-[12.5px] text-gris">{{ $consolidado->participacion($fila) }}% del grupo</span>
                                        <x-sucursales.variacion :valor="$fila->variacionDeVentas()" />
                                    </span>
                                </div>
                                <x-reportes.barra :ancho="$consolidado->proporcion($fila)" />
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-reportes.panel>

            {{-- Una tarjeta por sucursal --}}
            <section aria-labelledby="titulo-de-sucursales" class="flex flex-col gap-3">
                <div class="flex flex-col gap-[3px]">
                    <h2 id="titulo-de-sucursales" class="m-0 text-[15.5px] font-semibold">Sucursal por sucursal</h2>
                    <span class="text-[12.5px] text-gris">De la que más vendió a la que menos en el periodo</span>
                </div>

                @foreach ($consolidado->sucursales as $fila)
                    <x-sucursales.fila :$fila :wire:key="'sucursal-'.$fila->uuid" />
                @endforeach
            </section>
        </div>

        <div wire:loading.block wire:target="elegirRango">
            <x-sucursales.esqueleto />
        </div>
    @endif
</x-reportes.pagina>
