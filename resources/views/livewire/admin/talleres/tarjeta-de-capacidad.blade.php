{{-- La carga de un taller esta semana, o por qué no se puede medir. `$tarjeta` es una TarjetaDeCapacidad. --}}
<a href="{{ route('admin.talleres.detalle', $tarjeta->uuid) }}" wire:navigate wire:key="capacidad-{{ $tarjeta->uuid }}"
   class="min-w-0 flex flex-col gap-3 p-[15px] border rounded-[13px] no-underline hover:border-primario {{ $tarjeta->semaforo?->tarjeta() ?? 'bg-white border-borde' }}">
    <span class="flex items-start gap-[11px]">
        <span class="size-[34px] flex-none rounded-[9px] bg-superficie flex items-center justify-center text-[11.5px] font-semibold text-tinta-suave">{{ $tarjeta->iniciales }}</span>
        <span class="flex-1 min-w-0 flex flex-col gap-px">
            <span class="text-[14px] font-semibold text-tinta leading-[1.3] overflow-hidden text-ellipsis whitespace-nowrap">{{ $tarjeta->nombre }}</span>
            <span class="text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $tarjeta->ubicacion }}</span>
        </span>
        @if ($tarjeta->conDatos())
            <span class="flex-none px-[9px] py-1 rounded-full text-[11px] font-semibold whitespace-nowrap {{ $tarjeta->semaforo->pildora() }}">{{ $tarjeta->semaforo->etiqueta() }}</span>
        @endif
    </span>

    @if ($tarjeta->conDatos())
        <span class="flex flex-col gap-[7px]">
            <span class="flex items-baseline justify-between gap-[10px]">
                <span class="text-[22px] font-bold leading-[1.1] tabular-nums {{ $tarjeta->semaforo->porcentaje() }}">{{ $tarjeta->porcentaje }}%</span>
                <span class="text-[11.5px] text-gris tabular-nums">{{ $tarjeta->horasUsadas }} de {{ $tarjeta->horasDeCapacidad }} h por semana</span>
            </span>
            <span class="block h-[9px] rounded-full bg-borde-tenue overflow-hidden" aria-hidden="true">
                <span class="block h-full rounded-full {{ $tarjeta->semaforo->barra() }}" style="width:{{ min(100, $tarjeta->porcentaje) }}%"></span>
            </span>
            <span class="text-[12px] leading-[1.45] text-tinta-suave text-pretty">{{ $tarjeta->lectura() }}</span>
        </span>

        <span class="flex flex-wrap gap-[14px] py-[11px] border-y border-borde-suave">
            @foreach ([
                ['Pedidos este mes', (string) $tarjeta->pedidosDelMes, false],
                ['Horas libres', $tarjeta->horasLibres().' h', false],
                ['Entregas tarde', $tarjeta->entregasTarde.'%', $tarjeta->entregasTarde >= \App\Services\Plataforma\Talleres\CapacidadDeTalleres::ENTREGAS_TARDE_ALTAS],
            ] as [$etiqueta, $valor, $alerta])
                <span class="flex flex-col gap-px">
                    <span class="text-[11px] text-gris">{{ $etiqueta }}</span>
                    <span class="text-[13px] font-semibold tabular-nums {{ $alerta ? 'text-coral-fuerte' : 'text-tinta' }}">{{ $valor }}</span>
                </span>
            @endforeach
        </span>

        <span class="flex flex-col gap-2">
            <span class="text-[11px] font-semibold tracking-[.06em] uppercase text-gris">Por técnica</span>
            @foreach ($tarjeta->tecnicas as $tecnica)
                <span class="flex items-center gap-[10px]">
                    <span class="flex-none w-[78px] lg:w-24 text-[12px] text-tinta overflow-hidden text-ellipsis whitespace-nowrap" title="{{ $tecnica->nombre }}">{{ $tecnica->nombre }}</span>
                    <span class="flex-1 min-w-0 block h-[7px] rounded-full bg-borde-tenue overflow-hidden" aria-hidden="true">
                        <span class="block h-full rounded-full {{ $tecnica->barra() }}" style="width:{{ min(100, $tecnica->porcentaje()) }}%"></span>
                    </span>
                    <span class="flex-none text-[11px] text-gris tabular-nums whitespace-nowrap">{{ $tecnica->horasUsadas }}/{{ $tecnica->horasDeCapacidad }} h · {{ $tecnica->porcentaje() }}%</span>
                </span>
            @endforeach
        </span>
    @else
        <span class="flex items-center gap-[9px] p-[13px] rounded-[11px] bg-superficie-clara border border-dashed border-[#DCE7E7]">
            <x-icono nombre="reloj" tamano="15" trazo="2" class="text-gris-suave" />
            <span class="flex-1 min-w-0 text-[12px] leading-[1.45] text-gris text-pretty">{{ $tarjeta->nota }}</span>
        </span>
    @endif
</a>
