{{--
    «Activar cuenta»: la persona invitada define su nombre y su contraseña.
    admin (dueño de un taller nuevo o equipo interno) · empleado (lo invitó
    alguien del taller) · invalido · exito (redirige sola a `$destino`).
--}}
@php
    // Sin taller, la invitación es al equipo interno de Crokis.
    $esInterna = isset($invitacion) && $invitacion->taller === null;

    [$panelTitulo, $panelTexto] = match ($variante) {
        'admin' => $esInterna
            ? ['Tu cuenta, lista para trabajar.', "Al activar la cuenta entrás al panel de administración de Crokis Pro con el rol de {$invitacion->rol->nombre}."]
            : ['Tu taller, listo para trabajar.', 'Al activar la cuenta quedás como administrador: podés invitar a tu equipo y ver todas las órdenes del taller.'],
        'empleado' => ['Ya casi sos parte del equipo.', 'Vas a ver las órdenes que te toca trabajar, con sus tiempos y entregas, desde la compu o el celular.'],
        'exito' => ['Bienvenido a Crokis Pro.', ($esInterno ?? false)
            ? 'Desde ahora sos parte del equipo que acompaña a los talleres.'
            : 'Desde ahora administrás tu producción de impresión y bordado en un solo lugar.'],
        default => ['Pedí un enlace nuevo y seguimos.', 'Los enlaces de invitación vencen por seguridad. Tu administrador puede enviarte otro en un minuto.'],
    };
@endphp

<x-layouts.acceso titulo="Activar cuenta" marca="texto" :panel-titulo="$panelTitulo" :panel-texto="$panelTexto">

    @if (in_array($variante, ['admin', 'empleado'], true))
        @php
            $taller = $invitacion->taller?->nombre;
            $invitador = $invitacion->invitadoPor?->primerNombre();

            [$insignia, $titulo, $texto, $nota] = match (true) {
                $variante === 'empleado' => ["Invitación de {$invitador} · {$taller}", "{$invitador} te invitó a unirse a {$taller} en Crokis", 'Creá tu contraseña para entrar.', '¿No reconocés esta invitación?'],
                $esInterna => ['Invitación al equipo de Crokis', 'Te damos la bienvenida a Crokis', 'Creá tu contraseña para activar tu cuenta.', '¿Algo no cuadra con tu invitación?'],
                default => ["Invitación para {$taller}", 'Te damos la bienvenida a Crokis', 'Creá tu contraseña para activar la cuenta de tu taller.', '¿Algo no cuadra con tu invitación?'],
            };
        @endphp

        <x-acceso.presentacion tamano="compacto" :titulo="$titulo" :texto="$texto">
            <x-slot:insignia>
                <div class="inline-flex items-center gap-2 bg-superficie border border-borde rounded-[999px] py-[6px] pr-[13px] pl-[11px]">
                    <svg class="flex-none" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="4.5" width="19" height="15" rx="2.5"></rect><path d="m3 7 9 6.5L21 7"></path></svg>
                    <span class="text-[12.5px] font-medium text-primario">{{ $insignia }}</span>
                </div>
            </x-slot:insignia>
        </x-acceso.presentacion>

        <form method="POST" action="{{ route('acceso.invitacion', $token) }}" class="leading-[normal]" novalidate
              x-data="{ enviando: false, nombre: @js(old('nombre', $invitacion->usuario->nombre)), terminos: @js((bool) old('terminos')) }"
              x-on:submit="enviando = true">
            @csrf

            <div class="flex flex-col gap-[26px]" x-data="fortalezaPassword()">
                <div class="flex flex-col gap-5">
                    {{-- El correo viene de la invitación: se muestra, no se envía. --}}
                    <div class="flex flex-col gap-[7px]">
                        <label for="campo-correo" class="text-[13.5px] font-medium text-tinta">Correo asociado</label>
                        <div class="relative flex items-center">
                            <input id="campo-correo" type="email" value="{{ $invitacion->usuario->correo }}" disabled aria-describedby="campo-correo-ayuda"
                                   class="w-full h-12 box-border pl-[14px] pr-11 text-[15px] text-gris bg-superficie border-[1.5px] border-borde rounded-[10px] outline-none opacity-100">
                            <svg class="absolute right-[14px]" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>
                        </div>
                        <p id="campo-correo-ayuda" class="m-0 text-[12.5px] leading-[1.45] text-gris">Este es el correo al que llegó la invitación. No se puede cambiar acá.</p>
                    </div>

                    <x-campo nombre="nombre" etiqueta="Nombre completo" placeholder="Por ejemplo: Sofía Ramírez"
                             :valor="$invitacion->usuario->nombre" autocomplete="name" maxlength="120" required x-model="nombre" />

                    <x-acceso.password-nueva etiqueta="Crear contraseña" />

                    <div class="flex flex-col gap-[7px]">
                        <label class="flex items-start gap-[10px] cursor-pointer">
                            <input type="checkbox" name="terminos" value="1" required x-model="terminos" @checked(old('terminos'))
                                   class="size-5 mt-px mb-0 mx-0 accent-primario flex-none">
                            <span class="text-[13.5px] leading-normal text-tinta">Acepto los <a href="{{ route('legal', 'terminos') }}" target="_blank" rel="noopener" class="font-medium underline">Términos de Servicio</a> y la <a href="{{ route('legal', 'privacidad') }}" target="_blank" rel="noopener" class="font-medium underline">Política de Privacidad</a>.</span>
                        </label>
                        @error('terminos')
                            <div class="flex items-start gap-[6px]">
                                <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                                <p class="m-0 text-[13px] leading-[1.4] text-error" role="alert">{{ $message }}</p>
                            </div>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-[14px]">
                    <x-acceso.boton-enviar etiqueta="Activar mi cuenta" progreso="Activando…"
                                           requiere="valida && terminos && nombre.trim().length > 1" />
                    <x-acceso.escribinos :texto="$nota" />
                </div>
            </div>
        </form>

    @elseif ($variante === 'exito')
        {{-- El prototipo deja 26px libres bajo la cabecera (su bloque de acciones va vacío). --}}
        <x-acceso.presentacion class="mb-[26px]" icono="listo" tamano="compacto" titulo="¡Cuenta activada!"
                               :texto="($esInterno ?? false) ? 'Todo quedó listo. Te llevamos al panel.' : 'Todo quedó listo. Te llevamos a tu taller.'">
            <div class="flex items-center gap-[10px] mt-1">
                <span class="block box-content size-[18px] rounded-full border-[2.5px] border-[#D5E5E6] border-t-primario animate-girar"></span>
                {{-- El aviso es también el enlace, por si el navegador no redirige solo. --}}
                <a href="{{ $destino }}" class="text-[13.5px] font-medium text-gris hover:text-gris no-underline hover:underline"
                   x-data x-init="setTimeout(() => window.location.replace($el.href), 1500)">{{ ($esInterno ?? false) ? 'Entrando al panel…' : 'Entrando a tu taller…' }}</a>
            </div>
        </x-acceso.presentacion>

    @else
        <x-acceso.presentacion icono="alerta" tamano="compacto" titulo="Esta invitación ya no es válida" texto="El enlace venció o ya se usó." />

        <div class="flex flex-col gap-[14px] leading-[normal]">
            {{-- No hay autoservicio de invitaciones: el enlace nuevo lo manda quien administra la cuenta. --}}
            <x-boton tamano="grande" ancho :href="'mailto:'.config('crokis.soporte.correo').'?subject='.rawurlencode('Necesito un nuevo enlace de invitación')">Solicitar un nuevo enlace</x-boton>
            <x-acceso.escribinos texto="¿Necesitás ayuda para entrar?" />
        </div>
    @endif
</x-layouts.acceso>
