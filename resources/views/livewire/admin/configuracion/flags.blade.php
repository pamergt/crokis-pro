{{--
    Configuración → Feature flags: las funciones de la plataforma. Encender y
    apagar es del modo edición; el alcance de cada una tiene su propia ventana.
    El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-w-0 flex flex-col gap-3" x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">

    @if ($editando)
        <x-admin-configuracion.avisos-de-edicion />
    @endif

    <x-admin-configuracion.nota>{{ $encendidas }} de {{ $total }} funciones están encendidas. Los cambios aplican a todos los talleres en cuanto recarguen; para probar con unos pocos, dejalas en "equipo interno".</x-admin-configuracion.nota>

    <div class="flex flex-col gap-2">
        @foreach ($lista as $flag)
            @php($encendida = $encendidos[$flag->clave] ?? $flag->encendido)

            <div wire:key="flag-{{ $flag->clave }}"
                 class="flex flex-wrap items-center gap-3 px-[14px] py-[13px] rounded-[11px] border-[1.5px] {{ $encendida ? 'bg-superficie-clara border-primario-linea' : 'bg-white border-borde' }}">
                <x-admin-configuracion.interruptor :encendido="$encendida" :habilitado="$editando" :etiqueta="$flag->etiqueta" wire:click="alternar('{{ $flag->clave }}')" />

                <div class="flex-1 min-w-[170px] flex flex-col gap-0.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[13px] font-semibold text-tinta">{{ $flag->etiqueta }}</span>
                        <x-admin-configuracion.clave>{{ $flag->clave }}</x-admin-configuracion.clave>
                    </div>
                    <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">{{ $flag->descripcion }}</span>
                </div>

                <div class="flex-none flex flex-col items-end gap-0.5">
                    <span class="px-[9px] py-[3px] rounded-full text-[10.5px] font-semibold whitespace-nowrap {{ $encendida ? 'bg-exito-suave text-exito' : 'bg-superficie text-tinta-suave' }}">{{ $encendida ? 'Encendida' : 'Apagada' }}</span>
                    <button type="button" wire:click="abrirAlcance('{{ $flag->clave }}')" @disabled(! $editando) aria-label="Cambiar el alcance de {{ $flag->etiqueta }}"
                            class="relative max-w-[220px] text-[10.5px] text-gris text-right tabular-nums enabled:text-primario enabled:hover:underline disabled:cursor-not-allowed max-lg:before:absolute max-lg:before:-inset-x-2 max-lg:before:-inset-y-3.5 max-lg:before:content-['']">{{ $encendida ? $flag->textoDeAlcance() : 'Apagado' }}</button>
                </div>
            </div>
        @endforeach
    </div>

    @if ($lista->isEmpty())
        <x-admin-configuracion.sin-resultados titulo="Ninguna función coincide" />
    @endif

    <x-admin-configuracion.pie :editando="$editando" :puede-gestionar="$puedeGestionar" :talleres="$talleresTotal" />

    @if ($ventana)
        @include('livewire.admin.configuracion.flags.alcance')
    @endif
</div>
