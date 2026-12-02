{{--
    Panel «Nuevo pedido» de un cliente. Precios y totales llegan calculados en $cotizacion y
    solo se dibujan si la persona ve precios ($conPrecios).
--}}
@use('App\Services\Clientes\FormatoDeDinero')

<x-clientes.cajon id="nuevo-pedido" titulo="Nuevo pedido" enviar="registrar" cerrar="cerrar"
                  :subtitulo="'Para '.$cliente->nombre.' · '.$cliente->formaDePago()->etiqueta()">
    @if ($categoriaElegida === null || $servicioElegido === null)
        <div class="flex flex-col items-center gap-[6px] px-4 py-10 text-center">
            <span class="text-[14.5px] font-semibold text-tinta">Todavía no tenés servicios activos</span>
            <span class="text-[13px] leading-[1.5] text-gris text-pretty">Para registrar un pedido, activá al menos un servicio en tu catálogo.</span>
        </div>
    @else
        <div class="flex flex-wrap items-center gap-[9px] mb-[14px]">
            <span class="inline-flex px-[10px] py-1 rounded-full bg-primario-suave text-[11.5px] font-semibold text-primario">{{ $servicioElegido->nombre }}</span>
            <span class="flex-1 min-w-[180px] text-[12.5px] leading-[1.45] text-gris text-pretty">Campos de {{ $categoriaElegida->nombre }}, configurados en Catálogo.</span>
        </div>

        <div class="grid grid-cols-2 gap-[14px]">
            <x-clientes.selector modelo="categoria" etiqueta="Categoría" :opciones="$categorias" live id="dw-categoria" class="col-span-2" />
            <x-clientes.selector modelo="servicio" etiqueta="Servicio" :opciones="$servicios" live id="dw-servicio" class="col-span-2" />
            <x-clientes.campo modelo="cantidad" etiqueta="Cantidad" placeholder="120" inputmode="numeric" autocomplete="off" live id="dw-cant" />
            <x-clientes.campo modelo="fecha" etiqueta="Fecha de entrega" tipo="date" id="dw-fecha" />
            @foreach ($categoriaElegida->caracteristicas as $caracteristica)
                <x-clientes.campo :modelo="'caracteristicas.'.$caracteristica->clave" :etiqueta="$caracteristica->etiqueta"
                                  :placeholder="$caracteristica->ejemploParaCampo()" :id="'dw-'.$caracteristica->clave" wire:key="caracteristica-{{ $caracteristica->clave }}" />
            @endforeach
            <x-clientes.area modelo="nota" etiqueta="Nota del pedido" placeholder="Quién recibe, cómo entregarlo, detalles del arte…" id="dw-nota" class="col-span-2" />
        </div>

        @if ($servicioElegido->tallas !== [])
            <div class="flex flex-col gap-2 mt-[14px]">
                <span class="text-[13px] font-medium text-tinta" id="dw-tallas">Tallas</span>
                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="dw-tallas">
                    @foreach ($servicioElegido->tallas as $talla)
                        <label wire:key="talla-{{ $servicioElegido->uuid }}-{{ $talla }}" class="relative flex">
                            <input type="checkbox" value="{{ $talla }}" wire:model="tallas" class="peer sr-only">
                            <span class="flex items-center justify-center min-h-10 min-w-[52px] px-3 bg-white border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold text-tinta cursor-pointer hover:border-primario peer-checked:bg-primario-suave peer-checked:border-primario peer-checked:text-primario peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primario">{{ $talla }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($conPrecios && $cotizacion !== null)
            <div class="flex flex-col gap-3 mt-4 p-[15px] rounded-xl border border-borde bg-superficie-clara">
                <div class="flex flex-wrap items-center justify-between gap-[10px]">
                    <div class="flex flex-col gap-0.5">
                        <span class="text-[12px] text-gris">Precio de catálogo</span>
                        <span class="text-[17px] font-semibold text-tinta tabular-nums">{{ $cotizacion['catalogo'] === null ? 'Q —' : FormatoDeDinero::exacto($cotizacion['catalogo']) }}</span>
                    </div>
                    @if ($puedeAjustar)
                        <button type="button" wire:click="alternarAjuste"
                                class="flex items-center gap-[7px] min-h-[38px] px-[13px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold hover:border-primario hover:bg-primario-suave">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4v6a3 3 0 0 0 3 3h9"></path><path d="m15 10 3 3-3 3"></path></svg>
                            {{ $ajuste ? 'Usar el precio de catálogo' : 'Ajustar precio para este cliente' }}
                        </button>
                    @endif
                </div>
                @if ($cotizacion['catalogo'] === null && ! $cotizacion['especial'])
                    <span class="text-[12px] leading-[1.45] text-gris text-pretty">Este servicio no tiene precio de catálogo para esa cantidad. Revisá las escalas en el Catálogo o acordá un precio especial.</span>
                @endif
                @if ($puedeAjustar && $ajuste)
                    {{-- El campo de dinero no avisa a cada tecla: se pide recalcular al dejar de escribir. --}}
                    <div class="flex flex-col gap-[7px]" x-on:input.debounce.400ms="$wire.$refresh()">
                        <label for="dw-especial" class="text-[13px] font-medium text-tinta">Precio especial para {{ $cliente->nombre }}</label>
                        <x-campo-dinero modelo="especialCentavos" id="dw-especial" class="h-[46px]!" />
                        <span class="self-start px-[11px] py-[5px] rounded-full text-[12px] font-semibold {{ ['neutro' => 'bg-superficie text-tinta-suave', 'descuento' => 'bg-ambar-suave text-ambar-fuerte', 'aumento' => 'bg-exito-suave text-exito'][$cotizacion['chip']['tono']] }}">{{ $cotizacion['chip']['texto'] }}</span>
                        <span class="text-[12px] leading-[1.45] text-gris text-pretty">Este precio queda guardado para este cliente y se usa en sus próximas cotizaciones.</span>
                    </div>
                @endif
            </div>

            @php($desglose = $cotizacion['desglose'])
            @if ($cotizacion['separaIva'] || $desglose?->tieneDesglose())
                {{-- Con IVA por separado o con redondeo, el total se explica: subtotal, IVA, redondeo y lo que debe el cliente. --}}
                <div class="flex flex-col gap-[9px] mt-3 px-[15px] py-[14px] rounded-xl bg-primario-suave border border-primario-linea">
                    <div class="flex flex-wrap items-center justify-between gap-[10px] text-[13px] text-primario-fuerte">
                        <span>
                            @if ($cotizacion['cantidad'] > 0 && $cotizacion['aplicado'] !== null)
                                {{ $cotizacion['cantidad'] === 1 ? '1 pieza' : number_format($cotizacion['cantidad']).' piezas' }} × {{ FormatoDeDinero::exacto($cotizacion['aplicado']) }} ({{ $cotizacion['especial'] ? 'precio especial' : 'catálogo' }})
                            @else
                                Poné la cantidad para ver el total
                            @endif
                        </span>
                        <span class="font-medium tabular-nums">{{ $cotizacion['subtotal'] === null ? 'Q —' : FormatoDeDinero::exacto($cotizacion['subtotal']) }}</span>
                    </div>
                    @if ($cotizacion['separaIva'])
                        <div class="flex items-center justify-between gap-[10px] text-[13px] text-primario-fuerte">
                            <span>{{ $cotizacion['etiquetaDeIva'] }}</span>
                            <span class="font-medium tabular-nums">{{ $desglose === null ? 'Q —' : FormatoDeDinero::exacto($desglose->ivaCentavos) }}</span>
                        </div>
                    @endif
                    @if ($desglose !== null && $desglose->redondeoCentavos !== 0)
                        <div class="flex items-center justify-between gap-[10px] text-[13px] text-primario-fuerte">
                            <span>Redondeo al quetzal</span>
                            <span class="font-medium tabular-nums">{{ ($desglose->redondeoCentavos > 0 ? '+' : '−').FormatoDeDinero::exacto(abs($desglose->redondeoCentavos)) }}</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-[10px] pt-[10px] border-t border-primario-linea">
                        <span class="text-[13px] font-medium text-primario-fuerte">{{ $cotizacion['separaIva'] ? 'Total con IVA' : 'Total' }}</span>
                        <span class="text-[18px] font-bold text-primario tabular-nums">{{ $cotizacion['total'] === null ? 'Q —' : FormatoDeDinero::exacto($cotizacion['total']) }}</span>
                    </div>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-[10px] mt-3 px-[15px] py-[14px] rounded-xl bg-primario-suave border border-primario-linea">
                    <span class="text-[13px] text-primario-fuerte">
                        @if ($cotizacion['cantidad'] > 0 && $cotizacion['aplicado'] !== null)
                            {{ $cotizacion['cantidad'] === 1 ? '1 pieza' : number_format($cotizacion['cantidad']).' piezas' }} × {{ FormatoDeDinero::exacto($cotizacion['aplicado']) }} ({{ $cotizacion['especial'] ? 'precio especial' : 'catálogo' }})
                        @else
                            Poné la cantidad para ver el total
                        @endif
                    </span>
                    <span class="text-[18px] font-bold text-primario tabular-nums">{{ $cotizacion['total'] === null ? 'Q —' : FormatoDeDinero::exacto($cotizacion['total']) }}</span>
                </div>
            @endif
        @endif
    @endif

    <x-slot:pie>
        @if ($categoriaElegida !== null && $servicioElegido !== null)
            <button type="submit" wire:loading.attr="disabled" wire:target="registrar"
                    class="flex-1 min-h-12 bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:cursor-not-allowed disabled:bg-primario-inactivo disabled:shadow-none">Crear pedido</button>
        @endif
        <button type="button" wire:click="cerrar"
                class="{{ $categoriaElegida !== null && $servicioElegido !== null ? 'flex-none' : 'flex-1' }} min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
    </x-slot:pie>
</x-clientes.cajon>
