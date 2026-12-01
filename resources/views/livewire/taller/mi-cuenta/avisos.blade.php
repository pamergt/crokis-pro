@php
    $bloqueado = ! $editando;
    $columnas = 'grid grid-cols-[minmax(0,1fr)_56px_56px] lg:grid-cols-[minmax(0,1fr)_84px_84px] gap-3 items-center';
    $encabezado = 'text-[11.5px] font-semibold tracking-[.06em] uppercase text-gris';
@endphp

<form wire:submit="guardar" novalidate class="min-w-0 flex flex-col gap-4">
    <x-cuenta.aviso-estado :editando="$editando" :con-error="$errors->any()" />

    <section aria-labelledby="mc-avisos" class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
        <div class="flex flex-col gap-[3px]">
            <h2 id="mc-avisos" class="m-0 text-[15.5px] font-semibold">Qué te avisamos y por dónde</h2>
            <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">Esto aplica solo a tu cuenta; cada quien del taller elige lo suyo.</p>
        </div>

        <div role="table" aria-labelledby="mc-avisos" class="flex flex-col gap-[14px]">
            <div role="row" class="{{ $columnas }} pb-2 border-b border-borde">
                <span role="columnheader" class="{{ $encabezado }}">Aviso</span>
                <span role="columnheader" class="{{ $encabezado }} text-center">En la app</span>
                <span role="columnheader" class="{{ $encabezado }} text-center">Correo</span>
            </div>

            @foreach ($avisos as $clave => $aviso)
                <div role="row" wire:key="aviso-{{ $clave }}" class="{{ $columnas }} py-[11px] border-b border-borde-suave">
                    <span role="cell" class="min-w-0 flex flex-col gap-0.5">
                        <span class="text-[13.5px] font-medium text-tinta">{{ $aviso['etiqueta'] }}</span>
                        <span class="text-[12px] leading-[1.4] text-gris text-pretty">{{ $aviso['ayuda'] }}</span>
                    </span>
                    <span role="cell" class="flex justify-center">
                        <x-cuenta.interruptor modelo="canales.{{ $clave }}.en_app" etiqueta="{{ $aviso['etiqueta'] }}: avisarme en la app" :bloqueado="$bloqueado" />
                    </span>
                    <span role="cell" class="flex justify-center">
                        <x-cuenta.interruptor modelo="canales.{{ $clave }}.por_correo" etiqueta="{{ $aviso['etiqueta'] }}: avisarme por correo" :bloqueado="$bloqueado" />
                    </span>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 p-[14px] rounded-xl bg-superficie-clara border border-borde">
            <span class="flex-1 min-w-[180px] text-[12.5px] leading-[1.45] text-tinta-suave text-pretty" aria-live="polite">{{ $resumen }}</span>
            <button type="button" wire:click="soloLoImportante" @disabled($bloqueado)
                    class="flex-none min-h-10 px-[14px] bg-white border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold enabled:hover:border-primario {{ $bloqueado ? 'text-gris-suave' : 'text-primario' }}">Solo lo importante</button>
        </div>
    </section>

    <x-cuenta.pie :editando="$editando" :con-error="$errors->any()" />
</form>
