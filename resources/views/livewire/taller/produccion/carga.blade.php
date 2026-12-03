{{--
    Producción → Carga: por técnica, lo programado, lo que falta asignar y lo
    que queda disponible contra las horas de sus máquinas. Con lo pendiente
    incluido, desde el 75 % se avisa y desde el 90 % queda en rojo.
--}}
<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-4 px-4 py-[13px] border border-borde rounded-[14px] bg-superficie-clara">
        <span class="flex items-center gap-2">
            <span class="size-3 rounded-[3px] bg-primario"></span>
            <span class="text-[12.5px] text-tinta-suave">Horas programadas</span>
        </span>
        <span class="flex items-center gap-2">
            <span class="size-[14px] rounded-[3px] border border-[#DCE7E7] bg-[repeating-linear-gradient(45deg,var(--color-primario-borde)_0_4px,#E7EFEF_4px_8px)]"></span>
            <span class="text-[12.5px] text-tinta-suave">Pendiente de asignar</span>
        </span>
        <span class="ml-auto text-[12.5px] text-gris tabular-nums">{{ $datos->carga->horasProgramadas() }} de {{ $datos->carga->capacidadSemanal() }} h ocupadas en el taller</span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(340px,1fr))] gap-[14px]">
        @foreach ($datos->tecnicas as $tecnica)
            @php
                $alta = $tecnica->estaAlta();
                $media = $tecnica->estaMedia();
                $aviso = $tecnica->aviso();
            @endphp
            <div class="flex flex-col gap-3 p-4 border rounded-2xl {{ $alta ? 'bg-[#FFFAF8] border-coral-borde' : 'bg-white border-borde' }}">
                <div class="flex items-start justify-between gap-[10px]">
                    <div class="flex flex-col gap-[3px] min-w-0">
                        <span class="text-[15px] font-semibold text-tinta">{{ $tecnica->nombre }}</span>
                        <span class="text-[12.5px] text-gris">{{ implode(' · ', $tecnica->maquinas) }}</span>
                    </div>
                    <div class="flex-none flex flex-col items-end gap-0.5">
                        <span class="text-[19px] font-bold tabular-nums leading-[1.1] {{ $alta ? 'text-coral-fuerte' : ($media ? 'text-ambar-fuerte' : 'text-primario') }}">{{ $tecnica->porcentaje() }}%</span>
                        <span class="text-[11.5px] text-gris tabular-nums whitespace-nowrap">{{ $tecnica->programado }} de {{ $tecnica->capacidad }} h</span>
                    </div>
                </div>
                <div class="flex h-[14px] rounded-full bg-[#E7EFEF] overflow-hidden">
                    <div class="bg-primario" style="width:{{ $tecnica->anchoProgramado() }}%"></div>
                    <div class="bg-[repeating-linear-gradient(45deg,var(--color-primario-borde)_0_5px,#E7EFEF_5px_10px)]" style="width:{{ $tecnica->anchoPendiente() }}%"></div>
                </div>
                <div class="flex flex-wrap gap-[14px]">
                    @foreach ([['Programado', $tecnica->programado, 'text-primario'], ['Por asignar', $tecnica->porAsignar, 'text-tinta-suave'], ['Disponible', $tecnica->disponible(), 'text-tinta']] as [$etiqueta, $horas, $color])
                        <span class="flex flex-col gap-px">
                            <span class="text-[11.5px] text-gris">{{ $etiqueta }}</span>
                            <span class="text-[13px] font-semibold tabular-nums {{ $color }}">{{ $horas }} h</span>
                        </span>
                    @endforeach
                </div>
                @if ($aviso !== null)
                    <div class="flex items-start gap-[9px] px-3 py-[11px] rounded-[11px] border {{ $alta ? 'bg-coral-suave border-coral-borde text-coral-fuerte' : 'bg-ambar-suave border-ambar-borde text-ambar-fuerte' }}">
                        <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2.5 20h19z"></path><path d="M12 9v5M12 17h.01"></path></svg>
                        <span class="text-[12.5px] leading-[1.45] text-pretty">{{ $aviso }}</span>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
