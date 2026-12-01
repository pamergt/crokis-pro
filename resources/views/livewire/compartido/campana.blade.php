@php
    // Colores del diseño según el tono del aviso: [fondo sin leer, fondo del ícono, trazo, ícono].
    $tonos = [
        'alerta' => ['bg-[#FDFAFA]', 'bg-error-suave', 'text-error', 'atraso'],
        'aviso' => ['bg-[#FFFDF8]', 'bg-ambar-suave', 'text-ambar-fuerte', 'alerta'],
        'exito' => ['bg-[#F5FBF8]', 'bg-exito-suave', 'text-exito', 'check'],
        'info' => ['bg-superficie-clara', 'bg-primario-suave', 'text-primario', 'campana'],
    ];

    // Medidas y textos de cada shell, tal como los dibuja su prototipo.
    $shell = [
        'taller' => [
            'boton' => 'size-11 lg:size-[42px] rounded-[10px]',
            'icono' => 19,
            'punto' => 'top-[9px] right-[10px] lg:top-2 lg:right-[9px]',
            'panel' => '-right-[58px] lg:right-0 lg:mt-3 w-[304px] lg:w-[340px] rounded-[14px]',
            'titulo' => 'Notificaciones',
            'marcar' => 'Marcar todas como leídas',
        ],
        'admin' => [
            'boton' => 'size-11 lg:size-10 rounded-[9px]',
            'icono' => 18,
            'punto' => 'top-[9px] right-[10px] lg:top-[7px] lg:right-2',
            'panel' => '-right-[56px] lg:right-0 lg:mt-3 w-[300px] lg:w-[330px] rounded-[13px]',
            'titulo' => 'Novedades del equipo',
            'marcar' => 'Marcar leídas',
        ],
    ][$variante];
@endphp

<div class="relative flex-none order-1 lg:order-none" x-data="{ abierta: false }" x-on:keydown.escape.window="abierta = false" x-on:click.outside="abierta = false">
    <button type="button" x-on:click="abierta = !abierta" aria-label="Notificaciones" x-bind:aria-expanded="abierta"
            class="relative flex items-center justify-center border-[1.5px] text-tinta hover:border-primario {{ $shell['boton'] }}"
            x-bind:class="abierta ? 'bg-superficie border-primario' : 'bg-white border-borde'">
        <x-icono nombre="campana" :tamano="$shell['icono']" trazo="1.9" />
        @if ($this->sinLeer > 0)
            <span class="absolute size-2 rounded-full bg-coral border-[1.5px] border-white {{ $shell['punto'] }}"></span>
        @endif
    </button>

    <div x-show="abierta" x-cloak x-transition.opacity.duration.120ms
         class="absolute z-40 top-full bg-white border border-borde shadow-flotante overflow-hidden {{ $shell['panel'] }}">
        <div class="flex items-center justify-between gap-[10px] px-4 py-[14px] border-b border-borde">
            <span class="text-[14px] font-semibold">{{ $shell['titulo'] }}</span>
            @if ($this->sinLeer > 0)
                <button type="button" wire:click="marcarTodasComoLeidas" class="p-0 bg-transparent border-0 text-[12.5px] font-medium text-primario hover:text-primario-fuerte">{{ $shell['marcar'] }}</button>
            @endif
        </div>

        <div class="flex flex-col max-h-[300px] overflow-auto">
            @forelse ($this->notificaciones as $notificacion)
                @php([$fondo, $fondoIcono, $trazo, $icono] = $tonos[$notificacion->tono->value])
                <{{ $notificacion->url ? 'a' : 'div' }} @if ($notificacion->url) href="{{ $notificacion->url }}" @endif wire:key="notificacion-{{ $notificacion->id }}"
                    class="flex gap-[11px] px-4 py-[13px] border-b border-borde-suave no-underline {{ $notificacion->leida_at ? 'bg-white' : $fondo }}">
                    <span class="size-[30px] flex-none rounded-[9px] flex items-center justify-center {{ $fondoIcono }} {{ $trazo }}">
                        <x-icono :nombre="$icono" tamano="15" trazo="2" />
                    </span>
                    <span class="flex flex-col gap-[3px]">
                        <span class="text-[13.5px] font-medium leading-[1.4] text-tinta">{{ $notificacion->titulo }}</span>
                        <span class="text-[12px] text-gris">{{ ucfirst($notificacion->created_at->diffForHumans()) }}</span>
                    </span>
                </{{ $notificacion->url ? 'a' : 'div' }}>
            @empty
                <p class="m-0 px-4 py-6 text-[13.5px] leading-normal text-gris text-center">No tenés notificaciones por ahora.</p>
            @endforelse
        </div>

        @if (! $verTodas && $this->notificaciones->count() >= 8)
            <div class="px-4 py-3">
                <button type="button" wire:click="mostrarTodas" class="p-0 bg-transparent border-0 text-[13px] font-medium text-primario hover:text-primario-fuerte">Ver todas las notificaciones</button>
            </div>
        @endif
    </div>
</div>
