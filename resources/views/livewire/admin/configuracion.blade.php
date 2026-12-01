{{--
    Configuración del panel: subnavegación de secciones (columna en escritorio,
    tira deslizable en móvil) y, al lado, la sección elegida. El buscador vive
    en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="box-border px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]">
    <div class="w-full max-w-[1240px] min-h-full mx-auto grid grid-cols-1 lg:grid-cols-[218px_minmax(0,1fr)] gap-3 lg:gap-[18px] items-start">

        {{-- En móvil la sección activa puede quedar fuera de la tira: se desliza hasta ella. --}}
        <nav aria-label="Secciones de la configuración"
             x-data x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })"
             class="min-w-0 flex flex-row lg:flex-col gap-[6px] lg:gap-0.5 overflow-x-auto scroll-px-1 p-1 lg:p-[5px] bg-superficie lg:bg-transparent border border-borde lg:border-0 rounded-[11px]">
            @foreach ($secciones as $id => $item)
                @php($activa = $id === $seccion)
                <a href="{{ route('admin.configuracion', $id === 'general' ? [] : ['seccion' => $id]) }}" @if ($activa) aria-current="page" @endif
                   class="flex items-center gap-[9px] flex-none min-h-[44px] lg:min-h-[38px] px-[11px] rounded-lg text-[12.5px] text-left whitespace-nowrap no-underline {{ $activa ? 'bg-primario-suave text-primario hover:text-primario font-semibold' : 'text-tinta-suave hover:text-tinta-suave font-medium' }}">
                    <x-icono :nombre="$item['icono']" tamano="16" trazo="1.9" />
                    <span class="lg:hidden">{{ $item['corta'] }}</span>
                    <span class="hidden lg:inline">{{ $item['etiqueta'] }}</span>
                </a>
            @endforeach
        </nav>

        @livewire($componente, key($seccion))
    </div>
</div>
