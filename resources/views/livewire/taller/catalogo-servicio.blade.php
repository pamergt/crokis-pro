{{--
    Catálogo → editor de un servicio (nuevo o existente).
    Quien solo puede ver el catálogo lo ve con los controles bloqueados y puede
    probar cantidades en la vista previa. Las ventanas «Nueva categoría» y
    «Características de …» van fuera del formulario: no se anidan formularios.
--}}
@php
    $enlaceVolver = 'flex items-center gap-[7px] self-start text-[13px] font-medium text-primario hover:text-primario-fuerte no-underline relative max-lg:after:absolute max-lg:after:inset-x-0 max-lg:after:-inset-y-[13px]';
    $pastilla = 'relative flex items-center gap-2 min-h-10 px-[13px] bg-white border-[1.5px] border-borde rounded-full text-[13px] font-normal text-tinta cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:checked]:font-semibold has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario max-lg:after:absolute max-lg:after:inset-x-0 max-lg:after:-inset-y-0.5';
    $reglas = [
        ['modelo' => 'requiereMockup', 'etiqueta' => 'Requiere aprobación de mockup', 'ayuda' => 'El pedido no pasa a producción hasta que el cliente aprueba.'],
        ['modelo' => 'cobrarTintaAdicional', 'etiqueta' => 'Cobrar color de tinta adicional', 'ayuda' => 'Suma Q 6.00 por pieza a partir del segundo color.'],
        ['modelo' => 'respetarMinimo', 'etiqueta' => 'Respetar cantidad mínima al cotizar', 'ayuda' => 'No deja cotizar menos piezas que el mínimo del servicio.'],
    ];
    $estados = [
        ['valor' => 'activo', 'etiqueta' => 'Activo', 'ayuda' => 'Aparece al armar cotizaciones y pedidos nuevos.'],
        ['valor' => 'pausado', 'etiqueta' => 'Pausado', 'ayuda' => 'Se queda guardado con sus precios, pero nadie lo puede cotizar.'],
    ];
    $tituloDelServicio = $nuevo ? 'Nuevo servicio' : ($nombre !== '' ? $nombre : 'Servicio sin nombre');
@endphp

<div>
    <div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
        <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">
            <div class="flex flex-col gap-2">
                <a href="{{ route('taller.catalogo') }}" class="{{ $enlaceVolver }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    Volver al catálogo
                </a>
                <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $tituloDelServicio }}</h2>
                <p class="m-0 text-[14px] leading-[1.55] text-gris text-pretty">
                    @if (! $puedeGestionar)
                        Podés ver este servicio y probar cantidades; solo quien administra el catálogo lo puede cambiar.
                    @elseif ($nuevo)
                        Definí una vez el precio por cantidad y el tiempo de producción; después cotizás en segundos.
                    @else
                        Los cambios aplican a las cotizaciones nuevas. Las ya enviadas mantienen el precio con el que salieron.
                    @endif
                </p>
            </div>

            <form wire:submit="guardar" novalidate class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)] gap-4 items-start">
                <fieldset @disabled(! $puedeGestionar) class="min-w-0 m-0 p-0 border-0 flex flex-col gap-4">

                    <x-catalogo.tarjeta titulo="Datos del servicio">
                        <x-catalogo.campo for="cat-nombre" etiqueta="Nombre del servicio" ayuda="Así lo va a ver el cliente en la cotización." :error="$errors->first('nombre')">
                            <x-catalogo.entrada id="cat-nombre" wire:model.live.blur="nombre" placeholder="Playera serigrafía 1 color" maxlength="120" autocomplete="off" :error="$errors->has('nombre')" />
                        </x-catalogo.campo>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                            <x-catalogo.campo for="cat-tecnica" etiqueta="Categoría" :error="$errors->first('categoria')">
                                <select id="cat-tecnica" wire:model.live="categoria" aria-invalid="{{ $errors->has('categoria') ? 'true' : 'false' }}"
                                        class="w-full h-[46px] box-border px-3 text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none focus:border-primario focus:shadow-foco disabled:bg-superficie-clara disabled:text-tinta-suave {{ $errors->has('categoria') ? 'border-error' : 'border-borde' }}">
                                    @foreach ($opcionesDeCategoria as $opcion)
                                        <option value="{{ $opcion['valor'] }}">{{ $opcion['etiqueta'] }}</option>
                                    @endforeach
                                    <option value="{{ $nuevaCategoriaValor }}">+ Crear categoría nueva…</option>
                                </select>
                            </x-catalogo.campo>

                            <x-catalogo.campo for="cat-tipo" etiqueta="Tipo de producto" ayuda="Define si el servicio lleva tallas y cuáles." :error="$errors->first('tipo')">
                                <select id="cat-tipo" wire:model.live="tipo" aria-invalid="{{ $errors->has('tipo') ? 'true' : 'false' }}"
                                        class="w-full h-[46px] box-border px-3 text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none focus:border-primario focus:shadow-foco disabled:bg-superficie-clara disabled:text-tinta-suave {{ $errors->has('tipo') ? 'border-error' : 'border-borde' }}">
                                    @foreach ($tipos as $opcion)
                                        <option value="{{ $opcion->value }}">{{ $opcion->etiqueta() }}</option>
                                    @endforeach
                                </select>
                            </x-catalogo.campo>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                            <x-catalogo.campo for="cat-sustrato" etiqueta="Detalle del sustrato" :error="$errors->first('sustrato')">
                                <x-catalogo.entrada id="cat-sustrato" wire:model.live.blur="sustrato" placeholder="Algodón 100%, cuello redondo" maxlength="160" autocomplete="off" :error="$errors->has('sustrato')" />
                            </x-catalogo.campo>
                        </div>

                        <div class="flex flex-col gap-3 p-[15px] rounded-xl bg-superficie-clara border border-primario-linea">
                            <div class="flex flex-wrap items-start justify-between gap-[10px]">
                                <span class="flex-1 min-w-[180px] text-[12.5px] leading-[1.45] text-tinta-suave text-pretty">Estas son las características de {{ $etiquetaDeCategoria }}: las comparten todos sus servicios y se piden al crear cada pedido.</span>
                                <button type="button" wire:click="configurarCaracteristicas" wire:loading.attr="disabled" wire:target="configurarCaracteristicas"
                                        class="relative flex-none flex items-center gap-[7px] min-h-[38px] px-[13px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold hover:border-primario hover:bg-primario-suave disabled:cursor-not-allowed disabled:opacity-60 max-lg:after:absolute max-lg:after:inset-x-0 max-lg:after:-inset-y-[3px]">
                                    <x-icono nombre="ajustes" tamano="15" trazo="2" />
                                    Configurar
                                </button>
                            </div>
                            @if ($caracteristicas->isNotEmpty())
                                <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                                    @foreach ($caracteristicas as $caracteristica)
                                        <x-catalogo.campo wire:key="caracteristica-{{ $caracteristica->clave }}" for="cat-c-{{ $caracteristica->clave }}" :etiqueta="$caracteristica->etiqueta" :error="$errors->first('valores.'.$caracteristica->clave)">
                                            <x-catalogo.entrada id="cat-c-{{ $caracteristica->clave }}" wire:model="valores.{{ $caracteristica->clave }}" :placeholder="$caracteristica->ejemploParaCampo()" maxlength="120" autocomplete="off" :error="$errors->has('valores.'.$caracteristica->clave)" />
                                        </x-catalogo.campo>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                            <x-catalogo.campo for="cat-dias" etiqueta="Tiempo de producción" ayuda="Se suma a la fecha de entrega al cotizar." :error="$errors->first('dias')">
                                <div class="relative flex items-center">
                                    <x-catalogo.entrada id="cat-dias" wire:model.live.blur="dias" inputmode="numeric" placeholder="3" maxlength="3" autocomplete="off" class="pr-24!" :error="$errors->has('dias')" />
                                    <span class="absolute right-[13px] text-[13.5px] text-gris pointer-events-none">días hábiles</span>
                                </div>
                            </x-catalogo.campo>
                            <x-catalogo.campo for="cat-minimo" etiqueta="Cantidad mínima" :error="$errors->first('minimo')">
                                <x-catalogo.entrada id="cat-minimo" wire:model.live.blur="minimo" inputmode="numeric" placeholder="12" maxlength="7" autocomplete="off" :error="$errors->has('minimo')" />
                            </x-catalogo.campo>
                        </div>
                    </x-catalogo.tarjeta>

                    <x-catalogo.tarjeta separacion="gap-[14px]">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="m-0 text-[15px] font-semibold">Escalas de precio por cantidad</h3>
                            <span class="text-[12.5px] text-gris">Precio unitario en quetzales, sin IVA</span>
                        </div>

                        <div class="flex flex-col gap-2">
                            <div class="grid grid-cols-[1fr_1fr_1.2fr_44px] lg:grid-cols-[1fr_1fr_1.3fr_44px] gap-[10px] px-0.5">
                                @foreach (['Desde', 'Hasta', 'Precio unitario'] as $titulo)
                                    <span class="text-[11.5px] font-semibold tracking-[.06em] uppercase text-gris">{{ $titulo }}</span>
                                @endforeach
                                <span></span>
                            </div>

                            @foreach ($escalas as $posicion => $escala)
                                <div wire:key="escala-{{ $posicion }}" class="grid grid-cols-[1fr_1fr_1.2fr_44px] lg:grid-cols-[1fr_1fr_1.3fr_44px] gap-[10px] items-center">
                                    <x-catalogo.entrada compacto wire:model.live.blur="escalas.{{ $posicion }}.desde" inputmode="numeric" aria-label="Cantidad desde" maxlength="8" autocomplete="off" :error="$errors->has('escalas.'.$posicion.'.desde')" />
                                    <x-catalogo.entrada compacto wire:model.live.blur="escalas.{{ $posicion }}.hasta" inputmode="numeric" placeholder="sin tope" aria-label="Cantidad hasta" maxlength="8" autocomplete="off" :error="$errors->has('escalas.'.$posicion.'.hasta')" />
                                    <x-campo-dinero modelo="escalas.{{ $posicion }}.precio" id="cat-precio-{{ $posicion }}" :bloqueado="! $puedeGestionar" aria-label="Precio unitario"
                                                    x-on:change="$wire.$refresh()" class="h-11! px-3! text-[14.5px]! rounded-[9px]!" />
                                    <button type="button" wire:click="quitarEscala({{ $posicion }})" aria-label="Quitar escala"
                                            class="size-11 flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-gris hover:border-error hover:text-error disabled:cursor-not-allowed disabled:opacity-60">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14"></path><path d="M9 7V4h6v3M7 7l1 13h8l1-13M10 11v6M14 11v6"></path></svg>
                                    </button>
                                </div>
                            @endforeach

                            @foreach ($erroresDeEscalas as $mensaje)
                                <x-catalogo.error :mensaje="$mensaje" />
                            @endforeach
                        </div>

                        <button type="button" wire:click="agregarEscala"
                                class="flex items-center justify-center gap-2 min-h-11 bg-superficie text-primario border-[1.5px] border-dashed border-primario-borde rounded-[10px] text-[13.5px] font-semibold hover:border-primario hover:bg-primario-suave disabled:cursor-not-allowed disabled:opacity-60">
                            <x-icono nombre="mas" tamano="16" trazo="2.2" />
                            Agregar escala
                        </button>
                    </x-catalogo.tarjeta>

                    <x-catalogo.tarjeta titulo="Opciones que ofrece este servicio">
                        <div class="flex flex-col gap-[9px]">
                            <span class="text-[13px] font-medium text-tinta">Colores disponibles</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($colorDeMuestra as $color => $muestra)
                                    <label wire:key="color-{{ $color }}" class="{{ $pastilla }}">
                                        <input type="checkbox" wire:model="colores" value="{{ $color }}" class="sr-only">
                                        <span class="size-4 rounded-full border border-tinta/18" style="background: {{ $muestra }}"></span>
                                        {{ $color }}
                                    </label>
                                @endforeach
                            </div>
                            <x-catalogo.error :mensaje="$errors->first('colores.*')" />
                        </div>

                        @if ($tipoActual->llevaTallas())
                            <div class="flex flex-col gap-[9px]">
                                <span class="text-[13px] font-medium text-tinta">{{ $tipoActual->etiquetaDeTallas() }}</span>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($tipoActual->tallas() as $talla)
                                        <label wire:key="talla-{{ $tipo }}-{{ $talla }}"
                                               class="relative flex items-center justify-center min-h-10 min-w-[52px] px-3 bg-white border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold text-tinta cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario max-lg:after:absolute max-lg:after:inset-x-0 max-lg:after:-inset-y-0.5">
                                            <input type="checkbox" wire:model="tallas" value="{{ $talla }}" class="sr-only">
                                            {{ $talla }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <span class="text-[12.5px] leading-[1.45] text-gris">Este tipo de producto no lleva tallas.</span>
                        @endif

                        <div class="flex flex-col gap-[9px]">
                            @foreach ($reglas as $regla)
                                <label wire:key="regla-{{ $regla['modelo'] }}"
                                       class="group/regla flex items-center gap-3 px-[14px] py-[13px] rounded-[11px] bg-white border-[1.5px] border-borde cursor-pointer has-[:checked]:bg-superficie-clara has-[:checked]:border-primario-linea has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                                    <input type="checkbox" wire:model="{{ $regla['modelo'] }}" class="sr-only">
                                    <span class="w-[46px] h-7 flex-none p-0.5 rounded-full flex justify-start bg-primario-borde group-has-[:checked]/regla:justify-end group-has-[:checked]/regla:bg-primario">
                                        <span class="size-5 rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
                                    </span>
                                    <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                                        <span class="text-[13.5px] font-medium text-tinta">{{ $regla['etiqueta'] }}</span>
                                        <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $regla['ayuda'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </x-catalogo.tarjeta>
                </fieldset>

                <div class="min-w-0 flex flex-col gap-4">
                    <x-catalogo.tarjeta titulo="Estado en el catálogo" separacion="gap-[14px]" role="radiogroup" aria-label="Estado en el catálogo">
                        <div class="flex flex-col gap-2">
                            @foreach ($estados as $opcion)
                                <label wire:key="estado-{{ $opcion['valor'] }}"
                                       class="group/estado flex items-start gap-[11px] px-[14px] py-[13px] rounded-[11px] bg-white border-[1.5px] border-borde cursor-pointer has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario has-[:disabled]:cursor-not-allowed">
                                    <input type="radio" name="cat-estado" wire:model="estado" value="{{ $opcion['valor'] }}" @disabled(! $puedeGestionar) class="sr-only">
                                    <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 border-primario-borde bg-white flex items-center justify-center group-has-[:checked]/estado:border-primario">
                                        <span class="size-2 rounded-full bg-transparent group-has-[:checked]/estado:bg-primario"></span>
                                    </span>
                                    <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                                        <span class="text-[13.5px] font-semibold text-tinta">{{ $opcion['etiqueta'] }}</span>
                                        <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $opcion['ayuda'] }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </x-catalogo.tarjeta>

                    <x-catalogo.tarjeta separacion="gap-[14px]" resaltada>
                        <div class="flex flex-col gap-[3px]">
                            <h3 class="m-0 text-[15px] font-semibold">Cómo queda en la cotización</h3>
                            <span class="text-[12.5px] leading-[1.45] text-gris">Probá una cantidad para ver qué precio agarra.</span>
                        </div>
                        <x-catalogo.campo for="cat-qty" etiqueta="Cantidad de prueba">
                            <x-catalogo.entrada id="cat-qty" wire:model.live.blur="cantidadPrueba" inputmode="numeric" maxlength="8" autocomplete="off" class="tabular-nums" x-on:keydown.enter.prevent="$el.blur()" />
                        </x-catalogo.campo>

                        <div class="flex flex-col gap-[10px] p-[15px] rounded-xl bg-white border border-borde">
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[14px] font-semibold text-tinta leading-[1.35]">{{ $nombre !== '' ? $nombre : 'Servicio sin nombre' }}</span>
                                <span class="text-[12.5px] text-gris">{{ $sustrato !== '' ? $sustrato : 'Sustrato pendiente' }} · {{ $etiquetaDeCategoria }}</span>
                            </div>
                            @foreach ([['Escala aplicada', $vistaPrevia['escala']], ['Precio unitario', $vistaPrevia['precio']], ['Entrega estimada', $vistaPrevia['entrega']]] as [$etiqueta, $valor])
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-[13px] font-normal text-gris">{{ $etiqueta }}</span>
                                    <span class="text-[13px] font-medium text-tinta tabular-nums">{{ $valor }}</span>
                                </div>
                            @endforeach
                            <div class="flex items-center justify-between gap-3 pt-[10px] border-t border-borde">
                                <span class="text-[14.5px] font-semibold text-tinta">{{ $vistaPrevia['totalEtiqueta'] }}</span>
                                <span class="text-[14.5px] font-bold text-primario tabular-nums">{{ $vistaPrevia['total'] }}</span>
                            </div>
                        </div>

                        @if ($vistaPrevia['aviso'])
                            <div class="flex items-start gap-[9px] px-3 py-[11px] rounded-[11px] bg-ambar-suave border border-ambar-borde">
                                <x-icono nombre="alerta" tamano="15" trazo="2" class="mt-px text-ambar-fuerte" />
                                <span class="text-[12.5px] leading-[1.45] text-ambar-fuerte text-pretty">{{ $vistaPrevia['aviso'] }}</span>
                            </div>
                        @endif
                    </x-catalogo.tarjeta>

                    <div class="flex flex-col gap-[10px]">
                        @if ($errors->has('servicio'))
                            <x-alerta>{{ $errors->first('servicio') }}</x-alerta>
                        @endif

                        @if ($puedeGestionar)
                            <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                                    class="min-h-[50px] bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:bg-primario-inactivo disabled:shadow-none disabled:cursor-not-allowed">{{ $nuevo ? 'Crear servicio' : 'Guardar cambios' }}</button>
                        @endif
                        <a href="{{ route('taller.catalogo') }}" class="flex items-center justify-center min-h-[46px] bg-transparent text-gris hover:text-tinta-suave text-[13.5px] font-medium no-underline">{{ $puedeGestionar ? 'Cancelar' : 'Volver al catálogo' }}</a>
                        @if ($puedeGestionar && ! $nuevo)
                            <button type="button" wire:click="eliminar" wire:confirm="¿Eliminar este servicio? No se puede deshacer. Si ya tiene pedidos, pausalo en vez de eliminarlo."
                                    class="flex items-center justify-center min-h-[46px] bg-transparent border-0 text-error hover:text-error text-[13.5px] font-medium">Eliminar servicio</button>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if ($creandoCategoria)
        <x-catalogo.ventana id="cat-nueva-ventana" titulo="Nueva categoría" descripcion="Agrupá acá los servicios que se hacen con la misma técnica." cerrar="cerrarVentana" ancho="w-[420px]">
            <x-slot:icono><x-icono nombre="catalogo" tamano="18" trazo="2" /></x-slot:icono>

            <form wire:submit="crearCategoria" novalidate class="contents"
                  x-data="{ get listo() { return $wire.nuevaCategoria.trim().length > 1 } }">
                <div class="flex flex-col gap-[7px] p-5">
                    <label for="cat-nueva" class="text-[13px] font-medium text-tinta">Nombre de la categoría</label>
                    <x-catalogo.entrada id="cat-nueva" wire:model="nuevaCategoria" placeholder="Ej. Impresión directa a prenda" maxlength="80" autocomplete="off" autofocus :error="$errors->has('nuevaCategoria')" />
                    <span class="text-[12px] leading-[1.45] text-gris">Al crearla queda seleccionada en este servicio y disponible para los demás.</span>
                    <x-catalogo.error :mensaje="$errors->first('nuevaCategoria')" />
                </div>
                <div class="flex gap-[10px] px-5 pb-5">
                    <button type="submit" x-bind:disabled="! listo"
                            class="flex-1 min-h-[46px] text-white border-0 rounded-[10px] text-[14.5px] font-semibold bg-primario enabled:hover:brightness-[1.08] disabled:bg-primario-borde disabled:cursor-not-allowed">Crear categoría</button>
                    <button type="button" wire:click="cerrarVentana"
                            class="flex-none min-h-[46px] px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14px] font-medium hover:border-primario">Cancelar</button>
                </div>
            </form>
        </x-catalogo.ventana>
    @endif

    @if ($configurandoCaracteristicas)
        <x-catalogo.ventana id="cat-caract-ventana" titulo="Características de {{ $etiquetaDeCategoria }}" cerrar="cerrarVentana"
                            :descripcion="'Marcá lo que hay que definir en cada trabajo de esta categoría. Aplica a '.($serviciosDeLaCategoria === 1 ? '1 servicio de esta categoría' : $serviciosDeLaCategoria.' servicios de esta categoría').'.'">
            <div class="flex-1 min-h-0 overflow-auto px-5 py-[18px]">
                <div class="flex flex-col gap-2">
                    @foreach ($opcionesDeCaracteristicas as $opcion)
                        <button type="button" wire:key="opcion-{{ $opcion['clave'] }}" wire:click="alternarCaracteristica('{{ $opcion['clave'] }}')" aria-pressed="{{ $opcion['marcada'] ? 'true' : 'false' }}"
                                class="flex items-center gap-[11px] px-[13px] py-[11px] rounded-[10px] border-[1.5px] text-left hover:border-primario {{ $opcion['marcada'] ? 'bg-primario-suave border-primario' : 'bg-white border-borde' }}">
                            <span class="size-5 flex-none rounded-md flex items-center justify-center {{ $opcion['marcada'] ? 'bg-primario' : 'bg-primario-borde' }}">
                                @if ($opcion['marcada'])
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l4.5 4.5L19 7"></path></svg>
                                @endif
                            </span>
                            <span class="text-[14px] {{ $opcion['marcada'] ? 'font-semibold text-primario' : 'font-normal text-tinta' }}">{{ $opcion['etiqueta'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
            <div class="flex-none px-5 pt-4 pb-5 border-t border-borde">
                <button type="button" wire:click="cerrarVentana"
                        class="w-full min-h-12 bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold hover:brightness-[1.08]">Listo</button>
            </div>
        </x-catalogo.ventana>
    @endif
</div>
