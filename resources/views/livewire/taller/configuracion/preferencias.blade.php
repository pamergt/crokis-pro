{{-- Configuración → Preferencias. Solo lectura hasta tocar «Editar». --}}
@php
    $control = $editando ? 'text-tinta bg-white' : 'text-tinta-suave bg-superficie-clara';
    $selector = 'w-full h-[46px] box-border px-3 text-[15px] border-[1.5px] border-borde rounded-[10px] outline-none focus:border-primario focus:shadow-foco disabled:opacity-70 '
        .$control.' '.($editando ? 'cursor-pointer' : 'cursor-not-allowed');
    $interruptor = 'relative flex items-center gap-3 px-[14px] py-[13px] rounded-[11px] border-[1.5px] bg-white border-borde cursor-pointer '
        .'has-[:checked]:bg-superficie-clara has-[:checked]:border-primario-linea has-[:disabled]:cursor-not-allowed '
        .'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario';
    $pista = 'w-[46px] h-7 box-border flex-none p-0.5 rounded-full flex justify-start bg-primario-borde peer-checked:bg-primario peer-checked:justify-end';
    $perilla = 'size-5 rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]';

    // Punto de color de cada plantilla, como en el diseño.
    $puntos = ['confirmado' => 'bg-primario', 'produccion' => 'bg-ambar', 'listo' => 'bg-exito', 'saldo' => 'bg-coral'];
@endphp

<form wire:submit="guardar" novalidate class="min-w-0 flex flex-col gap-4" x-data="preferenciasDelTaller(@js($muestras))"
      x-on:configuracion-con-errores="setTimeout(() => $el.querySelector('[aria-invalid=true]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    @if ($editando)
        <x-configuracion.avisos-de-edicion :con-errores="$errors->any()" />
    @endif

    <x-configuracion.tarjeta titulo="Moneda, impuestos y formatos">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
            <div class="min-w-0 flex flex-col gap-[7px]">
                <label for="cf-moneda" class="text-[13px] font-medium text-tinta">Moneda</label>
                {{-- Crokis Pro trabaja solo en quetzales: no hay otra moneda que elegir. --}}
                <select id="cf-moneda" @disabled(! $editando) class="{{ $selector }}">
                    <option>Quetzal (GTQ)</option>
                </select>
                <span class="text-[12px] text-gris">Todos los precios y reportes se muestran en esta moneda.</span>
            </div>

            <div class="min-w-0 flex flex-col gap-[7px]">
                <label for="cf-iva" class="text-[13px] font-medium text-tinta">Impuestos</label>
                <select id="cf-iva" wire:model="ivaModo" @disabled(! $editando) aria-invalid="{{ $errors->has('ivaModo') ? 'true' : 'false' }}" class="{{ $selector }}">
                    @foreach ($modosDeIva as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($valor === $ivaModo)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
                <x-configuracion.error-campo :mensaje="$errors->first('ivaModo')" />
            </div>

            <div class="min-w-0 flex flex-col gap-[7px]">
                <label for="cf-fecha" class="text-[13px] font-medium text-tinta">Formato de fecha</label>
                <select id="cf-fecha" wire:model="formatoFecha" @disabled(! $editando) aria-invalid="{{ $errors->has('formatoFecha') ? 'true' : 'false' }}" class="{{ $selector }}">
                    @foreach ($formatosDeFecha as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($valor === $formatoFecha)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
                <x-configuracion.error-campo :mensaje="$errors->first('formatoFecha')" />
            </div>

            <div class="min-w-0 flex flex-col gap-[7px]">
                <label for="cf-numero" class="text-[13px] font-medium text-tinta">Formato de número</label>
                <select id="cf-numero" wire:model="formatoNumero" @disabled(! $editando) aria-invalid="{{ $errors->has('formatoNumero') ? 'true' : 'false' }}" class="{{ $selector }}">
                    @foreach ($formatosDeNumero as $formato)
                        <option value="{{ $formato }}" @selected($formato === $formatoNumero)>{{ $formato }}</option>
                    @endforeach
                </select>
                <x-configuracion.error-campo :mensaje="$errors->first('formatoNumero')" />
            </div>

            <div class="min-w-0 flex flex-col gap-[7px]">
                <label for="cf-zona" class="text-[13px] font-medium text-tinta">Zona horaria</label>
                <select id="cf-zona" wire:model="zonaHoraria" @disabled(! $editando) aria-invalid="{{ $errors->has('zonaHoraria') ? 'true' : 'false' }}" class="{{ $selector }}">
                    @foreach ($zonasHorarias as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($valor === $zonaHoraria)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
                <span class="text-[12px] text-gris">Se usa para las fechas de entrega y la agenda de producción.</span>
                <x-configuracion.error-campo :mensaje="$errors->first('zonaHoraria')" />
            </div>
        </div>

        <div class="flex flex-col gap-[9px]">
            {{-- Es la misma preferencia que «Impuestos», vista como interruptor: apagarlo deja el IVA por separado. --}}
            <label class="{{ $interruptor }}">
                <input type="checkbox" class="sr-only peer" @checked($ivaModo === 'incluido') @disabled(! $editando)
                       x-bind:checked="$wire.ivaModo === 'incluido'" x-on:change="$wire.ivaModo = $event.target.checked ? 'incluido' : 'separado'">
                <span class="{{ $pista }}"><span class="{{ $perilla }}"></span></span>
                <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-medium text-tinta">Mostrar precios con IVA incluido en las cotizaciones</span>
                    <span class="text-[12px] leading-[1.45] text-gris text-pretty">Si lo apagás, el IVA se agrega como línea aparte.</span>
                </span>
            </label>

            <label class="{{ $interruptor }}">
                <input type="checkbox" class="sr-only peer" wire:model="redondearTotales" @checked($redondearTotales) @disabled(! $editando)>
                <span class="{{ $pista }}"><span class="{{ $perilla }}"></span></span>
                <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-medium text-tinta">Redondear totales al quetzal más cercano</span>
                    <span class="text-[12px] leading-[1.45] text-gris text-pretty">Útil si cobrás en efectivo y no querés centavos.</span>
                </span>
            </label>
        </div>

        <div class="flex items-center justify-between gap-3 p-[14px] rounded-xl bg-superficie-clara border border-primario-linea">
            <span class="text-[12.5px] text-tinta-suave">Así se van a ver los montos y fechas</span>
            <span class="text-[14px] font-semibold text-primario tabular-nums" x-text="ejemplo">{{ $ejemplo }}</span>
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.tarjeta>
        <div class="flex flex-col gap-[3px]">
            <h2 class="m-0 text-[15.5px] font-semibold">Plantillas de mensajes</h2>
            <span class="text-[12.5px] leading-[1.45] text-gris text-pretty">Lo que se le manda al cliente cuando su pedido cambia de estado.</span>
        </div>

        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Plantilla que querés ver">
            @foreach ($etiquetas as $clave => $etiqueta)
                <x-configuracion.pastilla tipo="radio" tamano="plantilla" name="cf-plantilla-actual" wire:model="plantillaActual" value="{{ $clave }}" :checked="$clave === $actual">
                    <span class="size-[7px] rounded-full {{ $puntos[$clave] ?? 'bg-gris-suave' }}"></span>
                    {{ $etiqueta }}
                </x-configuracion.pastilla>
            @endforeach
        </div>

        <div class="flex flex-col gap-[7px]" x-data="{ etiquetas: @js($etiquetas) }">
            <label for="cf-plantilla" class="text-[13px] font-medium text-tinta" x-text="'Mensaje de &quot;' + etiquetas[clave] + '&quot;'">Mensaje de "{{ $etiquetas[$actual] }}"</label>
            <textarea id="cf-plantilla" x-ref="texto" x-model="$wire.plantillas[clave]" x-on:blur="recordarCursor($el)" rows="4" maxlength="{{ $largoMaximo }}" @readonly(! $editando)
                      aria-invalid="{{ $errors->has('plantillas.*') ? 'true' : 'false' }}"
                      class="w-full box-border px-[13px] py-3 text-[14.5px] leading-[1.55] border-[1.5px] rounded-[10px] outline-none resize-y focus:border-primario focus:shadow-foco {{ $control }} {{ $errors->has("plantillas.{$actual}") ? 'border-error' : 'border-borde' }}">{{ $plantillas[$actual] }}</textarea>
            @foreach ($etiquetas as $clave => $etiqueta)
                <x-configuracion.error-campo :mensaje="$errors->first('plantillas.'.$clave)" x-show="clave === '{{ $clave }}'" />
            @endforeach
        </div>

        <div class="flex flex-col gap-2">
            <span class="text-[12.5px] text-gris">Tocá una variable para insertarla</span>
            <div class="flex flex-wrap gap-2">
                @foreach ($variables as $variable)
                    <button type="button" @disabled(! $editando) x-on:click="insertar('{{ $variable }}', {{ $largoMaximo }})"
                            class="min-h-[34px] px-[11px] bg-superficie text-primario border border-borde rounded-lg text-[12px] font-semibold enabled:hover:border-primario enabled:hover:bg-primario-suave">{{ $variable }}</button>
                @endforeach
            </div>
        </div>

        <div class="flex flex-col gap-[7px] p-[14px] rounded-xl bg-superficie-clara border border-borde">
            <span class="text-[11.5px] font-semibold tracking-[.06em] uppercase text-gris">Vista previa</span>
            <span class="text-[13.5px] leading-[1.55] text-tinta text-pretty" x-text="vistaPrevia">{{ $vistaPrevia }}</span>
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.pie :editando="$editando" :con-errores="$errors->any()" guardar="Guardar" />
</form>
