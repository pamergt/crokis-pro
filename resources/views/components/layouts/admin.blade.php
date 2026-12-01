{{--
    Shell del panel interno de Crokis. PROVISIONAL: lo reemplaza el port del
    diseño «Crokis Admin». Datos: App\View\Composers\ShellAdminComposer.
--}}
@props(['seccion' => 'inicio', 'titulo' => null, 'subtitulo' => null])

@php
    $actual = \App\Support\Navegacion\Menu::item('admin', $seccion);
    $titulo ??= $actual['etiqueta'] ?? config('app.name');
@endphp

<x-layouts.base :titulo="$titulo">
    <div class="w-full h-dvh overflow-hidden bg-white flex">
        <aside class="hidden lg:flex flex-[0_0_252px] h-full bg-primario-noche flex-col overflow-hidden">
            <div class="flex-none px-5 pt-[15px] pb-[11px]">
                <img src="{{ asset('img/crokis-pro-blanco.png') }}" alt="crokis pro" class="h-7 w-auto block">
            </div>
            <nav class="flex-1 min-h-0 overflow-auto px-3 pb-2 flex flex-col gap-px">
                @foreach ($menu['principal'] as $item)
                    @php($activo = $item['id'] === $seccion)
                    <a href="{{ $item['url'] }}" class="flex items-center gap-[11px] px-3 py-2 rounded-[9px] no-underline {{ $activo ? 'bg-white/[.12] shadow-[inset_2px_0_0_#FF5A3C] text-white hover:text-white font-semibold' : 'text-[#A8C2C6] hover:text-white font-normal' }}">
                        <x-icono :nombre="$item['icono']" />
                        <span class="text-[14px]">{{ $item['etiqueta'] }}</span>
                    </a>
                @endforeach
            </nav>
        </aside>
        <div class="flex-1 min-w-0 h-full flex flex-col relative">
            <header class="flex-none flex items-center gap-[14px] px-4 py-[10px] lg:px-[22px] lg:py-3 border-b border-borde bg-white">
                <h1 class="m-0 flex-1 text-[21px] font-semibold tracking-[-.01em]">{{ $titulo }}</h1>
                <livewire:compartido.campana />
                <form method="POST" action="{{ route('acceso.salir') }}">
                    @csrf
                    <x-boton variante="neutro" tamano="chico" type="submit">Cerrar sesión</x-boton>
                </form>
            </header>
            <main class="flex-1 min-h-0 overflow-auto bg-white">{{ $slot }}</main>
        </div>
    </div>
</x-layouts.base>
