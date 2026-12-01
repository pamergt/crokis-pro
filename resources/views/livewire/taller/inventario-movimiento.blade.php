{{--
    Registrar movimiento: el formulario, el historial del insumo y «Cómo queda el stock»,
    que se calcula en el servidor ($vista) mientras se escribe. Las reglas viven en
    RegistradorDeMovimientos; los avisos de la vista previa no bloquean, salvo sacar más de lo que hay.
--}}
@use('App\Services\Clientes\FormatoDeDinero')

<x-inventario.pagina>
    <div class="flex flex-col gap-2">
        <x-inventario.volver />
        <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em]">Registrar movimiento</h2>
        <p class="m-0 text-[14px] leading-[1.55] text-gris text-pretty">Cada entrada o salida ajusta el stock al instante y queda en el historial con quién lo hizo.</p>
    </div>

    <form wire:submit="guardar" novalidate class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-4 items-start">
        <div class="min-w-0 flex flex-col gap-4">
            <div class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
                <span class="text-[15px] font-semibold">Movimiento</span>

                <x-inventario.selector modelo="insumo" etiqueta="Insumo" :opciones="$insumos" live />

                <div class="flex flex-col gap-[9px]">
                    <span id="inv-tipo" class="text-[13px] font-medium text-tinta">Tipo de movimiento</span>
                    <div role="group" aria-labelledby="inv-tipo" class="flex flex-wrap gap-2">
                        @foreach ($tipos as $caso)
                            @php($activo = $caso === $tipoElegido)
                            <button type="button" wire:click="elegirTipo('{{ $caso->value }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                                    class="flex items-center gap-2 min-h-11 px-[15px] border-[1.5px] rounded-[10px] text-[13.5px] font-semibold hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario' : 'bg-white border-borde text-tinta' }}">
                                <x-inventario.flecha :tipo="$caso" />
                                {{ $caso->etiqueta() }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                    <x-inventario.campo modelo="cantidad" :etiqueta="$tipoElegido->etiquetaDeCantidad()" placeholder="0" inputmode="decimal" maxlength="12"
                                        :unidad="$insumoActual->unidad" live class="tabular-nums" />
                    <x-inventario.selector modelo="motivo" etiqueta="Motivo" :opciones="$motivos" live />
                </div>

                <div class="min-w-0 flex flex-col gap-[7px]">
                    <label for="inv-nota" class="text-[13px] font-medium text-tinta">Referencia o nota</label>
                    @if ($conPedido)
                        {{-- «Consumo en pedido»: lo que se escribe busca entre los pedidos del taller; elegir uno lo ata al consumo. --}}
                        <div class="relative" x-data="{ abierto: false }" x-on:click.outside="abierto = false" x-on:keydown.escape="abierto = false">
                            <input id="inv-nota" type="text" wire:model.live.debounce.300ms="nota" maxlength="255" autocomplete="off"
                                   placeholder="PD-1042 · Colegio Belén"
                                   role="combobox" aria-autocomplete="list" aria-controls="inv-pedidos" x-bind:aria-expanded="abierto && {{ count($sugerencias) }} > 0"
                                   x-on:focus="abierto = true" x-on:input="abierto = true"
                                   aria-invalid="{{ $errors->has('nota') ? 'true' : 'false' }}" @if ($errors->has('nota')) aria-describedby="inv-nota-error" @endif
                                   class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('nota') ? 'border-error' : 'border-borde' }}">
                            @if ($sugerencias !== [])
                                <ul id="inv-pedidos" role="listbox" aria-label="Pedidos del taller" x-show="abierto" x-cloak
                                    class="absolute z-20 top-full left-0 right-0 mt-1 m-0 p-1 list-none bg-white border border-borde rounded-[10px] shadow-flotante">
                                    @foreach ($sugerencias as $sugerencia)
                                        <li wire:key="pedido-{{ $sugerencia['uuid'] }}" role="option">
                                            <button type="button" wire:click="elegirPedido('{{ $sugerencia['uuid'] }}')" x-on:click="abierto = false"
                                                    class="w-full min-h-11 px-3 text-left text-[14px] text-tinta bg-transparent border-0 rounded-[8px] hover:bg-superficie">{{ $sugerencia['etiqueta'] }}</button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @else
                        <input id="inv-nota" type="text" wire:model="nota" maxlength="255" autocomplete="off"
                               placeholder="N° de factura del proveedor"
                               aria-invalid="{{ $errors->has('nota') ? 'true' : 'false' }}" @if ($errors->has('nota')) aria-describedby="inv-nota-error" @endif
                               class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('nota') ? 'border-error' : 'border-borde' }}">
                    @endif
                    <x-inventario.error modelo="nota" id="inv-nota-error" />
                </div>
            </div>

            <div class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                <span class="text-[15px] font-semibold">Últimos movimientos de este insumo</span>
                <div class="flex flex-col">
                    @forelse ($historial as $fila)
                        <div wire:key="historial-{{ $fila->movimiento->id }}" class="flex items-center gap-3 py-3 border-b border-borde-suave last:border-b-0">
                            <span class="size-[30px] flex-none rounded-[9px] flex items-center justify-center {{ $fila->tipo()->clasesDeIcono() }}">
                                <x-inventario.flecha :tipo="$fila->tipo()" tamano="15" />
                            </span>
                            <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                                <span class="text-[13.5px] font-medium text-tinta">{{ $fila->motivo() }}</span>
                                <span class="text-[12px] text-gris">{{ $fila->detalle() }}</span>
                            </div>
                            <span class="flex-none text-[13.5px] font-semibold tabular-nums {{ $fila->tipo()->claseDeCantidad() }}">{{ $fila->cantidad() }}</span>
                        </div>
                    @empty
                        <p class="m-0 py-1 text-[13px] text-gris">Todavía no hay movimientos de este insumo.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="min-w-0 flex flex-col gap-4">
            <div class="flex flex-col gap-[14px] p-[18px] border-[1.5px] rounded-2xl {{ $vista->estado->claseDeCajaDeResultado() }}">
                <span class="text-[15px] font-semibold">Cómo queda el stock</span>
                <div class="flex items-center gap-[14px]">
                    <div class="flex flex-col gap-0.5">
                        <span class="text-[11.5px] text-gris">Ahora</span>
                        <span class="text-[19px] font-semibold text-tinta-suave tabular-nums">{{ $vista->existenciaActual() }}</span>
                    </div>
                    <svg class="flex-none" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="13 6 19 12 13 18"></polyline></svg>
                    <div class="flex flex-col gap-0.5">
                        <span class="text-[11.5px] text-gris">Queda</span>
                        <span class="text-[23px] font-bold tabular-nums leading-[1.1] {{ $vista->estado->claseDeTextoDeResultado() }}" aria-live="polite">{{ $vista->existenciaResultante() }}</span>
                    </div>
                </div>
                <div class="flex flex-col gap-[6px]">
                    <x-inventario.barra :porcentaje="$vista->porcentaje()" :color="$vista->estado->claseDeBarraDeResultado()" alto="h-2" />
                    <span class="text-[11.5px] text-gris tabular-nums">Punto de reorden: {{ $vista->reorden() }}</span>
                </div>
                @if ($aviso = $vista->aviso())
                    <div class="flex items-start gap-[9px] px-3 py-[11px] rounded-[11px] border {{ $vista->avisoGrave() ? 'bg-coral-suave border-coral-borde text-coral-fuerte' : 'bg-ambar-suave border-ambar-borde text-ambar-fuerte' }}">
                        <x-icono nombre="alerta" tamano="15" trazo="2" class="mt-px" />
                        <span class="text-[12.5px] leading-[1.45] text-pretty">{{ $aviso }}</span>
                    </div>
                @endif
                @if (($costo = $vista->costoCentavos()) !== null)
                    <div class="flex items-center justify-between gap-[10px] pt-3 border-t border-borde">
                        <span class="text-[13px] text-gris">{{ $tipoElegido->etiquetaDeCosto() }}</span>
                        <span class="text-[15px] font-semibold text-tinta tabular-nums">{{ FormatoDeDinero::exacto($costo) }}</span>
                    </div>
                @endif
            </div>

            <div class="flex flex-col gap-[10px]">
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                        class="min-h-[50px] bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:cursor-not-allowed disabled:bg-primario-inactivo disabled:shadow-none">Guardar movimiento</button>
                <a href="{{ route('taller.inventario') }}"
                   class="min-h-[46px] flex items-center justify-center bg-transparent text-gris hover:text-gris no-underline text-[13.5px] font-medium">Cancelar</a>
            </div>
        </div>
    </form>
</x-inventario.pagina>
