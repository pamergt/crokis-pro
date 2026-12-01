{{--
    Shell del panel interno de Crokis: sidebar oscuro (escritorio), topbar con
    buscador, campana y menú de usuario, y barra inferior (móvil).

    Props: `seccion` (id del menú activo), `titulo` y `subtitulo` de la topbar
    (por defecto, la etiqueta del ítem del menú), `tituloCorto` (el título en
    móvil) y `buscador` (el placeholder del buscador de la topbar, con
    `buscadorEtiqueta` como nombre accesible; sin él no se dibuja). El buscador
    solo avisa a la pantalla: ver <x-admin.buscador>.

    Los datos del shell los entrega App\View\Composers\ShellAdminComposer.
--}}
@props([
    'seccion' => 'inicio',
    'titulo' => null,
    'subtitulo' => null,
    'tituloCorto' => null,
    'buscador' => null,
    'buscadorEtiqueta' => null,
])

@php
    $actual = \App\Support\Navegacion\Menu::item('admin', $seccion);
    $titulo ??= $actual['etiqueta'] ?? config('app.name');
@endphp

<x-layouts.base :titulo="$titulo">
    <div class="w-full h-dvh overflow-hidden bg-white flex">

        {{-- Sidebar (escritorio) --}}
        <aside class="hidden lg:flex flex-[0_0_236px] h-full bg-primario-noche flex-col overflow-hidden leading-[normal]">
            <div class="flex-none flex px-[18px] pt-4 pb-[14px]">
                <x-admin.marca clara />
            </div>

            <nav aria-label="Módulos" class="flex-1 min-h-0 overflow-auto px-[10px] pt-1 pb-2 flex flex-col gap-0.5">
                @foreach ($menu['principal'] as $item)
                    @php($activo = $item['id'] === $seccion)
                    <a href="{{ $item['url'] }}" @if ($activo) aria-current="page" @endif
                       class="flex items-center gap-[11px] px-[11px] py-[6px] rounded-lg no-underline {{ $activo ? 'bg-white/[.12] shadow-[inset_2px_0_0_#FF5A3C] text-white hover:text-white font-semibold' : 'text-[#A8C2C6] hover:text-[#A8C2C6] hover:bg-white/[.07] font-normal' }}">
                        <x-icono :nombre="$item['icono']" tamano="18" />
                        <span class="flex-1 min-w-0 text-[13.5px]">{{ $item['etiqueta'] }}</span>
                        @if (($insignias[$item['id']] ?? 0) > 0)
                            <span class="min-w-8 h-[19px] px-[6px] rounded-[99px] bg-coral text-white text-[11px] font-semibold flex items-center justify-center tabular-nums">{{ $insignias[$item['id']] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </aside>

        <div class="flex-1 min-w-0 h-full flex flex-col relative bg-[#FBFDFD]">
            <div class="flex-none h-1 bg-coral"></div>

            {{-- Topbar --}}
            <header class="flex-none flex items-center gap-3 px-4 py-[10px] lg:px-[22px] lg:py-3 border-b border-borde bg-white leading-[normal]">
                <x-admin.marca class="flex-none lg:hidden" />
                <span class="lg:hidden flex-1 min-w-0 text-[15px] font-semibold text-right overflow-hidden text-ellipsis whitespace-nowrap">{{ $tituloCorto ?? $titulo }}</span>

                <div class="hidden lg:flex flex-none flex-col gap-px min-w-[130px]">
                    <h1 class="m-0 text-[18px] font-semibold tracking-[-.01em] leading-[1.25]">{{ $titulo }}</h1>
                    @if ($subtitulo)
                        <p class="m-0 text-[12px] leading-[1.35] text-gris whitespace-nowrap">{{ $subtitulo }}</p>
                    @endif
                </div>

                {{-- El hueco del buscador se conserva aunque la pantalla no busque nada: así la campana y el menú no se mueven. --}}
                <div @if ($buscador) role="search" @endif class="hidden lg:flex flex-[1_1_auto] min-w-[170px] max-w-[400px] relative items-center">
                    @if ($buscador)
                        <x-admin.buscador :placeholder="$buscador" :etiqueta="$buscadorEtiqueta" />
                    @endif
                </div>

                <livewire:compartido.campana variante="admin" />

                <x-admin.menu-usuario :usuario="$usuario" :rol-nombre="$rolNombre" />
            </header>

            {{-- Contenido: cada pantalla define su propio relleno --}}
            <main class="flex-1 min-h-0 overflow-auto">
                {{ $slot }}
            </main>

            {{-- Barra inferior (móvil) --}}
            <nav aria-label="Módulos" class="lg:hidden flex-none grid grid-flow-col auto-cols-fr gap-0.5 px-[6px] pt-[7px] pb-[9px] border-t border-borde bg-primario-noche leading-[normal]">
                @foreach ($menu['movil'] as $item)
                    @php($activo = $item['id'] === $seccion)
                    <a href="{{ $item['url'] }}" @if ($activo) aria-current="page" @endif
                       class="flex flex-col items-center justify-center gap-[3px] min-h-[50px] rounded-[9px] no-underline {{ $activo ? 'bg-white/[.14] text-white hover:text-white' : 'text-[#A8C2C6] hover:text-[#A8C2C6]' }}">
                        <x-icono :nombre="$item['icono']" tamano="20" trazo="1.9" />
                        <span class="text-[10px] {{ $activo ? 'font-semibold' : 'font-normal' }}">{{ $item['corta'] }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </div>
</x-layouts.base>
