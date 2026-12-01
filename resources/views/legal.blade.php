{{--
    Términos de Servicio y Política de Privacidad: una página pública, con las
    pestañas como enlaces (`/legal/terminos`, `/legal/privacidad`) y un índice
    que sigue la lectura en escritorio. El texto de los dos documentos vive acá.
--}}
@php
    $documentos = [
        'terminos' => [
            'titulo' => 'Términos de Servicio',
            'entrada' => 'Estos términos explican cómo podés usar Crokis Pro, qué esperamos de vos y de qué respondemos nosotros. Al activar una cuenta o usar el sistema en nombre de un taller, aceptás lo que dice este documento.',
            'secciones' => [
                ['id' => 'introduccion', 'titulo' => 'Introducción', 'parrafos' => [
                    'Crokis Pro es un sistema de gestión de producción para talleres de impresión y bordado. Lo operamos desde Guatemala y lo ofrecemos como servicio en línea, por suscripción, a talleres registrados.',
                    'Cuando en este documento decimos “el servicio” nos referimos a la aplicación web, sus funciones de órdenes, cotizaciones y reportes, y el soporte que damos por correo. Cuando decimos “tu taller” nos referimos a la empresa o negocio titular de la cuenta.',
                ]],
                ['id' => 'uso', 'titulo' => 'Uso del servicio', 'parrafos' => [
                    'Podés usar Crokis Pro para administrar el trabajo real de tu taller: registrar clientes, armar cotizaciones, dar seguimiento a órdenes y consultar el historial de producción. El acceso es personal: cada persona del equipo usa su propio usuario.',
                    'Te pedimos no usar el servicio para actividades ilegales, para almacenar contenido que no te pertenece, ni para intentar acceder a datos de otros talleres. Podemos suspender una cuenta si detectamos un uso que ponga en riesgo la operación de los demás.',
                ], 'puntos' => [
                    'No compartás tu usuario ni tu contraseña con otras personas del taller.',
                    'No intentés extraer datos del sistema por medios automatizados sin autorización escrita.',
                    'Avisanos si sospechás que alguien más entró a tu cuenta.',
                ]],
                ['id' => 'cuentas', 'titulo' => 'Cuentas y usuarios', 'parrafos' => [
                    'Las cuentas de taller las crea el equipo de Crokis. La primera persona en activarse queda como administradora y desde ahí puede invitar al resto del equipo y definir qué ve cada quien.',
                    'El taller es responsable de mantener actualizada la lista de personas con acceso. Si alguien deja de trabajar con vos, el administrador debe desactivar su usuario. Los datos de las órdenes quedan en la cuenta del taller, no en la cuenta personal de quien los registró.',
                ]],
                ['id' => 'pagos', 'titulo' => 'Pagos y suscripción', 'parrafos' => [
                    'La suscripción se cobra por período según el plan contratado. Los precios se acuerdan por escrito con el taller e incluyen el uso del sistema, las actualizaciones y el soporte estándar.',
                    'Si un pago queda pendiente, te avisamos por correo antes de limitar el acceso. Durante ese período podés seguir consultando tus datos, aunque algunas funciones de escritura pueden quedar restringidas hasta regularizar el saldo.',
                ], 'puntos' => [
                    'Los períodos se renuevan de forma automática salvo aviso con quince días de anticipación.',
                    'Los montos no incluyen impuestos aplicables en Guatemala.',
                    'La cancelación no genera devoluciones por el período en curso.',
                ]],
                ['id' => 'datos', 'titulo' => 'Privacidad de datos', 'parrafos' => [
                    'La información que cargás en Crokis Pro es de tu taller. Nosotros la procesamos para prestar el servicio, respaldarla y darte soporte cuando lo pedís. No la vendemos ni la compartimos con terceros para publicidad.',
                    'El detalle de qué datos guardamos, por cuánto tiempo y cómo podés pedir una copia o su eliminación está en la Política de Privacidad, que forma parte de estos términos.',
                ]],
                ['id' => 'disponibilidad', 'titulo' => 'Disponibilidad y soporte', 'parrafos' => [
                    'Trabajamos para que el servicio esté disponible de forma continua, con ventanas de mantenimiento avisadas con anticipación. Aun así, pueden ocurrir interrupciones por causas fuera de nuestro control, como fallas de proveedores de internet o de energía.',
                    'El soporte se atiende en horario hábil de Guatemala, por correo y por los canales que se acuerden con tu taller. Para incidencias que bloqueen la producción priorizamos la respuesta el mismo día.',
                ]],
                ['id' => 'propiedad', 'titulo' => 'Propiedad intelectual', 'parrafos' => [
                    'El sistema, su código, su marca y su diseño son de Crokis. Tu taller conserva la titularidad de sus diseños, artes, archivos de bordado y datos de clientes cargados en la plataforma.',
                    'No usamos tus diseños para promocionar Crokis sin tu autorización expresa por escrito.',
                ]],
                ['id' => 'cambios', 'titulo' => 'Cambios a estos términos', 'parrafos' => [
                    'Podemos actualizar este documento cuando cambien las funciones del servicio o la normativa aplicable. Si el cambio es relevante, te avisamos por correo y dentro del sistema con al menos treinta días de anticipación.',
                    'Si seguís usando Crokis Pro después de la fecha de entrada en vigencia, entendemos que aceptás la versión actualizada. Siempre podés consultar la fecha de la última actualización al inicio de esta página.',
                ]],
            ],
        ],
        'privacidad' => [
            'titulo' => 'Política de Privacidad',
            'entrada' => 'Acá te explicamos qué datos recolecta Crokis Pro, para qué los usamos, con quién los compartimos y cómo podés controlarlos. Está escrito para que lo entienda cualquier persona del taller, no solo un abogado.',
            'secciones' => [
                ['id' => 'introduccion', 'titulo' => 'Qué cubre esta política', 'parrafos' => [
                    'Esta política aplica a la información que tratamos cuando tu taller usa Crokis Pro, visita nuestro sitio o se comunica con nuestro equipo de soporte.',
                    'No aplica a servicios de terceros que uses por separado, como tu correo electrónico, tu banco o las redes sociales donde promocionás tu taller.',
                ]],
                ['id' => 'recolectamos', 'titulo' => 'Datos que recolectamos', 'parrafos' => [
                    'Recolectamos únicamente lo necesario para que el sistema funcione y para poder darte soporte. La mayor parte de esos datos los ingresás vos al operar tu taller.',
                ], 'puntos' => [
                    'Datos de la cuenta: nombre del taller, dirección, teléfono y correos de las personas con acceso.',
                    'Datos de operación: clientes, cotizaciones, órdenes de trabajo, materiales, tiempos y entregas.',
                    'Datos técnicos: registros de acceso, dirección IP y tipo de dispositivo, para seguridad y diagnóstico.',
                ]],
                ['id' => 'uso', 'titulo' => 'Cómo usamos la información', 'parrafos' => [
                    'Usamos los datos para prestar el servicio, mantenerlo seguro, generar los reportes que ves en el sistema y responder tus consultas de soporte.',
                    'También los usamos de forma agregada y anónima para entender qué funciones se ocupan más y decidir qué mejorar. En esos análisis no se identifica ningún taller ni cliente en particular.',
                ]],
                ['id' => 'compartimos', 'titulo' => 'Con quién compartimos datos', 'parrafos' => [
                    'No vendemos tu información. La compartimos solo con proveedores que nos ayudan a operar el servicio, bajo contrato y con obligación de confidencialidad: alojamiento en la nube, respaldos, envío de correos transaccionales y facturación.',
                    'También podemos entregar información si una autoridad competente la solicita mediante un requerimiento válido. Si eso ocurre y la ley lo permite, te avisamos.',
                ]],
                ['id' => 'conservacion', 'titulo' => 'Conservación y respaldos', 'parrafos' => [
                    'Mantenemos los datos de tu taller mientras la cuenta esté activa. Los respaldos se conservan por noventa días adicionales, de forma cifrada, para poder recuperar información ante una falla.',
                    'Si cerrás la cuenta, podés pedir una copia de tus datos antes del cierre. Después de ese plazo la información se elimina de nuestros sistemas activos.',
                ]],
                ['id' => 'derechos', 'titulo' => 'Tus derechos', 'parrafos' => [
                    'Podés pedirnos acceso a tus datos, su corrección, una copia exportable o su eliminación. Las solicitudes las atiende el administrador de la cuenta y las procesamos en un plazo máximo de treinta días.',
                ], 'puntos' => [
                    'Acceso: consultar qué información tenemos asociada a tu taller.',
                    'Corrección: actualizar datos desactualizados o incorrectos.',
                    'Portabilidad: recibir tus órdenes y clientes en un archivo estándar.',
                ]],
                ['id' => 'seguridad', 'titulo' => 'Seguridad', 'parrafos' => [
                    'Ciframos las conexiones y los respaldos, separamos los datos de cada taller y limitamos el acceso interno a las personas que lo necesitan para dar soporte.',
                    'Ningún sistema es infalible. Si ocurre un incidente que afecte tus datos, te lo comunicamos con la información que tengamos y las medidas que estamos tomando.',
                ]],
                ['id' => 'contacto', 'titulo' => 'Contacto y cambios', 'parrafos' => [
                    'Si querés ejercer tus derechos o tenés dudas sobre esta política, escribinos a legal@crokis.gt. Atendemos en horario hábil de Guatemala.',
                    'Cuando actualicemos este documento vas a ver la nueva fecha al inicio de la página, y si el cambio es relevante te avisamos por correo antes de que entre en vigencia.',
                ]],
            ],
        ],
    ];

    $actual = $documentos[$documento];
    $pie = 'text-[12.5px] text-gris-suave no-underline hover:text-primario';
@endphp

<x-layouts.base :titulo="$actual['titulo']">
    <div class="w-full h-dvh flex flex-col bg-white overflow-hidden leading-[normal]" x-data="indiceDocumento(@js($actual['secciones'][0]['id']))">

        <div class="flex-none flex items-center justify-between gap-4 px-5 py-4 lg:px-8 lg:py-[18px] border-b border-borde bg-white">
            <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-[26px] lg:h-[30px] w-auto block">
            <a href="{{ url('/') }}" x-on:click="$volverAtras($event)"
               class="flex items-center gap-[7px] min-h-[42px] px-[15px] box-border bg-white text-primario hover:text-primario no-underline border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold transition-[border-color,background-color] duration-[140ms] ease-out hover:border-primario hover:bg-superficie">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                Volver
            </a>
        </div>

        <div class="flex-1 min-h-0 overflow-auto bg-white" x-ref="lienzo" x-on:scroll.passive="seguir()">
            <div class="lg:max-w-[1080px] mx-auto px-[22px] pt-7 pb-[34px] lg:px-10 lg:pt-11 lg:pb-[52px] grid grid-cols-1 lg:grid-cols-[226px_minmax(0,1fr)] lg:gap-14 items-start">

                <nav aria-label="Índice del documento" class="hidden lg:flex sticky top-0 flex-col gap-3 py-1">
                    <span class="text-[11.5px] font-semibold tracking-[.12em] uppercase text-gris-suave">En esta página</span>
                    <div class="flex flex-col gap-px border-l-2 border-borde pl-0.5">
                        @foreach ($actual['secciones'] as $seccion)
                            <a href="#{{ $seccion['id'] }}" x-on:click.prevent="ir(@js($seccion['id']))"
                               class="px-[10px] py-[7px] rounded-[7px] text-[13.5px] leading-[1.4] no-underline hover:bg-superficie {{ $loop->first ? 'text-primario hover:text-primario font-semibold bg-superficie shadow-[inset_2px_0_0_#0E7480]' : 'text-gris hover:text-gris font-normal' }}"
                               x-bind:class="{
                                   'text-primario hover:text-primario font-semibold bg-superficie shadow-[inset_2px_0_0_#0E7480]': activa === @js($seccion['id']),
                                   'text-gris hover:text-gris font-normal': activa !== @js($seccion['id']),
                               }">{{ sprintf('%02d', $loop->iteration) }} {{ $seccion['titulo'] }}</a>
                        @endforeach
                    </div>
                </nav>

                <article class="min-w-0 flex flex-col gap-[30px] lg:gap-9">
                    <header class="flex flex-col gap-[18px]">
                        <div class="flex flex-col gap-[9px]">
                            <h1 class="m-0 text-[30px] lg:text-[40px] leading-[1.15] font-semibold tracking-[-.02em] text-tinta text-pretty">{{ $actual['titulo'] }}</h1>
                            <p class="m-0 text-[13.5px] text-gris">Última actualización: 3 de septiembre de 2026</p>
                        </div>

                        <nav aria-label="Documentos legales" class="flex gap-1 p-1 bg-superficie border border-borde rounded-xl w-full lg:w-fit">
                            @foreach ($documentos as $clave => $otro)
                                <a href="{{ route('legal', $clave) }}" @if ($clave === $documento) aria-current="page" @endif
                                   class="flex-1 min-h-[42px] px-3 flex items-center justify-center rounded-[9px] text-[13px] lg:text-[13.5px] font-semibold whitespace-nowrap no-underline transition-[background-color,color] duration-[140ms] ease-out {{ $clave === $documento ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'text-gris hover:text-gris' }}">{{ $otro['titulo'] }}</a>
                            @endforeach
                        </nav>

                        <p class="m-0 text-[15.5px] lg:text-[17px] leading-[1.7] text-tinta text-pretty">{{ $actual['entrada'] }}</p>
                    </header>

                    <div class="h-px bg-borde"></div>

                    <div class="flex flex-col gap-[30px] lg:gap-[38px]">
                        @foreach ($actual['secciones'] as $seccion)
                            <section id="{{ $seccion['id'] }}" class="flex flex-col gap-3 scroll-mt-6">
                                <h2 class="m-0 flex gap-3 text-[19px] lg:text-[21px] leading-[1.3] font-semibold tracking-[-.01em] text-tinta text-pretty">
                                    <span class="text-primario tabular-nums">{{ sprintf('%02d', $loop->iteration) }}</span>
                                    <span>{{ $seccion['titulo'] }}</span>
                                </h2>

                                @foreach ($seccion['parrafos'] as $parrafo)
                                    <p class="m-0 text-[15px] lg:text-[15.8px] leading-[1.75] text-tinta-suave text-pretty">{{ $parrafo }}</p>
                                @endforeach

                                @isset($seccion['puntos'])
                                    <ul class="m-0 list-none flex flex-col gap-[9px] px-[18px] py-4 rounded-xl bg-superficie border border-borde">
                                        @foreach ($seccion['puntos'] as $punto)
                                            <li class="flex gap-[11px] items-start">
                                                <span class="size-[6px] rounded-full bg-coral flex-none mt-[9px] lg:mt-[10px]"></span>
                                                <p class="m-0 text-[14.5px] lg:text-[15.2px] leading-[1.65] text-tinta-suave text-pretty">{{ $punto }}</p>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endisset
                            </section>
                        @endforeach
                    </div>

                    <div class="flex flex-col gap-[10px] p-5 rounded-[14px] bg-superficie border border-borde">
                        <p class="m-0 text-[14.5px] font-semibold text-tinta">¿Tenés dudas sobre este documento?</p>
                        <p class="m-0 text-[15px] lg:text-[15.8px] leading-[1.7] text-tinta-suave">Escribinos a <a href="mailto:legal@crokis.gt" class="font-medium no-underline hover:underline">legal@crokis.gt</a> y te respondemos en día hábil. También podés pedirle a tu administrador que revise las condiciones del taller.</p>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-[22px] border-t border-borde">
                        <p class="m-0 text-[12.5px] text-gris-suave">© {{ now()->year }} Crokis · Guatemala</p>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('legal', 'terminos') }}" class="{{ $pie }}">Términos</a>
                            <span class="text-[12.5px] text-gris-linea">·</span>
                            <a href="{{ route('legal', 'privacidad') }}" class="{{ $pie }}">Privacidad</a>
                            <span class="text-[12.5px] text-gris-linea">·</span>
                            <a href="mailto:{{ config('crokis.soporte.correo') }}" class="{{ $pie }}">Ayuda</a>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </div>
</x-layouts.base>
