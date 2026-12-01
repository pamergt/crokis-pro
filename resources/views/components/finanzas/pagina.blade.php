{{--
    Marco de Finanzas: el relleno del contenido y el ancho máximo del diseño.
    La línea bajo el título de la barra superior («Q 52,320 cobrado · …») cambia
    con el rango de fechas, así que la pantalla la avisa con el evento
    `subtitulo` y acá se actualiza (la barra queda fuera del componente).
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]"
     x-data x-on:subtitulo.window="document.querySelector('header h1 + p')?.replaceChildren($event.detail.texto)">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">
        {{ $slot }}
    </div>
</div>
