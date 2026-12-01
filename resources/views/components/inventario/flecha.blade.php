{{-- Ícono de un tipo de movimiento (entrada, salida o ajuste): sus dos trazos sobre 24 × 24. --}}
@props(['tipo', 'tamano' => 16])

<svg {{ $attributes->class('flex-none') }} width="{{ $tamano }}" height="{{ $tamano }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @foreach ($tipo->trazos() as $trazo)
        <path d="{{ $trazo }}"></path>
    @endforeach
</svg>
