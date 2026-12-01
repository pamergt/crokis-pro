{{--
    Usuarios internos: el equipo de Crokis con acceso al panel.
    El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-h-full flex flex-col px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]"
     x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">
    <div class="flex-1 w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col gap-0.5 min-w-0">
                <h2 class="m-0 text-[16px] font-semibold tracking-[-.01em]">Equipo de Crokis</h2>
                <span class="text-[12.5px] text-gris">{{ $resumen }}</span>
            </div>
            @if ($puedeGestionar)
                <button type="button" wire:click="abrirInvitacion"
                        class="flex items-center justify-center gap-2 min-h-[42px] w-full lg:w-auto px-4 bg-primario text-white border-0 rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"></path><path d="M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6M18 8v6M15 11h6"></path></svg>
                    Invitar usuario interno
                </button>
            @endif
        </div>

        @if ($aviso)
            <x-alerta tipo="error">{{ $aviso }}</x-alerta>
        @endif

        @if ($vacio)
            @include('livewire.admin.usuarios-internos.vacio')
        @else
            <div wire:loading.delay wire:target="busqueda" class="w-full">
                @include('livewire.admin.usuarios-internos.cargando')
            </div>

            <div wire:loading.remove.delay wire:target="busqueda" role="list" aria-label="Usuarios internos"
                 class="flex flex-col gap-[9px] lg:gap-0 lg:flex-1 lg:min-h-[262px] lg:border lg:border-borde lg:rounded-[14px] lg:overflow-auto lg:bg-white">
                <div aria-hidden="true" class="hidden lg:grid lg:grid-cols-[minmax(150px,1.2fr)_116px_128px_152px] gap-[10px] min-w-[624px] px-3 py-[10px] bg-superficie border-b border-borde text-[11px] font-semibold tracking-[.07em] uppercase text-gris">
                    <span>Usuario</span>
                    <span>Rol</span>
                    <span class="text-center">Estado</span>
                    <span class="text-right">Acciones</span>
                </div>

                @foreach ($filas as $fila)
                    @include('livewire.admin.usuarios-internos.fila')
                @endforeach

                @if ($filas === [])
                    <div class="flex flex-col items-center gap-[5px] px-4 py-[30px] border border-borde rounded-[12px] bg-white text-center lg:px-5 lg:py-8 lg:border-0 lg:rounded-none lg:bg-transparent">
                        <span class="text-[14px] font-semibold text-tinta">Ningún usuario coincide</span>
                        <span class="text-[12.5px] text-gris">Probá con otro nombre o borrá la búsqueda.</span>
                    </div>
                @endif
            </div>
        @endif
    </div>

    @if ($modal === $this::MODAL_INVITAR)
        @include('livewire.admin.usuarios-internos.invitar')
    @elseif ($edicion)
        @include('livewire.admin.usuarios-internos.editar')
    @endif
</div>
