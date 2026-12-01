{{--
    Barra de Producción: pestañas Calendario / Por máquina / Carga, el selector
    de semana y, para quien programa, el botón de la bandeja «sin asignar».

    `cargando` dibuja la barra del skeleton: los controles apagados y sin la
    cifra de la bandeja. El Operario solo tiene el calendario, así que no ve pestañas.
--}}
@props(['vista', 'semana', 'claveDeSemana' => '', 'pestanas' => [], 'bandeja' => false, 'sinAsignar' => null, 'esActual' => true, 'cargando' => false])

@php
    $nombres = ['calendario' => 'Calendario', 'estaciones' => 'Por máquina', 'carga' => 'Carga'];
@endphp

<div class="flex flex-wrap items-center justify-between gap-3">
    @if (count($pestanas) > 1)
        <nav aria-label="Vistas de producción" class="flex p-[3px] bg-superficie border border-borde rounded-[10px] gap-[3px]">
            @foreach ($pestanas as $id)
                @php($activa = $id === $vista)
                <a href="{{ route('taller.produccion', array_filter(['vista' => $id === 'calendario' ? null : $id, 'semana' => $claveDeSemana])) }}" @if ($activa) aria-current="page" @endif
                   class="min-h-[38px] px-[15px] flex items-center rounded-lg text-[13px] font-semibold no-underline {{ $activa ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'bg-transparent text-gris hover:text-gris' }}">
                    @if ($id === 'estaciones')
                        <span class="lg:hidden">Máquinas</span><span class="hidden lg:inline">{{ $nombres[$id] }}</span>
                    @else
                        {{ $nombres[$id] }}
                    @endif
                </a>
            @endforeach
        </nav>
    @endif

    <div class="flex flex-wrap items-center gap-[10px] w-full lg:w-auto {{ count($pestanas) > 1 ? '' : 'lg:ml-auto' }}">
        @if (! $esActual && ! $cargando)
            <button type="button" wire:click="hoy"
                    class="min-h-11 flex-none px-[14px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[13px] font-semibold hover:border-primario">Hoy</button>
        @endif

        <div class="flex-1 min-w-[190px] flex items-center gap-[6px] h-[42px] px-[6px] bg-white border-[1.5px] border-borde rounded-[10px]">
            <button type="button" aria-label="Semana anterior" @if ($cargando) disabled @else wire:click="semanaAnterior" @endif
                    class="size-[30px] flex items-center justify-center bg-transparent rounded-lg text-tinta-suave hover:bg-superficie">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
            </button>
            <span class="flex-1 text-center text-[13px] font-medium text-tinta whitespace-nowrap" aria-live="polite">{{ $semana }}</span>
            <button type="button" aria-label="Semana siguiente" @if ($cargando) disabled @else wire:click="semanaSiguiente" @endif
                    class="size-[30px] flex items-center justify-center bg-transparent rounded-lg text-tinta-suave hover:bg-superficie">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 6 15 12 9 18"></polyline></svg>
            </button>
        </div>

        @if ($sinAsignar !== null && ! $cargando)
            <button type="button" wire:click="alternarBandeja" aria-expanded="{{ $bandeja ? 'true' : 'false' }}"
                    class="flex items-center justify-center gap-[9px] min-h-11 flex-none px-4 text-primario border-[1.5px] rounded-[10px] text-[14px] font-semibold hover:border-primario {{ $bandeja ? 'bg-primario-suave border-primario' : 'bg-white border-borde' }}">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15h16v5H4z"></path><path d="M12 4v7m-3-3 3 3 3-3"></path></svg>
                {{ $sinAsignar }} sin asignar
            </button>
        @endif
    </div>
</div>
