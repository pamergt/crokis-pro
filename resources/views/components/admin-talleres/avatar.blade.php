{{--
    Iniciales de un taller sobre un cuadrado del color de su estado.
    El tamaño y el tipo de letra van en `class`.
--}}
@props(['estado', 'iniciales'])

<span {{ $attributes->class([
    'flex flex-none items-center justify-center font-semibold',
    match ($estado->value) {
        'activo' => 'bg-primario-suave text-primario',
        'pendiente' => 'bg-ambar-suave text-ambar-fuerte',
        default => 'bg-coral-suave text-coral-fuerte',
    },
]) }}>{{ $iniciales }}</span>
