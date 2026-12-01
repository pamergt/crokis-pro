{{--
    Configuración del taller: subnavegación de secciones (columna en
    escritorio, tira deslizable en móvil) y, al lado, la sección elegida.
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
    <div class="w-full max-w-[1120px] mx-auto grid grid-cols-1 lg:grid-cols-[236px_minmax(0,1fr)] gap-[14px] lg:gap-5 items-start">

        {{-- En móvil la sección activa puede quedar fuera de la tira: se desliza hasta ella. --}}
        <nav aria-label="Secciones de la configuración"
             x-data x-init="$el.scrollLeft = Math.max(0, ($el.querySelector('[aria-current]')?.offsetLeft ?? 0) - $el.offsetLeft - $el.clientLeft - 4)"
             class="min-w-0 flex flex-row lg:flex-col gap-[6px] lg:gap-0.5 overflow-x-auto p-1 lg:p-[6px] bg-superficie lg:bg-transparent border border-borde lg:border-0 rounded-xl">
            @foreach ($secciones as $id => $item)
                @php($activa = $id === $seccion)
                <a href="{{ route('taller.configuracion', $id === 'perfil' ? [] : ['seccion' => $id]) }}" @if ($activa) aria-current="page" @endif
                   class="flex items-center gap-[10px] flex-none min-h-[42px] px-[13px] rounded-[9px] text-[13.5px] text-left whitespace-nowrap no-underline {{ $activa ? 'bg-primario-suave text-primario hover:text-primario font-semibold' : 'text-tinta-suave hover:text-tinta-suave font-medium' }}">
                    <x-icono :nombre="$item['icono']" tamano="17" trazo="1.9" />
                    <span class="lg:hidden">{{ $item['corta'] }}</span>
                    <span class="hidden lg:inline">{{ $item['etiqueta'] }}</span>
                </a>
            @endforeach
        </nav>

        @livewire($componente, key($seccion))
    </div>
</div>
