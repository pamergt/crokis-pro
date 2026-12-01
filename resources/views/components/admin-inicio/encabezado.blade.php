{{--
    Encabezado del dashboard del panel: título, el resumen de la plataforma y
    «Crear taller» (solo con `urlCrear`: quien no puede crear talleres no lo ve).
    Con `cargando`, el resumen es una barra del skeleton.
--}}
@props(['contexto' => null, 'urlCrear' => null, 'cargando' => false])

<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-col gap-0.5 min-w-0">
        <h2 class="m-0 text-[16px] font-semibold tracking-[-.01em]">Panel interno de Crokis</h2>
        @if ($cargando)
            <span class="h-[18.75px] flex items-center" aria-hidden="true"><span class="block h-[13px] w-[210px] rounded-[5px] bg-borde-tenue animate-pulso [animation-duration:1.3s]"></span></span>
        @elseif ($contexto)
            <span class="text-[12.5px] text-gris">{{ $contexto }}</span>
        @endif
    </div>
    @if ($urlCrear)
        <a href="{{ $urlCrear }}"
           class="flex items-center justify-center gap-2 min-h-[42px] w-full lg:w-auto px-4 bg-primario text-white hover:text-white no-underline border-0 rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
            <x-icono nombre="mas" tamano="16" trazo="2.2" />
            Crear taller
        </a>
    @endif
</div>
