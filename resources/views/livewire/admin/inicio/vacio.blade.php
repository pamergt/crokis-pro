{{-- Estado vacío del dashboard: la plataforma todavía no tiene talleres. --}}
<div class="flex flex-col items-center gap-[18px] px-6 py-14 border border-borde rounded-2xl bg-white text-center">
    <div class="relative size-[104px] flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <x-icono nombre="talleres" tamano="48" trazo="1.7" class="relative text-primario" />
    </div>
    <div class="flex flex-col gap-2 max-w-[440px]">
        <h2 class="m-0 text-[22px] font-semibold tracking-[-.01em]">Todavía no hay talleres en Crokis</h2>
        @if ($urlCrear)
            <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Creá el primero desde acá: le das nombre, correo del dueño y plan, y le llega la invitación para activar su cuenta.</p>
        @else
            <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Cuando el equipo cree el primero, acá vas a ver cómo van las altas, las invitaciones y los tickets de soporte.</p>
        @endif
    </div>
    @if ($urlCrear)
        <a href="{{ $urlCrear }}"
           class="inline-flex items-center justify-center min-h-[46px] px-5 bg-primario text-white hover:text-white no-underline rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08]">Crear el primer taller</a>
    @endif
</div>
