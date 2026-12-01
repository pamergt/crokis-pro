{{--
    Marco de una pantalla de Soporte: el relleno y el ancho máximo del diseño.
    `leading-[normal]`: el prototipo no fija interlineado, así que el texto usa el de la fuente.
--}}
<div {{ $attributes->class('min-h-full flex flex-col px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]') }}>
    <div class="flex-1 w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">
        {{ $slot }}
    </div>
</div>
