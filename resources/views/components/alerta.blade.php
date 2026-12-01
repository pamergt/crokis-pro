{{--
    Aviso dentro de un formulario.
    tipo: error (rojo) | aviso (ámbar, con título) | exito (verde)
--}}
@props(['tipo' => 'error', 'titulo' => null])

@php
    $estilos = [
        'error' => ['caja' => 'bg-error-suave border-error-borde rounded-[10px] px-[14px] py-[13px] gap-[10px]', 'trazo' => '#E5484D', 'texto' => 'text-error text-[14px] font-medium leading-[1.45]', 'titulo' => 'text-error'],
        'aviso' => ['caja' => 'bg-ambar-suave border-[#F6DCA9] rounded-xl p-[14px] gap-[11px]', 'trazo' => '#A5690A', 'texto' => 'text-[#7A5410] text-[13.5px] leading-normal', 'titulo' => 'text-ambar-fuerte'],
        'exito' => ['caja' => 'bg-exito-suave border-exito-borde rounded-[10px] px-[14px] py-[13px] gap-[10px]', 'trazo' => '#2E9E6B', 'texto' => 'text-exito-fuerte text-[14px] font-medium leading-[1.45]', 'titulo' => 'text-exito-fuerte'],
    ][$tipo];
@endphp

<div role="alert" {{ $attributes->class('flex items-start border '.$estilos['caja']) }}>
    <svg class="flex-none mt-px" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="{{ $estilos['trazo'] }}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        @if ($tipo === 'aviso')
            <circle cx="12" cy="12" r="10"></circle><polyline points="12 7 12 12 15 14"></polyline>
        @elseif ($tipo === 'exito')
            <circle cx="12" cy="12" r="10"></circle><polyline points="8.5 12.5 11 15 15.5 10"></polyline>
        @else
            <circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line>
        @endif
    </svg>
    <div class="flex flex-col gap-1">
        @if ($titulo)
            <p class="m-0 text-[14px] font-semibold {{ $estilos['titulo'] }}">{{ $titulo }}</p>
        @endif
        <p class="m-0 {{ $estilos['texto'] }}">{{ $slot }}</p>
    </div>
</div>
