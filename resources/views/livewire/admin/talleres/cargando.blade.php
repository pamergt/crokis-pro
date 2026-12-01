{{-- Skeleton de Talleres mientras llegan los datos (carga diferida de Livewire). --}}
<div class="min-h-full px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]" aria-busy="true">
    <span class="sr-only" role="status">Cargando los talleres…</span>

    <div class="w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">
        @include('livewire.admin.talleres.cargando-contenido')
    </div>
</div>
