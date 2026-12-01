{{--
    Planes → pestaña Cupones: la tabla de cupones o, al crear o ajustar uno, la
    pantalla del cupón. El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="flex-1 w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]"
     x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">

    @if ($editor)
        @include('livewire.admin.planes.editor-de-cupon')
    @elseif ($sinPlanes)
        <x-admin-planes.vacio>
            <a href="{{ route('admin.planes') }}" wire:navigate
               class="flex items-center min-h-[46px] px-5 bg-primario text-white hover:text-white border-0 rounded-[10px] text-[14.5px] font-semibold no-underline shadow-boton hover:brightness-[1.08]">Ir a Planes</a>
        </x-admin-planes.vacio>
    @else
        <x-admin-planes.barra pestana="cupones" :conteos="$conteos">
            @if ($puedeCrear)
                <x-admin-planes.boton-crear wire:click="crear">Crear cupón</x-admin-planes.boton-crear>
            @endif
        </x-admin-planes.barra>

        @if ($aviso)
            <x-alerta tipo="error">{{ $aviso }}</x-alerta>
        @endif

        @if (! $hayCupones)
            <div class="flex flex-col items-center gap-4 px-6 py-12 border border-borde rounded-[14px] bg-white text-center">
                <div class="size-[88px] rounded-full bg-superficie flex items-center justify-center">
                    <x-icono nombre="cupon" tamano="40" trazo="1.7" class="text-primario" />
                </div>
                <div class="flex flex-col gap-[7px] max-w-[420px]">
                    <span class="text-[19px] font-semibold tracking-[-.01em]">Todavía no hay cupones</span>
                    <span class="text-[14px] leading-[1.6] text-gris text-pretty">
                        {{ $soloGratis
                            ? 'Con solo el plan Gratis no hay nada que descontar. Cuando publiqués un plan de pago vas a poder crear cupones.'
                            : 'Los cupones sirven para lanzamientos, ferias y convenios con gremios. Creá uno con su código, su descuento y su vigencia.' }}
                    </span>
                </div>
                @if ($puedeCrear)
                    <button type="button" wire:click="crear"
                            class="min-h-[44px] px-[18px] bg-primario text-white border-0 rounded-[9px] text-[14px] font-semibold hover:brightness-[1.08]">Crear el primer cupón</button>
                @endif
            </div>
        @else
            <div wire:loading.delay wire:target="busqueda" class="w-full">
                @include('livewire.admin.planes.esqueleto')
            </div>

            <div wire:loading.remove.delay wire:target="busqueda" class="border border-borde rounded-[14px] overflow-auto bg-white">
                <div aria-hidden="true" class="min-w-[580px] grid grid-cols-[minmax(140px,1.4fr)_104px_minmax(104px,.9fr)_112px_88px] gap-[10px] px-3 py-[10px] bg-superficie border-b border-borde text-[11px] font-semibold tracking-[.07em] uppercase text-gris">
                    <span>Código</span>
                    <span>Descuento</span>
                    <span>Usos y vigencia</span>
                    <span class="text-center">Estado</span>
                    <span></span>
                </div>

                <div role="list" aria-label="Cupones">
                    @foreach ($filas as $fila)
                        @include('livewire.admin.planes.fila-de-cupon')
                    @endforeach
                </div>

                @if ($filas === [])
                    <div class="flex flex-col items-center gap-[5px] px-5 py-[30px] text-center">
                        <span class="text-[13.5px] font-semibold text-tinta">Ningún cupón coincide</span>
                        <span class="text-[12px] text-gris">Probá con otro código.</span>
                    </div>
                @endif
            </div>

            @if ($hayMas)
                <button type="button" wire:click="mostrarMas"
                        class="self-center min-h-[42px] px-5 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold hover:border-primario">Mostrar más cupones</button>
            @endif
        @endif
    @endif
</div>
