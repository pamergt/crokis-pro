{{--
    Estados que frenan la entrada al workspace con la sesión iniciada:
    `suspendida` (taller pausado; lo muestra el middleware taller.actual, y
    desde acá se puede cerrar sesión) y `pago` (pago pendiente). Con `$posponer` (la
    dirección de «Seguir consultando») la variante `pago` deja seguir esa sesión (así la
    muestra el Inicio del Dueño con el taller en solo lectura, MostrarPagoVencido): el botón
    reemplaza a «Contactar soporte», que pasa al enlace de abajo para que quepan en el ancho.
--}}
@inject('contexto', 'App\Support\Tenencia\ContextoTaller')

@php
    $taller = $contexto->taller()?->nombre;
    $soporte = 'mailto:'.config('crokis.soporte.correo').'?subject=';
@endphp

@if ($variante === 'pago')
    <x-errores.pagina titulo="Tenés un pago pendiente" etiqueta="Pago pendiente" tono="primario" arte="pago" :meta="$taller">
        Regularizá tu suscripción para seguir usando Crokis.
        @inject('instruccionesDePago', 'App\Services\Plataforma\Planes\InstruccionesDePago')
        @if ($instrucciones = $instruccionesDePago->texto())
            {{-- Texto plano que escribe Crokis: se escapa y respeta sus saltos de línea. --}}
            <span class="mt-3 flex flex-col gap-1 px-4 py-3 rounded-[12px] bg-primario-suave border border-primario-borde text-left"><span class="text-[12px] font-semibold tracking-[.06em] uppercase text-primario">Cómo pagar</span><span class="text-[14px] leading-[1.55] text-tinta [overflow-wrap:anywhere] whitespace-pre-line">{{ $instrucciones }}</span></span>
        @endif

        <x-slot:acciones>
            <x-errores.accion :href="route('taller.configuracion', 'plan')">Ver mi plan</x-errores.accion>
            @isset($posponer)
                <form method="POST" action="{{ $posponer }}" class="contents">
                    @csrf
                    <x-errores.accion variante="secundario" type="submit">Seguir consultando</x-errores.accion>
                </form>
            @else
                <x-errores.accion variante="secundario" :href="$soporte.rawurlencode('Pago pendiente de '.$taller)">Contactar soporte</x-errores.accion>
            @endisset
        </x-slot:acciones>

        <x-slot:ayuda>
            Podés seguir consultando tus órdenes mientras tanto.
            <a href="{{ route('taller.configuracion', 'plan') }}">Ver detalle del cobro</a>
            @isset($posponer)
                <br><a href="{{ $soporte.rawurlencode('Pago pendiente de '.$taller) }}">Contactar soporte</a>
            @endisset
        </x-slot:ayuda>
    </x-errores.pagina>
@else
    <x-errores.pagina titulo="Tu cuenta está pausada" etiqueta="Cuenta pausada" tono="ambar" arte="pausa" :meta="$taller">
        El acceso a tu taller está temporalmente suspendido. Contactá a soporte para reactivarlo.

        <x-slot:acciones>
            <x-errores.accion :href="$soporte.rawurlencode('Reactivar la cuenta de '.$taller)">Contactar soporte</x-errores.accion>
            <form method="POST" action="{{ route('acceso.salir') }}" class="contents">
                @csrf
                <x-errores.accion variante="secundario" type="submit">Cerrar sesión</x-errores.accion>
            </form>
        </x-slot:acciones>

        <x-slot:ayuda>
            Tus órdenes y clientes siguen guardados.
            <a href="{{ $soporte.rawurlencode('¿Cómo reactivo la cuenta de '.$taller.'?') }}">Cómo reactivar la cuenta</a>
        </x-slot:ayuda>
    </x-errores.pagina>
@endif
