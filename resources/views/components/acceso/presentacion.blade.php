{{--
    Cabecera de la tarjeta en «Recuperar contraseña» y «Activar cuenta»:
    logo (móvil), ícono de estado, insignia, título y bajada, con las medidas
    de esos prototipos (distintas de las del login, que usa <x-acceso.encabezado>).

    icono:  correo | listo | alerta (círculo de 60px sobre el título)
    tamano: normal (25/28px) | compacto (24/27px, el de «Activar cuenta»)
    Slots:  `insignia` (píldora sobre el título) y el slot por defecto, que
            queda debajo de la bajada (el aviso «Entrando a tu taller…»).

    `leading-[normal]`: en estos prototipos el texto sin interlineado propio
    usa el del navegador, no el 1.5 de Tailwind (las vistas hacen lo mismo).
--}}
@props(['titulo', 'texto', 'icono' => null, 'tamano' => 'normal'])

@php
    $circulos = [
        'correo' => 'bg-primario-suave text-primario',
        'listo' => 'bg-exito-suave text-exito',
        'alerta' => 'bg-ambar-suave text-ambar-fuerte',
    ];

    $titulos = [
        'normal' => 'text-[25px] lg:text-[28px] leading-[1.2]',
        'compacto' => 'text-[24px] lg:text-[27px] leading-[1.22]',
    ];
@endphp

<div {{ $attributes->class('flex flex-col items-center gap-4 text-center leading-[normal]') }}>
    <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-[30px] w-auto block lg:hidden">

    @if ($icono)
        <div class="size-[60px] mt-0.5 rounded-full flex items-center justify-center {{ $circulos[$icono] }}">
            @if ($icono === 'correo')
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="4.5" width="19" height="15" rx="2.5"></rect><path d="m3 7 9 6.5L21 7"></path></svg>
            @elseif ($icono === 'listo')
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
            @else
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.6 1.9 18a2 2 0 0 0 1.7 3h16.8a2 2 0 0 0 1.7-3L13.7 3.6a2 2 0 0 0-3.4 0Z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
            @endif
        </div>
    @endif

    {{ $insignia ?? '' }}

    <div class="flex flex-col gap-[7px]">
        <h1 class="m-0 font-semibold tracking-[-.01em] text-tinta text-pretty {{ $titulos[$tamano] }}">{{ $titulo }}</h1>
        <p class="m-0 text-[14.5px] leading-[1.55] text-gris text-pretty">{{ $texto }}</p>
    </div>

    {{ $slot }}
</div>
