{{--
    Shell del workspace del taller: sidebar (escritorio), topbar con campana
    y menú de usuario, y barra inferior (móvil).

    Props: `seccion` (id del menú activo), `titulo` y `subtitulo` de la topbar
    (por defecto, los del ítem del menú). Los datos del shell los entrega
    App\View\Composers\ShellTallerComposer, también el color de marca del
    taller (`estiloDeMarca`), que repinta el acento de todo el workspace.
--}}
@props(['seccion' => 'inicio', 'titulo' => null, 'subtitulo' => null])

@php
    $actual = \App\Support\Navegacion\Menu::item('taller', $seccion);
    $titulo ??= $actual['etiqueta'] ?? config('app.name');
    $subtitulo ??= $actual['subtitulo'] ?? null;
    $urlMas = collect($menu['pie'])->firstWhere('id', 'configuracion')['url'] ?? route('taller.cuenta');
    // En móvil, toda sección que no está en la barra inferior vive bajo «Más».
    $masActivo = ! in_array($seccion, array_column($menu['movil'], 'id'), true);
@endphp

<x-layouts.base :titulo="$titulo" :estilo-de-marca="$estiloDeMarca">
    <div class="w-full h-dvh overflow-hidden bg-white flex flex-col">

    {{-- Modo soporte: alguien del equipo de Crokis está dentro de este taller --}}
    @if ($impersonador)
        <div role="status" class="flex-none flex flex-wrap items-center gap-x-[14px] gap-y-1 px-[18px] py-2 lg:px-7 bg-ambar-suave border-b border-ambar-borde text-ambar-fuerte">
            <x-icono nombre="candado" tamano="16" trazo="2" />
            <p class="m-0 flex-1 min-w-[220px] text-[13px] leading-[1.4]">
                <strong class="font-semibold">Modo soporte.</strong>
                Estás en {{ $taller->nombre }} como {{ $impersonador->nombre }}, del equipo de Crokis. La sesión termina a las {{ $impersonacionTermina->timezone(config('app.timezone'))->format('H:i') }}.
            </p>
            <form method="POST" action="{{ route('acceso.impersonacion.terminar') }}">
                @csrf
                <button type="submit" class="min-h-11 lg:min-h-0 px-[14px] py-[6px] rounded-[8px] border border-ambar-fuerte bg-transparent text-[13px] font-semibold text-ambar-fuerte hover:bg-white">Salir del taller</button>
            </form>
        </div>
    @endif

    {{-- Pago vencido: quien ve la facturación sabe cuál y hasta cuándo; el resto solo, si ya es solo lectura --}}
    @if ($cobroVencido || $soloLectura)
        <div role="status" class="flex-none flex flex-wrap items-center gap-x-[14px] gap-y-1 px-[18px] py-2 lg:px-7 bg-ambar-suave border-b border-ambar-borde text-ambar-fuerte">
            <x-icono nombre="reloj" tamano="16" trazo="2" />
            <p class="m-0 flex-1 min-w-[220px] text-[13px] leading-[1.4]">
                @if ($cobroVencido)
                    Tu pago de {{ $cobroVencido->plan }} venció el {{ $cobroVencido->vencioEl->isoFormat('D [de] MMMM [de] YYYY') }}.
                    @if ($cobroVencido->soloLectura)
                        Tu taller está en solo lectura: regularizalo para volver a editar.
                    @else
                        Regularizalo para no perder la edición de tu taller.
                    @endif
                @else
                    <strong class="font-semibold">Solo lectura.</strong>
                    Tu taller está en solo lectura mientras se regulariza un pago de la suscripción. Podés consultar todo; avisale a quien administra la cuenta.
                @endif
            </p>
            @if ($cobroVencido)
                <a href="{{ route('taller.configuracion', 'plan') }}" class="flex items-center min-h-11 lg:min-h-0 px-[14px] py-[6px] rounded-[8px] border border-ambar-fuerte bg-transparent text-[13px] font-semibold text-ambar-fuerte hover:text-ambar-fuerte hover:bg-white no-underline">Ver mi plan</a>
                @inject('instruccionesDePago', 'App\Services\Plataforma\Planes\InstruccionesDePago')
                @if ($instrucciones = $instruccionesDePago->texto())
                    {{-- Cómo pagar: texto plano que escribe Crokis (escapado, con sus saltos de línea), plegado para no alargar el aviso. --}}
                    <details class="basis-full group">
                        <summary class="flex items-center gap-[6px] w-fit min-h-11 lg:min-h-0 cursor-pointer list-none text-[13px] font-semibold marker:hidden [&::-webkit-details-marker]:hidden">
                            Cómo pagar
                            <svg class="transition-transform group-open:rotate-180" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                        </summary>
                        <p class="m-0 pb-1 text-[13px] leading-[1.45] [overflow-wrap:anywhere] whitespace-pre-line">{{ $instrucciones }}</p>
                    </details>
                @endif
            @endif
        </div>
    @endif

    <div class="flex-1 min-h-0 flex">

        {{-- Sidebar (escritorio) --}}
        <aside class="hidden lg:flex flex-[0_0_253px] h-full bg-superficie border-r border-borde flex-col overflow-hidden">
            <div class="flex-none px-5 pt-[15px] pb-[11px]">
                <a href="{{ route('taller.inicio') }}" class="block w-fit">
                    <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-7 w-auto block">
                </a>
            </div>

            <nav aria-label="Módulos" class="flex-1 min-h-0 overflow-auto px-3 pb-2 flex flex-col gap-px">
                @foreach ($menu['principal'] as $item)
                    @php($activo = $item['id'] === $seccion)
                    <a href="{{ $item['url'] }}" @if ($activo) aria-current="page" @endif
                       class="flex items-center gap-[11px] px-3 py-[6px] rounded-[9px] no-underline hover:bg-white {{ $activo ? 'bg-white shadow-[inset_2px_0_0_var(--color-primario)] text-primario hover:text-primario font-semibold' : 'text-gris hover:text-gris font-normal' }}">
                        <x-icono :nombre="$item['icono']" />
                        <span class="text-[14px]">{{ $item['etiqueta'] }}</span>
                        @if (($insignias[$item['id']] ?? 0) > 0)
                            <span class="ml-auto min-w-5 h-5 px-[6px] rounded-[99px] bg-coral text-white text-[11.5px] font-semibold flex items-center justify-center">{{ $insignias[$item['id']] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="flex-none p-[9px] border-t border-borde flex flex-col gap-0.5">
                @foreach ($menu['pie'] as $item)
                    @php($activo = $item['id'] === $seccion)
                    <a href="{{ $item['url'] }}" @if ($activo) aria-current="page" @endif
                       class="flex items-center gap-[11px] px-3 py-2 rounded-[9px] no-underline hover:bg-white {{ $activo ? 'bg-white text-primario hover:text-primario font-semibold' : 'text-gris hover:text-gris font-normal' }}">
                        <x-icono :nombre="$item['icono']" />
                        <span class="text-[14px]">{{ $item['etiqueta'] }}</span>
                    </a>
                @endforeach
            </div>
        </aside>

        <div class="flex-1 min-w-0 h-full flex flex-col relative">

            {{-- Topbar --}}
            <header class="flex-none flex items-center gap-[14px] px-[18px] py-3 lg:px-7 lg:py-4 border-b border-borde bg-white">
                <a href="{{ route('taller.inicio') }}" class="flex-none lg:hidden">
                    <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-6 w-auto block">
                </a>

                <div class="hidden lg:flex flex-[1_1_auto] min-w-[190px] flex-col gap-0.5">
                    <h1 class="m-0 text-[21px] font-semibold tracking-[-.01em] leading-tight text-pretty">{{ $titulo }}</h1>
                    @if ($subtitulo)
                        <p class="m-0 text-[13px] leading-[1.4] text-gris whitespace-nowrap overflow-hidden text-ellipsis">{{ $subtitulo }}</p>
                    @endif
                </div>
                <span class="lg:hidden flex-1 min-w-0 text-[16px] font-semibold overflow-hidden text-ellipsis whitespace-nowrap">{{ $titulo }}</span>

                <livewire:compartido.campana />

                {{-- Menú de usuario --}}
                <div class="relative flex-none order-1 lg:order-none" x-data="{ abierto: false }" x-on:keydown.escape.window="abierto = false" x-on:click.outside="abierto = false">
                    <button type="button" x-on:click="abierto = !abierto" aria-label="Menú de usuario" x-bind:aria-expanded="abierto"
                            class="flex items-center justify-center lg:justify-start gap-[9px] size-11 lg:w-auto lg:h-[46px] lg:px-3 border-[1.5px] rounded-[10px] hover:border-primario"
                            x-bind:class="abierto ? 'bg-superficie border-primario' : 'bg-white border-borde'">
                        <span class="size-7 rounded-full bg-primario-suave flex items-center justify-center overflow-hidden text-[11.5px] font-semibold text-primario">
                            @if ($usuario->foto_ruta)
                                <img src="{{ asset('storage/'.$usuario->foto_ruta) }}" alt="" class="size-full object-cover">
                            @else
                                {{ $usuario->iniciales() }}
                            @endif
                        </span>
                        <span class="hidden lg:flex flex-col items-start gap-px">
                            <span class="text-[12.5px] font-semibold leading-[1.2] text-tinta">{{ $usuario->nombre }}</span>
                            <span class="text-[11px] leading-[1.2] text-gris">{{ $taller->nombre }}</span>
                        </span>
                        <svg class="hidden lg:block" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </button>

                    <div x-show="abierto" x-cloak x-transition.opacity.duration.120ms
                         class="absolute z-40 top-full right-0 lg:mt-[10px] w-[262px] bg-white border border-borde rounded-[14px] shadow-flotante overflow-hidden">
                        <div class="flex items-center gap-[11px] px-4 py-[15px] border-b border-borde">
                            <span class="size-[38px] flex-none rounded-[10px] bg-primario-suave flex items-center justify-center overflow-hidden text-[13px] font-semibold text-primario">
                                @if ($taller->logo_ruta)
                                    <img src="{{ asset('storage/'.$taller->logo_ruta) }}" alt="" class="size-full object-contain">
                                @else
                                    {{ $taller->iniciales() }}
                                @endif
                            </span>
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="text-[14px] font-semibold text-tinta">{{ $taller->nombre }}</span>
                                <span class="text-[12.5px] text-gris">{{ $usuario->nombre }}@if ($rolCorto) · {{ $rolCorto }}@endif</span>
                            </div>
                        </div>
                        <div class="flex flex-col p-2">
                            <a href="{{ route('taller.cuenta') }}" class="flex items-center gap-[11px] px-[11px] py-[10px] rounded-[9px] no-underline text-tinta hover:text-tinta hover:bg-superficie">
                                <x-icono nombre="perfil" tamano="17" trazo="1.9" />
                                <span class="text-[13.5px] font-medium">Mi cuenta</span>
                            </a>
                            @unless ($impersonador)
                                <a href="{{ route('taller.cuenta', 'seguridad') }}" class="flex items-center gap-[11px] px-[11px] py-[10px] rounded-[9px] no-underline text-tinta hover:text-tinta hover:bg-superficie">
                                    <x-icono nombre="candado" tamano="17" trazo="1.9" />
                                    <span class="text-[13.5px] font-medium">Cambiar contraseña</span>
                                </a>
                            @endunless
                            @if ($veSucursales)
                                <a href="{{ route('taller.sucursales') }}" class="flex items-center gap-[11px] px-[11px] py-[10px] rounded-[9px] no-underline text-tinta hover:text-tinta hover:bg-superficie">
                                    <x-icono nombre="empresa" tamano="17" trazo="1.9" />
                                    <span class="text-[13.5px] font-medium">Todas las sucursales</span>
                                </a>
                            @endif
                            @if ($tieneVariosTalleres)
                                <a href="{{ route('acceso.talleres') }}" class="flex items-center gap-[11px] px-[11px] py-[10px] rounded-[9px] no-underline text-tinta hover:text-tinta hover:bg-superficie">
                                    <x-icono nombre="cambiar" tamano="17" trazo="1.9" />
                                    <span class="text-[13.5px] font-medium">Cambiar de taller</span>
                                </a>
                            @endif
                            <form method="POST" action="{{ route('acceso.salir') }}">
                                @csrf
                                <button type="submit" class="w-full flex items-center gap-[11px] px-[11px] py-[10px] rounded-[9px] bg-transparent border-0 text-left text-error hover:bg-superficie">
                                    <x-icono nombre="salir" tamano="17" trazo="1.9" />
                                    <span class="text-[13.5px] font-medium">Cerrar sesión</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            {{-- Contenido: cada pantalla define su propio relleno --}}
            <main class="flex-1 min-h-0 overflow-auto bg-white">
                {{ $slot }}
            </main>

            {{-- Barra inferior (móvil) --}}
            <nav aria-label="Módulos" class="lg:hidden flex-none grid grid-flow-col auto-cols-fr gap-0.5 px-2 pt-2 pb-[10px] border-t border-borde bg-white">
                @foreach ($menu['movil'] as $item)
                    @php($activo = $item['id'] === $seccion)
                    <a href="{{ $item['url'] }}" @if ($activo) aria-current="page" @endif
                       class="flex flex-col items-center justify-center gap-1 min-h-[52px] rounded-[10px] no-underline {{ $activo ? 'text-primario hover:text-primario' : 'text-gris hover:text-gris' }}">
                        <span class="relative flex items-center justify-center">
                            <x-icono :nombre="$item['icono']" tamano="21" trazo="1.9" />
                            @if (($insignias[$item['id']] ?? 0) > 0)
                                <span class="absolute -top-[3px] -right-[6px] min-w-4 h-4 px-1 rounded-[99px] bg-coral text-white text-[10px] font-semibold flex items-center justify-center">{{ $insignias[$item['id']] }}</span>
                            @endif
                        </span>
                        <span class="text-[10.5px] {{ $activo ? 'font-semibold' : 'font-normal' }}">{{ $item['etiqueta'] === 'Máquinas y capacidad' ? 'Máquinas' : $item['etiqueta'] }}</span>
                    </a>
                @endforeach
                <a href="{{ $urlMas }}" @if ($masActivo) aria-current="page" @endif
                   class="flex flex-col items-center justify-center gap-1 min-h-[52px] rounded-[10px] no-underline {{ $masActivo ? 'text-primario hover:text-primario' : 'text-gris hover:text-gris' }}">
                    <x-icono nombre="puntos" tamano="21" trazo="1.9" />
                    <span class="text-[10.5px] {{ $masActivo ? 'font-semibold' : 'font-normal' }}">Más</span>
                </a>
            </nav>
        </div>
    </div>
    </div>
</x-layouts.base>
