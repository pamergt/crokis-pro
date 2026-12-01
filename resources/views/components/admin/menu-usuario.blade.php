{{--
    Menú de usuario de la topbar del panel: quién sos, con qué rol, y la salida.
--}}
@props(['usuario', 'rolNombre' => null])

<div class="relative flex-none order-1 lg:order-none" x-data="{ abierto: false }" x-on:keydown.escape.window="abierto = false" x-on:click.outside="abierto = false">
    <button type="button" x-on:click="abierto = !abierto" aria-label="Menú de usuario" aria-haspopup="true" aria-expanded="false" x-bind:aria-expanded="abierto"
            class="flex items-center justify-center lg:justify-start gap-[9px] size-11 lg:w-auto lg:px-[11px] bg-white border-[1.5px] border-borde rounded-[9px] hover:border-primario aria-expanded:bg-superficie aria-expanded:border-primario">
        <span class="size-[27px] rounded-full bg-primario flex items-center justify-center text-[11px] font-semibold text-white">{{ $usuario->iniciales() }}</span>
        <span class="hidden lg:flex flex-col items-start gap-px">
            <span class="text-[12.5px] font-semibold leading-[1.2] text-tinta">{{ $usuario->nombre }}</span>
            @if ($rolNombre)
                <span class="text-[10.5px] leading-[1.2] text-gris">{{ $rolNombre }}</span>
            @endif
        </span>
        <svg class="hidden lg:block text-gris-suave" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
    </button>

    <div x-show="abierto" x-cloak x-transition.opacity.duration.120ms
         class="absolute z-40 top-[42px] lg:top-[46px] right-0 w-[252px] bg-white border border-borde rounded-[13px] shadow-flotante overflow-hidden">
        <div class="flex items-center gap-[10px] px-[15px] py-[14px] border-b border-borde">
            <span class="size-9 flex-none rounded-[9px] bg-primario flex items-center justify-center text-[12.5px] font-semibold text-white">{{ $usuario->iniciales() }}</span>
            <div class="flex flex-col gap-0.5 min-w-0">
                <span class="text-[13.5px] font-semibold text-tinta">{{ $usuario->nombre }}</span>
                <span class="text-[12px] text-gris">{{ $usuario->correo }}</span>
            </div>
        </div>
        <div class="flex flex-col p-[7px]">
            <form method="POST" action="{{ route('acceso.salir') }}">
                @csrf
                <button type="submit" class="w-full flex items-center gap-[10px] px-[10px] py-[9px] rounded-lg bg-transparent border-0 text-left text-error hover:bg-superficie">
                    <x-icono nombre="salir" tamano="16" trazo="1.9" />
                    <span class="text-[13px] font-medium">Cerrar sesión</span>
                </button>
            </form>
        </div>
    </div>
</div>
