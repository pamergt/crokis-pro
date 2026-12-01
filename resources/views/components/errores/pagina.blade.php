{{--
    Página completa de «Estados y errores»: logo, dibujo, etiqueta, título,
    texto, acciones y nota de ayuda. La usan los estados del taller
    (errores/estado) y las páginas de error de Laravel (errors/*).

    arte:  pausa | pago | candado | no-encontrado
    tono:  neutro (errores) | ambar (cuenta pausada) | primario (pago pendiente)
    meta:  texto a la derecha del logo; por defecto, el nombre de la aplicación
    Slots: el slot por defecto es el texto; `acciones` (<x-errores.accion>) y `ayuda`.

    Las medidas con clamp() son las del prototipo: todo se encoge en pantallas bajas.
--}}
@props(['titulo', 'etiqueta', 'arte', 'tono' => 'neutro', 'meta' => null])

@php
    $tonos = [
        'neutro' => 'bg-superficie border-borde text-gris',
        'ambar' => 'bg-ambar-suave border-[#F6DCA9] text-ambar-fuerte',
        'primario' => 'bg-primario-suave border-primario-borde text-primario',
    ];
@endphp

<x-layouts.base :titulo="$titulo">
    <div class="w-full h-dvh overflow-auto bg-white flex flex-col leading-[normal]">

        <div class="flex-none flex items-center justify-between gap-4 px-[22px] py-[clamp(12px,2.4vh,20px)] lg:px-10 lg:py-[clamp(14px,2.8vh,26px)]">
            <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-[26px] lg:h-[30px] w-auto block opacity-90">
            <span class="text-[12.5px] font-medium text-gris-suave text-right">{{ $meta ?? config('app.name') }}</span>
        </div>

        <main class="flex-1 min-h-0 overflow-auto px-[22px] pt-[clamp(6px,1.6vh,12px)] pb-[clamp(12px,2.4vh,24px)] lg:px-10 lg:pt-[clamp(8px,2vh,20px)] lg:pb-[clamp(14px,2.8vh,30px)]">
            <div class="w-full max-w-[430px] lg:max-w-[520px] mx-auto flex flex-col items-center gap-[clamp(13px,2.6vh,24px)] lg:gap-[clamp(14px,3vh,26px)] text-center">

                <div class="relative flex-none flex items-center justify-center size-[clamp(88px,19vh,140px)] lg:size-[clamp(96px,22vh,156px)]" aria-hidden="true">
                    <div class="absolute inset-0 rounded-full bg-superficie"></div>
                    <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
                    <div class="absolute top-[clamp(8px,1.8vh,18px)] right-[clamp(10px,2.2vh,22px)] size-[clamp(8px,1.4vh,11px)] lg:size-[clamp(9px,1.6vh,13px)] rounded-full bg-coral"></div>
                    <svg class="relative size-[clamp(44px,9.5vh,70px)] lg:size-[clamp(48px,11vh,78px)]" viewBox="0 0 64 64" fill="none" stroke="#0E7480" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        @switch($arte)
                            @case('pausa')
                                <rect x="10" y="14" width="44" height="36" rx="6"></rect>
                                <line x1="10" y1="24" x2="54" y2="24"></line>
                                <line x1="26" y1="33" x2="26" y2="42"></line>
                                <line x1="38" y1="33" x2="38" y2="42"></line>
                                @break
                            @case('pago')
                                <rect x="8" y="16" width="48" height="32" rx="6"></rect>
                                <line x1="8" y1="27" x2="56" y2="27"></line>
                                <line x1="17" y1="38" x2="30" y2="38"></line>
                                <circle cx="45" cy="38" r="4.5"></circle>
                                @break
                            @case('candado')
                                <rect x="16" y="29" width="32" height="23" rx="6"></rect>
                                <path d="M23 29v-6a9 9 0 0 1 18 0v6"></path>
                                <line x1="32" y1="38" x2="32" y2="43"></line>
                                @break
                            @default
                                <rect x="10" y="13" width="44" height="38" rx="6"></rect>
                                <line x1="10" y1="23" x2="54" y2="23"></line>
                                <path d="M24 33h6.5"></path>
                                <path d="M40 33h-3.5"></path>
                                <path d="M26 42h12"></path>
                        @endswitch
                    </svg>
                </div>

                <div class="flex flex-col items-center gap-3">
                    <span class="inline-flex items-center gap-[7px] px-3 py-[6px] rounded-[999px] border text-[12px] font-semibold tracking-[.06em] uppercase {{ $tonos[$tono] }}">{{ $etiqueta }}</span>
                    <h1 class="m-0 text-[length:clamp(22px,4.4vh,27px)] lg:text-[length:clamp(24px,5vh,34px)] leading-[1.18] font-semibold tracking-[-.02em] text-tinta text-pretty">{{ $titulo }}</h1>
                    <p class="m-0 lg:max-w-[420px] text-[15px] lg:text-[16px] leading-[1.65] text-gris text-pretty">{{ $slot }}</p>
                </div>

                @isset($acciones)
                    <div class="flex flex-col lg:flex-row items-center justify-center gap-3 w-full lg:w-auto">
                        {{ $acciones }}
                    </div>
                @endisset

                @isset($ayuda)
                    <p class="m-0 text-[13px] leading-[1.6] text-gris-suave text-pretty [&_a]:text-primario [&_a]:font-medium [&_a]:no-underline [&_a]:hover:underline">{{ $ayuda }}</p>
                @endisset
            </div>
        </main>

        <div class="flex-none flex items-center justify-center gap-2 px-[22px] pb-[clamp(12px,2.4vh,24px)] lg:px-10 lg:pb-[clamp(14px,2.8vh,30px)]">
            <a href="{{ route('legal', 'terminos') }}" class="text-[12.5px] text-gris-suave no-underline hover:text-primario">Términos</a>
            <span class="text-[12.5px] text-gris-linea">·</span>
            <a href="{{ route('legal', 'privacidad') }}" class="text-[12.5px] text-gris-suave no-underline hover:text-primario">Privacidad</a>
            <span class="text-[12.5px] text-gris-linea">·</span>
            <a href="mailto:{{ config('crokis.soporte.correo') }}" class="text-[12.5px] text-gris-suave no-underline hover:text-primario">Ayuda</a>
        </div>
    </div>
</x-layouts.base>
