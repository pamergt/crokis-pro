{{--
    Pedidos → Crear. Dos columnas en escritorio (formulario | entrega y precio).
    Todo lo calculado (precio de catálogo, subtotal, IVA, total, variación) viene del componente.
--}}
@use('App\Services\Pedidos\Moneda')

@php
    $servicio = $this->servicio;
    $catalogo = $this->precioCatalogo;
    $variacion = $this->variacion;
    $subtotal = $this->subtotal;
    $desglose = $this->desglose;
    $total = $this->total;
    $separaIva = $this->separaIva;
    $piezas = (int) $cantidad;
    $sumaDeTallas = array_sum(array_map('intval', $tallas));
    [$fondoDiferencia, $textoDiferencia, $diferencia] = match (true) {
        $variacion === null => ['bg-superficie', 'text-tinta-suave', 'Poné el precio acordado con este cliente'],
        $variacion === 0 => ['bg-superficie', 'text-tinta-suave', 'Igual que el precio de catálogo'],
        $variacion < 0 => ['bg-ambar-suave', 'text-ambar-fuerte', 'Descuento de '.abs($variacion).'% sobre catálogo'],
        default => ['bg-exito-suave', 'text-exito', 'Aumento de '.$variacion.'% sobre catálogo'],
    };
    $etiquetaDeTallas = match ($servicio?->tipo()) { \App\Enums\TipoProducto::Gorra => 'Tallas de gorra', \App\Enums\TipoProducto::Overol => 'Tallas de overol', default => 'Tallas' };
@endphp

<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">

        <div class="flex flex-col gap-2">
            <a href="{{ route('taller.pedidos') }}" class="flex items-center gap-[7px] self-start text-[13px] font-medium text-primario no-underline">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                Volver a pedidos
            </a>
            <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em]">Nuevo pedido</h2>
            <p class="m-0 text-[14px] leading-[1.55] text-gris">Llenalo con lo que ya tengás. Podés guardar como borrador y completarlo cuando el cliente confirme.</p>
        </div>

        @if ($errors->any() && ! $errors->hasAny(['clienteUuid', 'servicioUuid', 'descripcion', 'cantidad', 'fechaEntrega', 'tallas', 'anticipo']))
            <x-alerta tipo="error">{{ $errors->first() }}</x-alerta>
        @endif

        <form wire:submit="crear" novalidate class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-4 items-start">
            <div class="min-w-0 flex flex-col gap-4">

                {{-- Cliente y producto --}}
                <section class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
                    <h2 class="m-0 text-[15px] font-semibold">Cliente y producto</h2>
                    <div class="grid grid-cols-1 lg:grid-cols-[repeat(2,minmax(0,1fr))] gap-[14px]">
                        <x-pedidos.selector id="pd-cliente" etiqueta="Cliente" wire:model.live="clienteUuid" :error="$errors->first('clienteUuid')">
                            <option value="">Elegí un cliente</option>
                            @foreach ($this->clientes as $cliente)
                                <option value="{{ $cliente->uuid }}" @selected($clienteUuid === $cliente->uuid)>{{ $cliente->nombre }}</option>
                            @endforeach
                            @if ($puedeCrearClientes)
                                <option value="{{ \App\Livewire\Taller\Pedidos\Crear::OPCION_NUEVA }}">Cliente nuevo…</option>
                            @endif
                        </x-pedidos.selector>

                        <x-pedidos.selector id="pd-categoria" etiqueta="Categoría" wire:model.live="categoriaUuid">
                            @foreach ($this->categorias as $categoria)
                                <option value="{{ $categoria->uuid }}" @selected($categoriaUuid === $categoria->uuid)>{{ $categoria->nombre }}</option>
                            @endforeach
                            @if ($puedeCrearCategorias)
                                <option value="{{ \App\Livewire\Taller\Pedidos\Crear::OPCION_NUEVA }}">+ Crear categoría nueva…</option>
                            @endif
                        </x-pedidos.selector>

                        <div class="lg:col-span-full min-w-0">
                            <x-pedidos.selector id="pd-servicio" etiqueta="Servicio" wire:model.live="servicioUuid" :error="$errors->first('servicioUuid')">
                                @foreach ($this->servicios as $opcion)
                                    <option value="{{ $opcion->uuid }}" @selected($servicioUuid === $opcion->uuid)>{{ $opcion->nombre }}</option>
                                @endforeach
                            </x-pedidos.selector>
                        </div>

                        <div class="lg:col-span-full min-w-0">
                            <x-pedidos.campo id="pd-producto" etiqueta="Descripción para el cliente" wire:model="descripcion" placeholder="Camisas cuello redondo" maxlength="255" :error="$errors->first('descripcion')" />
                        </div>
                    </div>
                </section>

                {{-- Especificación --}}
                <section class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
                    <div class="flex flex-wrap items-center gap-[10px]">
                        <h2 class="m-0 text-[15px] font-semibold">Especificación</h2>
                        @if ($servicio)
                            <span class="inline-flex px-[10px] py-1 rounded-full bg-primario-suave text-[11.5px] font-semibold text-primario">{{ $servicio->nombre }}</span>
                            <span class="inline-flex px-[10px] py-1 rounded-full bg-superficie text-[11.5px] font-medium text-tinta-suave">{{ $this->maquinas }}</span>
                        @endif
                    </div>
                    @if ($servicio)
                        <span class="-mt-2 text-[12.5px] leading-[1.45] text-gris text-pretty">Estos son los campos que pide {{ $servicio->categoria->nombre }}. Se configuran una vez por categoría, en Catálogo.</span>
                    @endif

                    <div class="grid grid-cols-[repeat(2,minmax(0,1fr))] lg:grid-cols-[repeat(3,minmax(0,1fr))] gap-[14px]">
                        <x-pedidos.campo id="pd-cantidad" etiqueta="Cantidad" wire:model.live.debounce.500ms="cantidad" inputmode="numeric" placeholder="120" ayuda="Piezas totales del pedido" :error="$errors->first('cantidad')" />
                        @foreach ($servicio?->categoria->caracteristicas ?? [] as $caracteristica)
                            <x-pedidos.campo wire:key="caracteristica-{{ $caracteristica->clave }}" id="pd-{{ $caracteristica->clave }}" :etiqueta="$caracteristica->etiqueta"
                                             wire:model="caracteristicas.{{ $caracteristica->clave }}" :placeholder="$caracteristica->ejemploParaCampo()" maxlength="120"
                                             :error="$errors->first('caracteristicas.'.$caracteristica->clave)" />
                        @endforeach
                    </div>

                    @if ($this->tallasDisponibles !== [])
                        <div class="flex flex-col gap-2">
                            <span class="text-[13px] font-medium text-tinta">{{ $etiquetaDeTallas }}</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($this->tallasDisponibles as $posicion => $talla)
                                    @php($elegida = array_key_exists($posicion, $tallas))
                                    <button type="button" wire:click="alternarTalla({{ $posicion }})" aria-pressed="{{ $elegida ? 'true' : 'false' }}"
                                            class="min-h-10 min-w-[52px] px-3 border-[1.5px] rounded-[9px] text-[13.5px] font-semibold hover:border-primario {{ $elegida ? 'bg-primario-suave border-primario text-primario' : 'bg-white border-borde text-tinta' }}">{{ $talla }}</button>
                                @endforeach
                            </div>

                            @if ($tallas !== [])
                                <div class="grid grid-cols-[repeat(auto-fill,minmax(104px,1fr))] gap-[10px] pt-1">
                                    @foreach ($this->tallasDisponibles as $posicion => $talla)
                                        @if (array_key_exists($posicion, $tallas))
                                            <div wire:key="talla-{{ $posicion }}" class="min-w-0 flex flex-col gap-[7px]">
                                                <label for="pd-talla-{{ $posicion }}" class="text-[13px] font-medium text-tinta">{{ $talla }}</label>
                                                <input id="pd-talla-{{ $posicion }}" type="text" inputmode="numeric" placeholder="0" wire:model.live.debounce.400ms="tallas.{{ $posicion }}"
                                                       class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none tabular-nums focus:border-primario focus:shadow-foco">
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            @error('tallas')
                                <span class="text-[12.5px] leading-[1.4] text-error">{{ $message }}</span>
                            @else
                                <span class="text-[12px] text-gris">
                                    @if ($tallas === [])
                                        Marcá las tallas que lleva el pedido y escribí cuántas piezas lleva cada una.
                                    @else
                                        Suman {{ number_format($sumaDeTallas) }} de {{ number_format($piezas) }} piezas.
                                    @endif
                                </span>
                            @enderror
                        </div>
                    @endif
                </section>

                {{-- Arte --}}
                <section class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                    <h2 class="m-0 text-[15px] font-semibold">Arte del cliente</h2>
                    <label class="flex flex-col items-center gap-2 px-5 py-7 bg-white border-[1.5px] border-dashed border-primario-borde rounded-xl cursor-pointer hover:border-primario hover:bg-superficie-clara has-[:focus-visible]:border-primario">
                        <span class="size-[42px] rounded-full bg-superficie flex items-center justify-center">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4"></path><path d="m7 9 5-5 5 5"></path><path d="M4 20h16"></path></svg>
                        </span>
                        <span class="text-[14px] font-semibold text-primario">
                            <span wire:loading.remove wire:target="arte">{{ match (count($arte)) { 0 => 'Subí el arte del pedido', 1 => $arte[0]->getClientOriginalName().' · listo', default => count($arte).' archivos · listos' } }}</span>
                            <span wire:loading wire:target="arte">Subiendo…</span>
                        </span>
                        <span class="text-[12.5px] text-gris text-center">Vectores, PNG o PDF. Hasta 50 MB por archivo.</span>
                        <input type="file" multiple wire:model="arte" class="sr-only" accept=".ai,.eps,.svg,.pdf,.png,.jpg,.jpeg,.cdr">
                    </label>
                    @error('arte.*')
                        <span class="text-[12.5px] leading-[1.4] text-error">{{ $message }}</span>
                    @enderror
                    @error('arte')
                        <span class="text-[12.5px] leading-[1.4] text-error">{{ $message }}</span>
                    @enderror
                    @if (count($arte) > 1)
                        <ul class="m-0 p-0 list-none flex flex-col gap-2">
                            @foreach ($arte as $posicion => $archivo)
                                <li wire:key="arte-{{ $posicion }}" class="flex items-center justify-between gap-3 text-[13px] text-tinta">
                                    <span class="min-w-0 [overflow-wrap:anywhere]">{{ $archivo->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="quitarArte({{ $posicion }})" class="text-[13px] font-medium text-gris hover:text-error whitespace-nowrap">Quitar</button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (count($arte) === 1)
                        <button type="button" wire:click="quitarArte(0)" class="self-start text-[13px] font-medium text-gris hover:text-error">Quitar archivo</button>
                    @endif
                </section>
            </div>

            <div class="min-w-0 flex flex-col gap-4">
                {{-- Entrega y precio --}}
                <section class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                    <h2 class="m-0 text-[15px] font-semibold">Entrega y precio</h2>

                    <x-pedidos.campo id="pd-fecha" etiqueta="Fecha de entrega" type="date" wire:model.live="fechaEntrega" :error="$errors->first('fechaEntrega')"
                                     ayuda="Contá los días de producción, no solo la fecha que pide el cliente." />

                    <x-pedidos.selector id="pd-entrega" etiqueta="Forma de entrega" wire:model="formaEntrega" :error="$errors->first('formaEntrega')">
                        <option value="taller" @selected($formaEntrega === 'taller')>Lo retiran en el taller</option>
                        <option value="domicilio" @selected($formaEntrega === 'domicilio')>Sale a domicilio</option>
                    </x-pedidos.selector>

                    <x-pedidos.campo id="pd-precio" etiqueta="Precio unitario de catálogo" :value="$catalogo !== null ? Moneda::formato($catalogo) : 'Q —'" :bloqueado="true"
                                     :ayuda="$servicio ? 'Sale de '.$servicio->nombre.' en tu catálogo.' : null" />

                    <x-pedidos.campo id="pd-anticipo" etiqueta="Anticipo acordado" wire:model="anticipo" placeholder="50%" maxlength="40" :error="$errors->first('anticipo')" />

                    <div class="flex flex-col gap-3 p-[14px] rounded-xl border border-borde bg-superficie-clara">
                        <div class="flex flex-wrap items-center justify-between gap-[10px]">
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[12px] text-gris">Precio de catálogo</span>
                                <span class="text-[16px] font-semibold text-tinta tabular-nums">{{ $catalogo !== null ? Moneda::formato($catalogo) : 'Q —' }}</span>
                            </div>
                            <button type="button" wire:click="alternarAjuste" aria-pressed="{{ $ajustarPrecio ? 'true' : 'false' }}"
                                    class="flex items-center gap-[7px] min-h-[38px] px-[13px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold hover:border-primario hover:bg-primario-suave">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4v6a3 3 0 0 0 3 3h9"></path><path d="m15 10 3 3-3 3"></path></svg>
                                {{ $ajustarPrecio ? 'Usar el precio de catálogo' : 'Ajustar precio para este cliente' }}
                            </button>
                        </div>
                        @if ($ajustarPrecio)
                            <div class="flex flex-col gap-[7px]" x-on:input.debounce.400ms="$wire.$refresh()">
                                <x-campo-dinero modelo="precioEspecialCentavos" id="pd-especial" class="h-[46px]! text-[15px]"
                                                :etiqueta="'Precio especial para '.($this->cliente?->nombre ?? 'este cliente')" />
                                <span class="self-start px-[11px] py-[5px] rounded-full text-[12px] font-semibold {{ $fondoDiferencia }} {{ $textoDiferencia }}">{{ $diferencia }}</span>
                            </div>
                        @endif
                    </div>

                    @if ($separaIva || $desglose?->tieneDesglose())
                        {{-- Con IVA por separado o con redondeo, el total se explica: subtotal, IVA, redondeo y lo que debe el cliente. --}}
                        <div class="flex flex-col gap-[9px] px-[14px] py-[13px] rounded-xl bg-superficie border border-borde">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-[13px] text-gris">Subtotal</span>
                                <span class="text-[13px] font-medium text-tinta tabular-nums">{{ $subtotal !== null ? Moneda::formato($subtotal) : 'Q —' }}</span>
                            </div>
                            @if ($separaIva)
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-[13px] text-gris">{{ $this->etiquetaDeIva }}</span>
                                    <span class="text-[13px] font-medium text-tinta tabular-nums">{{ $desglose !== null ? Moneda::formato($desglose->ivaCentavos) : 'Q —' }}</span>
                                </div>
                            @endif
                            @if ($desglose !== null && $desglose->redondeoCentavos !== 0)
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-[13px] text-gris">Redondeo al quetzal</span>
                                    <span class="text-[13px] font-medium text-tinta tabular-nums">{{ ($desglose->redondeoCentavos > 0 ? '+' : '').Moneda::formato($desglose->redondeoCentavos) }}</span>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-3 pt-[10px] border-t border-borde">
                                <span class="text-[13px] text-gris">{{ $separaIva ? 'Total con IVA' : 'Total estimado' }}</span>
                                <span class="text-[16px] font-semibold text-tinta tabular-nums">{{ $total !== null ? Moneda::formato($total) : 'Q —' }}</span>
                            </div>
                        </div>
                    @else
                        <div class="flex items-center justify-between gap-3 px-[14px] py-[13px] rounded-xl bg-superficie border border-borde">
                            <span class="text-[13px] text-gris">Total estimado</span>
                            <span class="text-[16px] font-semibold text-tinta tabular-nums">{{ $total !== null ? Moneda::formato($total) : 'Q —' }}</span>
                        </div>
                    @endif
                </section>

                <div class="flex flex-col gap-[10px]">
                    <button type="submit" wire:loading.attr="disabled" wire:target="crear,guardarBorrador"
                            class="min-h-[50px] bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:opacity-70">Crear pedido</button>
                    <button type="button" wire:click="guardarBorrador" wire:loading.attr="disabled" wire:target="crear,guardarBorrador"
                            class="min-h-[50px] bg-white text-primario border-[1.5px] border-primario rounded-[10px] text-[15px] font-semibold hover:bg-superficie disabled:opacity-70">Guardar como borrador</button>
                    <a href="{{ route('taller.pedidos') }}" class="min-h-11 flex items-center justify-center text-gris hover:text-gris text-[13.5px] font-medium no-underline">Cancelar</a>
                </div>
            </div>
        </form>
    </div>

    {{-- Ventana: cliente nuevo --}}
    @if ($creandoCliente)
        <x-modal id="nuevo-cliente" titulo="Nuevo cliente" subtitulo="Queda seleccionado en este pedido y guardado en tu lista de clientes. Podés completar el resto de sus datos después." enviar="crearCliente" cerrar="cerrarNuevoCliente" ancho="w-[442px]">
            <x-pedidos.campo id="nc-nombre" etiqueta="Nombre del cliente" wire:model="nuevoCliente.nombre" placeholder="Ej. Colegio Belén" maxlength="160" :error="$errors->first('nombre')" />
            <div class="grid grid-cols-1 sm:grid-cols-[repeat(2,minmax(0,1fr))] gap-[14px]">
                <x-pedidos.campo id="nc-telefono" etiqueta="Teléfono" wire:model="nuevoCliente.telefono" inputmode="tel" placeholder="5548 2210" :error="$errors->first('telefono')" />
                <x-pedidos.selector id="nc-tipo" etiqueta="Tipo de cliente" wire:model="nuevoCliente.tipo" :error="$errors->first('tipo')">
                    @foreach ($tiposDeCliente as $valor => $etiqueta)
                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                    @endforeach
                </x-pedidos.selector>
            </div>
            <x-slot:pie>
                <button type="submit" class="flex-1 min-h-[46px] bg-primario text-white rounded-[10px] text-[14.5px] font-semibold hover:brightness-[1.08]">Crear y usar</button>
                <button type="button" wire:click="cerrarNuevoCliente" class="flex-none min-h-[46px] px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14px] font-medium hover:border-primario">Cancelar</button>
            </x-slot:pie>
        </x-modal>
    @endif

    {{-- Ventana: categoría nueva --}}
    @if ($creandoCategoria)
        <x-modal id="nueva-categoria" titulo="Nueva categoría" subtitulo="Una categoría necesita al menos un servicio para poder cotizarla." enviar="crearCategoria" cerrar="cerrarNuevaCategoria" ancho="w-[442px]">
            <x-pedidos.campo id="nc-cat" etiqueta="Nombre de la categoría" wire:model="nuevaCategoria.categoria" placeholder="Ej. Impresión directa a prenda" maxlength="80" :error="$errors->first('nuevaCategoria.categoria')" />
            <x-pedidos.campo id="nc-svc" etiqueta="Primer servicio de la categoría" wire:model="nuevaCategoria.servicio" placeholder="Ej. Playera DTG full color" maxlength="120" :error="$errors->first('nuevaCategoria.servicio')" />
            <div class="grid grid-cols-1 sm:grid-cols-[repeat(2,minmax(0,1fr))] gap-[14px]">
                <x-campo-dinero modelo="nuevoPrecioCentavos" id="nc-precio" etiqueta="Precio unitario" class="h-[46px]! text-[15px]" />
                <x-pedidos.selector id="nc-tipo-producto" etiqueta="Tipo de producto" wire:model="nuevaCategoria.tipo" :error="$errors->first('nuevaCategoria.tipo')">
                    @foreach ($tiposDeProducto as $valor => $etiqueta)
                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                    @endforeach
                </x-pedidos.selector>
            </div>
            @error('nuevoPrecioCentavos')
                <span class="text-[12.5px] leading-[1.4] text-error">{{ $message }}</span>
            @enderror
            <span class="text-[12px] leading-[1.45] text-gris text-pretty">Queda seleccionado en este pedido y guardado en tu catálogo. Podés completar escalas de precio y especificaciones después.</span>
            <x-slot:pie>
                <button type="submit" class="flex-1 min-h-[46px] bg-primario text-white rounded-[10px] text-[14.5px] font-semibold hover:brightness-[1.08]">Crear y usar</button>
                <button type="button" wire:click="cerrarNuevaCategoria" class="flex-none min-h-[46px] px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14px] font-medium hover:border-primario">Cancelar</button>
            </x-slot:pie>
        </x-modal>
    @endif
</div>
