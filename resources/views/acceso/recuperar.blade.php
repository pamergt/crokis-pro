{{--
    «Recuperar contraseña», un paso por pantalla:
    solicitar → enviado → definir → listo, o invalido si el enlace ya no sirve.
    Los enlaces de solo texto llevan `py-3 -my-3`: 44px de zona táctil sin mover nada.
--}}
<x-layouts.acceso titulo="Recuperar contraseña" marca="texto"
                  panel-titulo="Recuperá tu acceso en un par de pasos."
                  panel-texto="Te enviamos un enlace al correo con el que entrás a tu taller. Creá una contraseña nueva y seguí trabajando.">

    @switch($paso)
        @case('solicitar')
            <x-acceso.presentacion titulo="¿Olvidaste tu contraseña?" texto="Ingresá tu correo y te enviamos un enlace para crear una nueva." />

            <form method="POST" action="{{ route('acceso.recuperar') }}" class="flex flex-col gap-[26px] leading-[normal]" novalidate
                  x-data="{ enviando: false }" x-on:submit="enviando = true">
                @csrf

                <x-campo nombre="correo" etiqueta="Correo electrónico" type="email" placeholder="nombre@taller.com"
                         autocomplete="username" inputmode="email" required autofocus />

                <div class="flex flex-col gap-[14px]">
                    <x-acceso.boton-enviar etiqueta="Enviar enlace" progreso="Enviando…" />
                    <a href="{{ route('acceso.ingresar') }}" class="self-center py-3 -my-3 text-[13.5px] font-medium text-primario no-underline hover:underline">Volver a iniciar sesión</a>
                </div>
            </form>
            @break

        @case('enviado')
            <x-acceso.presentacion icono="correo" titulo="Revisá tu correo"
                                   texto="Si el correo está registrado, te enviamos un enlace para restablecer tu contraseña." />

            {{-- Reenviar es volver a pedir el enlace para el mismo correo. --}}
            <form method="POST" action="{{ route('acceso.recuperar') }}"
                  class="flex flex-col items-center gap-2 p-[14px] rounded-xl bg-superficie border border-borde leading-[normal]"
                  x-data="cuentaRegresiva({{ $segundosParaReenviar }})">
                @csrf
                <input type="hidden" name="correo" value="{{ $correo }}">

                <p class="m-0 text-[13.5px] text-gris text-center">¿No te llegó? Revisá la carpeta de correo no deseado.</p>
                <span class="text-[14px] font-medium text-gris-suave" x-show="segundos > 0">Reenviar en <span class="tabular-nums" x-text="segundos">{{ $segundosParaReenviar }}</span>s</span>
                <button type="submit" x-show="segundos <= 0" x-cloak
                        class="px-0 py-3 -my-3 bg-transparent border-0 text-[14px] font-semibold text-primario hover:underline">Reenviar enlace</button>
            </form>

            <div class="flex flex-col gap-[14px] leading-[normal]">
                <x-boton variante="secundario" tamano="grande" ancho :href="route('acceso.ingresar')" class="hover:text-primario">Volver a iniciar sesión</x-boton>
                <x-acceso.escribinos texto="¿Seguís sin poder entrar?" />
            </div>
            @break

        @case('definir')
            <x-acceso.presentacion titulo="Creá una nueva contraseña"
                                   texto="Elegí una contraseña que solo vos sepás. La vas a usar cada vez que entrés a tu taller." />

            <form method="POST" action="{{ route('acceso.restablecer.guardar') }}" class="leading-[normal]" novalidate
                  x-data="{ enviando: false }" x-on:submit="enviando = true">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="correo" value="{{ $correo }}">

                <div class="flex flex-col gap-[26px]" x-data="fortalezaPassword()">
                    <div class="flex flex-col gap-5">
                        <x-acceso.password-nueva etiqueta="Nueva contraseña" />
                    </div>

                    <div class="flex flex-col gap-[14px]">
                        <x-acceso.boton-enviar etiqueta="Guardar contraseña" progreso="Guardando…" requiere="valida" />
                    </div>
                </div>
            </form>
            @break

        @case('listo')
            <x-acceso.presentacion icono="listo" titulo="¡Contraseña actualizada!" texto="Ya podés iniciar sesión con tu nueva contraseña." />

            <div class="flex flex-col gap-[14px] leading-[normal]">
                <x-boton tamano="grande" ancho :href="route('acceso.ingresar')">Iniciar sesión</x-boton>
            </div>
            @break

        @default
            <x-acceso.presentacion icono="alerta" titulo="Este enlace ya no es válido" texto="El enlace venció o ya se usó. Solicitá uno nuevo." />

            <div class="flex flex-col gap-[14px] leading-[normal]">
                <x-boton tamano="grande" ancho :href="route('acceso.recuperar')">Solicitar nuevo enlace</x-boton>
                <a href="{{ route('acceso.ingresar') }}" class="self-center py-3 -my-3 text-[13.5px] font-medium text-primario no-underline hover:underline">Volver a iniciar sesión</a>
            </div>
    @endswitch
</x-layouts.acceso>
