{{--
    Finanzas, vista «Gastos»: las tres cifras del rango (gastado, cobrado y resultado), la búsqueda con
    el rango de fechas, los filtros por categoría y la lista (tabla en escritorio, tarjetas en móvil).
    El panel «Registrar gasto» es su propio componente y se monta solo mientras está abierto; anular
    un gasto abre el modal que pide el motivo. Los gastos anulados se muestran tachados y no suman.
    Los colores de cada categoría salen de CategoriaDeGasto::colores() y por eso van en `style`.
--}}
@use('App\Enums\CategoriaDeGasto')
@use('App\Services\Finanzas\Quetzal')

<x-finanzas.pagina>
    <x-finanzas.vistas actual="gastos" />

    @if ($pantalla === 'error')
        <x-finanzas.estado-error :$urlSoporte titulo="No pudimos cargar tus gastos"
                                 texto="Se cortó la conexión con el servidor. Tus gastos están a salvo — volvé a intentar en un momento." />
    @elseif ($pantalla === 'vacio')
        <x-finanzas.estado-vacio :$puedeRegistrar titulo="Todavía no registrás gastos" accion="abrirGasto" boton="Registrar el primer gasto"
                                 texto="Anotá lo que sale de caja —insumos, renta, servicios, nómina— y acá vas a ver cuánto gastás cada mes y cuánto te queda después de cobrar."
                                 :trazos="['M4 7l6 6 4-4 6 6', 'M14 15h6v-6']" />
    @else
        @php
            $periodo = $rangoElegido->periodo();
            $rangoEnTexto = mb_strtolower($rangoElegido->etiqueta());
            $resultado = $resumen->resultadoCentavos();
            $sinMovimientos = $resumen->gastos === 0 && $resumen->cobradoCentavos === 0;
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-[14px]">
            <x-finanzas.kpi tono="aviso" :etiqueta="'Gastos '.$periodo" :valor="Quetzal::compacto($resumen->gastadoCentavos)"
                            :pista="$resumen->gastos === 0 ? 'Ningún gasto registrado en '.$rangoEnTexto : $resumen->gastos.($resumen->gastos === 1 ? ' gasto registrado' : ' gastos registrados').' en '.$rangoEnTexto"
                            :pct="$resumen->porcentajeGastado()" :trazos="['M4 7l6 6 4-4 6 6', 'M14 15h6v-6']" />
            <x-finanzas.kpi tono="neutro" :etiqueta="'Cobrado '.$periodo" :valor="Quetzal::compacto($resumen->cobradoCentavos)"
                            :pista="$resumen->cobradoCentavos > 0 ? 'Pagos recibidos en '.$rangoEnTexto : 'Ningún pago recibido en '.$rangoEnTexto"
                            :pct="$resumen->cobradoCentavos > 0 ? 100 : 0" :trazos="['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18', 'M8.5 12.5 11 15l4.5-5']" />
            <x-finanzas.kpi :tono="$resultado < 0 ? 'alerta' : 'exito'" :etiqueta="'Resultado '.$periodo" :valor="Quetzal::compacto($resultado)"
                            :pista="match (true) {
                                $sinMovimientos => 'Todavía no hay movimientos en '.$rangoEnTexto,
                                $resultado < 0 => 'Gastaste más de lo que cobraste en '.$rangoEnTexto,
                                default => 'Te queda el '.$resumen->porcentajeQueQueda().'% de lo cobrado después de los gastos',
                            }"
                            :pct="$resumen->porcentajeQueQueda()" :trazos="['M12 4v16', 'M5 8h14', 'M5 8l-2.5 6a3 3 0 0 0 5 0z', 'M19 8l-2.5 6a3 3 0 0 0 5 0z']" />
        </div>

        <div class="flex flex-col gap-[14px]">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex-[1_1_240px] min-w-[190px] relative flex items-center">
                    <svg class="absolute left-[13px] pointer-events-none" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#667A7E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
                    <input type="text" wire:model.live.debounce.300ms="busqueda" placeholder="Buscá por concepto o proveedor" aria-label="Buscar gasto" maxlength="80"
                           class="w-full h-11 box-border pl-[38px] pr-[13px] text-[14.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco">
                </div>
                <select wire:model.live="rango" aria-label="Filtrar por fecha"
                        class="h-11 box-border px-3 text-[13.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none focus:border-primario">
                    @foreach ($rangos as $valor => $texto)
                        <option value="{{ $valor }}" @selected($rangoElegido->value === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
                @if ($puedeRegistrar)
                    <button type="button" wire:click="abrirGasto"
                            class="flex items-center justify-center gap-[9px] min-h-11 w-full lg:w-auto px-[18px] bg-primario text-white rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        Registrar gasto
                    </button>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-[10px]">
                @foreach ([null, ...CategoriaDeGasto::cases()] as $opcion)
                    @php
                        $activo = $categoriaElegida === $opcion;
                        $valorDelChip = $opcion?->value ?? 'todas';
                    @endphp
                    <button type="button" wire:click="$set('categoria', '{{ $valorDelChip }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}" wire:key="chip-{{ $valorDelChip }}"
                            class="flex items-center gap-[7px] min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[13px] hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                        @if ($opcion)
                            <span class="size-2 rounded-full" style="background:{{ $opcion->colores()['punto'] }}"></span>
                        @endif
                        {{ $opcion?->etiqueta() ?? 'Todas' }}
                        <span class="text-[12px] {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $resumen->conteo($opcion) }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Escritorio --}}
        <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
            <div class="min-w-[940px] grid grid-cols-[110px_minmax(210px,1.6fr)_150px_minmax(130px,1fr)_130px_84px] gap-[14px] px-[18px] py-3 bg-superficie border-b border-borde">
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Fecha</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Concepto</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Categoría</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Proveedor</span>
                <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Monto</span>
                <span class="sr-only">Acciones</span>
            </div>
            @foreach ($filas as $fila)
                @php($colores = $fila->categoria->colores())
                <div wire:key="fila-{{ $fila->uuid }}"
                     class="min-w-[940px] grid grid-cols-[110px_minmax(210px,1.6fr)_150px_minmax(130px,1fr)_130px_84px] gap-[14px] items-center px-[18px] py-[14px] border-b border-borde-suave {{ $fila->anulado ? 'bg-superficie-clara' : 'bg-white' }}">
                    <span class="text-[13px] tabular-nums {{ $fila->anulado ? 'text-gris' : 'text-tinta' }}">{{ $fila->fecha }}</span>
                    <span class="min-w-0 flex flex-col gap-0.5">
                        <span title="{{ $fila->concepto }}" class="text-[13.5px] font-semibold overflow-hidden text-ellipsis whitespace-nowrap {{ $fila->anulado ? 'text-gris line-through' : 'text-tinta' }}">{{ $fila->concepto }}</span>
                        @if ($fila->anulado)
                            <span class="text-[11.5px] text-coral-fuerte [overflow-wrap:anywhere]">Anulado el {{ $fila->anuladoEl }} · {{ $fila->motivoDeAnulacion }}</span>
                        @elseif ($fila->nota)
                            <span title="{{ $fila->nota }}" class="text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->nota }}</span>
                        @endif
                    </span>
                    <span class="min-w-0">
                        <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" :punto="$colores['punto']" class="text-[11.5px]! [&>span]:size-[7px] {{ $fila->anulado ? 'opacity-60' : '' }}">{{ $fila->categoria->etiqueta() }}</x-pildora>
                    </span>
                    <span class="min-w-0 text-[13px] overflow-hidden text-ellipsis whitespace-nowrap {{ $fila->anulado ? 'text-gris' : 'text-tinta' }}" @if ($fila->proveedor) title="{{ $fila->proveedor }}" @endif>{{ $fila->proveedor ?? '—' }}</span>
                    <span class="text-[13.5px] font-semibold tabular-nums text-right {{ $fila->anulado ? 'text-gris line-through' : 'text-tinta' }}">{{ Quetzal::exacto($fila->montoCentavos) }}</span>
                    <span class="flex justify-end">
                        @if ($puedeRegistrar && ! $fila->anulado)
                            <button type="button" wire:click="pedirAnulacion('{{ $fila->uuid }}')" aria-label="Anular el gasto {{ $fila->concepto }} de {{ Quetzal::exacto($fila->montoCentavos) }}"
                                    class="min-h-8 px-2 text-[12.5px] font-medium text-coral-fuerte hover:underline">Anular</button>
                        @endif
                    </span>
                </div>
            @endforeach
            @if ($filas === [])
                <div class="flex flex-col items-center gap-[6px] px-5 py-[38px] text-center">
                    <span class="text-[14.5px] font-semibold text-tinta">Ningún gasto coincide</span>
                    <span class="text-[13px] text-gris">Probá con otra categoría, otra búsqueda o otro rango de fechas.</span>
                </div>
            @endif
        </div>

        {{-- Móvil --}}
        <div class="lg:hidden flex flex-col gap-[10px]">
            @foreach ($filas as $fila)
                @php($colores = $fila->categoria->colores())
                <div wire:key="tarjeta-{{ $fila->uuid }}"
                     class="flex flex-col gap-[11px] p-[14px] border border-borde rounded-[14px] {{ $fila->anulado ? 'bg-superficie-clara' : 'bg-white' }}">
                    <div class="flex items-start justify-between gap-[10px]">
                        <div class="min-w-0 flex flex-col gap-0.5">
                            <span class="text-[14.5px] font-semibold leading-[1.3] [overflow-wrap:anywhere] {{ $fila->anulado ? 'text-gris line-through' : 'text-tinta' }}">{{ $fila->concepto }}</span>
                            <span class="text-[12px] text-gris [overflow-wrap:anywhere]"><span class="tabular-nums">{{ $fila->fecha }}</span>@if ($fila->proveedor) · {{ $fila->proveedor }}@endif</span>
                        </div>
                        <span class="flex-none text-[14px] font-bold tabular-nums {{ $fila->anulado ? 'text-gris line-through' : 'text-tinta' }}">{{ Quetzal::exacto($fila->montoCentavos) }}</span>
                    </div>
                    @if ($fila->anulado)
                        <span class="text-[11.5px] text-coral-fuerte [overflow-wrap:anywhere]">Anulado el {{ $fila->anuladoEl }} · {{ $fila->motivoDeAnulacion }}</span>
                    @elseif ($fila->nota)
                        <span class="text-[12px] leading-[1.4] text-gris [overflow-wrap:anywhere]">{{ $fila->nota }}</span>
                    @endif
                    <div class="flex items-center justify-between gap-2">
                        <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" class="text-[11.5px]! {{ $fila->anulado ? 'opacity-60' : '' }}">{{ $fila->categoria->etiqueta() }}</x-pildora>
                        @if ($puedeRegistrar && ! $fila->anulado)
                            <button type="button" wire:click="pedirAnulacion('{{ $fila->uuid }}')" aria-label="Anular el gasto {{ $fila->concepto }} de {{ Quetzal::exacto($fila->montoCentavos) }}"
                                    class="min-h-11 -mr-2 px-3 text-[12.5px] font-medium text-coral-fuerte hover:underline">Anular</button>
                        @endif
                    </div>
                </div>
            @endforeach
            @if ($filas === [])
                <div class="flex flex-col items-center gap-[6px] px-4 py-8 border border-borde rounded-[14px] text-center">
                    <span class="text-[14.5px] font-semibold text-tinta">Ningún gasto coincide</span>
                    <span class="text-[13px] text-gris">Probá con otra categoría, otra búsqueda o otro rango de fechas.</span>
                </div>
            @endif
        </div>

        @if ($hayMas)
            <button type="button" wire:click="mostrarMas" wire:loading.attr="disabled" wire:target="mostrarMas"
                    class="self-center min-h-11 px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario hover:bg-superficie">Mostrar más gastos</button>
        @endif

        @if ($aAnular)
            <x-modal id="gasto-anular" titulo="Anular gasto" enviar="confirmarAnulacion" cerrar="cancelarAnulacion"
                     :subtitulo="'«'.$aAnular->concepto.'» · '.Quetzal::exacto($aAnular->montoCentavos).'. No se borra: queda tachado con su motivo y deja de sumar a los totales.'">
                <div class="flex flex-col gap-[7px]">
                    <label for="gasto-motivo" class="text-[13px] font-medium text-tinta">¿Por qué anulás este gasto?</label>
                    <input id="gasto-motivo" type="text" wire:model="motivo" maxlength="255" autocomplete="off" placeholder="Ej.: Se registró dos veces por error" autofocus
                           aria-invalid="{{ $errors->has('motivo') ? 'true' : 'false' }}" @if ($errors->has('motivo')) aria-describedby="gasto-motivo-error" @endif
                           class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('motivo') ? 'border-error' : 'border-borde' }}">
                    @error('motivo')
                        <p id="gasto-motivo-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                    @enderror
                </div>

                <x-slot:pie>
                    <button type="submit" wire:loading.attr="disabled" wire:target="confirmarAnulacion"
                            class="flex-1 min-h-12 bg-error text-white rounded-[10px] text-[15px] font-semibold hover:brightness-[1.08] disabled:opacity-70">Anular gasto</button>
                    <button type="button" wire:click="cancelarAnulacion"
                            class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
                </x-slot:pie>
            </x-modal>
        @endif
    @endif

    @if ($registrando)
        <livewire:taller.finanzas-gasto-nuevo wire:key="panel-gasto" />
    @endif
</x-finanzas.pagina>
