{{--
    Producción → Calendario: una columna por día de la semana con sus trabajos,
    la barra de lo ocupado contra las horas del taller y, si pasa de la
    capacidad, la píldora «Saturado» o «Al límite». Cada columna es un destino
    de `mover` (`data-columna="dia|fecha"`); un día cerrado dice «Taller cerrado».
    El Operario ve solo lo suyo: sin barras de carga del taller.
--}}
@use('App\Services\Produccion\CalendarioSemana')
@use('App\Services\Produccion\CargaNivel')
@use('App\Services\Produccion\ProgramadorDestino')

<div class="flex gap-[10px] overflow-x-auto pb-[6px] items-stretch">
    @foreach ($datos->dias as $dia)
        @php
            $nivel = $dia->nivel();
            $saturado = $veTodo && $nivel === CargaNivel::Saturado;
            $limite = $veTodo && $nivel === CargaNivel::AlLimite;
        @endphp
        <section wire:key="dia-{{ $dia->fecha->toDateString() }}" @if ($puedeProgramar) data-columna="{{ ProgramadorDestino::columnaDelDia($dia->fecha) }}" @endif
                 aria-label="{{ CalendarioSemana::nombreLargo($dia->fecha) }}"
                 class="flex-none w-[233px] min-w-[233px] lg:flex-[1_1_0] lg:w-auto lg:min-w-[auto] flex flex-col gap-[10px] p-[11px] rounded-[14px] border-[1.5px] min-h-[260px] {{ $saturado ? 'bg-[#FFFAF8] border-coral-borde' : 'bg-superficie-clara border-borde' }}">
            <div class="flex flex-col gap-2">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="flex items-baseline gap-[6px]">
                        <span class="text-[12.5px] font-semibold {{ $dia->estaAbierto() ? 'text-tinta' : 'text-gris' }}">{{ $dia->nombre() }}</span>
                        <span class="text-[12.5px] text-gris tabular-nums">{{ $dia->fecha->day }}</span>
                    </span>
                    @if ($saturado || $limite)
                        <span class="inline-flex px-[7px] py-0.5 rounded-full text-[10px] font-semibold tracking-[.03em] uppercase {{ $saturado ? 'bg-coral-suave text-coral-fuerte' : 'bg-ambar-suave text-ambar-fuerte' }}">{{ $nivel->etiqueta() }}</span>
                    @endif
                </div>
                @if ($veTodo)
                    <div class="h-[6px] rounded-full bg-[#E7EFEF] overflow-hidden">
                        <div class="h-full rounded-full {{ $saturado ? 'bg-coral' : ($limite ? 'bg-ambar' : 'bg-primario') }}" style="width:{{ $dia->porcentaje() }}%"></div>
                    </div>
                    <span class="text-[11.5px] text-gris tabular-nums">{{ $dia->textoDeCarga() }}</span>
                @else
                    <span class="text-[11.5px] text-gris tabular-nums">{{ ! $dia->estaAbierto() ? 'Sin turno' : ($dia->usadas > 0 ? $dia->usadas.' h tuyas' : 'Sin tareas') }}</span>
                @endif
            </div>

            @foreach ($dia->trabajos as $trabajo)
                <x-produccion.trabajo :$trabajo modo="dia" :opciones="$puedeProgramar ? $opciones : null" />
            @endforeach

            @if ($dia->trabajos === [])
                <div class="flex-1 flex items-center justify-center px-2 py-[14px] border-[1.5px] border-dashed border-[#DCE7E7] rounded-[11px] text-center">
                    <span class="text-[12px] text-gris leading-[1.4]">{{ ! $dia->estaAbierto() ? 'Taller cerrado' : ($puedeProgramar ? 'Soltá un trabajo acá' : 'Sin tareas este día') }}</span>
                </div>
            @endif
        </section>
    @endforeach
</div>
