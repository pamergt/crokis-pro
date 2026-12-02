{{--
    Gráfica «Talleres nuevos por mes». `$grafica` sale de PresentadorDeInicio::grafica(); bajo sus
    cifras van las suscripciones por plan (`$suscripcionesPorPlan`), para no sumar una tarjeta nueva.
--}}
<section aria-labelledby="titulo-altas" class="min-w-0 flex flex-col gap-[14px] p-4 border border-borde rounded-[14px] bg-white">
    <div class="flex flex-wrap items-start justify-between gap-[10px]">
        <div class="flex flex-col gap-0.5">
            <h3 id="titulo-altas" class="m-0 text-[14.5px] font-semibold">Talleres nuevos por mes</h3>
            <span class="text-[12px] text-gris">{{ $grafica['subtitulo'] }}</span>
        </div>
        <div class="flex items-baseline gap-[7px]">
            <span class="text-[19px] font-bold text-tinta tabular-nums">{{ $grafica['total'] }}</span>
            <x-admin-inicio.chip :tono="$grafica['tonoDeVariacion']" tamano="grande">{{ $grafica['variacion'] }}</x-admin-inicio.chip>
        </div>
    </div>

    <div role="img" aria-label="Talleres nuevos por mes: {{ $grafica['descripcion'] }}"
         class="flex items-end gap-[6px] lg:gap-[10px] h-[150px] lg:h-[188px] pt-[6px]">
        @foreach ($grafica['barras'] as $barra)
            <div aria-hidden="true" class="flex-1 min-w-0 flex flex-col items-center gap-[6px] h-full justify-end">
                <span class="text-[11px] font-semibold tabular-nums {{ $barra['enCurso'] ? 'text-tinta-suave' : 'text-tinta' }}">{{ $barra['valor'] }}</span>
                <span class="block w-full rounded-[5px_5px_2px_2px] {{ $barra['enCurso'] ? 'bg-[#66B2BC]' : 'bg-primario' }}" style="height: {{ $barra['altura'] }}%"></span>
                <span class="text-[10.5px] text-gris whitespace-nowrap">{{ $barra['mes'] }}</span>
            </div>
        @endforeach
    </div>

    <dl class="m-0 flex flex-wrap gap-4 pt-3 border-t border-borde-suave">
        @foreach ($grafica['pies'] as $pie)
            <div class="flex flex-col gap-px">
                <dt class="text-[11px] text-gris">{{ $pie['etiqueta'] }}</dt>
                <dd class="m-0 text-[13.5px] font-semibold tabular-nums {{ ['text-tinta', 'text-primario', 'text-tinta-suave'][$loop->index] }}">{{ $pie['valor'] }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($suscripcionesPorPlan !== [])
        <div class="flex flex-col gap-[6px] pt-3 border-t border-borde-suave">
            <h4 class="m-0 text-[11px] font-semibold text-gris">Suscripciones por plan</h4>
            <dl class="m-0 flex flex-wrap gap-x-4 gap-y-[6px]">
                @foreach ($suscripcionesPorPlan as $suscripcion)
                    <div class="flex flex-col gap-px">
                        <dt class="text-[11px] text-gris">{{ $suscripcion['plan'] }}</dt>
                        <dd class="m-0 text-[13.5px] font-semibold tabular-nums text-tinta">{{ $suscripcion['cantidad'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif
</section>
