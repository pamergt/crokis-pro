{{-- `leading-[normal]`: el prototipo no fija interlineado, y el del navegador no es 1.5 exacto. --}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
    @if (session('estado') || $errors->has('credenciales'))
        <div class="w-full max-w-[1000px] mx-auto mb-[14px]">
            @if (session('estado'))
                <x-alerta tipo="exito">{{ session('estado') }}</x-alerta>
            @else
                <x-alerta tipo="error">{{ $errors->first('credenciales') }}</x-alerta>
            @endif
        </div>
    @endif

    <div class="w-full max-w-[1000px] mx-auto grid grid-cols-[1fr] lg:grid-cols-[224px_minmax(0,1fr)] gap-[14px] lg:gap-5 items-start">

        {{-- En móvil las pestañas se desplazan: al cargar, la activa queda a la vista. --}}
        <nav aria-label="Secciones de tu cuenta" x-data
             x-init="$el.scrollLeft += Math.max(0, $refs.activa.getBoundingClientRect().right + 5 - $el.getBoundingClientRect().right)"
             class="min-w-0 flex flex-row lg:flex-col gap-[6px] lg:gap-0.5 overflow-x-auto p-1 lg:p-[6px] bg-superficie lg:bg-transparent border border-borde lg:border-0 rounded-xl">
            @foreach ($pestanas as $id => $pestana)
                @php($activa = $id === $seccion)
                <a href="{{ route('taller.cuenta', $id) }}" wire:key="pestana-{{ $id }}"
                   @if ($activa) aria-current="page" x-ref="activa" @endif
                   class="flex items-center gap-[10px] flex-none min-h-[42px] px-[13px] rounded-[9px] text-[13.5px] whitespace-nowrap no-underline {{ $activa ? 'bg-primario-suave text-primario hover:text-primario font-semibold' : 'text-tinta-suave hover:text-tinta-suave font-medium' }}">
                    <x-icono :nombre="$pestana['icono']" tamano="17" trazo="1.9" />
                    {{ $pestana['etiqueta'] }}
                </a>
            @endforeach
        </nav>

        @livewire($componente, key($seccion))
    </div>
</div>
