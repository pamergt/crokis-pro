<x-layouts.acceso titulo="Iniciar sesión">
    <x-acceso.encabezado titulo="Iniciá sesión" texto="Ingresá a tu taller." />

    @php($bloqueado = $segundosBloqueo > 0)

    @if (session('estado'))
        <x-alerta tipo="exito">{{ session('estado') }}</x-alerta>
    @endif

    @if ($bloqueado)
        <div x-data="cuentaRegresiva({{ $segundosBloqueo }}, true)">
            <x-alerta tipo="aviso" titulo="Demasiados intentos">
                Por seguridad bloqueamos el ingreso. Volvé a intentar en
                <strong class="font-semibold tabular-nums" x-text="reloj">{{ gmdate('i:s', $segundosBloqueo) }}</strong>,
                o pedile a tu administrador que desbloquee la cuenta.
            </x-alerta>
        </div>
    @endif

    <form method="POST" action="{{ route('acceso.ingresar') }}" class="flex flex-col gap-[26px]" novalidate
          x-data="{ enviando: false }" x-on:submit="enviando = true">
        @csrf

        <div class="flex flex-col gap-5">
            <x-campo nombre="correo" etiqueta="Correo electrónico" type="email" placeholder="nombre@taller.com"
                     autocomplete="username" inputmode="email" required autofocus
                     :valor="$correoBloqueado" :disabled="$bloqueado" :invalido="$errors->has('credenciales')" />

            <x-campo nombre="password" etiqueta="Contraseña" type="password" placeholder="Tu contraseña"
                     autocomplete="current-password" required revelable
                     :disabled="$bloqueado" :invalido="$errors->has('credenciales')" />

            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                <label class="flex items-center gap-2 cursor-pointer min-h-6 min-w-0">
                    <input type="checkbox" name="recordar" value="1" @checked(old('recordar')) @disabled($bloqueado)
                           class="size-[19px] m-0 accent-primario flex-none">
                    <span class="text-[12.5px] lg:text-[13.5px] leading-[1.35] text-tinta">
                        <span class="lg:hidden">Mantener sesión</span>
                        <span class="hidden lg:inline">Mantener sesión iniciada</span>
                    </span>
                </label>
                <a href="{{ route('acceso.recuperar') }}" class="text-[12.5px] lg:text-[13.5px] leading-[1.35] font-medium text-primario no-underline hover:underline">¿Olvidaste tu contraseña?</a>
            </div>

            @error('credenciales')
                <x-alerta tipo="error">{{ $message }}</x-alerta>
            @enderror
        </div>

        <div class="flex flex-col gap-4">
            <button type="submit" @disabled($bloqueado) x-bind:disabled="enviando || {{ $bloqueado ? 'true' : 'false' }}"
                    class="w-full min-h-[50px] flex items-center justify-center gap-[10px] bg-primario text-white border-0 rounded-[10px] text-[15.5px] font-semibold shadow-boton transition-[filter,transform] duration-[140ms] ease-out hover:brightness-[1.08] hover:-translate-y-px active:translate-y-0 disabled:bg-primario-apagado disabled:shadow-none disabled:hover:brightness-100 disabled:hover:translate-y-0"
                    x-bind:class="enviando && 'cursor-progress'">
                <span x-show="enviando" x-cloak class="block size-[17px] rounded-full border-[2.5px] border-white/35 border-t-white animate-girar"></span>
                <span x-text="enviando ? 'Ingresando…' : 'Iniciar sesión'">Iniciar sesión</span>
            </button>

            <x-acceso.escribinos texto="¿Tu taller aún no tiene acceso en Crokis?" />
        </div>
    </form>
</x-layouts.acceso>
