{{--
    Estado vacío de Planes: todavía no hay ningún plan. El botón (slot) lo pone
    cada pestaña. Toma la medida de la pantalla completa del diseño.
--}}
<div class="flex flex-col items-center gap-[18px] px-6 py-[54px] border border-borde rounded-2xl bg-white text-center">
    <div class="relative size-[104px] flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <x-icono nombre="tarjeta" tamano="46" trazo="1.7" class="relative text-primario" />
    </div>
    <div class="flex flex-col gap-2 max-w-[440px]">
        <h2 class="m-0 text-[22px] font-semibold tracking-[-.01em]">Todavía no hay planes definidos</h2>
        <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Creá al menos un plan para poder suscribir talleres. Si vas a arrancar sin cobrar, dejá solo el plan Gratis.</p>
    </div>
    {{ $slot }}
</div>
