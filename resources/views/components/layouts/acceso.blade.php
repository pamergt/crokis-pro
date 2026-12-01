{{--
    Marco de las pantallas de acceso (login, código, recuperar, activar).
    Escritorio: panel de marca teal a la izquierda y tarjeta a la derecha.
    Móvil: solo la columna del formulario, con el logo dentro.
--}}
@props([
    'titulo' => null,
    // Marca del panel: `logo` (el login) o `texto` («● CROKIS PRO», el resto de pantallas, que llevan el logo en la tarjeta).
    'marca' => 'logo',
    'panelTitulo' => 'Tu taller ordenado, de la cotización a la entrega.',
    'panelTexto' => 'Órdenes de impresión y bordado, tiempos y entregas en un solo lugar. Cada quien ve lo que le toca hacer.',
])

<x-layouts.base :titulo="$titulo">
    {{-- `leading-[normal]`: los prototipos no fijan interlineado; así coincide al píxel. --}}
    <div class="w-full h-dvh flex items-stretch bg-white overflow-hidden leading-[normal]">

        {{-- Panel de marca (solo escritorio) --}}
        <div class="hidden lg:flex flex-[0_0_calc(42%+88px)] relative bg-primario px-11 py-12 flex-col justify-between overflow-hidden">
            <div class="absolute inset-0 opacity-15 bg-[repeating-linear-gradient(0deg,rgba(255,255,255,.9)_0_1px,transparent_1px_26px),repeating-linear-gradient(90deg,rgba(255,255,255,.9)_0_1px,transparent_1px_26px)]"></div>
            <div class="absolute inset-0 opacity-[.22] bg-[repeating-linear-gradient(45deg,rgba(255,255,255,.5)_0_1px,transparent_1px_78px)]"></div>
            <div class="absolute -right-[100px] top-24 size-[340px] border-2 border-white/20 rounded-full"></div>
            <div class="absolute right-9 -bottom-[150px] size-[280px] border-2 border-white/[.13] rounded-full"></div>

            @if ($marca === 'texto')
                <div class="relative flex items-center gap-[9px]">
                    <div class="size-[10px] rounded-full bg-coral"></div>
                    <span class="text-[13px] font-semibold tracking-[.14em] uppercase text-white/[.82]">crokis pro</span>
                </div>
            @else
                <div class="relative flex items-center">
                    <img src="{{ asset('img/crokis-pro-blanco.png') }}" alt="crokis pro" class="h-12 w-auto block">
                </div>
            @endif
            <div class="relative flex flex-col gap-[26px] max-w-[380px]">
                <h2 class="m-0 text-[37px] leading-[1.16] font-semibold text-white tracking-[-.01em] text-pretty">{{ $panelTitulo }}</h2>
                <p class="m-0 text-[15.5px] leading-[1.6] text-white/[.86]">{{ $panelTexto }}</p>
            </div>
            <p class="relative m-0 text-[13px] text-white/[.62]">Hecho en Guatemala para talleres de Guatemala.</p>
        </div>

        {{-- Columna del formulario --}}
        <div class="flex-1 min-w-0 flex flex-col items-center justify-between gap-6 overflow-auto bg-white px-[22px] pt-[30px] pb-[22px] lg:bg-superficie lg:px-10 lg:pt-11 lg:pb-[26px]">
            <div class="w-full max-w-[430px] m-auto bg-white box-border flex flex-col gap-[26px] lg:max-w-[448px] lg:border lg:border-borde lg:rounded-2xl lg:shadow-tarjeta lg:p-9">
                {{ $slot }}
            </div>

            <div class="flex items-center justify-center gap-2 flex-none">
                <a href="{{ route('legal', 'terminos') }}" class="text-[12.5px] text-gris-suave no-underline hover:text-primario">Términos</a>
                <span class="text-[12.5px] text-gris-linea">·</span>
                <a href="{{ route('legal', 'privacidad') }}" class="text-[12.5px] text-gris-suave no-underline hover:text-primario">Privacidad</a>
                <span class="text-[12.5px] text-gris-linea">·</span>
                <a href="mailto:{{ config('crokis.soporte.correo') }}" class="text-[12.5px] text-gris-suave no-underline hover:text-primario">Ayuda</a>
            </div>
        </div>
    </div>
</x-layouts.base>
