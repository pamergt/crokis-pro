{{--
    Tarjeta central de Reportes con ilustración: «todavía no hay datos» y
    «tu plan no incluye reportes». El slot son las acciones (botón o nota).
--}}
@props(['titulo', 'texto'])

<div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-28 flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <x-icono nombre="reportes" tamano="52" trazo="1.7" class="relative text-primario" />
    </div>
    <div class="flex flex-col gap-2 max-w-[460px]">
        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">{{ $texto }}</p>
    </div>
    {{ $slot }}
</div>
