{{--
    Barra de arriba de las dos vistas: pestañas (Máquinas / Capacidad por
    técnica) y el botón de agregar, que solo ve quien puede gestionar.
--}}
@props(['vista', 'puedeGestionar'])

<div class="flex flex-wrap items-center justify-between gap-3">
    <nav aria-label="Vistas" class="flex p-[3px] bg-superficie border border-borde rounded-[10px] gap-[3px]">
        <a href="{{ route('taller.maquinas') }}" wire:navigate @if ($vista === 'maquinas') aria-current="page" @endif
           class="flex items-center min-h-[38px] px-[15px] rounded-lg text-[13px] font-semibold no-underline {{ $vista === 'maquinas' ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'text-gris hover:text-gris' }}">Máquinas</a>
        <a href="{{ route('taller.maquinas', 'capacidad') }}" wire:navigate @if ($vista === 'capacidad') aria-current="page" @endif
           class="flex items-center min-h-[38px] px-[15px] rounded-lg text-[13px] font-semibold no-underline {{ $vista === 'capacidad' ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'text-gris hover:text-gris' }}">
            <span class="lg:hidden">Capacidad</span><span class="hidden lg:inline">Capacidad por técnica</span>
        </a>
    </nav>

    @if ($puedeGestionar)
        <a href="{{ route('taller.maquinas.nueva') }}" wire:navigate
           class="flex items-center justify-center gap-[9px] min-h-[44px] w-full lg:w-auto px-[18px] bg-primario text-white hover:text-white rounded-[10px] text-[14.5px] font-semibold no-underline shadow-boton hover:brightness-[1.08] hover:-translate-y-px transition-[filter,transform] duration-[140ms] ease-out">
            <x-icono nombre="mas" tamano="17" trazo="2.2" />
            Agregar máquina
        </a>
    @endif
</div>
