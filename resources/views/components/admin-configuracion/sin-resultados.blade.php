{{-- Lista filtrada sin coincidencias. --}}
@props(['titulo', 'texto' => 'Probá con otro nombre o borrá la búsqueda.'])

<div {{ $attributes->class('flex flex-col items-center gap-[5px] px-4 py-[30px] border border-borde rounded-xl bg-white text-center') }}>
    <span class="text-[13.5px] font-semibold text-tinta">{{ $titulo }}</span>
    <span class="text-[12px] text-gris">{{ $texto }}</span>
</div>
