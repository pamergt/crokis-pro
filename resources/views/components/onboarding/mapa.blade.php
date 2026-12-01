{{--
    Mapa ilustrativo de «Datos del taller»: todavía no hay proveedor de mapas
    conectado, así que no se geocodifica nada y la ubicación queda sin fijar.
--}}
<div {{ $attributes->class('relative h-[183px] box-border rounded-xl overflow-hidden border-[1.5px] border-borde bg-[#EDF3F3]') }}>
    <div class="absolute inset-0 bg-[repeating-linear-gradient(0deg,rgba(14,116,128,.13)_0_1px,transparent_1px_34px),repeating-linear-gradient(90deg,rgba(14,116,128,.13)_0_1px,transparent_1px_34px)]"></div>
    <div class="absolute inset-x-0 top-16 h-4 bg-white opacity-75"></div>
    <div class="absolute inset-y-0 left-[118px] w-3.5 bg-white opacity-75"></div>
    <div class="absolute left-9 top-[104px] w-[76px] h-[46px] box-border bg-[rgba(14,116,128,.09)] border border-[rgba(14,116,128,.18)] rounded"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-full flex flex-col items-center gap-[3px]">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="#FF5A3C" stroke="#FFFFFF" stroke-width="1.6" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7Z"></path><circle cx="12" cy="9" r="2.4" fill="#FFFFFF" stroke="none"></circle></svg>
        <span class="w-2 h-1 rounded-full bg-[rgba(18,51,58,.2)]"></span>
    </div>
    <span class="absolute left-3 bottom-3 px-[11px] py-[6px] rounded-full bg-white border border-borde text-[11.5px] font-medium text-tinta-suave">Ubicación sin fijar</span>
    <button type="button" disabled title="Disponible cuando se conecte el mapa"
            class="absolute right-[10px] bottom-[10px] flex items-center gap-[7px] min-h-[38px] px-[13px] bg-white text-primario border border-borde rounded-[9px] text-[12.5px] font-semibold shadow-[0_2px_8px_rgba(18,51,58,.1)] disabled:cursor-not-allowed">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M12 2v3M12 19v3M2 12h3M19 12h3"></path></svg>
        Usar mi ubicación
    </button>
</div>
