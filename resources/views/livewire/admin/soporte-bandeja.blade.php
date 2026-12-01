{{--
    Soporte: la bandeja de tickets de todos los talleres.
    El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
@php($columnas = 'grid-cols-[84px_minmax(190px,1.5fr)_minmax(140px,1fr)_140px_90px_170px]')

<x-admin-soporte.pagina x-data
    x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)"
    x-init="$nextTick(() => { const caja = document.querySelector('[role=search] input'); if (caja && !caja.value) caja.value = $wire.busqueda })">

    @if ($vacio)
        <div class="flex flex-col items-center gap-[18px] px-6 py-14 border border-borde rounded-2xl bg-white text-center">
            <div class="relative size-[104px] flex items-center justify-center">
                <div class="absolute inset-0 rounded-full bg-exito-suave"></div>
                <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-exito-borde"></div>
                <svg class="relative" width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="#2E9E6B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M8.5 12.5 11 15l4.5-5"></path></svg>
            </div>
            <div class="flex flex-col gap-2 max-w-[430px]">
                <h2 class="m-0 text-[22px] font-semibold tracking-[-.01em]">Bandeja limpia</h2>
                <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Ningún taller tiene consultas abiertas. Cuando alguno escriba desde su hilo de soporte, el ticket aparece acá.</p>
            </div>
        </div>
    @else
        <div class="flex flex-col gap-3">
            <div class="grid grid-cols-2 lg:grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-3">
                <x-admin-soporte.kpi etiqueta="Abiertos" :valor="$resumen['abiertos']" tono="coral"
                    :detalle="$resumen['sinAsignar'].' sin asignar'" />
                <x-admin-soporte.kpi etiqueta="En progreso" :valor="$resumen['enProgreso']" tono="ambar"
                    detalle="Ya con alguien del equipo" />
                <x-admin-soporte.kpi etiqueta="Resueltos" :valor="$resumen['resueltosRecientes']" tono="exito"
                    detalle="De los últimos 7 días" />
                <x-admin-soporte.kpi etiqueta="Más de 24 h" :valor="$resumen['masDe24Horas']" :alerta="$resumen['masDe24Horas'] > 0"
                    :detalle="$resumen['masDe24Horas'] > 0 ? 'Sin respuesta desde ayer' : 'Todo al día'" />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @foreach ($chips as $chip)
                    @php($activo = $estado === $chip['clave'])
                    <button type="button" wire:click="filtrarPorEstado('{{ $chip['clave'] }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                            class="flex items-center gap-[7px] min-h-9 px-3 border-[1.5px] rounded-full text-[12.5px] hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                        @if ($chip['punto'])
                            <span class="size-[7px] rounded-full" style="background:{{ $chip['punto'] }}"></span>
                        @endif
                        {{ $chip['etiqueta'] }}
                        <span class="text-[11.5px] tabular-nums {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $chip['total'] }}</span>
                    </button>
                @endforeach

                <select wire:model.live="asignacion" aria-label="Filtrar por asignación"
                        class="lg:ml-auto h-9 px-[10px] text-[12.5px] text-tinta bg-white border-[1.5px] border-borde rounded-lg outline-none focus:border-primario">
                    @foreach ($opcionesDeAsignacion as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($asignacion === $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div wire:loading.delay wire:target="busqueda,filtrarPorEstado,asignacion,verMas" class="w-full">
            <x-admin-soporte.esqueleto-lista />
        </div>

        <div wire:loading.remove.delay wire:target="busqueda,filtrarPorEstado,asignacion,verMas" class="flex flex-col gap-[14px]">
            {{-- Escritorio: tabla --}}
            <div class="hidden lg:block border border-borde rounded-[14px] overflow-auto bg-white">
                <div aria-hidden="true" class="min-w-[1042px] grid {{ $columnas }} gap-3 px-4 py-[10px] bg-superficie border-b border-borde text-[11px] font-semibold tracking-[.07em] uppercase text-gris">
                    <span>Ticket</span>
                    <span>Asunto</span>
                    <span>Taller</span>
                    <span class="text-center">Estado</span>
                    <span class="text-center">Prioridad</span>
                    <span class="text-right">Asignado · fecha</span>
                </div>

                @foreach ($filas as $fila)
                    <x-admin-soporte.fila-escritorio :fila="$fila" :columnas="$columnas" />
                @endforeach

                @if ($filas === [])
                    <div class="flex flex-col items-center gap-[5px] px-5 py-[34px] text-center">
                        <span class="text-[14px] font-semibold text-tinta">Ningún ticket coincide</span>
                        <span class="text-[12.5px] text-gris">Probá con otro estado, otra asignación o borrá la búsqueda.</span>
                    </div>
                @endif
            </div>

            {{-- Móvil: tarjetas --}}
            <div class="lg:hidden flex flex-col gap-[9px]">
                @foreach ($filas as $fila)
                    <x-admin-soporte.tarjeta :fila="$fila" />
                @endforeach

                @if ($filas === [])
                    <div class="flex flex-col items-center gap-[5px] px-4 py-[30px] border border-borde rounded-[13px] bg-white text-center">
                        <span class="text-[14px] font-semibold text-tinta">Ningún ticket coincide</span>
                        <span class="text-[12.5px] text-gris">Probá con otro filtro o borrá la búsqueda.</span>
                    </div>
                @endif
            </div>

            @if ($hayMas)
                <button type="button" wire:click="verMas"
                        class="self-center min-h-11 px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[13.5px] font-semibold hover:border-primario">Ver más tickets</button>
            @endif
        </div>
    @endif
</x-admin-soporte.pagina>
