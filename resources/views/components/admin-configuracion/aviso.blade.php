{{--
    Franja de estado arriba de la sección.
    tipo: editando (ámbar, con alerta) | guardando (teal, con spinner) | error (coral)
--}}
@props(['tipo'])

@php
    $colores = [
        'editando' => 'bg-ambar-suave border-ambar-borde text-ambar-fuerte',
        'guardando' => 'bg-primario-suave border-primario-linea text-primario-fuerte',
        'error' => 'bg-coral-suave border-coral-borde text-coral-fuerte',
    ][$tipo];
@endphp

<div role="{{ $tipo === 'error' ? 'alert' : 'status' }}" {{ $attributes->class(['flex items-center gap-[10px] px-[14px] py-3 rounded-[11px] border', $colores]) }}>
    @if ($tipo === 'guardando')
        {{-- Caja de contenido, como en el diseño: 17 px de giro más el borde de 2.5 px. --}}
        <span class="box-content size-[17px] flex-none rounded-full border-[2.5px] border-primario-borde border-t-primario animate-girar [animation-duration:.8s]"></span>
    @else
        <x-icono nombre="alerta" tamano="17" trazo="2" />
    @endif
    <span class="flex-1 min-w-0 text-[12.5px] leading-[1.45] font-medium text-pretty">{{ $slot }}</span>
</div>
