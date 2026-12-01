{{--
    Barra de arriba de las pestañas de Planes: las tres pestañas con su número
    y, en el slot, el botón de crear de la pestaña (solo lo ve quien puede gestionar).

    `conteos`: ['planes' => n, 'cupones' => n, 'suscripciones' => n]
--}}
@props(['pestana', 'conteos'])

@php($pestanas = ['planes' => 'Planes', 'cupones' => 'Cupones', 'suscripciones' => 'Suscripciones'])

<div class="flex flex-wrap items-center justify-between gap-3">
    <nav aria-label="Secciones de planes" class="flex p-[3px] bg-superficie border border-borde rounded-[9px] gap-[3px]">
        @foreach ($pestanas as $id => $etiqueta)
            @php($activa = $id === $pestana)
            <a href="{{ route('admin.planes', $id === 'planes' ? [] : $id) }}" wire:navigate @if ($activa) aria-current="page" @endif
               class="flex items-center gap-[7px] min-h-[34px] px-3 rounded-[7px] text-[12.5px] font-semibold whitespace-nowrap no-underline {{ $activa ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'text-gris hover:text-gris' }}">
                {{ $etiqueta }}
                <span class="text-[11px] tabular-nums {{ $activa ? 'text-primario' : 'text-gris-suave' }}">{{ $conteos[$id] }}</span>
            </a>
        @endforeach
    </nav>

    {{ $slot }}
</div>
