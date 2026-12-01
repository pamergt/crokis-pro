{{--
    Agregar insumo: datos del material y «Valor de este insumo», que se calcula
    con la existencia y el costo escritos. Las reglas del dato viven en GestorDeInsumos.
--}}
@use('App\Services\Clientes\FormatoDeDinero')
@use('App\Services\Inventario\Cantidades')

<x-inventario.pagina>
    <div class="flex flex-col gap-2">
        <x-inventario.volver />
        <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em]">Agregar insumo</h2>
        <p class="m-0 text-[14px] leading-[1.55] text-gris text-pretty">Con el punto de reorden bien puesto, Crokis te avisa antes de quedarte sin material a media producción.</p>
    </div>

    <form wire:submit="guardar" novalidate class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-4 items-start">
        <div class="min-w-0 flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
            <span class="text-[15px] font-semibold">Datos del insumo</span>

            <x-inventario.campo modelo="nombre" etiqueta="Nombre" placeholder="Playera blanca algodón talla M" maxlength="160"
                                ayuda="Incluí talla, color o medida para no confundirlo con otro." />

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                <x-inventario.selector modelo="categoria" etiqueta="Categoría" :opciones="$categorias" />
                <x-inventario.selector modelo="unidad" etiqueta="Unidad de medida" :opciones="$unidades" />
            </div>

            {{-- Lo que se escribe acá alimenta «Valor de este insumo»: se manda al servidor al dejar de escribir. --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]" x-on:input.debounce.400ms="$wire.$refresh()">
                <x-inventario.campo modelo="existencia" etiqueta="Stock actual" placeholder="0" inputmode="decimal" maxlength="12" />
                <x-inventario.campo modelo="punto_reorden" etiqueta="Punto de reorden" placeholder="0" inputmode="decimal" maxlength="12"
                                    ayuda="Cuando el stock llegue acá, te avisamos." />
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                <div class="min-w-0 flex flex-col gap-[7px]" x-on:input.debounce.400ms="$wire.$refresh()">
                    <label for="inv-costo" class="text-[13px] font-medium text-tinta">Costo por unidad</label>
                    <x-campo-dinero modelo="costo_unitario_centavos" id="inv-costo" :maximo="$maximoCosto" class="h-[46px]! px-[13px]! font-normal!" />
                </div>
                <x-inventario.campo modelo="proveedor" etiqueta="Proveedor" placeholder="Textiles del Sur" maxlength="120" />
            </div>

            <button type="button" wire:click="$toggle('avisar_reorden')" role="switch" aria-checked="{{ $avisar_reorden ? 'true' : 'false' }}"
                    class="flex items-center gap-3 px-[14px] py-[13px] rounded-[11px] border-[1.5px] text-left {{ $avisar_reorden ? 'bg-superficie-clara border-primario-linea' : 'bg-white border-borde' }}">
                <span class="w-[46px] h-7 flex-none p-0.5 rounded-full flex {{ $avisar_reorden ? 'bg-primario justify-end' : 'bg-primario-borde justify-start' }}">
                    <span class="size-5 rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
                </span>
                <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-medium text-tinta">Avisarme cuando baje del punto de reorden</span>
                    <span class="text-[12px] leading-[1.45] text-gris">Te llega la alerta acá y en Inicio.</span>
                </span>
            </button>
        </div>

        <div class="min-w-0 flex flex-col gap-4">
            <div class="flex flex-col gap-3 p-[18px] border border-primario-linea rounded-2xl bg-superficie-clara">
                <span class="text-[15px] font-semibold">Valor de este insumo</span>
                <div class="flex items-center justify-between gap-[10px]">
                    <span class="text-[13px] text-gris">
                        @if ($valorCentavos > 0)
                            {{ Cantidades::formato($existenciaLeida) }} {{ $unidad }} × {{ FormatoDeDinero::exacto($costo_unitario_centavos) }}
                        @else
                            Poné stock y costo por unidad
                        @endif
                    </span>
                    <span class="text-[19px] font-bold text-primario tabular-nums">{{ $valorCentavos > 0 ? FormatoDeDinero::exacto($valorCentavos) : 'Q —' }}</span>
                </div>
                <span class="text-[12.5px] leading-[1.5] text-tinta-suave text-pretty">Esto entra al costo de materiales de tus pedidos: cada salida de inventario se descuenta y se suma al costo del pedido.</span>
            </div>
            <div class="flex flex-col gap-[10px]">
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                        class="min-h-[50px] bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:cursor-not-allowed disabled:bg-primario-inactivo disabled:shadow-none">Agregar insumo</button>
                <a href="{{ route('taller.inventario') }}"
                   class="min-h-[46px] flex items-center justify-center bg-transparent text-gris hover:text-gris no-underline text-[13.5px] font-medium">Cancelar</a>
            </div>
        </div>
    </form>
</x-inventario.pagina>
