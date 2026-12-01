{{--
    Máquinas y capacidad → agregar o editar una máquina. Todo lo que se ve
    (la capacidad que suma, lo que habilita) se recalcula en el servidor
    mientras se llenan los campos.
--}}
<x-maquinas.pagina>
    <div class="flex flex-col gap-2">
        <a href="{{ route('taller.maquinas') }}" wire:navigate
           class="flex items-center gap-[7px] self-start text-[13px] font-medium text-primario hover:text-primario no-underline">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
            Volver a máquinas
        </a>
        <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
        <p class="m-0 text-[14px] leading-[1.55] text-gris text-pretty">{{ $subtitulo }}</p>
    </div>

    @error('maquina')
        <x-alerta>{{ $message }}</x-alerta>
    @enderror

    <form wire:submit="guardar" novalidate class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)] gap-4 items-start">
        <div class="min-w-0 flex flex-col gap-4">

            <x-maquinas.seccion titulo="Tipo de máquina">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                    <x-maquinas.desplegable id="mq-area" etiqueta="Área" campo="tecnica" wire:model.live="tecnica">
                        @foreach ($tecnicas as $opcion)
                            <option value="{{ $opcion->clave }}" @selected($opcion->clave === $tecnica)>{{ $opcion->nombre }}</option>
                        @endforeach
                    </x-maquinas.desplegable>
                    <x-maquinas.desplegable id="mq-tipo" etiqueta="Máquina" campo="tipo" wire:model.live="tipo">
                        @foreach ($tipos as $opcion)
                            <option value="{{ $opcion }}" @selected($opcion === $tipo)>{{ $opcion }}</option>
                        @endforeach
                    </x-maquinas.desplegable>
                </div>

                @if ($esOtra)
                    <x-maquinas.entrada id="mq-otra" etiqueta="¿Cuál es?" campo="otra" wire:model="otra" maxlength="80" autocomplete="off" placeholder="Escribí el nombre de la máquina" />
                @endif

                <div class="flex flex-col gap-2">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-[15px] py-[14px] rounded-xl bg-superficie border border-borde">
                        <div class="flex flex-col gap-0.5">
                            <span id="mq-cantidad-titulo" class="text-[13.5px] font-medium text-tinta">¿Cuántas tenés de esta máquina?</span>
                            <span class="text-[12px] text-gris">Cada unidad suma capacidad y una estación en producción.</span>
                        </div>
                        <div class="flex items-center gap-2" role="group" aria-labelledby="mq-cantidad-titulo">
                            <button type="button" wire:click="cambiarCantidad(-1)" aria-label="Quitar una unidad"
                                    class="size-10 flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            </button>
                            <output class="min-w-8 text-center text-[17px] font-bold text-tinta tabular-nums" aria-live="polite">{{ $cantidad }}</output>
                            <button type="button" wire:click="cambiarCantidad(1)" aria-label="Agregar una unidad"
                                    class="size-10 flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                                <x-icono nombre="mas" tamano="16" trazo="2.2" />
                            </button>
                        </div>
                    </div>
                    <x-maquinas.error campo="cantidad" />
                </div>
            </x-maquinas.seccion>

            <x-maquinas.seccion titulo="Especificaciones" ayuda="Con esto Crokis sabe si un pedido cabe en tu máquina antes de aceptarlo.">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                    @foreach ($etiquetas as $indice => $etiqueta)
                        <x-maquinas.entrada :id="'mq-spec-'.$indice" :etiqueta="$etiqueta" :campo="'valores.'.$indice"
                                            wire:model.live.debounce.400ms="valores.{{ $indice }}" maxlength="60" autocomplete="off" placeholder="—" wire:key="spec-{{ $tecnica }}-{{ $tipo }}-{{ $indice }}" />
                    @endforeach
                </div>
            </x-maquinas.seccion>

            <x-maquinas.seccion titulo="Rendimiento aproximado" ayuda="Poné lo que te salga en un día normal. No importa si no es exacto: el sistema lo afina con tus pedidos reales.">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                    <x-maquinas.entrada id="mq-piezas" etiqueta="Piezas por hora" campo="piezas" wire:model.live.debounce.400ms="piezas" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="180" />
                    <x-maquinas.entrada id="mq-horas" etiqueta="Horas disponibles por semana" campo="horas" wire:model.live.debounce.400ms="horas" inputmode="numeric" autocomplete="off" maxlength="3" placeholder="40" />
                </div>
                <div class="flex flex-wrap items-center justify-between gap-[10px] px-[15px] py-[14px] rounded-xl bg-primario-suave border border-primario-linea">
                    <span class="text-[13px] text-primario-fuerte">Capacidad que suma al taller</span>
                    <span class="text-[17px] font-bold text-primario tabular-nums">{{ $suma > 0 ? number_format($suma) : '—' }} pzas / semana</span>
                </div>
            </x-maquinas.seccion>
        </div>

        <div class="min-w-0 flex flex-col gap-4">
            <x-maquinas.seccion titulo="Estado de la máquina" separacion="gap-[14px]">
                <div class="flex flex-col gap-2" role="radiogroup" aria-label="Estado de la máquina">
                    @foreach ([
                        ['activa', 'Activa', 'Entra en la agenda de producción y suma a la capacidad de la semana.'],
                        ['mantenimiento', 'En mantenimiento', 'Se guarda con sus specs, pero Crokis no le programa trabajos.'],
                    ] as [$valor, $etiqueta, $ayuda])
                        @php($elegida = $estado === $valor)
                        <button type="button" role="radio" aria-checked="{{ $elegida ? 'true' : 'false' }}" wire:click="$set('estado', '{{ $valor }}')"
                                class="flex items-start gap-[11px] px-[14px] py-[13px] rounded-[11px] border-[1.5px] text-left {{ $elegida ? 'bg-primario-suave border-primario' : 'bg-white border-borde' }}">
                            <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 bg-white flex items-center justify-center {{ $elegida ? 'border-primario' : 'border-primario-borde' }}">
                                <span class="size-2 rounded-full {{ $elegida ? 'bg-primario' : 'bg-transparent' }}"></span>
                            </span>
                            <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                                <span class="text-[13.5px] font-semibold text-tinta">{{ $etiqueta }}</span>
                                <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $ayuda }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
                @if ($estado === 'mantenimiento')
                    <x-maquinas.entrada id="mq-nota" etiqueta="¿Por qué está parada? (opcional)" campo="nota" wire:model="nota" maxlength="255" autocomplete="off" placeholder="Por ejemplo: esperando lente" />
                @endif
            </x-maquinas.seccion>

            <x-maquinas.seccion titulo="Qué habilita esta máquina" ayuda="Sale de los campos de arriba. Si algo no cuadra, corregí la spec." destacada compacta separacion="gap-3">
                <ul class="m-0 p-0 list-none flex flex-col gap-3">
                    @foreach ($habilita as $texto)
                        <li class="flex items-start gap-[10px]">
                            <svg class="flex-none mt-0.5 text-exito" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span class="text-[13px] leading-[1.5] text-tinta-suave text-pretty">{{ $texto }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-maquinas.seccion>

            <div class="flex flex-col gap-[10px]">
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                        class="min-h-[50px] bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:bg-primario-inactivo disabled:shadow-none">{{ $nueva ? 'Agregar máquina' : 'Guardar cambios' }}</button>
                <a href="{{ route('taller.maquinas') }}" wire:navigate
                   class="flex items-center justify-center min-h-[46px] text-gris hover:text-gris text-[13.5px] font-medium no-underline">Cancelar</a>
                @unless ($nueva)
                    <button type="button" wire:click="pedirEliminar"
                            class="flex items-center justify-center min-h-[46px] bg-transparent text-error text-[13.5px] font-medium">Eliminar máquina</button>
                @endunless
            </div>
        </div>
    </form>

    @if ($eliminando)
        <x-modal id="eliminar" titulo="Eliminar máquina" enviar="eliminar" cerrar="cancelarEliminar"
                 :subtitulo="'«'.$nombre.'» deja de contar en tu capacidad y en la agenda. Esto no se puede deshacer.'">
            @if ($trabajosPendientes > 0)
                <x-alerta tipo="aviso" titulo="No se puede eliminar todavía">
                    {{ $trabajosPendientes === 1 ? 'Tiene 1 trabajo programado' : "Tiene {$trabajosPendientes} trabajos programados" }} de hoy en adelante. Reprogramalo en Producción o poné la máquina en mantenimiento.
                </x-alerta>
            @endif

            <x-slot:pie>
                <button type="submit" @disabled($trabajosPendientes > 0) wire:loading.attr="disabled" wire:target="eliminar"
                        class="flex-1 min-h-12 bg-error text-white rounded-[10px] text-[15px] font-semibold hover:brightness-[1.08] disabled:opacity-50">Eliminar máquina</button>
                <button type="button" wire:click="cancelarEliminar"
                        class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
            </x-slot:pie>
        </x-modal>
    @endif
</x-maquinas.pagina>
