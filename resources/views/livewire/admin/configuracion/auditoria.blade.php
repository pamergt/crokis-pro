{{--
    Configuración → Auditoría: la bitácora de acciones sensibles, de solo lectura.
    El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-w-0 flex flex-col gap-3" x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">

    @if ($vacio)
        <div class="flex flex-col items-center gap-[15px] px-6 py-12 border border-borde rounded-[13px] bg-white text-center">
            <div class="size-[88px] rounded-full bg-superficie flex items-center justify-center text-primario">
                <x-icono nombre="registro" tamano="40" trazo="1.7" />
            </div>
            <div class="flex flex-col gap-[7px] max-w-[420px]">
                <span class="text-[19px] font-semibold tracking-[-.01em]">Sin registros todavía</span>
                <span class="text-[14px] leading-[1.6] text-gris text-pretty">Cuando alguien del equipo cree o suspenda un taller, entre como un taller o cambie un plan, va a quedar anotado acá con su nombre y la fecha.</span>
            </div>
        </div>
    @else
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-2">
            <div class="flex-1 min-w-0 flex flex-wrap items-center gap-2">
                @foreach ($chips as $chip)
                    @php($activo = $chip['id'] === $filtro)
                    <button type="button" wire:click="elegir('{{ $chip['id'] }}')" wire:key="chip-{{ $chip['id'] }}" @if ($activo) aria-pressed="true" @else aria-pressed="false" @endif
                            class="flex items-center gap-[7px] min-h-[44px] lg:min-h-[34px] px-[11px] border-[1.5px] rounded-full text-[12px] hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                        @if ($chip['punto'])
                            <span class="size-[6px] rounded-full" style="background:{{ $chip['punto'] }}"></span>
                        @endif
                        {{ $chip['etiqueta'] }}
                        <span class="text-[11px] tabular-nums {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $chip['cantidad'] }}</span>
                    </button>
                @endforeach
            </div>

            <button type="button" wire:click="exportar" wire:loading.attr="disabled" wire:target="exportar"
                    class="flex-none flex items-center gap-[7px] min-h-[44px] lg:min-h-[34px] px-[11px] bg-white text-primario border-[1.5px] border-borde rounded-lg text-[12px] font-semibold hover:border-primario disabled:cursor-progress">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5M4 20h16"></path></svg>
                Exportar registro
            </button>
        </div>

        @if ($aviso)
            <x-admin-configuracion.aviso tipo="error">{{ $aviso }}</x-admin-configuracion.aviso>
        @endif

        <div role="list" aria-label="Registro de auditoría" class="flex flex-col border border-borde rounded-[13px] bg-white overflow-hidden">
            @foreach ($filas as $fila)
                @php($colores = $fila['tipo']->colores())
                <div role="listitem" class="flex gap-[11px] px-[14px] py-3 border-b border-borde-suave last:border-b-0 {{ $fila['tipo']->fondoDeFila() }}">
                    <span class="size-[30px] flex-none rounded-lg flex items-center justify-center" style="background:{{ $colores['bg'] }};color:{{ $colores['fg'] }}">
                        <x-icono :nombre="$fila['tipo']->icono()" tamano="15" trazo="2" />
                    </span>
                    <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold tracking-[.03em] uppercase whitespace-nowrap" style="background:{{ $colores['bg'] }};color:{{ $colores['fg'] }}">{{ $fila['tipo']->etiqueta() }}</span>
                            <span class="text-[12.5px] font-medium text-tinta leading-[1.4] text-pretty">{{ $fila['texto'] }}</span>
                        </div>
                        @if ($fila['detalle'])
                            <span class="text-[11px] text-gris text-pretty [overflow-wrap:anywhere]">{{ $fila['detalle'] }}</span>
                        @endif
                    </div>
                    <div class="flex-none flex flex-col items-end gap-0.5 min-w-0">
                        <span class="text-[11.5px] font-semibold text-tinta-suave whitespace-nowrap">{{ $fila['autor'] }}</span>
                        <span class="text-[11px] text-gris tabular-nums whitespace-nowrap">{{ $fila['fecha'] }}</span>
                    </div>
                </div>
            @endforeach

            @if ($filas === [])
                <div class="flex flex-col items-center gap-[5px] px-5 py-[30px] text-center">
                    <span class="text-[13.5px] font-semibold text-tinta">Ningún registro coincide</span>
                    <span class="text-[12px] text-gris">Probá con otro tipo de acción o borrá la búsqueda.</span>
                </div>
            @endif
        </div>

        @if ($registros->hasPages())
            <nav aria-label="Páginas del registro" class="flex items-center justify-between gap-3">
                <button type="button" wire:click="previousPage" @disabled($registros->onFirstPage())
                        class="min-h-[44px] lg:min-h-[34px] px-[14px] bg-white text-tinta-suave border-[1.5px] border-borde rounded-lg text-[12px] font-semibold enabled:hover:border-primario disabled:text-gris-suave disabled:cursor-not-allowed">Más nuevos</button>
                <span class="text-[11.5px] text-gris tabular-nums">Página {{ $registros->currentPage() }}</span>
                <button type="button" wire:click="nextPage" @disabled(! $registros->hasMorePages())
                        class="min-h-[44px] lg:min-h-[34px] px-[14px] bg-white text-tinta-suave border-[1.5px] border-borde rounded-lg text-[12px] font-semibold enabled:hover:border-primario disabled:text-gris-suave disabled:cursor-not-allowed">Más viejos</button>
            </nav>
        @endif

        <span class="text-[11px] leading-[1.45] text-gris text-pretty">El registro se guarda 24 meses y no se puede editar ni borrar desde el panel.</span>
    @endif
</div>
