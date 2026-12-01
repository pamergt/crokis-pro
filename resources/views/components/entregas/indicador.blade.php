{{--
    Cifra de la cabecera de Entregas: número grande y su etiqueta.
    `clases` trae fondo, borde y color del número (cada indicador tiene el suyo).
--}}
@props(['valor', 'etiqueta', 'clases'])

<div class="flex flex-col gap-[3px] px-[15px] py-[13px] border rounded-[13px] {{ $clases }}">
    <span class="text-[22px] font-bold tabular-nums leading-[1.15]">{{ $valor }}</span>
    <span class="text-[12.5px] leading-[1.35] text-tinta-suave">{{ $etiqueta }}</span>
</div>
