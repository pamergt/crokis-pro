{{--
    Talleres: la lista y la capacidad de la semana. El buscador vive en la
    topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-h-full px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]"
     x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">
    <div class="w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">

        @if ($vacio)
            @include('livewire.admin.talleres.vacio')
        @else
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-col gap-0.5 min-w-0">
                        <h2 class="m-0 text-[16px] font-semibold tracking-[-.01em]">Talleres en Crokis</h2>
                        <span class="text-[12.5px] text-gris">{{ $resumen }}</span>
                    </div>
                    @if ($puedeCrear)
                        <a href="{{ route('admin.talleres.crear') }}" wire:navigate
                           class="flex items-center justify-center gap-2 min-h-[42px] w-full lg:w-auto px-4 bg-primario text-white hover:text-white no-underline rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            Crear taller
                        </a>
                    @endif
                </div>

                <nav aria-label="Vistas" class="flex flex-wrap items-center gap-[10px]">
                    <div class="flex p-[3px] bg-superficie border border-borde rounded-[9px] gap-[3px]">
                        @foreach (['lista' => ['Lista', 'Lista de talleres'], 'capacidad' => ['Capacidad', 'Capacidad y carga']] as $clave => [$corta, $larga])
                            <a href="{{ route('admin.talleres', $clave === 'lista' ? [] : $clave) }}" wire:navigate @if ($vista === $clave) aria-current="page" @endif
                               class="flex items-center min-h-[34px] px-[13px] rounded-[7px] text-[12.5px] font-semibold whitespace-nowrap no-underline {{ $vista === $clave ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'text-gris hover:text-gris' }}">
                                <span class="lg:hidden">{{ $corta }}</span><span class="hidden lg:inline">{{ $larga }}</span>
                            </a>
                        @endforeach
                    </div>
                </nav>

                @if ($vista === 'lista')
                    @include('livewire.admin.talleres.filtros')
                @endif
            </div>

            <div wire:loading.delay wire:target="busqueda,estado,orden" class="w-full">
                @include('livewire.admin.talleres.cargando-contenido', ['vista' => $vista])
            </div>

            <div wire:loading.remove.delay wire:target="busqueda,estado,orden" class="flex flex-col gap-[14px]">
                @if ($vista === 'capacidad')
                    @include('livewire.admin.talleres.capacidad')
                @else
                    @include('livewire.admin.talleres.lista')
                @endif
            </div>
        @endif
    </div>
</div>
