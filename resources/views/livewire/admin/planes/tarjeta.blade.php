{{-- Tarjeta de un plan. `$tarjeta` viene de ListaDePlanes::tarjeta(). --}}
<div role="listitem" class="min-w-0 flex flex-col gap-3 p-4 border-[1.5px] rounded-[13px] {{ $tarjeta['destacada'] ? 'border-primario-linea' : 'border-borde' }} {{ $tarjeta['visible'] ? 'bg-white' : 'bg-[#FBFDFD]' }}">
    <div class="min-w-0 flex flex-col gap-[3px]">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[15.5px] font-semibold text-tinta">{{ $tarjeta['nombre'] }}</span>
            <span class="px-2 py-[3px] rounded-full text-[10.5px] font-semibold whitespace-nowrap {{ $tarjeta['visible'] ? 'bg-exito-suave text-exito' : 'bg-superficie text-tinta-suave' }}">{{ $tarjeta['visible'] ? 'Visible' : 'Oculto' }}</span>
        </div>
        <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $tarjeta['descripcion'] }}</span>
    </div>

    <div class="flex flex-wrap items-baseline gap-[10px] py-[11px] border-y border-borde-suave">
        <span class="flex flex-col gap-px">
            <span class="text-[10.5px] font-semibold tracking-[.06em] uppercase text-gris">Mensual</span>
            <span class="text-[20px] font-bold text-tinta tabular-nums leading-[1.15] whitespace-nowrap">{{ $tarjeta['mensual'] }}</span>
        </span>
        <span class="flex flex-col gap-px">
            <span class="text-[10.5px] font-semibold tracking-[.06em] uppercase text-gris">Anual</span>
            <span class="text-[15px] font-semibold text-tinta-suave tabular-nums leading-[1.3] whitespace-nowrap">{{ $tarjeta['anual'] }}</span>
        </span>
        @if ($tarjeta['ahorro'])
            <span class="px-2 py-[3px] rounded-full bg-exito-suave text-[11px] font-semibold text-exito whitespace-nowrap">{{ $tarjeta['ahorro'] }}</span>
        @endif
    </div>

    <div class="flex flex-col gap-[6px]">
        @foreach ($tarjeta['limites'] as [$etiqueta, $valor])
            <div class="flex items-baseline justify-between gap-[10px]">
                <span class="text-[11.5px] text-gris">{{ $etiqueta }}</span>
                <span class="text-[12px] font-semibold text-tinta tabular-nums text-right">{{ $valor }}</span>
            </div>
        @endforeach
    </div>

    <div class="flex items-center justify-between gap-[10px] px-[11px] py-[10px] rounded-[10px] bg-superficie-clara border border-borde-suave">
        <span class="text-[11.5px] text-tinta-suave">Talleres suscritos</span>
        <span class="text-[14px] font-bold text-primario tabular-nums">{{ $tarjeta['suscritos'] }}</span>
    </div>

    @if ($puedeGestionar)
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="editar('{{ $tarjeta['uuid'] }}')"
                    class="flex-1 min-w-[96px] min-h-[38px] px-3 bg-white text-primario border-[1.5px] border-borde rounded-lg text-[12.5px] font-semibold hover:border-primario">Editar plan</button>
            <button type="button" wire:click="alternarVisibilidad('{{ $tarjeta['uuid'] }}')" @disabled($tarjeta['bloqueado'])
                    class="flex-1 min-w-[96px] min-h-[38px] px-3 bg-white border-[1.5px] border-borde rounded-lg text-[12.5px] font-semibold enabled:text-primario enabled:hover:border-primario disabled:text-gris-suave disabled:cursor-not-allowed">{{ $tarjeta['visible'] ? 'Ocultar' : 'Publicar' }}</button>
        </div>
    @endif

    @if ($tarjeta['nota'])
        <span class="text-[11px] leading-[1.45] text-ambar-fuerte text-pretty">{{ $tarjeta['nota'] }}</span>
    @endif
</div>
