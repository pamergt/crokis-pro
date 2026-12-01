{{-- «Elegí tu taller»: para quien tiene acceso a más de un taller. --}}
@php
    // Tintes del diseño para el recuadro de iniciales, en rotación.
    $tintes = [
        ['bg-primario-suave', 'text-primario'],
        ['bg-[#FFEDE9]', 'text-[#D6432A]'],
        ['bg-[#F0F4E9]', 'text-[#4A7A2E]'],
    ];
@endphp

<x-layouts.acceso titulo="Elegí tu taller" marca="texto">
    <x-acceso.encabezado logo-siempre titulo="Elegí tu taller" texto="Tenés acceso a varios talleres. Escogé con cuál querés trabajar hoy." />

    <form method="POST" action="{{ route('acceso.talleres') }}" class="flex flex-col gap-3">
        @csrf
        @foreach ($membresias as $membresia)
            @php([$fondo, $letra] = $tintes[$loop->index % count($tintes)])
            <button type="submit" name="taller" value="{{ $membresia->taller->uuid }}"
                    class="flex items-center gap-[14px] w-full text-left p-[14px] bg-white border-[1.5px] border-borde rounded-xl transition-[border-color,box-shadow,transform] duration-[140ms] ease-out hover:border-primario hover:shadow-[0_4px_14px_rgba(14,116,128,.12)] hover:-translate-y-px">
                <span class="size-[46px] flex-none rounded-[11px] flex items-center justify-center text-[16px] font-semibold tracking-[.02em] {{ $fondo }} {{ $letra }}">{{ $membresia->taller->iniciales() }}</span>
                <span class="flex-1 flex flex-col gap-[3px] min-w-0">
                    <span class="text-[15px] font-semibold text-tinta">{{ $membresia->taller->nombre }}</span>
                    <span class="text-[13px] text-gris">{{ $membresia->rol->nombre }}@if ($membresia->taller->municipio_zona || $membresia->taller->departamento) · {{ $membresia->taller->municipio_zona ?? $membresia->taller->departamento }}@endif</span>
                </span>
                <svg class="flex-none" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </button>
        @endforeach
    </form>

    <div class="flex flex-col gap-4">
        <x-acceso.escribinos texto="¿Te falta un taller en la lista?" />
        <form method="POST" action="{{ route('acceso.salir') }}" class="flex justify-center">
            @csrf
            <button type="submit" class="p-0 bg-transparent border-0 text-[13px] font-medium text-gris hover:text-primario">Cerrar sesión</button>
        </form>
    </div>
</x-layouts.acceso>
