{{--
    Botón principal de un formulario de acceso. Mientras se envía muestra el
    spinner y el texto de `progreso`; con `requiere` (una expresión de Alpine)
    queda apagado hasta que el formulario esté completo, como en el diseño.

    Necesita un antecesor con `enviando` en su x-data. Sin JavaScript queda
    habilitado: la validación de verdad es la del servidor.
--}}
@props(['etiqueta', 'progreso', 'requiere' => 'true'])

<button type="submit" x-bind:disabled="enviando || !({{ $requiere }})"
        {{ $attributes->class('w-full min-h-[50px] flex items-center justify-center gap-[10px] bg-primario text-white border-0 rounded-[10px] text-[15.5px] font-semibold shadow-boton transition-[filter,transform] duration-[140ms] ease-out hover:brightness-[1.08] hover:-translate-y-px active:translate-y-0 disabled:shadow-none disabled:hover:brightness-100 disabled:hover:translate-y-0 disabled:bg-primario-inactivo') }}
        x-bind:class="{ 'disabled:bg-primario-apagado cursor-progress': enviando, 'disabled:bg-primario-inactivo': !enviando }">
    <span x-show="enviando" x-cloak class="block size-[17px] rounded-full border-[2.5px] border-white/35 border-t-white animate-girar"></span>
    <span x-text="enviando ? @js($progreso) : @js($etiqueta)">{{ $etiqueta }}</span>
</button>
