{{--
    Producción: la barra y, debajo, la vista elegida (calendario, por máquina o
    carga). Arriba de la agenda va la bandeja «sin asignar» para quien programa.
    `bodyMax` del diseño: 1180 px en Carga, a todo el ancho en las otras dos.

    Arrastrar un trabajo solo propone un movimiento (tableroArrastrable): el
    servidor lo valida y, si no vale, la tarjeta se queda y se avisa por qué.
    El Operario ve el calendario con sus tareas y nada se arrastra.
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]"
     x-data x-on:subtitulo.window="document.querySelector('header h1 + p')?.replaceChildren($event.detail.texto)">
    <div class="w-full {{ $vista === 'carga' ? 'max-w-[1180px]' : 'max-w-full' }} mx-auto flex flex-col gap-[18px]">

        <x-produccion.barra :$vista :$pestanas :semana="$etiquetaDeSemana" :$claveDeSemana :$esActual :bandeja="$bandeja"
                            :sinAsignar="$datos !== null && $puedeProgramar ? $datos->pedidosSinAsignar() : null" />

        @error('movimiento')
            <x-alerta tipo="error">{{ $message }}</x-alerta>
        @enderror

        @if ($aviso !== '')
            <x-alerta tipo="aviso">{{ $aviso }}</x-alerta>
        @endif

        @if ($datos === null)
            <x-produccion.error :$urlSoporte />
        @else
            <div @if ($puedeProgramar) x-data="tableroArrastrable('mover')" @endif class="contents">
                @if ($puedeProgramar && $bandeja && $vista !== 'carga')
                    <x-produccion.bandeja :pendientes="$datos->pendientes" :sinAsignar="$datos->pedidosSinAsignar()" :$opciones />
                @endif

                @if ($datos->estaVacia())
                    <x-produccion.vacio :$puedeProgramar :enCarga="$vista === 'carga'" :urlDelCalendario="route('taller.produccion', array_filter(['semana' => $claveDeSemana]))" />
                @elseif ($vista === 'calendario')
                    @include('livewire.taller.produccion.calendario')
                @elseif ($vista === 'estaciones')
                    @include('livewire.taller.produccion.estaciones')
                @else
                    @include('livewire.taller.produccion.carga')
                @endif
            </div>
        @endif
    </div>
</div>
