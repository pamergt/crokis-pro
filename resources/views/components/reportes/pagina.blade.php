{{--
    Marco de Reportes: el relleno y el ancho máximo del diseño. Cuando el
    reporte carga, avisa con el evento `subtitulo` y se actualiza la línea
    bajo el título de la barra superior (que queda fuera del componente).
    `leading-[normal]`: el prototipo no fija interlineado, así que el texto usa el de la fuente.
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]"
     x-data x-on:subtitulo.window="document.querySelector('header h1 + p')?.replaceChildren($event.detail.texto)">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">
        {{ $slot }}
    </div>
</div>
