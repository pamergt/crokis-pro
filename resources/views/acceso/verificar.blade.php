<x-layouts.acceso titulo="Verificación en dos pasos" marca="texto">
    <x-acceso.encabezado logo-siempre titulo="Verificación en dos pasos" texto="Ingresá el código que te enviamos al correo {{ $correo }}." />

    @if (session('estado'))
        <x-alerta tipo="exito">{{ session('estado') }}</x-alerta>
    @endif

    <form method="POST" action="{{ route('acceso.verificar') }}" class="flex flex-col gap-[26px]" novalidate
          x-data="codigoDeVerificacion(6)" x-on:submit="enviando = true">
        @csrf
        <input type="hidden" name="codigo" x-bind:value="codigo">

        <div class="flex flex-col gap-[18px]">
            <div class="flex flex-col gap-[9px]">
                <label for="codigo-1" class="text-[13.5px] font-medium text-tinta">Código de 6 dígitos</label>
                <div class="grid grid-cols-6 gap-[7px] lg:gap-[9px]" x-on:paste.prevent="pegar($event)">
                    @for ($i = 0; $i < 6; $i++)
                        <input @if ($i === 0) id="codigo-1" autofocus autocomplete="one-time-code" @endif
                               type="text" inputmode="numeric" maxlength="1" aria-label="Dígito {{ $i + 1 }}"
                               x-ref="d{{ $i }}" x-model="digitos[{{ $i }}]"
                               x-on:input="escribir({{ $i }}, $event)" x-on:keydown.backspace="borrar({{ $i }}, $event)"
                               class="w-full h-[52px] lg:h-[58px] box-border text-center text-[22px] font-semibold text-tinta bg-white border-[1.5px] rounded-[10px] outline-none focus:border-primario focus:shadow-foco {{ $errors->has('codigo') ? 'border-error' : 'border-borde' }}">
                    @endfor
                </div>
                @error('codigo')
                    <p class="m-0 text-[13px] leading-[1.4] text-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap items-center justify-between gap-[10px]" x-data="cuentaRegresiva({{ $segundosVigencia }})">
                <p class="m-0 text-[13px] text-gris">
                    <span x-show="segundos > 0">El código vence en <span class="tabular-nums" x-text="reloj">{{ ltrim(gmdate('i:s', $segundosVigencia), '0') }}</span>.</span>
                    <span x-show="segundos <= 0" x-cloak>El código venció. Pedí uno nuevo.</span>
                </p>
                <button type="submit" form="reenviar-codigo"
                        class="p-0 bg-transparent border-0 text-[13.5px] font-medium text-primario hover:underline">Reenviar código</button>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <button type="submit" x-bind:disabled="enviando || codigo.length < 6"
                    class="w-full min-h-[50px] flex items-center justify-center gap-[10px] bg-primario text-white border-0 rounded-[10px] text-[15.5px] font-semibold shadow-boton transition-[filter,transform] duration-[140ms] ease-out hover:brightness-[1.08] hover:-translate-y-px active:translate-y-0 disabled:bg-primario-apagado disabled:shadow-none disabled:hover:brightness-100 disabled:hover:translate-y-0">
                <span x-show="enviando" x-cloak class="block size-[17px] rounded-full border-[2.5px] border-white/35 border-t-white animate-girar"></span>
                <span x-text="enviando ? 'Verificando…' : 'Verificar'">Verificar</span>
            </button>

            <x-acceso.escribinos texto="¿Problemas para recibir el código?" />
        </div>
    </form>

    <form id="reenviar-codigo" method="POST" action="{{ route('acceso.verificar.reenviar') }}" class="hidden">@csrf</form>
</x-layouts.acceso>
