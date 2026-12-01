{{-- La lista de talleres: tabla en escritorio, tarjetas en móvil. `$listado` viene de Talleres::render(). --}}
@php($columnas = 'lg:grid-cols-[minmax(200px,1.6fr)_70px_minmax(130px,1fr)_150px_110px_120px]')

{{-- Escritorio --}}
<div class="hidden lg:block border border-borde rounded-[14px] overflow-auto bg-white">
    <div aria-hidden="true" class="min-w-[1032px] grid {{ $columnas }} gap-3 px-4 py-[10px] bg-superficie border-b border-borde text-[11px] font-semibold tracking-[.07em] uppercase text-gris">
        <span>Taller</span>
        <span class="text-center">Usuarios</span>
        <span>Plan</span>
        <span class="text-center">Estado</span>
        <span class="text-right">Alta</span>
        <span class="text-right">Última actividad</span>
    </div>

    @foreach ($listado->filas as $fila)
        <a href="{{ route('admin.talleres.detalle', $fila->uuid) }}" wire:navigate wire:key="taller-{{ $fila->uuid }}"
           class="min-w-[1032px] grid {{ $columnas }} gap-3 items-center px-4 py-[11px] border-b border-borde-suave no-underline hover:bg-superficie-clara {{ $fila->estado === \App\Enums\EstadoTaller::Suspendido ? 'bg-[#FFFAF8]' : 'bg-white' }}">
            <span class="min-w-0 flex items-center gap-[10px]">
                <x-admin-talleres.avatar :estado="$fila->estado" :iniciales="$fila->iniciales" class="size-8 rounded-[9px] text-[11.5px]" />
                <span class="min-w-0 flex flex-col gap-px">
                    <span class="text-[13.5px] font-semibold text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->nombre }}</span>
                    <span class="text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->ubicacion }}</span>
                </span>
            </span>
            <span class="text-[13px] text-tinta tabular-nums text-center">{{ $fila->usuarios }}</span>
            <span class="min-w-0 text-[12.5px] text-tinta-suave overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->plan }}</span>
            <span class="flex justify-center">
                <x-admin-talleres.pildora :estado="$fila->estado" punto class="px-[9px] py-1 text-[11.5px]" />
            </span>
            <span class="text-[12.5px] text-tinta-suave tabular-nums text-right">{{ $fila->alta }}</span>
            <span class="text-[12.5px] tabular-nums text-right {{ $fila->enRiesgo ? 'text-coral-fuerte' : 'text-tinta-suave' }}">{{ $fila->actividad }}</span>
        </a>
    @endforeach

    @if ($listado->filas === [])
        <div class="flex flex-col items-center gap-[5px] px-5 py-[34px] text-center">
            <span class="text-[14px] font-semibold text-tinta">Ningún taller coincide</span>
            <span class="text-[12.5px] text-gris">Probá con otro estado o borrá la búsqueda.</span>
        </div>
    @endif
</div>

{{-- Móvil --}}
<div class="lg:hidden flex flex-col gap-[9px]">
    @foreach ($listado->filas as $fila)
        <a href="{{ route('admin.talleres.detalle', $fila->uuid) }}" wire:navigate wire:key="taller-movil-{{ $fila->uuid }}"
           class="flex flex-col gap-[10px] p-[13px] border border-borde rounded-[13px] no-underline {{ $fila->estado === \App\Enums\EstadoTaller::Suspendido ? 'bg-[#FFFAF8]' : 'bg-white' }}">
            <span class="flex items-center gap-[10px]">
                <x-admin-talleres.avatar :estado="$fila->estado" :iniciales="$fila->iniciales" class="size-[34px] rounded-[9px] text-[12px]" />
                <span class="flex-1 min-w-0 flex flex-col gap-px">
                    <span class="text-[14px] font-semibold text-tinta leading-[1.3]">{{ $fila->nombre }}</span>
                    <span class="text-[12px] text-gris">{{ $fila->ubicacion }}</span>
                </span>
                <x-admin-talleres.pildora :estado="$fila->estado" class="flex-none px-[9px] py-[3px] text-[11px]" />
            </span>
            <span class="flex items-center justify-between gap-[10px] pt-[9px] border-t border-borde-suave">
                <span class="text-[12px] text-tinta-suave">{{ \App\Services\Plataforma\Talleres\FormatoDeTaller::contar($fila->usuarios, 'usuario', 'usuarios') }} · {{ $fila->plan }}</span>
                <span class="text-[12px] tabular-nums {{ $fila->enRiesgo ? 'text-coral-fuerte' : 'text-tinta-suave' }}">{{ $fila->actividad }}</span>
            </span>
        </a>
    @endforeach

    @if ($listado->filas === [])
        <div class="flex flex-col items-center gap-[5px] px-4 py-[30px] border border-borde rounded-[13px] bg-white text-center">
            <span class="text-[14px] font-semibold text-tinta">Ningún taller coincide</span>
            <span class="text-[12.5px] text-gris">Probá con otro estado o borrá la búsqueda.</span>
        </div>
    @endif
</div>

@if ($listado->hayMas)
    <x-admin-talleres.ver-mas />
@endif
