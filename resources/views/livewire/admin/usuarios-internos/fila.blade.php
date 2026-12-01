{{--
    Una persona del equipo: tarjeta en móvil, fila de la tabla en escritorio.
    `$fila` llega resuelta desde el componente (ver UsuariosInternos::filas()).
--}}
@php
    $estado = $fila['estado'];
    $desactivado = $estado === \App\Enums\EstadoUsuario::Desactivado;
    $bloqueado = $fila['bloqueado'] || ! $puedeGestionar;

    // Colores del diseño por estado: [píldora, punto].
    [$pildora, $punto] = match ($estado) {
        \App\Enums\EstadoUsuario::Activo => ['bg-exito-suave text-exito', 'bg-exito'],
        \App\Enums\EstadoUsuario::Pendiente => ['bg-ambar-suave text-ambar-fuerte', 'bg-ambar'],
        \App\Enums\EstadoUsuario::Desactivado => ['bg-superficie text-tinta-suave', 'bg-gris-suave'],
    };

    $avatar = match (true) {
        $desactivado => 'bg-superficie text-gris-suave',
        $fila['esSuperAdmin'] => 'bg-primario-suave text-primario',
        default => 'bg-superficie text-tinta-suave',
    };

    $accion = $desactivado ? 'reactivar' : 'desactivar';
    $botonChico = 'flex-1 min-h-10 bg-white border-[1.5px] rounded-[9px] text-[12.5px] font-semibold lg:flex-none lg:min-h-9 lg:px-[9px] lg:rounded-lg lg:text-[11.5px] lg:whitespace-nowrap lg:enabled:hover:border-primario';
@endphp

<div role="listitem" wire:key="interno-{{ $fila['uuid'] }}"
     class="flex flex-wrap items-center gap-[10px] p-[13px] border border-borde rounded-[12px] lg:grid lg:grid-cols-[minmax(150px,1.2fr)_116px_128px_152px] lg:min-w-[624px] lg:px-3 lg:py-[11px] lg:border-0 lg:border-b lg:border-borde-suave lg:rounded-none {{ $desactivado ? 'bg-[#FBFDFD] opacity-75' : 'bg-white' }}">

    {{-- Persona --}}
    <div class="order-1 lg:order-none flex-1 min-w-0 flex items-center gap-[10px]">
        <span class="size-9 lg:size-[34px] flex-none rounded-[9px] flex items-center justify-center text-[12px] lg:text-[11.5px] font-semibold {{ $avatar }}">{{ $fila['iniciales'] }}</span>
        <div class="flex-1 lg:flex-none min-w-0 flex flex-col gap-px">
            <span class="flex flex-wrap items-center gap-[7px]">
                <span class="text-[14px] leading-[1.3] lg:text-[13.5px] lg:leading-[normal] font-semibold text-tinta lg:overflow-hidden lg:text-ellipsis lg:whitespace-nowrap">{{ $fila['nombre'] }}</span>
                @if ($fila['esVos'])
                    <span class="hidden lg:block px-[7px] py-0.5 rounded-[99px] bg-primario-suave text-[10px] font-semibold text-primario">Vos</span>
                @endif
            </span>
            <span class="text-[11.5px] text-gris [overflow-wrap:anywhere] lg:overflow-hidden lg:text-ellipsis lg:whitespace-nowrap">{{ $fila['correo'] }}</span>
            <span class="hidden lg:block text-[11px] text-gris-suave overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila['actividad'] }}</span>
        </div>
    </div>

    {{-- Rol, editable en línea --}}
    <div class="order-3 lg:order-none w-full lg:w-auto flex">
        <select wire:key="rol-{{ $fila['uuid'] }}-{{ $sello }}" wire:change="cambiarRol('{{ $fila['uuid'] }}', $event.target.value)"
                aria-label="Rol de {{ $fila['nombre'] }}" @disabled($bloqueado)
                class="w-full h-[42px] lg:h-[38px] px-[11px] lg:px-[10px] text-[13.5px] lg:text-[12.5px] border-[1.5px] border-borde rounded-[9px] lg:rounded-lg outline-none focus:border-primario {{ $bloqueado ? 'bg-superficie-clara text-gris cursor-not-allowed opacity-70' : 'bg-white text-tinta cursor-pointer' }}">
            @foreach ($this->roles as $rol)
                <option value="{{ $rol->clave }}" @selected($rol->clave === $fila['rol'])>{{ $rol->nombre }}</option>
            @endforeach
        </select>
    </div>

    {{-- Estado --}}
    <div class="order-2 lg:order-none flex-none flex lg:justify-center">
        <span class="inline-flex items-center gap-[6px] px-[9px] py-[3px] lg:py-1 rounded-[99px] text-[11px] lg:text-[11.5px] font-semibold whitespace-nowrap {{ $pildora }}">
            <span class="hidden lg:block size-[6px] rounded-full {{ $punto }}"></span>
            {{ $estado->etiqueta() }}
        </span>
    </div>

    {{-- Acciones --}}
    <div class="order-4 lg:order-none w-full lg:w-auto flex flex-wrap gap-2 lg:items-center lg:justify-end lg:gap-[6px]">
        @if ($puedeGestionar)
            <button type="button" wire:click="editar('{{ $fila['uuid'] }}')" aria-label="Editar {{ $fila['nombre'] }}"
                    class="flex-1 min-h-10 flex items-center justify-center bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold lg:flex-none lg:size-8 lg:min-h-0 lg:rounded-lg lg:hover:border-primario lg:hover:bg-primario-suave">
                <span class="lg:hidden">Editar</span>
                <x-icono nombre="lapiz" tamano="14" trazo="2" class="hidden lg:block" />
            </button>

            @if ($estado === \App\Enums\EstadoUsuario::Pendiente)
                <button type="button" wire:click="reenviar('{{ $fila['uuid'] }}')" wire:loading.attr="disabled" wire:target="reenviar('{{ $fila['uuid'] }}')"
                        class="{{ $botonChico }} text-primario border-borde">{{ $fila['reenviado'] ? 'Reenviado' : 'Reenviar' }}</button>
            @endif

            <button type="button" wire:click="{{ $accion }}('{{ $fila['uuid'] }}')"
                    @if ($bloqueado) disabled @else wire:loading.attr="disabled" wire:target="{{ $accion }}('{{ $fila['uuid'] }}')" @endif
                    class="{{ $botonChico }} {{ match (true) {
                        $bloqueado => 'text-gris-suave border-borde',
                        $desactivado => 'text-primario border-borde',
                        default => 'text-coral-fuerte border-coral-borde',
                    } }}">{{ $desactivado ? 'Reactivar' : 'Desactivar' }}</button>
        @endif
    </div>
</div>
