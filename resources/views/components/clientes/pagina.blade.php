{{--
    Marco de una pantalla de Clientes: el relleno y el ancho máximo del diseño.
    `leading-[normal]`: el prototipo no fija interlineado, así que el texto usa el de la fuente.
--}}
<div {{ $attributes->class('px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]') }}>
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">
        {{ $slot }}
    </div>
</div>
