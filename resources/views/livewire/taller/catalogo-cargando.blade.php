{{--
    Skeleton del Catálogo mientras llega la lista (carga diferida de Livewire).
    No consulta nada: dibuja las filas que va a ver la persona.
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]" aria-busy="true">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">
        <span class="sr-only" role="status">Cargando el catálogo…</span>

        <div class="border border-borde rounded-2xl overflow-hidden">
            @foreach (['w-[120px]', 'w-[92px]', 'w-[134px]', 'w-[104px]', 'w-[118px]', 'w-[96px]'] as $ancho)
                <div class="flex items-center gap-[14px] px-[18px] py-4 border-b border-borde-suave">
                    <x-esqueleto class="flex-1 h-4" />
                    <x-esqueleto class="h-4 {{ $ancho }}" />
                    <x-esqueleto class="w-[74px] h-6 rounded-full" />
                </div>
            @endforeach
        </div>
    </div>
</div>
