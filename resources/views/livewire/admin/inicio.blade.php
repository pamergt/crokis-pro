{{--
    Inicio del panel de Crokis: cómo va la plataforma. Los números llegan
    calculados (ver PresentadorDeInicio); acá solo se dibujan.
    `$pantalla`: datos | vacio | error. `leading-[normal]`: el prototipo no fija
    interlineado, así que el texto usa el de la fuente.
--}}
<div class="px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]">
    <div class="w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">

        <x-admin-inicio.encabezado :$contexto :$urlCrear />

        @if ($pantalla === 'error')
            @include('livewire.admin.inicio.error')
        @elseif ($pantalla === 'vacio')
            @include('livewire.admin.inicio.vacio')
        @else
            <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(196px,1fr))] gap-3">
                @foreach ($indicadores as $indicador)
                    <x-admin-inicio.indicador :etiqueta="$indicador['etiqueta']" :icono="$indicador['icono']" :valor="$indicador['valor']"
                                              :acento="$indicador['acento']" :tono="$indicador['tono']" :enlace="$indicador['enlace']">{{ $indicador['pista'] }}</x-admin-inicio.indicador>
                @endforeach
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] gap-3 items-start">
                @include('livewire.admin.inicio.altas')
                @include('livewire.admin.inicio.actividad')
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] gap-3 items-start">
                @include('livewire.admin.inicio.pendientes')
                @include('livewire.admin.inicio.soporte')
            </div>
        @endif
    </div>

    <livewire:admin.inicio-buscador />
</div>
