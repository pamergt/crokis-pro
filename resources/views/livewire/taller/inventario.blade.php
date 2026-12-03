{{--
    Inventario del taller: alertas de lo que se acaba, búsqueda con filtros y la
    lista de insumos (tabla en escritorio, tarjetas en móvil). Los datos llegan
    calculados en $panorama; quien no gestiona el inventario no ve los botones que lo cambian.
--}}
@use('App\Enums\EstadoDeInsumo')
@use('App\Services\Clientes\FormatoDeDinero')

<x-inventario.pagina>
    @if ($aviso)
        <x-alerta tipo="exito">{{ $aviso }}</x-alerta>
    @endif

    @if ($panorama->vacio())
        <div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
            <div class="relative size-28 flex items-center justify-center">
                <div class="absolute inset-0 rounded-full bg-superficie"></div>
                <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
                <x-icono nombre="inventario" tamano="52" trazo="1.7" class="relative text-primario" />
            </div>
            <div class="flex flex-col gap-2 max-w-[450px]">
                <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Todavía no llevás inventario</h2>
                <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">Registrá lo que usás seguido —papel, tintas, prendas, hilos, film— con su punto de reorden. Crokis te avisa antes de que te quedés a medio pedido.</p>
            </div>
            @if ($puedeGestionar)
                <a href="{{ route('taller.inventario.nuevo') }}"
                   class="inline-flex items-center min-h-12 px-[22px] bg-primario text-white hover:text-white border-0 rounded-[10px] no-underline text-[15px] font-semibold shadow-boton hover:brightness-[1.08]">Agregá tu primer insumo</a>
            @endif
        </div>
    @else
        {{-- Alertas: lo que está en el punto de reorden o debajo, con el aviso encendido --}}
        @if ($panorama->alertas !== [])
            @php($atajo = $panorama->estadoDelAtajo())
            <section aria-labelledby="inv-alertas" class="flex flex-col gap-[14px] p-[18px] border-[1.5px] border-coral-borde rounded-2xl bg-[#FFFAF8]">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex gap-3">
                        <span class="size-[38px] flex-none rounded-[10px] bg-coral-suave flex items-center justify-center text-coral-fuerte">
                            <x-icono nombre="alerta" tamano="19" trazo="2" />
                        </span>
                        <div class="min-w-0 flex flex-col gap-[3px]">
                            <h2 id="inv-alertas" class="m-0 text-[15.5px] font-semibold text-tinta">{{ $panorama->tituloDeAlertas() }}</h2>
                            <span class="text-[13px] leading-[1.45] text-tinta-suave text-pretty">Con esto no terminás los pedidos de esta semana. Registrá la entrada en cuanto llegue el material.</span>
                        </div>
                    </div>
                    <button type="button" wire:click="verSoloAlertas('{{ $atajo->value }}')"
                            class="min-h-10 flex-none px-[15px] bg-white text-coral-fuerte border-[1.5px] border-coral-borde rounded-[9px] text-[13.5px] font-semibold hover:border-coral-fuerte">Ver solo los {{ $atajo === EstadoDeInsumo::Bajo ? 'bajos' : 'agotados' }}</button>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(250px,1fr))] gap-3">
                    @foreach ($panorama->alertas as $fila)
                        @php($insumo = $fila->insumo)
                        @php($colores = $fila->estado->colores())
                        <div wire:key="alerta-{{ $insumo->uuid }}" class="flex flex-col gap-[11px] p-[14px] rounded-xl bg-white border border-coral-borde">
                            <div class="flex items-start justify-between gap-[10px]">
                                <div class="min-w-0 flex flex-col gap-0.5">
                                    <span class="text-[13.5px] font-semibold text-tinta leading-[1.3]">{{ $insumo->nombre }}</span>
                                    <span class="text-[11.5px] text-gris">{{ $insumo->categoriaDeInsumo()->etiqueta() }}</span>
                                </div>
                                <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" tamano="chico" class="flex-none text-[10.5px]!">{{ $fila->estado->etiqueta() }}</x-pildora>
                            </div>
                            <div class="flex flex-col gap-[6px]">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="text-[16px] font-bold tabular-nums {{ $fila->estado->claseDeTexto() }}">{{ $fila->existencia() }}</span>
                                    <span class="text-[11.5px] text-gris tabular-nums">reorden {{ $fila->reordenConUnidad() }}</span>
                                </div>
                                <x-inventario.barra :porcentaje="$fila->porcentaje()" :color="$fila->estado->claseDeBarra()" fondo="bg-[#F0E4E0]" />
                                <span class="text-[11.5px] text-tinta-suave">{{ $fila->faltante() }}</span>
                            </div>
                            @if ($puedeGestionar)
                                <a href="{{ route('taller.inventario.movimiento', $insumo->uuid) }}"
                                   class="min-h-10 flex items-center justify-center bg-primario text-white hover:text-white border-0 rounded-[9px] no-underline text-[13px] font-semibold hover:brightness-[1.08]">Registrar entrada</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Búsqueda, acciones y filtros --}}
        <div class="flex flex-col gap-[14px]">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex-[1_1_240px] min-w-[190px] relative flex items-center">
                    <svg class="absolute left-[13px] pointer-events-none" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#667A7E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
                    <input type="text" wire:model.live.debounce.300ms="busqueda" maxlength="80" placeholder="Buscá un insumo" aria-label="Buscar insumo"
                           class="w-full h-11 box-border pl-[38px] pr-[13px] text-[14.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco">
                </div>
                @if ($puedeGestionar)
                    <a href="{{ route('taller.inventario.movimiento', $panorama->primerInsumo) }}"
                       class="flex items-center justify-center gap-[9px] min-h-11 w-full lg:w-auto px-4 bg-white text-primario hover:text-primario border-[1.5px] border-primario rounded-[10px] no-underline text-[14px] font-semibold hover:bg-primario-suave">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h13l-3-3M20 16H7l3 3"></path></svg>
                        Registrar entrada o salida
                    </a>
                    <a href="{{ route('taller.inventario.nuevo') }}"
                       class="flex items-center justify-center gap-[9px] min-h-11 w-full lg:w-auto px-[18px] bg-primario text-white hover:text-white border-0 rounded-[10px] no-underline text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        Agregar insumo
                    </a>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-[10px]">
                @foreach ($chips as $valor => $chip)
                    @php($activo = $estado === $valor)
                    <button type="button" wire:click="filtrarPorEstado('{{ $valor }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                            class="flex items-center gap-[7px] min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[13px] hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                        @if ($chip['punto'])
                            <span class="size-2 rounded-full {{ $chip['punto'] }}"></span>
                        @endif
                        {{ $chip['etiqueta'] }}
                        <span class="text-[12px] {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $panorama->conteos[$valor] }}</span>
                    </button>
                @endforeach
                <select wire:model.live="categoria" aria-label="Filtrar por categoría"
                        class="lg:ml-auto h-10 box-border px-3 text-[13px] text-tinta bg-white border-[1.5px] border-borde rounded-[9px] outline-none focus:border-primario">
                    <option value="todas">Todas las categorías</option>
                    @foreach ($categorias as $valor => $etiqueta)
                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Escritorio: tabla --}}
        <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
            <div aria-hidden="true" class="min-w-[956px] grid grid-cols-[minmax(200px,1.5fr)_minmax(160px,1.1fr)_120px_110px_230px] gap-[14px] px-[18px] py-3 bg-superficie border-b border-borde text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris">
                <span>Insumo</span>
                <span>Stock actual</span>
                <span class="text-right">Valor</span>
                <span class="text-center">Estado</span>
                <span></span>
            </div>

            @foreach ($panorama->filas as $fila)
                @php($insumo = $fila->insumo)
                @php($colores = $fila->estado->colores())
                <div wire:key="fila-{{ $insumo->uuid }}"
                     class="min-w-[956px] grid grid-cols-[minmax(200px,1.5fr)_minmax(160px,1.1fr)_120px_110px_230px] gap-[14px] items-center px-[18px] py-[14px] border-b border-borde-suave {{ $fila->estado->claseDeFondo() }}">
                    <span class="min-w-0 flex flex-col gap-[3px]">
                        <span class="text-[14px] font-semibold text-tinta leading-[1.3]">{{ $insumo->nombre }}</span>
                        <span class="text-[12px] text-gris">{{ $fila->detalle() }}</span>
                    </span>
                    <span class="min-w-0 flex flex-col gap-[5px]">
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="text-[14px] font-semibold tabular-nums {{ $fila->estado->claseDeTexto() }}">{{ $fila->existencia() }}</span>
                            <span class="text-[11.5px] text-gris tabular-nums">reorden {{ $fila->reorden() }}</span>
                        </span>
                        <x-inventario.barra :porcentaje="$fila->porcentaje()" :color="$fila->estado->claseDeBarra()" />
                    </span>
                    <span class="text-[13px] text-tinta-suave tabular-nums text-right">{{ FormatoDeDinero::exacto($fila->valorCentavos) }}</span>
                    <span class="flex justify-center">
                        <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" :punto="$colores['fg']" class="text-[11.5px]! [&>span]:size-[7px]">{{ $fila->estado->etiqueta() }}</x-pildora>
                    </span>
                    <span class="flex items-center justify-end gap-2">
                        @if ($puedeGestionar)
                            <a href="{{ route('taller.inventario.movimiento', $insumo->uuid) }}"
                               class="inline-flex items-center min-h-9 px-3 bg-white text-primario hover:text-primario border-[1.5px] border-borde rounded-[9px] no-underline text-[12.5px] font-semibold whitespace-nowrap hover:border-primario">Movimiento</a>
                        @endif
                    </span>
                </div>
            @endforeach

            @if ($panorama->sinResultados())
                <div class="flex flex-col items-center gap-[6px] px-5 py-[38px] text-center">
                    <span class="text-[14.5px] font-semibold text-tinta">Ningún insumo coincide</span>
                    <span class="text-[13px] text-gris">Probá con otra categoría o borrá lo que escribiste en el buscador.</span>
                </div>
            @endif
        </div>

        {{-- Móvil: tarjetas --}}
        <div class="lg:hidden flex flex-col gap-[10px]">
            @foreach ($panorama->filas as $fila)
                @php($insumo = $fila->insumo)
                @php($colores = $fila->estado->colores())
                <div wire:key="tarjeta-{{ $insumo->uuid }}" class="flex flex-col gap-[11px] p-[14px] border rounded-[14px] {{ $fila->estado->claseDeBorde() }} {{ $fila->estado->claseDeFondo() }}">
                    <div class="flex items-start justify-between gap-[10px]">
                        <div class="min-w-0 flex flex-col gap-[3px]">
                            <span class="text-[14.5px] font-semibold text-tinta leading-[1.3]">{{ $insumo->nombre }}</span>
                            <span class="text-[12px] text-gris">{{ $insumo->categoriaDeInsumo()->etiqueta() }}</span>
                        </div>
                        <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" class="flex-none text-[11.5px]!">{{ $fila->estado->etiqueta() }}</x-pildora>
                    </div>
                    <div class="flex flex-col gap-[6px]">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-[15px] font-bold tabular-nums {{ $fila->estado->claseDeTexto() }}">{{ $fila->existencia() }}</span>
                            <span class="text-[11.5px] text-gris tabular-nums">reorden {{ $fila->reorden() }}</span>
                        </div>
                        <x-inventario.barra :porcentaje="$fila->porcentaje()" :color="$fila->estado->claseDeBarra()" />
                    </div>
                    @if ($puedeGestionar)
                        <a href="{{ route('taller.inventario.movimiento', $insumo->uuid) }}"
                           class="min-h-[42px] flex items-center justify-center bg-white text-primario hover:text-primario border-[1.5px] border-borde rounded-[9px] no-underline text-[13px] font-semibold">Registrar movimiento</a>
                    @endif
                </div>
            @endforeach

            @if ($panorama->sinResultados())
                <div class="flex flex-col items-center gap-[6px] px-4 py-8 border border-borde rounded-[14px] text-center">
                    <span class="text-[14.5px] font-semibold text-tinta">Ningún insumo coincide</span>
                    <span class="text-[13px] text-gris">Probá con otra categoría o borrá la búsqueda.</span>
                </div>
            @endif
        </div>
    @endif
</x-inventario.pagina>
