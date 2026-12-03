{{--
    El reporte ya calculado ($reporte). Sin pedidos completados, el estado
    vacío. Lo que habla de dinero (cifras, gráfica, top y origen) solo sale
    si la persona ve precios.
--}}
@use('App\Services\Clientes\FormatoDeDinero')

@php
    // Colores de las barras: por posición en «Pedidos por técnica» y por nivel de uso de cada máquina.
    $coloresDeTecnica = ['bg-primario', 'bg-primario-medio', 'bg-primario-claro', 'bg-ambar', 'bg-coral'];
    $coloresDeNivel = ['alto' => 'bg-coral', 'medio' => 'bg-primario', 'bajo' => 'bg-primario-claro'];
    $textosDeNivel = ['alto' => 'text-coral', 'medio' => 'text-primario', 'bajo' => 'text-primario-claro'];
@endphp

<div class="flex flex-col gap-[18px]">
    @if ($reporte->sinDatos())
        <x-reportes.aviso titulo="Todavía no hay datos suficientes"
                          texto="Los reportes se arman con tus pedidos entregados. Con dos semanas de producción registrada ya vas a ver tendencias, técnicas más pedidas y qué tan puntual entregás.">
            @if ($puedeVerPedidos)
                <x-boton :href="route('taller.pedidos')" class="min-h-[48px]! px-[22px]! text-[15px]! hover:translate-y-0!">Ir a mis pedidos</x-boton>
            @endif
        </x-reportes.aviso>
    @else
        <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(210px,1fr))] gap-[14px]">
            @foreach ($reporte->ventas->indicadores() as $indicador)
                <x-reportes.indicador :$indicador />
            @endforeach
        </div>

        @if ($trazado)
            <x-reportes.grafica-ventas :serie="$reporte->ventas->serie" :$trazado :rango="$reporte->rango->etiqueta()" />
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-[repeat(2,minmax(0,1fr))] gap-[14px]">
            <x-reportes.panel titulo="Pedidos por técnica"
                              :subtitulo="($reporte->pedidosPorTecnica() === 1 ? '1 pedido completado, repartido' : number_format($reporte->pedidosPorTecnica()).' pedidos completados, repartidos').' por técnica'">
                <div class="flex flex-col gap-[13px]">
                    @foreach ($reporte->tecnicas as $posicion => $tecnica)
                        <div class="flex flex-col gap-[6px]">
                            <div class="flex items-baseline justify-between gap-[10px]">
                                <span class="text-[13px] text-tinta">{{ $tecnica->nombre }}</span>
                                <span class="text-[12.5px] text-gris tabular-nums">
                                    @if ($tecnica->pedidos === 0)
                                        Sin pedidos
                                    @else
                                        {{ $tecnica->pedidos === 1 ? '1 pedido' : number_format($tecnica->pedidos).' pedidos' }}@if ($tecnica->ventasCentavos !== null) · {{ FormatoDeDinero::entero($tecnica->ventasCentavos) }}@endif
                                    @endif
                                </span>
                            </div>
                            <x-reportes.barra :ancho="$tecnica->proporcion"
                                              :color="$tecnica->pedidos === 0 ? 'bg-borde' : $coloresDeTecnica[$posicion % 5]" />
                        </div>
                    @endforeach
                </div>
            </x-reportes.panel>

            <x-reportes.panel titulo="Uso de máquinas" subtitulo="Horas trabajadas contra horas disponibles">
                <div class="flex flex-col gap-[13px]">
                    @forelse ($reporte->maquinas as $maquina)
                        @php($nivel = $maquina->nivel())
                        <div class="flex flex-col gap-[6px]">
                            <div class="flex items-baseline justify-between gap-[10px]">
                                <span class="min-w-0 text-[13px] text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $maquina->nombre }}</span>
                                <span class="flex-none text-[12.5px] font-semibold tabular-nums {{ $textosDeNivel[$nivel] }}">{{ $maquina->porcentaje() }}%</span>
                            </div>
                            <x-reportes.barra :ancho="min(100, $maquina->porcentaje())" :color="$coloresDeNivel[$nivel]" />
                            <span class="text-[11.5px] text-gris tabular-nums">{{ number_format($maquina->horasTrabajadas) }} de {{ number_format($maquina->horasDisponibles) }} h{{ $maquina->desaprovechada() ? ' · máquina desaprovechada' : '' }}</span>
                        </div>
                    @empty
                        <p class="m-0 text-[13px] leading-[1.5] text-gris text-pretty">Todavía no tenés máquinas activas con horas por semana declaradas.</p>
                    @endforelse
                </div>
            </x-reportes.panel>
        </div>

        @if ($reporte->conMontos)
            <div class="grid grid-cols-1 lg:grid-cols-[repeat(2,minmax(0,1fr))] gap-[14px]">
                <x-reportes.panel titulo="Top de servicios" subtitulo="Los que más facturaron en el periodo">
                    <div class="flex flex-col">
                        @forelse ($reporte->servicios as $servicio)
                            <div class="flex items-center gap-3 py-[11px] {{ $loop->last ? '' : 'border-b border-borde-suave' }}">
                                <span class="size-[26px] flex-none rounded-lg flex items-center justify-center text-[12px] font-bold tabular-nums {{ $servicio->posicion === 1 ? 'bg-primario text-white' : 'bg-superficie text-tinta-suave' }}">{{ $servicio->posicion }}</span>
                                <div class="flex-1 min-w-0 flex flex-col gap-1">
                                    <span class="text-[13.5px] font-medium text-tinta leading-[1.3]">{{ $servicio->nombre }}</span>
                                    <x-reportes.barra :ancho="$servicio->proporcion" grosor="h-[5px]" />
                                    <span class="text-[11.5px] text-gris tabular-nums">{{ number_format($servicio->piezas) }} {{ $servicio->piezas === 1 ? 'pieza' : 'piezas' }}</span>
                                </div>
                                <span class="flex-none text-[13.5px] font-semibold text-tinta tabular-nums">{{ FormatoDeDinero::entero($servicio->ventasCentavos) }}</span>
                            </div>
                        @empty
                            <p class="m-0 text-[13px] leading-[1.5] text-gris text-pretty">No hubo servicios facturados en este periodo.</p>
                        @endforelse
                    </div>
                </x-reportes.panel>

                @php($origen = $reporte->origen)
                <x-reportes.panel titulo="De dónde viene el negocio" subtitulo="Clientes que repiten contra clientes nuevos">
                    <div class="flex h-4 rounded-full overflow-hidden bg-[#F0F5F5]" aria-hidden="true">
                        <div class="bg-primario" style="width: {{ $origen->porcentajeQueRepite() }}%"></div>
                        <div class="bg-coral" style="width: {{ $origen->porcentajeNuevo() }}%"></div>
                    </div>
                    <div class="flex flex-col gap-3">
                        @foreach ([
                            ['Clientes que repiten', $origen->repiteClientes === 1 ? '1 cliente que ya te había comprado antes' : $origen->repiteClientes.' clientes que ya te habían comprado antes', $origen->repiteCentavos, $origen->porcentajeQueRepite(), 'bg-primario'],
                            ['Clientes nuevos', $origen->nuevoClientes === 1 ? '1 cliente que te compró por primera vez' : $origen->nuevoClientes.' clientes que te compraron por primera vez', $origen->nuevoCentavos, $origen->porcentajeNuevo(), 'bg-coral'],
                        ] as [$etiqueta, $detalle, $centavos, $porcentaje, $color])
                            <div class="flex items-start gap-[11px]">
                                <span class="size-3 flex-none mt-1 rounded-[4px] {{ $color }}"></span>
                                <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                                    <span class="text-[13.5px] font-semibold text-tinta">{{ $etiqueta }}</span>
                                    <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $detalle }}</span>
                                </div>
                                <div class="flex-none flex flex-col items-end gap-px">
                                    <span class="text-[15px] font-bold text-tinta tabular-nums">{{ FormatoDeDinero::entero($centavos) }}</span>
                                    <span class="text-[11.5px] text-gris tabular-nums">{{ $porcentaje }}% del total</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex items-start gap-[10px] p-[13px] rounded-xl bg-superficie-clara border border-primario-linea">
                        <svg class="flex-none mt-px text-primario" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
                        <span class="text-[12.5px] leading-[1.45] text-tinta-suave text-pretty">
                            @if ($origen->sinVentas())
                                Todavía no hay facturación en este periodo para repartir entre clientes.
                            @elseif ($origen->porcentajeQueRepite() >= $origen::DEPENDENCIA)
                                Tu taller vive de clientes que vuelven: {{ $origen->porcentajeQueRepite() }}% de la facturación. Cuidá esas cuentas y buscá algunos nuevos para no depender de tan pocos.
                            @else
                                Estás entrando bien a clientes nuevos ({{ $origen->porcentajeNuevo() }}% de la facturación). El siguiente paso es que repitan.
                            @endif
                        </span>
                    </div>
                </x-reportes.panel>
            </div>
        @endif
    @endif
</div>
