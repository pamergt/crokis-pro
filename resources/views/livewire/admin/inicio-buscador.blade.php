{{--
    Resultados flotantes del buscador de la barra superior. Se alinean con el
    campo por las variables CSS que deja ubicar-resultados-del-buscador.js.
--}}
<div x-data="{ oculto: false }"
     x-on:shell-buscar.window="oculto = false; $wire.$set('texto', $event.detail.texto)"
     x-on:keydown.escape.window="oculto = true"
     x-on:click.window="if (! $event.target.closest('[role=search], [data-resultados]')) oculto = true">
    @if ($busca)
        <div data-resultados x-show="! oculto"
             class="hidden lg:block fixed z-[45] left-[var(--buscador-izquierda)] top-[var(--buscador-arriba)] w-[var(--buscador-ancho)] bg-white border border-borde rounded-[11px] shadow-[0_12px_30px_rgba(18,51,58,.16)] overflow-hidden leading-[normal]">
            @forelse ($resultados as $resultado)
                @php($etiqueta = $conDetalle ? 'a' : 'div')
                <{{ $etiqueta }} @if ($conDetalle) href="{{ route('admin.talleres.detalle', $resultado->uuid) }}" @endif wire:key="resultado-{{ $resultado->uuid }}"
                    class="flex items-center gap-[10px] px-3 py-[10px] border-b border-borde-suave no-underline hover:bg-superficie-clara">
                    <span class="size-7 flex-none rounded-lg bg-primario-suave flex items-center justify-center text-[11px] font-semibold text-primario">{{ $resultado->iniciales }}</span>
                    <span class="flex-1 min-w-0 flex flex-col gap-px">
                        <span class="text-[13px] font-semibold text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $resultado->nombre }}</span>
                        <span class="text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $resultado->detalle }}</span>
                    </span>
                    <span class="flex-none px-2 py-[3px] rounded-full text-[10.5px] font-semibold {{ match ($resultado->tono) {
                        \App\Enums\TonoDelPanel::Exito => 'bg-exito-suave text-exito',
                        \App\Enums\TonoDelPanel::Ambar => 'bg-ambar-suave text-ambar-fuerte',
                        \App\Enums\TonoDelPanel::Coral => 'bg-coral-suave text-coral-fuerte',
                        default => 'bg-superficie text-gris',
                    } }}">{{ $resultado->estado }}</span>
                </{{ $etiqueta }}>
            @empty
                <div class="p-[14px]">
                    <span class="text-[12.5px] text-gris">Ningún taller coincide con "{{ trim($texto) }}".</span>
                </div>
            @endforelse
        </div>
    @endif
</div>
