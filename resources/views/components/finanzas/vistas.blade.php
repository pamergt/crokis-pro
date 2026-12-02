{{--
    Control segmentado bajo el título de Finanzas: «Cobros» y «Gastos». Solo lo ve quien puede
    ver los gastos (`finanzas.ver`); quien no, ve los cobros sin control, como siempre.
    Mismo molde que el selector de periodo de Reportes, con enlaces (cada vista es una página).

    actual: cobros | gastos
--}}
@props(['actual' => 'cobros'])

@can('finanzas.ver')
    <nav aria-label="Vista de Finanzas" class="self-start flex p-[3px] bg-superficie border border-borde rounded-[10px] gap-[3px]">
        @foreach (['cobros' => ['Cobros', 'taller.finanzas'], 'gastos' => ['Gastos', 'taller.finanzas.gastos']] as $vista => [$etiqueta, $ruta])
            @php($activa = $vista === $actual)
            <a href="{{ route($ruta) }}" wire:navigate @if ($activa) aria-current="page" @endif
               class="flex items-center min-h-11 lg:min-h-[38px] px-[14px] rounded-lg text-[13px] font-semibold no-underline {{ $activa ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'bg-transparent text-gris hover:text-tinta' }}">{{ $etiqueta }}</a>
        @endforeach
    </nav>
@endcan
