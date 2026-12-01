{{--
    Reportes: el selector de periodo, la fecha del rango y «Exportar», y debajo
    el reporte, que carga aparte con su skeleton (cada rango es un componente
    nuevo). Si el plan del taller no incluye reportes, solo la invitación a mejorarlo.
--}}
<x-reportes.pagina>
    @if (! $incluido)
        <x-reportes.aviso titulo="Tu plan actual no incluye reportes"
                          texto="Con un plan de pago ves cómo va tu producción: ventas en el tiempo, técnicas más pedidas, uso de tus máquinas y qué tan puntual entregás.">
            @if ($puedeVerPlan)
                <x-boton :href="route('taller.configuracion', 'plan')" class="min-h-[48px]! px-[22px]! text-[15px]! hover:translate-y-0!">Mejorar mi plan</x-boton>
            @else
                <p class="m-0 text-[13.5px] leading-[1.5] text-tinta-suave text-pretty">Pedile a quien administra el taller que mejore el plan.</p>
            @endif
        </x-reportes.aviso>
    @else
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div role="group" aria-label="Periodo del reporte" class="flex p-[3px] bg-superficie border border-borde rounded-[10px] gap-[3px]">
                @foreach ($rangos as $opcion)
                    @php($activo = $opcion === $elegido)
                    <button type="button" wire:click="elegirRango('{{ $opcion->value }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                            class="min-h-[38px] px-[14px] border-0 rounded-lg text-[13px] font-semibold {{ $activo ? 'bg-white text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'bg-transparent text-gris' }}">{{ $opcion->etiqueta() }}</button>
                @endforeach
            </div>

            <div class="flex items-center gap-[10px]">
                <span class="text-[12.5px] text-gris whitespace-nowrap">{{ $fechas }}</span>
                <a href="{{ route('taller.reportes.exportar', ['rango' => $elegido->value]) }}"
                   class="flex items-center gap-2 min-h-11 lg:min-h-[42px] px-[15px] bg-white text-primario hover:text-primario border-[1.5px] border-borde hover:border-primario rounded-[10px] text-[13.5px] font-semibold no-underline">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5M4 20h16"></path></svg>
                    Exportar
                </a>
            </div>
        </div>

        <livewire:taller.reportes.contenido :rango="$elegido->value" lazy :wire:key="'reporte-'.$elegido->value" />
    @endif
</x-reportes.pagina>
