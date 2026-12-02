{{-- Ventana de una solicitud de cambio de plan. `$ventanaDeSolicitud` viene de ListaDeSuscripciones::ventanaDeSolicitud(). --}}
@php($v = $ventanaDeSolicitud)

<x-admin.modal id="solicitud" :titulo="'Solicitud de '.$v['taller']"
               :subtitulo="'Hoy tiene '.$v['actual'].'. Lo pidió '.$v['pidio'].' el '.$v['cuando'].'.'"
               :enviar="$v['rechazando'] ? 'rechazarSolicitud' : 'activarSolicitud'" cerrar="cerrarModal">

    @if ($aviso)
        <x-alerta tipo="error">{{ $aviso }}</x-alerta>
    @endif

    <dl class="m-0 flex flex-col border border-borde rounded-xl overflow-hidden">
        @foreach ([['Plan que pidió', $v['plan']], ['Ciclo de cobro', $v['ciclo']], ['Cupón', $v['cupon'] ?? 'Sin cupón']] as [$etiqueta, $valor])
            <div class="flex items-baseline justify-between gap-3 px-[14px] py-[10px] border-b border-borde-suave">
                <dt class="text-[12.5px] text-tinta-suave">{{ $etiqueta }}</dt>
                <dd class="m-0 min-w-0 text-[13px] font-semibold text-tinta text-right [overflow-wrap:anywhere]">{{ $valor }}</dd>
            </div>
        @endforeach
        <div class="flex items-baseline justify-between gap-3 px-[14px] py-[10px] border-b border-borde-suave">
            <dt class="text-[12.5px] text-tinta-suave">Primer cobro, sin IVA</dt>
            <dd class="m-0 text-[13px] font-semibold text-tinta tabular-nums">{{ $v['subtotal'] }}</dd>
        </div>
        <div class="flex items-baseline justify-between gap-3 px-[14px] py-[10px] border-b border-borde-suave">
            <dt class="text-[12.5px] text-tinta-suave">IVA (12 %)</dt>
            <dd class="m-0 text-[13px] font-semibold text-tinta tabular-nums">{{ $v['iva'] }}</dd>
        </div>
        <div class="flex items-baseline justify-between gap-3 px-[14px] py-[11px] bg-superficie-clara">
            <dt class="text-[13px] font-semibold text-tinta">Total a pagar</dt>
            <dd class="m-0 text-[15px] font-bold text-primario tabular-nums">{{ $v['total'] }}</dd>
        </div>
    </dl>

    @if ($v['rechazando'])
        <x-admin.campo nombre="motivo" etiqueta="Motivo del rechazo" maxlength="200" placeholder="Por ejemplo: no recibimos el depósito" autocomplete="off" autofocus />
        <p class="m-0 text-[12px] leading-[1.45] text-gris text-pretty">El taller lo ve en su aviso. Su plan actual sigue igual y puede pedir el cambio otra vez.</p>
    @else
        <p class="m-0 text-[12px] leading-[1.45] text-gris text-pretty">Marcala pagada solo cuando ya recibiste la transferencia o el depósito: el plan cambia hoy, se salda la factura y queda en la bitácora.</p>

        <div class="flex flex-col gap-2 pt-[14px] border-t border-borde">
            <button type="button" wire:click="empezarRechazo"
                    class="min-h-[44px] px-4 bg-white text-coral-fuerte border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold hover:border-coral-fuerte">Rechazar solicitud</button>
        </div>
    @endif

    <x-slot:pie>
        @if ($v['rechazando'])
            <button type="submit" wire:loading.attr="disabled" wire:target="rechazarSolicitud"
                    class="flex-1 min-h-[46px] bg-coral-fuerte text-white border-0 rounded-[9px] text-[14.5px] font-semibold hover:brightness-[1.08] disabled:opacity-60">Rechazar solicitud</button>
            <button type="button" wire:click="volverDelRechazo"
                    class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Volver</button>
        @else
            <button type="submit" wire:loading.attr="disabled" wire:target="activarSolicitud"
                    class="flex-1 min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold hover:brightness-[1.08] disabled:opacity-60">Marcar pagada</button>
            <button type="button" wire:click="cerrarModal"
                    class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Cerrar</button>
        @endif
    </x-slot:pie>
</x-admin.modal>
