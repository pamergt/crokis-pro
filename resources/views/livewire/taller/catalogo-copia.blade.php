{{--
    Catálogo → ventana «Copiar de otra sucursal»: elegir la sucursal de origen,
    ver qué se copiaría y confirmar. La vista previa tiene seis estados: sin
    sucursal elegida, cargando (mientras cambia la sucursal), con datos, el
    origen sin catálogo, todo ya existente aquí y error al leerlo (con «Reintentar»).
    Variables: $origenes, $vistaPrevia (resumen o nulo) y $errorDeLectura.
--}}
@php
    $listo = $vistaPrevia !== null && ! $vistaPrevia->estaVacio() && ! $vistaPrevia->nadaQueCopiar();
    $mensajeSinNada = 'flex flex-col items-center gap-[6px] px-4 py-8 border border-borde rounded-[14px] text-center';
@endphp

<x-catalogo.ventana id="cat-copia-ventana" titulo="Copiar de otra sucursal" cerrar="cerrarCopia"
                    descripcion="Traé lo que falta del catálogo de una de tus sucursales: categorías con sus características, servicios y escalas de precio.">
    <x-slot:icono><x-catalogo.icono-copiar tamano="18" /></x-slot:icono>

    <form wire:submit="copiar" novalidate class="contents">
        <div class="flex-1 min-h-0 overflow-auto p-5 flex flex-col gap-[14px]">
            <x-catalogo.campo for="cat-origen" etiqueta="Sucursal de origen">
                <select id="cat-origen" wire:model.live="origen"
                        class="w-full h-[46px] box-border px-3 text-[15px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none focus:border-primario focus:shadow-foco">
                    <option value="">Elegí una sucursal</option>
                    @foreach ($origenes as $opcion)
                        <option value="{{ $opcion['uuid'] }}" @selected($origen === $opcion['uuid'])>{{ $opcion['nombre'] }}</option>
                    @endforeach
                </select>
            </x-catalogo.campo>

            <div class="flex flex-col gap-[14px]" aria-live="polite">
                @if ($origen === '')
                    <p class="m-0 text-[13px] leading-[1.5] text-gris text-pretty">Elegí la sucursal y te mostramos qué se va a copiar antes de hacer nada.</p>
                @else
                    {{-- Cargando: se ve mientras llega la vista previa de la sucursal que se acaba de elegir --}}
                    <div wire:loading.flex wire:target="origen" aria-busy="true" class="flex-col gap-[10px] px-[15px] py-[13px] border border-borde rounded-xl">
                        <span class="sr-only" role="status">Leyendo el catálogo de esa sucursal…</span>
                        <x-esqueleto class="h-4 w-[190px] max-w-full" />
                        <x-esqueleto class="h-[13px] w-[270px] max-w-full" />
                        <x-esqueleto class="h-[13px] w-[230px] max-w-full" />
                    </div>

                    <div wire:loading.remove wire:target="origen" class="flex flex-col gap-[14px]">
                        @if ($errorDeLectura !== null)
                            <x-alerta tipo="error">{{ $errorDeLectura }}</x-alerta>
                            <x-boton variante="neutro" tamano="chico" wire:click="$refresh" wire:loading.attr="disabled" wire:target="$refresh" class="self-start max-lg:min-h-11!">Reintentar</x-boton>
                        @elseif ($vistaPrevia->estaVacio())
                            <div class="{{ $mensajeSinNada }}">
                                <span class="text-[14.5px] font-semibold text-tinta">Esa sucursal todavía no tiene catálogo</span>
                                <span class="text-[13px] text-gris">Cuando tenga categorías y servicios, los vas a poder copiar desde aquí.</span>
                            </div>
                        @elseif ($vistaPrevia->nadaQueCopiar())
                            <div class="{{ $mensajeSinNada }}">
                                <span class="text-[14.5px] font-semibold text-tinta">Todo ya está aquí</span>
                                <span class="text-[13px] text-gris">Lo de esa sucursal ya existe aquí por nombre, así que no hay nada que copiar.</span>
                            </div>
                        @else
                            <div class="flex items-start gap-[11px] px-[15px] py-[13px] rounded-xl bg-primario-suave border border-primario-linea">
                                <svg class="flex-none mt-px text-primario" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
                                <div class="min-w-0 flex flex-col gap-1">
                                    <span class="text-[14px] font-semibold text-primario-fuerte">{{ $vistaPrevia->titular() }}</span>
                                    <span class="text-[13px] leading-[1.5] text-primario-fuerte text-pretty">{{ $vistaPrevia->detalle() }}</span>
                                    @foreach ($vistaPrevia->saltos() as $salto)
                                        <span class="text-[13px] leading-[1.5] text-primario-fuerte text-pretty">{{ $salto }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                <p class="m-0 text-[12px] leading-[1.45] text-gris text-pretty">No se copian los precios especiales por cliente, los pedidos ni los clientes. Lo que ya existe aquí por nombre no se toca.</p>

                @error('copia')
                    <x-alerta tipo="error">{{ $message }}</x-alerta>
                @enderror
            </div>
        </div>

        <div class="flex-none flex gap-[10px] px-5 pt-4 pb-5 border-t border-borde">
            <button type="submit" @disabled(! $listo) wire:loading.attr="disabled" wire:target="copiar,origen"
                    class="flex-1 min-h-[46px] flex items-center justify-center gap-2 text-white border-0 rounded-[10px] text-[14.5px] font-semibold bg-primario enabled:hover:brightness-[1.08] disabled:bg-primario-borde disabled:cursor-not-allowed">
                <span wire:loading wire:target="copiar" class="box-content size-[15px] flex-none rounded-full border-[2.5px] border-white/45 border-t-white animate-girar [animation-duration:.8s]"></span>
                <span wire:loading.remove wire:target="copiar">Copiar lo que falta</span>
                <span wire:loading wire:target="copiar">Copiando…</span>
            </button>
            <button type="button" wire:click="cerrarCopia"
                    class="flex-none min-h-[46px] px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14px] font-medium hover:border-primario">Cancelar</button>
        </div>
    </form>
</x-catalogo.ventana>
