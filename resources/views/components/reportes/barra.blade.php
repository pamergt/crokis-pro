{{--
    Barra de progreso de Reportes (pista gris y relleno). `ancho` va en porcentaje
    y sale de datos, por eso es lo único en `style`. `grosor` es la altura de la pista.
--}}
@props(['ancho', 'color' => 'bg-primario', 'grosor' => 'h-[10px]'])

<span {{ $attributes->class(['block rounded-full bg-[#F0F5F5] overflow-hidden', $grosor]) }} aria-hidden="true">
    <span class="block h-full rounded-full {{ $color }}" style="width: {{ $ancho }}%"></span>
</span>
