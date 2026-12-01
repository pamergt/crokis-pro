{{--
    Columna de una fase del tablero de Entregas. Con `soltable` las tarjetas se
    pueden soltar acá (la define `data-columna`, que lee el comportamiento
    `tableroArrastrable`). Sin tarjetas muestra el texto de la fase vacía.
--}}
@props(['fase', 'cantidad', 'soltable' => false])

@php
    $colores = $fase->colores();
@endphp

<section aria-labelledby="fase-{{ $fase->value }}" @if ($soltable) data-columna="{{ $fase->value }}" @endif
         class="flex-none w-[257px] lg:w-[269px] min-h-[225px] box-border flex flex-col gap-[10px] p-[11px] rounded-[14px] bg-superficie-clara border-[1.5px] border-borde">
    <div class="flex items-center gap-2">
        <span class="size-2 flex-none rounded-full" style="background:{{ $colores['punto'] }}" aria-hidden="true"></span>
        <h3 id="fase-{{ $fase->value }}" class="m-0 flex-1 min-w-0 text-[12.5px] font-semibold text-tinta leading-[1.3]">{{ $fase->etiqueta() }}</h3>
        <span class="text-[12px] font-semibold text-gris tabular-nums">{{ $cantidad }}</span>
    </div>

    {{ $slot }}

    @if ($cantidad === 0)
        <div class="px-[10px] py-[14px] border-[1.5px] border-dashed border-[#DCE7E7] rounded-[11px] text-center">
            <span class="text-[11.5px] text-gris leading-[1.4]">{{ $fase->textoVacio() }}</span>
        </div>
    @endif
</section>
