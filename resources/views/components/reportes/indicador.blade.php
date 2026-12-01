{{--
    Cifra grande de Reportes con su variación contra el periodo anterior.
    `$indicador` es un App\Services\Reportes\Indicador. Sin periodo anterior
    comparable la variación se dibuja neutra, con una raya, como una sin cambio.
--}}
@props(['indicador'])

@php
    $variacion = $indicador->variacion;
    [$fondo, $color, $flecha] = match (true) {
        $variacion === null || $variacion === 0 => ['bg-superficie', 'text-tinta-suave', 'M5 12h14'],
        $variacion > 0 => ['bg-exito-suave', 'text-exito', 'M12 19V5m-6 6 6-6 6 6'],
        default => ['bg-coral-suave', 'text-coral-fuerte', 'M12 5v14m-6-6 6 6 6-6'],
    };
@endphp

<div class="min-w-0 flex flex-col gap-[9px] p-[18px] border border-borde rounded-2xl bg-white">
    <span class="min-h-9 text-[12.5px] leading-[1.35] font-medium text-tinta-suave">{{ $indicador->etiqueta }}</span>
    <span class="text-[21px] lg:text-[26px] font-bold tracking-[-.01em] text-tinta tabular-nums leading-[1.15] whitespace-nowrap">{{ $indicador->texto() }}</span>
    <div class="flex flex-wrap items-center gap-2">
        <span class="inline-flex items-center gap-[5px] px-2 py-[3px] rounded-full text-[11.5px] font-semibold tabular-nums {{ $fondo }} {{ $color }}"
              @if ($variacion === null) title="Todavía no hay un periodo anterior con qué comparar" @endif>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $flecha }}"></path></svg>
            {{ $variacion === null ? '—' : ($variacion > 0 ? '+' : '').$variacion.'%' }}
        </span>
        <span class="text-[11.5px] text-gris whitespace-nowrap">vs. anterior</span>
    </div>
</div>
