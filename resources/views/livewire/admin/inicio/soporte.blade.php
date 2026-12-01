{{-- «Soporte al día». Las tarjetas y el aviso salen de PresentadorDeInicio. --}}
<section aria-labelledby="titulo-soporte" class="min-w-0 flex flex-col gap-3 p-4 border border-borde rounded-[14px] bg-white">
    <h3 id="titulo-soporte" class="m-0 text-[14.5px] font-semibold">Soporte al día</h3>

    <div class="grid grid-cols-2 gap-3">
        @foreach ($tarjetasDeSoporte as $tarjeta)
            <x-admin-inicio.caja :tono="$tarjeta['tono']" class="gap-[3px] p-3 rounded-[11px]">
                <span class="text-[11.5px] text-tinta-suave">{{ $tarjeta['etiqueta'] }}</span>
                <span class="text-[19px] font-bold tabular-nums leading-[1.1]">{{ $tarjeta['valor'] }}</span>
                <span class="text-[11px] text-gris">{{ $tarjeta['pista'] }}</span>
            </x-admin-inicio.caja>
        @endforeach
    </div>

    <div class="flex items-start gap-[9px] p-3 rounded-[11px] bg-superficie-clara border border-primario-linea">
        <svg class="flex-none mt-px text-primario" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
        <span class="text-[12px] leading-[1.45] text-tinta-suave text-pretty">{{ $notaDeSoporte }}</span>
    </div>
</section>
