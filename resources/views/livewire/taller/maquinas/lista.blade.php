{{--
    Máquinas y capacidad → Máquinas: resumen, una tarjeta por máquina y la
    ventana que pide el motivo cuando una máquina sale de la agenda.
--}}
<div class="flex flex-col gap-[18px]">
    <x-maquinas.barra vista="maquinas" :puedeGestionar="$puedeGestionar" />

    <div class="flex flex-col gap-4">
        @error('maquina')
            <x-alerta>{{ $message }}</x-alerta>
        @enderror

        <ul class="m-0 p-0 list-none flex flex-wrap gap-[10px]" aria-label="Resumen">
            @foreach ($resumen as $dato)
                @php
                    $tonos = [
                        'neutro' => ['caja' => 'bg-superficie border-borde', 'punto' => 'bg-primario'],
                        'exito' => ['caja' => 'bg-exito-suave border-exito-borde', 'punto' => 'bg-exito'],
                        'aviso' => ['caja' => 'bg-ambar-suave border-ambar-borde', 'punto' => 'bg-ambar'],
                    ][$dato['tono']];
                @endphp
                <li class="flex items-center gap-2 px-[14px] py-[9px] rounded-full border {{ $tonos['caja'] }}">
                    <span class="size-2 rounded-full {{ $tonos['punto'] }}"></span>
                    <span class="text-[13px] font-medium text-tinta">{{ $dato['texto'] }}</span>
                </li>
            @endforeach
        </ul>

        <div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(330px,1fr))] gap-[14px]">
            @foreach ($tarjetas as $tarjeta)
                @php
                    $maquina = $tarjeta['maquina'];
                    $activa = $maquina->activa;
                @endphp
                <article wire:key="maquina-{{ $maquina->uuid }}"
                         class="flex flex-col gap-[14px] p-[18px] border rounded-2xl {{ $activa ? 'border-borde bg-white' : 'border-ambar-borde bg-[#FFFDF8]' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex flex-col gap-[5px]">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="m-0 text-[15.5px] font-semibold text-tinta leading-[1.3]">{{ $maquina->nombre }}</h3>
                                @if ($maquina->cantidad > 1)
                                    <span class="inline-flex px-[9px] py-[3px] rounded-full bg-primario-suave text-[11.5px] font-semibold text-primario">{{ $maquina->cantidad }} unidades</span>
                                @endif
                            </div>
                            <span class="text-[12.5px] text-gris">{{ $tarjeta['tecnica'] }}</span>
                        </div>
                        <span class="inline-flex flex-none px-[10px] py-1 rounded-full text-[11.5px] font-semibold {{ $activa ? 'bg-exito-suave text-exito' : 'bg-ambar-suave text-ambar-fuerte' }}">{{ $activa ? 'Activa' : 'En mantenimiento' }}</span>
                    </div>

                    <dl class="m-0 grid grid-cols-2 gap-3">
                        @foreach ($maquina->especificaciones as [$etiqueta, $valor])
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[11.5px] text-gris">{{ $etiqueta }}</dt>
                                <dd class="m-0 text-[13.5px] font-medium text-tinta tabular-nums">{{ $valor }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="flex items-center gap-[10px] px-[13px] py-3 rounded-[11px] bg-superficie border border-borde">
                        <x-icono nombre="reloj" tamano="17" trazo="1.9" class="text-primario" />
                        <span class="flex-1 min-w-0 text-[12.5px] text-tinta-suave">{{ $tarjeta['rendimiento'] }}</span>
                    </div>

                    <div class="flex items-center justify-between gap-3 pt-3 border-t border-borde-suave">
                        @if ($puedeGestionar)
                            <button type="button" role="switch" aria-checked="{{ $activa ? 'true' : 'false' }}" aria-label="{{ $maquina->nombre }}: disponible para programar"
                                    wire:click="alternar('{{ $maquina->uuid }}')" wire:loading.attr="disabled" wire:target="alternar('{{ $maquina->uuid }}')"
                                    class="relative flex items-center gap-[9px] bg-transparent border-0 p-0 after:absolute after:inset-x-0 after:-inset-y-[10px] after:content-['']">
                                <span class="w-[46px] h-7 flex-none p-0.5 rounded-full flex items-start {{ $activa ? 'bg-primario justify-end' : 'bg-primario-borde justify-start' }}">
                                    <span class="size-5 rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
                                </span>
                                <span class="text-[12.5px] font-medium text-gris">{{ $activa ? 'Disponible para programar' : 'Fuera de la agenda' }}</span>
                            </button>
                            <a href="{{ route('taller.maquinas.editar', $maquina) }}" wire:navigate
                               class="flex items-center min-h-[38px] px-[14px] bg-white text-primario hover:text-primario border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold no-underline hover:border-primario">Editar</a>
                        @else
                            <span class="text-[12.5px] font-medium text-gris">{{ $activa ? 'Disponible para programar' : 'Fuera de la agenda' }}</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </div>

    @if ($pausada)
        <x-modal id="mantenimiento" titulo="Poner en mantenimiento" enviar="ponerEnMantenimiento" cerrar="cancelar"
                 :subtitulo="'«'.$pausada->nombre.'» sale de la agenda: Crokis no le programa trabajos hasta que la devolvás.'">
            @if ($trabajosPendientes > 0)
                <x-alerta tipo="aviso" titulo="Tiene trabajos programados">
                    {{ $trabajosPendientes === 1 ? 'Hay 1 trabajo' : "Hay {$trabajosPendientes} trabajos" }} en esta máquina de hoy en adelante. Siguen en la agenda hasta que {{ $trabajosPendientes === 1 ? 'lo reprogramés' : 'los reprogramés' }} en Producción.
                </x-alerta>
            @endif

            <div class="flex flex-col gap-[7px]">
                <label for="mq-nota" class="text-[13px] font-medium text-tinta">¿Por qué está parada? (opcional)</label>
                <input id="mq-nota" type="text" wire:model="nota" maxlength="255" placeholder="Por ejemplo: esperando lente" autocomplete="off" autofocus
                       aria-invalid="{{ $errors->has('nota') ? 'true' : 'false' }}"
                       class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-gris-suave focus:border-primario focus:shadow-foco {{ $errors->has('nota') ? 'border-error' : 'border-borde' }}">
                <x-maquinas.error campo="nota" />
            </div>

            <x-slot:pie>
                <button type="submit" wire:loading.attr="disabled" wire:target="ponerEnMantenimiento"
                        class="flex-1 min-h-12 bg-primario text-white rounded-[10px] text-[15px] font-semibold hover:brightness-[1.08] disabled:bg-primario-inactivo">Poner en mantenimiento</button>
                <button type="button" wire:click="cancelar"
                        class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
            </x-slot:pie>
        </x-modal>
    @endif
</div>
