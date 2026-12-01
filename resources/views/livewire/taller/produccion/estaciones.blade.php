{{--
    Producción → Por máquina: una columna por máquina con su estado (lo ocupado
    de la semana contra sus horas, o su nota si está en mantenimiento) y los
    trabajos que tiene asignados. Cada columna es un destino de `mover`
    (`data-columna="maquina|uuid"`): soltar acá cambia la máquina del trabajo.
--}}
@use('App\Services\Produccion\CargaNivel')
@use('App\Services\Produccion\ProgramadorDestino')

<div class="flex gap-3 overflow-x-auto pb-[6px] items-start">
    @foreach ($datos->estaciones as $estacion)
        @php
            $nivel = $estacion->nivel();
            $saturado = $estacion->activa && $nivel === CargaNivel::Saturado;
            $limite = $estacion->activa && $nivel === CargaNivel::AlLimite;
        @endphp
        <section wire:key="estacion-{{ $estacion->uuid }}" @if ($puedeProgramar) data-columna="{{ ProgramadorDestino::columnaDeLaMaquina($estacion->uuid) }}" @endif
                 aria-label="{{ $estacion->nombre }}"
                 class="flex-none w-[277px] lg:w-[289px] flex flex-col gap-[10px] p-3 rounded-[14px] bg-superficie-clara border-[1.5px] min-h-[220px] {{ $saturado ? 'border-coral-borde' : 'border-borde' }}">
            <div class="flex flex-col gap-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex flex-col gap-0.5 min-w-0">
                        <span class="text-[13px] font-semibold text-tinta leading-[1.3]">{{ $estacion->nombre }}</span>
                        <span class="text-[11.5px] text-gris">{{ $estacion->tecnica }}</span>
                    </div>
                    <span class="text-[11.5px] font-semibold tabular-nums whitespace-nowrap {{ ! $estacion->activa ? 'text-ambar-fuerte' : ($saturado ? 'text-coral-fuerte' : ($limite ? 'text-ambar-fuerte' : 'text-gris')) }}">{{ $estacion->textoDeCarga() }}</span>
                </div>
                @if ($estacion->activa)
                    <div class="h-[6px] rounded-full bg-[#E7EFEF] overflow-hidden">
                        <div class="h-full rounded-full {{ $saturado ? 'bg-coral' : ($limite ? 'bg-ambar' : 'bg-primario') }}" style="width:{{ $estacion->porcentaje() }}%"></div>
                    </div>
                @else
                    <p class="m-0 px-3 py-[10px] rounded-[11px] bg-ambar-suave border border-ambar-borde text-[12px] leading-[1.45] text-ambar-fuerte">{{ $estacion->nota }}</p>
                @endif
            </div>

            @foreach ($estacion->trabajos as $trabajo)
                <x-produccion.trabajo :$trabajo modo="maquina" :opciones="$puedeProgramar ? $opciones : null" />
            @endforeach

            @if ($estacion->trabajos === [] && $estacion->activa)
                <div class="px-3 py-4 border-[1.5px] border-dashed border-[#DCE7E7] rounded-xl text-center">
                    <span class="text-[12px] text-gris">Máquina libre esta semana</span>
                </div>
            @endif
        </section>
    @endforeach
</div>
