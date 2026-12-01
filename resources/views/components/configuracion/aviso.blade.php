{{--
    Franja de estado arriba de la sección.
    tipo: editando (ámbar) | guardando (teal, con spinner) | error (coral) | exito (verde)
--}}
@props(['tipo'])

@php
    [$colores, $icono] = [
        'editando' => ['bg-ambar-suave border-ambar-borde text-ambar-fuerte', 'lapiz'],
        'guardando' => ['bg-primario-suave border-primario-linea text-primario-fuerte', null],
        'error' => ['bg-coral-suave border-coral-borde text-coral-fuerte', 'alerta'],
        'exito' => ['bg-exito-suave border-exito-borde text-exito-fuerte', 'check'],
    ][$tipo];
@endphp

<div role="{{ $tipo === 'error' ? 'alert' : 'status' }}" {{ $attributes->class(['flex items-center gap-[11px] px-[15px] py-[13px] rounded-xl border', $colores]) }}>
    @if ($icono)
        <x-icono :nombre="$icono" tamano="18" trazo="2" />
    @else
        {{-- Caja de contenido, como en el diseño: el navegador ajusta el borde de 2.5 px a píxeles enteros y la suma cambia con la pantalla. --}}
        <span class="box-content size-[18px] flex-none rounded-full border-[2.5px] border-primario-borde border-t-primario animate-girar [animation-duration:.8s]"></span>
    @endif
    <span class="flex-1 min-w-0 text-[13.5px] leading-[1.45] font-medium text-pretty">{{ $slot }}</span>
</div>
