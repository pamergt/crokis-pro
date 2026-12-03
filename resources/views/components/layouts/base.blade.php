{{--
    Esqueleto HTML común a toda la aplicación.

    `estiloDeMarca`: el bloque `:root{--color-primario…}` del color de marca del taller (lo calcula
    App\Support\Marca\PaletaDeMarca y solo lo entrega el layout del workspace). Sin él, no se emite
    nada y el acento es el de siempre.
--}}
@props(['titulo' => null, 'cuerpo' => 'bg-white', 'estiloDeMarca' => null])

<!DOCTYPE html>
<html lang="es-GT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ filled($titulo) ? $titulo.' · ' : '' }}{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if (filled($estiloDeMarca))
        {{-- Solo variables con valores #rrggbb calculados, nunca texto de la persona: va sin escapar a propósito. --}}
        <style>{!! $estiloDeMarca !!}</style>
    @endif
    @livewireStyles
</head>
<body class="m-0 font-sans text-tinta {{ $cuerpo }}">
    {{ $slot }}

    {{-- Sin red: el navegador no puede hablar con el servidor y lo que se haga no se guarda. --}}
    <div x-data="sinConexion" x-cloak x-show="sinConexion" x-transition.opacity role="status" aria-live="polite"
         class="fixed inset-x-3 bottom-[84px] lg:inset-x-auto lg:right-5 lg:bottom-5 lg:w-[380px] z-[100] flex items-start gap-[11px] px-4 py-[13px] rounded-xl bg-primario-noche text-white shadow-flotante">
        <svg class="flex-none mt-px" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="2" y1="2" x2="22" y2="22"></line><path d="M8.5 16.5a5 5 0 0 1 7 0"></path><path d="M2 8.8a15 15 0 0 1 4.2-2.5"></path><path d="M10.7 5.1A15 15 0 0 1 22 8.8"></path><path d="M5 12.9a10 10 0 0 1 5.2-2.7"></path><path d="M13.9 10.4A10 10 0 0 1 19 12.9"></path><line x1="12" y1="20" x2="12.01" y2="20"></line></svg>
        <div class="flex flex-col gap-0.5">
            <span class="text-[13.5px] font-semibold">Sin conexión</span>
            <span class="text-[12.5px] leading-[1.4] text-primario-borde">Revisá tu internet. Lo que hagas ahora no se guarda hasta que vuelva.</span>
        </div>
    </div>

    @livewireScripts
</body>
</html>
