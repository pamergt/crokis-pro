{{-- Tarjeta de una sección de Reportes: título, línea de apoyo y contenido. --}}
@props(['titulo', 'subtitulo'])

<section {{ $attributes->class('min-w-0 flex flex-col gap-[15px] p-[18px] border border-borde rounded-2xl') }}>
    <div class="flex flex-col gap-[3px]">
        <h2 class="m-0 text-[15.5px] font-semibold">{{ $titulo }}</h2>
        <span class="text-[12.5px] text-gris">{{ $subtitulo }}</span>
    </div>
    {{ $slot }}
</section>
