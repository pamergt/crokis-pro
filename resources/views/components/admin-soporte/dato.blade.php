{{--
    Una línea «etiqueta … valor» de las fichas del detalle.
    `aviso` pinta el valor de ámbar (por ejemplo, un taller que no está activo).
--}}
@props(['etiqueta', 'valor', 'aviso' => false])

<div class="flex flex-wrap items-baseline justify-between gap-[10px]">
    <span class="text-[12px] text-gris">{{ $etiqueta }}</span>
    <span class="text-[12.5px] font-semibold text-right [overflow-wrap:anywhere] {{ $aviso ? 'text-ambar-fuerte' : 'text-tinta' }}">{{ $valor }}</span>
</div>
