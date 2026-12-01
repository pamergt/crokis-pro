{{--
    Ícono de trazo del diseño (config/iconos.php).
    <x-icono nombre="pedidos" tamano="19" trazo="1.85" class="text-primario" />
--}}
@props(['nombre', 'tamano' => 19, 'trazo' => 1.85])

@php($trazos = config("iconos.{$nombre}") ?? throw new InvalidArgumentException("No existe el ícono «{$nombre}»."))

<svg {{ $attributes->class('flex-none') }} width="{{ $tamano }}" height="{{ $tamano }}" viewBox="0 0 24 24" fill="none"
     stroke="currentColor" stroke-width="{{ $trazo }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @foreach (array_filter($trazos) as $trazoD)
        <path d="{{ $trazoD }}"></path>
    @endforeach
</svg>
