{{-- Fila de «Próximos a entregar». `alterna` cambia el color del avatar fila de por medio. --}}
@props(['entrega', 'alterna' => false])

<div class="flex items-center gap-[14px] px-[18px] py-[14px] border-b border-borde-suave">
    <span class="size-[38px] flex-none rounded-[10px] flex items-center justify-center text-[12.5px] font-semibold {{ $alterna ? 'bg-[#FFEDE9] text-[#D6432A]' : 'bg-primario-suave text-primario' }}">{{ $entrega->iniciales }}</span>
    <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
        <span class="text-[14px] font-semibold text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $entrega->cliente }}</span>
        <span class="text-[12.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $entrega->producto }}</span>
    </div>
    <div class="flex-none flex flex-col items-end gap-[5px]">
        <span class="text-[12.5px] font-medium {{ $entrega->atrasada ? 'text-error' : 'text-tinta' }}">{{ $entrega->cuando() }}</span>
        <span class="inline-flex items-center px-[9px] py-[3px] rounded-[99px] text-[11.5px] font-semibold {{ $entrega->situacion->clasesDePildora() }}">
            <span class="lg:hidden">{{ $entrega->situacion->etiquetaCorta() }}</span>
            <span class="hidden lg:inline">{{ $entrega->situacion->etiqueta() }}</span>
        </span>
    </div>
</div>
