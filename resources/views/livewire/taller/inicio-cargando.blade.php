{{--
    Skeleton de Inicio mientras llega el resumen (carga diferida de Livewire).
    No consulta nada: dibuja las mismas tarjetas que va a ver la persona.
--}}
<div class="px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-[26px] lg:pb-9 leading-[normal]" aria-busy="true">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px] lg:gap-[22px]">
        <span class="sr-only" role="status">Cargando el resumen de tu taller…</span>

        <x-inicio.encabezado :$ahora :$nombre :$enlaces />

        <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(178px,1fr))] gap-3">
            <x-inicio.indicador etiqueta="Pedidos activos" icono="pedidos" cargando />
            <x-inicio.indicador etiqueta="Por entregar hoy" icono="entrega" cargando />
            <x-inicio.indicador etiqueta="Por entregar esta semana" icono="semana" cargando />
            @if ($veCarga)
                <x-inicio.indicador etiqueta="Capacidad disponible" icono="capacidad" cargando />
            @endif
            @if ($veIngresos)
                <x-inicio.indicador etiqueta="Ingresos del mes" icono="dinero" cargando />
            @endif
        </div>

        <div class="grid grid-cols-1 {{ $veCarga ? 'lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]' : '' }} gap-4 items-start">
            <x-inicio.panel-entregas :href="$enlaces['pedidos'] ?? null">
                @for ($fila = 0; $fila < 5; $fila++)
                    <div class="flex items-center gap-[14px] px-[18px] py-[14px] border-b border-borde-suave">
                        <span class="block w-full h-[38px] rounded-[9px] bg-borde-tenue animate-pulso"></span>
                    </div>
                @endfor
            </x-inicio.panel-entregas>

            @if ($veCarga)
                <x-inicio.panel-carga>
                    <div class="flex flex-col gap-[15px]">
                        @for ($fila = 0; $fila < 4; $fila++)
                            <x-inicio.barra-carga />
                        @endfor
                    </div>
                </x-inicio.panel-carga>
            @endif
        </div>
    </div>
</div>
