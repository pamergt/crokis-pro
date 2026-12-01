{{--
    Inicio del workspace: resumen del taller. Los datos llegan calculados en $resumen.
    `leading-[normal]`: el prototipo no fija interlineado, así que el texto usa el de la fuente.
--}}
<div class="px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-[26px] lg:pb-9 leading-[normal]">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px] lg:gap-[22px]">

        @if ($resumen->sinPedidos)
            <x-inicio.encabezado :$ahora :$nombre :$enlaces>Tu taller está recién configurado.</x-inicio.encabezado>

            <x-inicio.vacio :$enlaces :avance="$resumen->avanceConfiguracion" />
        @else
            <x-inicio.encabezado :$ahora :$nombre :$enlaces>
                {{ ucfirst($ahora->translatedFormat('l j \d\e F')) }} ·
                @if ($resumen->entregasHoy === 0)
                    Sin entregas para hoy
                @else
                    {{ $resumen->entregasHoy }} {{ $resumen->entregasHoy === 1 ? 'entrega' : 'entregas' }} para hoy
                @endif
            </x-inicio.encabezado>

            @php($conEspacio = $resumen->carga?->conMasEspacio())

            {{-- Indicadores --}}
            <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(178px,1fr))] gap-3">
                <x-inicio.indicador etiqueta="Pedidos activos" icono="pedidos" :valor="number_format($resumen->pedidosActivos)"
                                    :tono="$resumen->pedidosNuevos > 0 ? 'exito' : 'neutro'">
                    @if ($resumen->pedidosNuevos === 0)
                        Sin pedidos nuevos esta semana
                    @else
                        {{ $resumen->pedidosNuevos }} {{ $resumen->pedidosNuevos === 1 ? 'nuevo' : 'nuevos' }} esta semana
                    @endif
                </x-inicio.indicador>

                <x-inicio.indicador etiqueta="Por entregar hoy" icono="entrega" :valor="number_format($resumen->entregasHoy)"
                                    :tono="match (true) { $resumen->entregasHoyConRetraso > 0 => 'aviso', $resumen->entregasHoy > 0 => 'exito', default => 'neutro' }">
                    @if ($resumen->entregasHoyConRetraso > 0)
                        {{ $resumen->entregasHoyConRetraso }} {{ $resumen->entregasHoyConRetraso === 1 ? 'va' : 'van' }} con retraso
                    @elseif ($resumen->entregasHoy > 0)
                        Todo va a tiempo
                    @else
                        Nada pendiente para hoy
                    @endif
                </x-inicio.indicador>

                <x-inicio.indicador etiqueta="Por entregar esta semana" icono="semana" :valor="number_format($resumen->entregasSemana)"
                                    :tono="$resumen->entregasSemanaVencidas > 0 ? 'aviso' : 'neutro'">
                    @if ($resumen->entregasSemanaVencidas > 0)
                        {{ $resumen->entregasSemanaVencidas }} ya {{ $resumen->entregasSemanaVencidas === 1 ? 'pasó' : 'pasaron' }} su fecha
                    @else
                        Al día con la programación
                    @endif
                </x-inicio.indicador>

                @if ($resumen->carga)
                    @php($disponible = $resumen->carga->disponible())
                    <x-inicio.indicador etiqueta="Capacidad disponible" icono="capacidad" :valor="$disponible === null ? '—' : $disponible.'%'"
                                        :tono="match (true) { $disponible === null => 'neutro', $conEspacio === null => 'aviso', default => 'exito' }">
                        @if ($disponible === null)
                            Falta declarar tu capacidad
                        @elseif ($conEspacio === null)
                            Sin espacio esta semana
                        @else
                            {{ $conEspacio->nombre }} con más espacio
                        @endif
                    </x-inicio.indicador>
                @endif

                @if ($resumen->ingresos)
                    @php($variacion = $resumen->ingresos->variacion())
                    <x-inicio.indicador etiqueta="Ingresos del mes" icono="dinero" :valor="'Q '.number_format($resumen->ingresos->mesCentavos / 100)"
                                        :tono="match (true) { $variacion === null => 'neutro', $variacion < 0 => 'aviso', default => 'exito' }">
                        @if ($variacion === null)
                            Sin cobros en {{ $resumen->ingresos->nombreMesAnterior }}
                        @else
                            {{ $variacion < 0 ? '−' : '+' }}{{ abs($variacion) }}% contra {{ $resumen->ingresos->nombreMesAnterior }}
                        @endif
                    </x-inicio.indicador>
                @endif
            </div>

            {{-- Alertas --}}
            @if ($resumen->insumosPorReponer->isNotEmpty() || $resumen->pedidosAtrasados > 0 || $resumen->mockupsPorAprobar > 0)
                <div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-3">
                    @if ($resumen->insumosPorReponer->isNotEmpty())
                        @php($insumo = $resumen->insumosPorReponer->first())
                        @php($otros = $resumen->insumosPorReponer->count() - 1)
                        <x-inicio.alerta tono="aviso" icono="alertaMaterial" :titulo="$otros === 0 ? 'Material bajo' : $resumen->insumosPorReponer->count().' materiales bajos'"
                                         accion="Ver inventario" :href="$enlaces['inventario'] ?? null">
                            @if ($insumo->existencia <= 0)
                                {{ $insumo->nombre }}: ya no queda en existencia.
                            @else
                                {{ $insumo->nombre }}: {{ $insumo->existencia == 1 ? 'queda' : 'quedan' }} {{ $insumo->nivel() }}.
                            @endif
                            @if ($otros > 0)
                                También {{ $otros === 1 ? 'hay otro insumo' : "hay otros {$otros} insumos" }} por reponer.
                            @endif
                        </x-inicio.alerta>
                    @endif

                    @if ($resumen->pedidosAtrasados > 0)
                        <x-inicio.alerta tono="peligro" icono="atraso" :titulo="$resumen->pedidosAtrasados === 1 ? '1 pedido atrasado' : $resumen->pedidosAtrasados.' pedidos atrasados'"
                                         accion="Revisar pedidos" :href="$enlaces['pedidos'] ?? null">
                            {{ $resumen->quienesVanAtrasados() }} {{ $resumen->pedidosAtrasados === 1 ? 'pasó' : 'pasaron' }} su fecha.
                        </x-inicio.alerta>
                    @endif

                    @if ($resumen->mockupsPorAprobar > 0)
                        <x-inicio.alerta tono="info" icono="mockup" :titulo="$resumen->mockupsPorAprobar === 1 ? '1 mockup por aprobar' : $resumen->mockupsPorAprobar.' mockups por aprobar'"
                                         accion="Enviar recordatorio" :href="auth()->user()->can('pedidos.gestionar') ? ($enlaces['pedidos'] ?? null) : null">
                            {{ $resumen->mockupsPorAprobar === 1 ? 'Espera' : 'Esperan' }} respuesta del cliente
                            @if ($resumen->diasEsperandoMockup === 0)
                                desde hoy.
                            @else
                                desde hace {{ $resumen->diasEsperandoMockup }} {{ $resumen->diasEsperandoMockup === 1 ? 'día' : 'días' }}.
                            @endif
                        </x-inicio.alerta>
                    @endif
                </div>
            @endif

            {{-- Entregas y carga --}}
            <div class="grid grid-cols-1 {{ $resumen->carga ? 'lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]' : '' }} gap-4 items-start">
                <x-inicio.panel-entregas :href="$enlaces['pedidos'] ?? null">
                    @forelse ($resumen->entregas as $entrega)
                        <x-inicio.entrega :$entrega :alterna="$loop->even" />
                    @empty
                        <p class="m-0 px-[18px] py-7 text-[13.5px] leading-normal text-gris text-center">No tenés entregas pendientes para los próximos 7 días.</p>
                    @endforelse
                </x-inicio.panel-entregas>

                @if ($resumen->carga)
                    <x-inicio.panel-carga>
                        @if ($resumen->carga->tecnicas === [])
                            <p class="m-0 text-[13px] leading-normal text-tinta-suave text-pretty">
                                Todavía no declaraste cuántas piezas por semana produce tu taller con cada técnica.
                                @isset($enlaces['maquinas'])
                                    <a href="{{ $enlaces['maquinas'] }}" class="font-medium no-underline">Definir capacidad</a>
                                @endisset
                            </p>
                        @else
                            <div class="flex flex-col gap-[15px]">
                                @foreach ($resumen->carga->tecnicas as $tecnica)
                                    <x-inicio.barra-carga :$tecnica />
                                @endforeach
                            </div>
                            <div class="flex gap-[10px] px-[14px] py-[13px] rounded-xl bg-superficie border border-borde">
                                <svg class="flex-none mt-px text-primario" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="11"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                                <p class="m-0 text-[12.5px] leading-[1.55] text-tinta-suave">
                                    @if ($conEspacio)
                                        Todavía te queda espacio en {{ Str::lcfirst($conEspacio->nombre) }}. Si entra un pedido urgente, ahí lo podés acomodar.
                                    @else
                                        Esta semana ya tenés toda tu capacidad ocupada. Si entra un pedido urgente, revisá primero la programación.
                                    @endif
                                </p>
                            </div>
                        @endif
                    </x-inicio.panel-carga>
                @endif
            </div>
        @endif
    </div>
</div>
