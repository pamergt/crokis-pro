{{--
    Aviso informativo del módulo Planes (caja turquesa con ícono de información).
    `amplio` es la medida del aviso de la pestaña Planes; sin él, la de Suscripciones.
--}}
@props(['amplio' => false])

<div {{ $attributes->class(['flex items-start gap-[10px] bg-primario-suave border border-primario-linea', 'px-[15px] py-[13px] rounded-xl' => $amplio, 'px-[14px] py-3 rounded-xl' => ! $amplio]) }}>
    <svg class="flex-none mt-px" width="{{ $amplio ? 17 : 16 }}" height="{{ $amplio ? 17 : 16 }}" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
    <span class="flex-1 min-w-0 leading-[1.5] text-primario-fuerte text-pretty {{ $amplio ? 'text-[12.5px]' : 'text-[12px]' }}">{{ $slot }}</span>
</div>
