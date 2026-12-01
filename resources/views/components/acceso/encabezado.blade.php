{{-- Cabecera de la tarjeta de acceso: logo (solo móvil), título y bajada. --}}
@props(['titulo', 'texto' => null])

<div class="flex flex-col items-center gap-[14px] text-center">
    <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-[30px] w-auto block lg:hidden">
    {{ $icono ?? '' }}
    <div class="flex flex-col gap-[6px]">
        <h1 class="m-0 text-[25px] lg:text-[28px] leading-[1.2] font-semibold tracking-[-.01em] text-tinta">{{ $titulo }}</h1>
        @if ($texto)
            <p class="m-0 text-[14.5px] leading-normal text-gris text-pretty">{{ $texto }}</p>
        @endif
    </div>
</div>
