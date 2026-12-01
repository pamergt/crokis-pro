{{--
    Estado vacío de Inicio: el taller todavía no registró pedidos.
    `avance` es el porcentaje de configuración (ResumenDelTaller).
--}}
@props(['enlaces', 'avance'])

<div class="flex flex-col items-center gap-[22px] px-5 py-[30px] lg:px-8 lg:py-12 border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-[120px] flex items-center justify-center text-primario">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <div class="absolute top-4 right-5 size-3 rounded-full bg-coral"></div>
        <x-icono nombre="pedidos" tamano="58" trazo="1.7" class="relative" />
    </div>

    <div class="flex flex-col gap-[9px] max-w-[440px]">
        <h2 class="m-0 text-[22px] lg:text-[25px] leading-[1.22] font-semibold tracking-[-.01em]">Todavía no tenés pedidos</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">Cuando registrés tu primer pedido, acá vas a ver tus entregas del día, la carga de la semana y las alertas de tu taller.</p>
    </div>

    @php($puedeCrear = isset($enlaces['pedidos']) && auth()->user()->can('pedidos.gestionar'))

    @if ($puedeCrear || isset($enlaces['configuracion']))
        <div class="flex flex-col lg:flex-row gap-3 w-full lg:w-auto">
            @if ($puedeCrear)
                <x-boton :href="$enlaces['pedidos']" class="min-h-[48px]! px-[22px]! text-[15px]! hover:translate-y-0!">Creá tu primer pedido</x-boton>
            @endif
            @isset($enlaces['configuracion'])
                <x-boton variante="secundario" :href="$enlaces['configuracion']" class="min-h-[48px]! px-[22px]! text-[15px]!">Completá tu configuración</x-boton>
            @endisset
        </div>
    @endif

    @isset($enlaces['configuracion'])
        <div class="flex items-center gap-[10px] px-4 py-3 rounded-xl bg-white border border-borde">
            <span class="text-[13px] text-gris">Tu configuración va en</span>
            <span class="flex items-center gap-2">
                <span class="block w-[74px] h-1.5 rounded-[99px] bg-borde overflow-hidden" role="progressbar" aria-label="Avance de la configuración" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $avance }}">
                    <span class="block h-full bg-primario" style="width: {{ $avance }}%"></span>
                </span>
                <span class="text-[13px] font-semibold text-primario">{{ $avance }}%</span>
            </span>
        </div>
    @endisset
</div>
