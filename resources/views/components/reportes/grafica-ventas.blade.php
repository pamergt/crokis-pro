{{--
    «Ventas en el tiempo»: gráfica de líneas en SVG generado en el servidor.
    $serie (SerieDeVentas), $trazado (TrazadoDeLinea) y la etiqueta del rango.
    El lienzo es de 620 × 200 y se estira al ancho de la tarjeta, como en el diseño.
--}}
@props(['serie', 'trazado', 'rango'])

@use('App\Services\Clientes\FormatoDeDinero')

@php($paso = $serie->pasoDeEtiquetas())

<section class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex flex-col gap-[3px]">
            <h2 class="m-0 text-[15.5px] font-semibold">Ventas en el tiempo</h2>
            <span class="text-[12.5px] text-gris">Facturado por día de entrega, comparado con el periodo anterior</span>
        </div>
        <div class="flex items-center gap-[14px]">
            <span class="flex items-center gap-[7px]">
                <span class="w-[14px] h-[3px] rounded-full bg-primario"></span>
                <span class="text-[12px] text-tinta-suave">{{ $rango }}</span>
            </span>
            <span class="flex items-center gap-[7px]">
                <span class="w-[14px] h-[3px] rounded-full bg-primario-borde"></span>
                <span class="text-[12px] text-tinta-suave">Periodo anterior</span>
            </span>
        </div>
    </div>

    <div class="relative flex flex-col gap-2">
        <svg viewBox="0 0 {{ $trazado::ANCHO }} {{ $trazado::ALTO }}" preserveAspectRatio="none" role="img" aria-label="{{ $serie->descripcion() }}"
             class="w-full h-[180px] lg:h-[210px] block overflow-visible">
            @foreach ($trazado->rejilla as $y)
                <line x1="0" y1="{{ $y }}" x2="{{ $trazado::ANCHO }}" y2="{{ $y }}" stroke="#EFF4F4" stroke-width="1"></line>
            @endforeach
            <polyline points="{{ $trazado->anterior }}" fill="none" stroke="var(--color-primario-borde)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="5 5"></polyline>
            <polygon points="{{ $trazado->area }}" fill="var(--color-primario)" fill-opacity=".1"></polygon>
            <polyline points="{{ $trazado->linea }}" fill="none" stroke="var(--color-primario)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></polyline>
            @foreach ($trazado->puntos as $punto)
                <circle cx="{{ $punto['x'] }}" cy="{{ $punto['y'] }}" r="4.5" fill="#FFFFFF" stroke="var(--color-primario)" stroke-width="2.5"></circle>
            @endforeach
        </svg>
        <div class="flex justify-between gap-[6px]" aria-hidden="true">
            @foreach ($serie->etiquetas as $posicion => $etiqueta)
                <span class="flex-1 min-w-0 text-center text-[11.5px] text-gris tabular-nums overflow-hidden text-ellipsis whitespace-nowrap">{{ $posicion % $paso === 0 ? $etiqueta : '' }}</span>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap gap-[18px] pt-[14px] border-t border-borde-suave">
        @foreach ([
            ['Mejor día', $serie->mejorDiaCentavos, 'text-primario'],
            ['Promedio del periodo', $serie->promedioDiarioCentavos, 'text-tinta'],
            ['Periodo anterior', $serie->totalAnteriorCentavos, 'text-tinta-suave'],
        ] as [$etiqueta, $centavos, $color])
            <span class="flex flex-col gap-px">
                <span class="text-[11.5px] text-gris">{{ $etiqueta }}</span>
                <span class="text-[14px] font-semibold tabular-nums {{ $color }}">{{ FormatoDeDinero::entero($centavos) }}</span>
            </span>
        @endforeach
    </div>
</section>
