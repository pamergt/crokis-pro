{{-- Capacidad y carga de la semana. `$panorama` viene de Talleres::render(). --}}
@php
    $promedio = $panorama->usoPromedio();
    $horas = static fn (int $cantidad): string => number_format($cantidad).' h';

    // Los cinco totales: etiqueta, valor, ayuda y colores del diseño.
    $totales = [
        ['Capacidad instalada', $horas($panorama->horasInstaladas), 'Suma de los talleres activos, por semana', 'text-tinta', 'bg-white border-borde'],
        ['Uso promedio', $promedio.'%', $horas($panorama->horasUsadas).' programadas de '.$horas($panorama->horasInstaladas), $promedio >= 85 ? 'text-coral-fuerte' : 'text-primario', 'bg-white border-borde'],
        ['Con margen', (string) $panorama->conteo['margen'], 'Pueden tomar más trabajo hoy', 'text-exito', 'bg-white border-exito-borde'],
        ['Ajustados', (string) $panorama->conteo['ajustado'], 'Entre 75% y 90% de su capacidad', 'text-ambar-fuerte', 'bg-[#FFFDF8] border-ambar-borde'],
        ['Saturados', (string) $panorama->conteo['saturado'], 'Arriba del 90%: no meterles más', 'text-coral-fuerte', 'bg-[#FFFAF8] border-coral-borde'],
    ];
@endphp

<div class="flex flex-col gap-[14px]">
    <div class="grid gap-3 grid-cols-[repeat(auto-fit,minmax(140px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
        @foreach ($totales as [$etiqueta, $valor, $ayuda, $color, $caja])
            <div class="min-w-0 flex flex-col gap-1 p-[14px] border rounded-[13px] {{ $caja }}">
                <span class="text-[11.5px] leading-[1.3] text-tinta-suave">{{ $etiqueta }}</span>
                <span class="text-[24px] font-bold leading-[1.1] tabular-nums whitespace-nowrap {{ $color }}">{{ $valor }}</span>
                <span class="text-[11px] leading-[1.4] text-gris text-pretty">{{ $ayuda }}</span>
            </div>
        @endforeach
    </div>

    <div class="flex items-start gap-[10px] px-[15px] py-[13px] rounded-[12px] bg-primario-suave border border-primario-linea">
        <svg class="flex-none mt-px" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
        <span class="flex-1 min-w-0 text-[12.5px] leading-[1.5] text-primario-fuerte text-pretty">{{ $panorama->nota() }}</span>
    </div>

    <div class="grid gap-3 grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(330px,1fr))]">
        @foreach ($panorama->tarjetas as $tarjeta)
            @include('livewire.admin.talleres.tarjeta-de-capacidad')
        @endforeach
    </div>

    @if ($panorama->tarjetas === [])
        <div class="flex flex-col items-center gap-[5px] px-4 py-[30px] border border-borde rounded-[13px] bg-white text-center">
            <span class="text-[14px] font-semibold text-tinta">Ningún taller coincide</span>
            <span class="text-[12.5px] text-gris">Borrá la búsqueda para ver la carga de todos.</span>
        </div>
    @endif

    @if ($panorama->hayMas)
        <x-admin-talleres.ver-mas />
    @endif
</div>
