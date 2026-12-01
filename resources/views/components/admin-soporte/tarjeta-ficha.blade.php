{{-- Tarjeta blanca de una pantalla de Soporte (conversación, respuesta, ficha del taller, datos). --}}
@props(['gap' => 'gap-3'])

<div {{ $attributes->class(['flex flex-col p-[17px] border border-borde rounded-[14px] bg-white', $gap]) }}>
    {{ $slot }}
</div>
