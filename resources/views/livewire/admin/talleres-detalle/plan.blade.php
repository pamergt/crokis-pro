{{-- Modal «Cambiar plan»: el plan nuevo (también los ocultos al público) y su ciclo. --}}
@php
    $dinero = static fn (int $centavos): string => \App\Services\Clientes\FormatoDeDinero::entero($centavos);
@endphp

<x-admin-talleres.modal id="cambiar-plan" icono="cambiar" tono="primario" :titulo="'Cambiar plan de '.$ficha->nombre"
                        subtitulo="Se cierra la suscripción actual y se abre la nueva hoy mismo." enviar="cambiarPlan" cerrar="cerrarModal">
    @if ($ficha->plan)
        <div class="flex flex-wrap items-baseline justify-between gap-[10px] p-[13px] rounded-[11px] bg-superficie-clara border border-borde">
            <div class="flex flex-col gap-0.5 min-w-0">
                <span class="text-[12px] text-gris">Plan actual</span>
                <span class="text-[13.5px] font-semibold text-tinta">{{ $ficha->plan->nombre }}</span>
            </div>
            <span class="text-[12.5px] font-semibold text-tinta tabular-nums">{{ $ficha->plan->precio }}</span>
        </div>
    @endif

    <x-admin-talleres.campo nombre="plan" etiqueta="Plan nuevo" tipo="select" modelo="wire:model.live">
        @foreach ($planes as $opcion)
            <option value="{{ $opcion->clave }}">{{ \App\Services\Plataforma\Talleres\FormatoDeTaller::etiquetaDePlan($opcion) }}{{ $opcion->visible ? '' : ' (oculto al público)' }}</option>
        @endforeach
    </x-admin-talleres.campo>

    @if ($planElegido)
        <x-admin-talleres.campo nombre="ciclo" etiqueta="Ciclo" tipo="select" :ayuda="$planElegido->esGratis() ? 'El plan gratis no se cobra.' : 'La prueba dura '.\App\Services\Plataforma\Talleres\PlanesDelTaller::DIAS_DE_PRUEBA.' días y no cobra.'">
            @foreach (\App\Services\Plataforma\Talleres\PlanesDelTaller::ciclosDe($planElegido) as $tipo)
                <option value="{{ $tipo }}">{{ match ($tipo) {
                    'mensual' => 'Mensual · '.$dinero($planElegido->precio_mensual_centavos).' / mes',
                    'anual' => 'Anual · '.$dinero($planElegido->precio_anual_centavos).' / año',
                    'prueba' => 'Prueba de '.\App\Services\Plataforma\Talleres\PlanesDelTaller::DIAS_DE_PRUEBA.' días · sin costo',
                    default => 'Sin cobro',
                } }}</option>
            @endforeach
        </x-admin-talleres.campo>
    @endif

    <x-slot:pie>
        <x-admin-talleres.modal-boton tono="primario">Cambiar plan</x-admin-talleres.modal-boton>
        <x-admin-talleres.modal-cancelar cerrar="cerrarModal" />
    </x-slot:pie>
</x-admin-talleres.modal>
