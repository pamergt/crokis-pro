{{--
    Crear taller: el formulario del alta y, ya creado, la confirmación.
    No hay registro abierto: cada taller lo da de alta el equipo de Crokis.
--}}
<div class="min-h-full px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]">
    <div class="w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">

        <div class="flex flex-col gap-[7px]">
            <x-admin-talleres.volver />
            <h2 class="m-0 text-[19px] lg:text-[22px] font-semibold tracking-[-.01em]">{{ $creado ? 'Taller creado' : 'Crear taller' }}</h2>
            <p class="m-0 text-[13.5px] leading-[1.55] text-gris text-pretty">
                {{ $creado
                    ? 'Ya quedó el tenant con su usuario administrador. Falta que el dueño active su cuenta.'
                    : 'En Crokis no hay registro abierto: cada taller lo damos de alta nosotros con su usuario administrador.' }}
            </p>
        </div>

        @if ($creado)
            <div class="flex flex-col gap-4 p-[22px] border-[1.5px] border-exito-borde rounded-[14px] bg-superficie-clara" role="status">
                <div class="flex flex-wrap items-start gap-[13px]">
                    <span class="size-[42px] flex-none rounded-[11px] bg-exito-suave flex items-center justify-center text-exito">
                        <x-icono nombre="sobre" tamano="22" trazo="2.2" />
                    </span>
                    <div class="flex-1 min-w-[200px] flex flex-col gap-1">
                        <span class="text-[16px] font-semibold text-tinta">Taller creado y enlace enviado</span>
                        <span class="text-[13px] leading-[1.55] text-tinta-suave text-pretty">Le mandamos el enlace de activación a {{ $creado['correo'] }}. Mientras no lo use, el taller aparece como "Invitación pendiente".</span>
                    </div>
                </div>

                <dl class="m-0 flex flex-col gap-[9px] p-[14px] rounded-[11px] bg-white border border-borde">
                    @foreach (['Taller' => $creado['nombre'], 'Administrador' => $creado['administrador'], 'Correo' => $creado['correo'], 'Plan inicial' => $creado['plan']] as $etiqueta => $valor)
                        <div class="flex flex-wrap items-baseline justify-between gap-[10px]">
                            <dt class="text-[12.5px] text-gris">{{ $etiqueta }}</dt>
                            <dd class="m-0 text-[13px] font-semibold text-tinta [overflow-wrap:anywhere]">{{ $valor }}</dd>
                        </div>
                    @endforeach
                </dl>

                <div class="flex items-start gap-[9px] p-3 rounded-[11px] bg-ambar-suave border border-ambar-borde text-ambar-fuerte">
                    <x-icono nombre="reloj" tamano="15" trazo="2" class="mt-px" />
                    <span class="text-[12.5px] leading-[1.45] text-pretty">El enlace vence en {{ $dias }} días. Con él, el dueño define su contraseña y entra al onboarding de su taller.</span>
                </div>

                <div class="flex flex-wrap gap-[9px]">
                    <a href="{{ route('admin.talleres.detalle', $creado['uuid']) }}" wire:navigate
                       class="flex-[1_1_100%] lg:flex-none flex items-center justify-center min-h-[44px] px-[17px] bg-primario text-white hover:text-white no-underline rounded-[9px] text-[13.5px] font-semibold hover:brightness-[1.08]">Ver el taller</a>
                    <button type="button" wire:click="nuevo"
                            class="flex-[1_1_100%] lg:flex-none min-h-[44px] px-[17px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold hover:border-primario">Crear otro taller</button>
                </div>
            </div>
        @else
            <form wire:submit="crear" novalidate
                  x-data="{
                      get correo() { return ($wire.correo ?? '').trim() },
                      get correoValido() { return /.+@.+\..+/.test(this.correo) },
                      get correoDudoso() { return this.correo !== '' && ! this.correoValido },
                      get listo() { return ($wire.nombre ?? '').trim().length > 2 && ($wire.administrador ?? '').trim().length > 2 && this.correoValido },
                  }"
                  class="grid gap-3 items-start grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
                <div class="min-w-0 flex flex-col gap-3">
                    <x-admin-talleres.tarjeta titulo="Datos del taller" separacion="gap-[14px]" class="border-borde bg-white">
                        <x-admin-talleres.campo nombre="nombre" etiqueta="Nombre del taller" placeholder="Serigrafía El Quetzal" autocomplete="off" />

                        <div class="grid gap-3 items-end grid-cols-1 lg:grid-cols-2">
                            <x-admin-talleres.campo nombre="departamento" etiqueta="Departamento" opcional tipo="select">
                                @foreach ($departamentos as $departamento)
                                    <option value="{{ $departamento }}">{{ $departamento }}</option>
                                @endforeach
                            </x-admin-talleres.campo>
                            <x-admin-talleres.campo nombre="zona" etiqueta="Municipio o zona" opcional placeholder="Zona 9" autocomplete="off" />
                        </div>

                        <x-admin-talleres.campo nombre="plan" etiqueta="Plan inicial" tipo="select">
                            @foreach ($planes as $clave => $etiqueta)
                                <option value="{{ $clave }}">{{ $etiqueta }}</option>
                            @endforeach
                        </x-admin-talleres.campo>
                    </x-admin-talleres.tarjeta>

                    <x-admin-talleres.tarjeta separacion="gap-[14px]" class="border-borde bg-white">
                        <div class="flex flex-col gap-[3px]">
                            <h3 class="m-0 text-[14.5px] font-semibold">Usuario administrador inicial</h3>
                            <span class="text-[12px] leading-[1.45] text-gris text-pretty">Es el dueño del taller. Queda con rol Dueño / Admin y desde ahí invita a su equipo.</span>
                        </div>
                        <div class="grid gap-3 grid-cols-1 lg:grid-cols-2">
                            <x-admin-talleres.campo nombre="administrador" etiqueta="Nombre completo" placeholder="Elena Cocón" autocomplete="off" />
                            <x-admin-talleres.campo nombre="correo" etiqueta="Correo" type="email" placeholder="elena@taller.gt" autocomplete="off"
                                                    problema="correoDudoso" mensaje="Ese correo no se ve bien. Revisalo antes de enviar el enlace." />
                        </div>
                    </x-admin-talleres.tarjeta>
                </div>

                <div class="min-w-0 flex flex-col gap-3">
                    <x-admin-talleres.tarjeta titulo="Qué pasa al crearlo" separacion="gap-[11px]" class="border-primario-linea bg-superficie-clara">
                        @foreach ([
                            'Se crea el taller con su plan y queda visible en esta lista como "Invitación pendiente".',
                            'Se crea su usuario administrador y le llega el enlace de activación al correo.',
                            'Con ese enlace define su contraseña, entra y hace el onboarding de su taller.',
                        ] as $paso)
                            <div class="flex gap-[10px]">
                                <span class="size-[21px] flex-none rounded-full bg-primario-suave flex items-center justify-center text-[11px] font-bold text-primario">{{ $loop->iteration }}</span>
                                <span class="flex-1 min-w-0 text-[12.5px] leading-[1.5] text-tinta-suave text-pretty">{{ $paso }}</span>
                            </div>
                        @endforeach
                    </x-admin-talleres.tarjeta>

                    <div class="flex flex-col gap-[9px]">
                        <button type="submit" x-bind:disabled="! listo" wire:loading.class="opacity-60 pointer-events-none"
                                class="min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold shadow-boton enabled:hover:brightness-[1.08] disabled:bg-primario-borde">Crear taller y enviar enlace</button>
                        <a href="{{ route('admin.talleres') }}" wire:navigate
                           class="flex items-center justify-center min-h-[42px] text-[13px] font-medium text-gris hover:text-gris no-underline">Cancelar</a>
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
