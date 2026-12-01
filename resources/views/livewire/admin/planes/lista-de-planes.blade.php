{{--
    Planes → pestaña Planes: las tarjetas de los planes o, al crear o editar, la
    pantalla del plan. El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="flex-1 w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]"
     x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">

    @if ($editor)
        @include('livewire.admin.planes.editor-de-plan')
    @elseif (! $hayPlanes)
        <x-admin-planes.vacio>
            @if ($puedeGestionar)
                <button type="button" wire:click="crear"
                        class="min-h-[46px] px-5 bg-primario text-white border-0 rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08]">Crear plan</button>
            @endif
        </x-admin-planes.vacio>
    @else
        <x-admin-planes.barra pestana="planes" :conteos="$conteos">
            @if ($puedeGestionar)
                <x-admin-planes.boton-crear wire:click="crear">Crear plan</x-admin-planes.boton-crear>
            @endif
        </x-admin-planes.barra>

        @if ($aviso)
            <x-alerta tipo="error">{{ $aviso }}</x-alerta>
        @endif

        <div class="flex flex-col gap-[14px]">
            @if ($soloGratis)
                <x-admin-planes.aviso amplio>Ahora mismo solo está publicado el plan Gratis: ningún taller paga suscripción, así que no hay cupones ni cobros que administrar.</x-admin-planes.aviso>
            @endif

            <div wire:loading.delay wire:target="busqueda" class="w-full">
                @include('livewire.admin.planes.esqueleto')
            </div>

            <div wire:loading.remove.delay wire:target="busqueda" class="contents">
                <div role="list" aria-label="Planes" class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(268px,1fr))] gap-3">
                    @foreach ($tarjetas as $tarjeta)
                        @include('livewire.admin.planes.tarjeta')
                    @endforeach
                </div>

                @if ($tarjetas === [])
                    <div class="flex flex-col items-center gap-[5px] px-5 py-[30px] border border-borde rounded-[14px] bg-white text-center">
                        <span class="text-[13.5px] font-semibold text-tinta">Ningún plan coincide</span>
                        <span class="text-[12px] text-gris">Probá con otro nombre o con el de un taller suscrito.</span>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
