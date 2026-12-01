{{--
    Chip de un tema del centro de ayuda, con su conteo de preguntas. Los atributos
    (wire:click…) pasan al botón.
    <x-ayuda.tema :activo="$tema === 'pedidos'" :cuenta="4" wire:click="elegirTema('pedidos')">Pedidos y entregas</x-ayuda.tema>
--}}
@props(['activo' => false, 'cuenta'])

<button type="button" aria-pressed="{{ $activo ? 'true' : 'false' }}"
        {{ $attributes->class([
            'flex items-center gap-[7px] min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[13px] hover:border-primario',
            'bg-primario-suave border-primario text-primario font-semibold' => $activo,
            'bg-white border-borde text-tinta font-normal' => ! $activo,
        ]) }}>
    {{ $slot }}
    <span class="text-[12px] {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $cuenta }}</span>
</button>
