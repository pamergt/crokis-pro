{{-- Skeleton de una sección de Configuración mientras carga: tres tarjetas con un título y dos campos. --}}
<div class="min-w-0 flex flex-col gap-3" aria-hidden="true">
    @foreach (['w-[44%]', 'w-[58%]', 'w-[38%]'] as $ancho)
        <div class="flex flex-col gap-[10px] p-4 border border-borde rounded-[13px] bg-white">
            <x-esqueleto class="h-[13px] rounded-[5px]! [animation-duration:1.3s] {{ $ancho }}" />
            <x-esqueleto class="h-[42px] rounded-[9px]! [animation-duration:1.3s]" />
            <x-esqueleto class="h-[42px] rounded-[9px]! [animation-duration:1.3s]" />
        </div>
    @endforeach
</div>
