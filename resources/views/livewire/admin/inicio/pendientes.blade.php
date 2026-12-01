{{-- «Talleres con invitación pendiente». `$resumen->pendientes` sale de InvitacionesPendientes. --}}
@php($pendientes = $resumen->pendientes)

<section aria-labelledby="titulo-pendientes" class="min-w-0 flex flex-col gap-3 p-4 border border-borde rounded-[14px] bg-white">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h3 id="titulo-pendientes" class="m-0 text-[14.5px] font-semibold">Talleres con invitación pendiente</h3>
        <span class="text-[12px] text-gris">{{ match ($pendientes->total) {
            0 => 'Ninguno espera activación',
            1 => '1 espera activación',
            default => $pendientes->total.' esperan activación',
        } }}</span>
    </div>

    @if ($aviso)
        <x-alerta tipo="error">{{ $aviso }}</x-alerta>
    @endif

    @if ($pendientes->lista === [])
        <span class="py-[22px] text-center text-[12.5px] text-gris">Todos los talleres ya activaron su cuenta.</span>
    @else
        <div role="list" class="flex flex-col">
            @foreach ($pendientes->lista as $pendiente)
                @php($reenviado = in_array($pendiente->uuid, $reenviados, true))
                <div role="listitem" wire:key="pendiente-{{ $pendiente->uuid }}" class="flex flex-wrap items-center gap-[10px] py-[10px] border-b border-borde-suave">
                    <span class="size-[30px] flex-none rounded-lg bg-ambar-suave flex items-center justify-center text-[11px] font-semibold text-ambar-fuerte">{{ $pendiente->iniciales }}</span>
                    <div class="flex-1 min-w-[120px] flex flex-col gap-px">
                        <span class="text-[13px] font-semibold text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $pendiente->nombre }}</span>
                        @if ($pendiente->correo !== '')
                            <span class="text-[11.5px] text-gris [overflow-wrap:anywhere]">{{ $pendiente->correo }}</span>
                        @endif
                    </div>
                    <span class="flex-none text-[11.5px] font-semibold tabular-nums whitespace-nowrap {{ $pendiente->esperaLarga ? 'text-coral-fuerte' : 'text-gris' }}">{{ \App\Services\Plataforma\Dashboard\FormatoDelPanel::haceDias($pendiente->dias) }}</span>
                    @if ($puedeReenviar)
                        <button type="button" wire:click="reenviar('{{ $pendiente->uuid }}')" wire:loading.attr="disabled" wire:target="reenviar('{{ $pendiente->uuid }}')"
                                class="flex-none min-h-[34px] px-[11px] bg-white text-primario border-[1.5px] border-borde rounded-lg text-[12px] font-semibold whitespace-nowrap enabled:hover:border-primario">{{ $reenviado ? 'Reenviado' : 'Reenviar' }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</section>
