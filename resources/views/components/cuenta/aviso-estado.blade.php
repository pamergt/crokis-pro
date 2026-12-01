{{--
    Franja de estado de una sección de «Mi cuenta»: editando (ámbar), error
    (coral) y guardando (teal, mientras corre la acción `guardar`).
--}}
@props(['editando' => false, 'conError' => false])

@if ($editando)
    <div wire:loading.remove.delay wire:target="guardar" role="{{ $conError ? 'alert' : 'status' }}"
         class="flex items-center gap-[11px] px-[15px] py-[13px] rounded-xl border {{ $conError ? 'bg-coral-suave border-coral-borde text-coral-fuerte' : 'bg-ambar-suave border-ambar-borde text-ambar-fuerte' }}">
        <x-icono :nombre="$conError ? 'alerta' : 'lapiz'" tamano="18" trazo="2" />
        <span class="flex-1 min-w-0 text-[13.5px] leading-[1.45] font-medium text-pretty">{{ $conError ? 'Revisá lo marcado en rojo: no pudimos guardar tus cambios.' : 'Estás editando tu cuenta. Guardá para aplicar los cambios.' }}</span>
    </div>

    <div wire:loading.flex.delay wire:target="guardar" role="status"
         class="hidden items-center gap-[11px] px-[15px] py-[13px] rounded-xl border bg-primario-suave border-primario-linea text-primario-fuerte">
        <span class="box-content size-[18px] flex-none rounded-full border-[2.5px] border-primario-borde border-t-primario animate-[crokis-girar_.8s_linear_infinite]"></span>
        <span class="flex-1 min-w-0 text-[13.5px] leading-[1.45] font-medium text-pretty">Guardando los cambios de tu cuenta…</span>
    </div>
@endif
