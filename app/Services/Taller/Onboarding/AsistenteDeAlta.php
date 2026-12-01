<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El asistente de alta del taller recién activado: en qué paso va, a cuáles
 * puede entrar y cuándo terminó.
 *
 * El orden es bienvenida → datos → técnicas → capacidad → máquinas →
 * equipo → verificación → listo. Los tres primeros son obligatorios y de
 * ahí en adelante se puede omitir, así que no se entra a un paso posterior
 * mientras falte uno obligatorio. El paso en el que va el taller queda en
 * `plataforma.talleres.onboarding_paso` para retomarlo, y `onboarding_completado_at`
 * marca que ya terminó; mientras sea nulo el alta está pendiente.
 *
 * Para quien conecte el asistente con el resto de la aplicación: `pendiente()`
 * dice si falta terminar y `urlDelPaso()` lleva al lugar donde se quedó.
 * «Terminar después» deja el alta pendiente pero deja trabajar:
 * `posponer()` lo recuerda durante la sesión y `estaPospuesto()` lo consulta.
 */
final class AsistenteDeAlta
{
    /** Los pasos de la barra lateral, en orden. */
    public const PASOS = ['datos', 'tecnicas', 'capacidad', 'maquinas', 'equipo', 'verificacion', 'listo'];

    /** Los que se pueden dejar para después con «Omitir por ahora». */
    public const OPCIONALES = ['maquinas', 'equipo', 'verificacion'];

    /** Los que hay que completar para seguir. */
    private const OBLIGATORIOS = ['datos', 'tecnicas', 'capacidad'];

    private const SESION_POSPUESTO = 'onboarding.pospuesto';

    /**
     * Cómo se llama cada paso en la barra lateral y qué dice su encabezado.
     *
     * @var array<string, array{etiqueta: string, titulo: string, ayuda: string}>
     */
    public const DETALLE = [
        'datos' => ['etiqueta' => 'Datos del taller', 'titulo' => 'Contanos de tu taller', 'ayuda' => 'Con esto armamos tu perfil y te conectamos con clientes cerca.'],
        'tecnicas' => ['etiqueta' => 'Técnicas', 'titulo' => '¿Qué hacés en tu taller?', 'ayuda' => 'Elegí todo lo que ofrece tu taller. Podés cambiarlo después.'],
        'capacidad' => ['etiqueta' => 'Capacidad', 'titulo' => '¿Cuánto podés producir?', 'ayuda' => 'Un número aproximado por semana nos alcanza para empezar.'],
        'maquinas' => ['etiqueta' => 'Máquinas', 'titulo' => 'Agregá tus máquinas (opcional)', 'ayuda' => 'Para cálculos de capacidad más precisos. Podés hacerlo después desde tu panel.'],
        'equipo' => ['etiqueta' => 'Equipo', 'titulo' => 'Sumá a tu equipo (opcional)', 'ayuda' => 'Cada persona entra con su propio usuario y ve solo lo que le toca.'],
        'verificacion' => ['etiqueta' => 'Verificación', 'titulo' => 'Verificá tu taller', 'ayuda' => 'Ganá la confianza de los clientes mostrando que tu taller es un negocio real.'],
        'listo' => ['etiqueta' => 'Listo', 'titulo' => '¡Tu taller está listo!', 'ayuda' => ''],
    ];

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly TecnicasDelAsistente $tecnicas,
    ) {}

    /**
     * Verdadero mientras el taller no haya terminado el asistente.
     */
    public static function pendiente(Taller $taller): bool
    {
        return $taller->onboarding_completado_at === null;
    }

    /**
     * Adonde hay que llevar a quien retoma el asistente: el paso en el que se
     * quedó o, si todavía no puede entrar a él, el primero que falta.
     */
    public static function urlDelPaso(Taller $taller): string
    {
        $asistente = app(self::class);
        $paso = $asistente->pasoGuardado($taller);

        if ($paso !== null && ! $asistente->puedeEntrar($taller, $paso)) {
            $paso = $asistente->pasoAlQueVolver($taller);
        }

        return self::url($paso);
    }

    /**
     * Dirección de un paso; sin paso, la bienvenida.
     */
    public static function url(?string $paso = null): string
    {
        return $paso === null ? route('taller.onboarding') : route('taller.onboarding', ['paso' => $paso]);
    }

    /**
     * «Terminar después»: el alta sigue pendiente, pero esta sesión puede trabajar.
     */
    public static function posponer(Taller $taller): void
    {
        session()->put(self::SESION_POSPUESTO, $taller->getKey());
    }

    /**
     * Verdadero si en esta sesión se eligió «Terminar después» para este taller.
     */
    public static function estaPospuesto(Taller $taller): bool
    {
        return session(self::SESION_POSPUESTO) === $taller->getKey();
    }

    /**
     * El siguiente paso de la barra lateral; nulo después de «Listo».
     */
    public static function siguiente(string $paso): ?string
    {
        return self::PASOS[array_search($paso, self::PASOS, true) + 1] ?? null;
    }

    /**
     * El paso anterior; nulo antes de «Datos», que vuelve a la bienvenida.
     */
    public static function anterior(string $paso): ?string
    {
        $posicion = array_search($paso, self::PASOS, true);

        return $posicion > 0 ? self::PASOS[$posicion - 1] : null;
    }

    /**
     * El paso en el que va el taller; nulo si todavía no empezó.
     */
    public function pasoGuardado(Taller $taller): ?string
    {
        return in_array($taller->onboarding_paso, self::PASOS, true) ? $taller->onboarding_paso : null;
    }

    /**
     * Si el taller puede entrar a ese paso.
     */
    public function puedeEntrar(Taller $taller, string $paso): bool
    {
        return in_array($paso, $this->alcanzables($taller), true);
    }

    /**
     * Los pasos a los que puede entrar: hasta el primer obligatorio que falta
     * (de ahí en adelante, nada) y «Listo» solo cuando ya terminó.
     *
     * @return list<string>
     */
    public function alcanzables(Taller $taller): array
    {
        $primero = $this->primerObligatorioPendiente($taller);
        $hasta = $primero === null ? count(self::PASOS) : array_search($primero, self::PASOS, true) + 1;
        $pasos = array_slice(self::PASOS, 0, $hasta);

        return self::pendiente($taller) ? array_values(array_diff($pasos, ['listo'])) : $pasos;
    }

    /**
     * A dónde llevar a quien intenta entrar a un paso que todavía no le toca:
     * el primer obligatorio que falta o, si ya están los tres, el paso en que se quedó.
     */
    public function pasoAlQueVolver(Taller $taller): string
    {
        $guardado = $this->pasoGuardado($taller);

        return $this->primerObligatorioPendiente($taller) ?? ($guardado !== null && $guardado !== 'listo' ? $guardado : 'maquinas');
    }

    /**
     * El primer paso obligatorio que falta; nulo si ya están los tres.
     */
    public function primerObligatorioPendiente(Taller $taller): ?string
    {
        foreach (self::OBLIGATORIOS as $paso) {
            if (! $this->estaCompleto($taller, $paso)) {
                return $paso;
            }
        }

        return null;
    }

    /**
     * Anota que el taller llegó a este paso. Nunca retrocede: volver atrás a
     * corregir algo no hace perder el lugar.
     */
    public function llegoA(Taller $taller, string $paso): void
    {
        $orden = ['bienvenida', ...self::PASOS];
        $actual = $this->pasoGuardado($taller) ?? 'bienvenida';

        if (array_search($paso, $orden, true) > array_search($actual, $orden, true)) {
            $taller->forceFill(['onboarding_paso' => $paso])->save();
        }
    }

    /**
     * Cierra el asistente. Si ya estaba terminado (el dueño volvió a revisar un
     * paso) no cambia la fecha ni vuelve a registrarlo.
     *
     * @throws ValidationException Si todavía falta un paso obligatorio.
     */
    public function terminar(Taller $taller, Usuario $actor): void
    {
        if ($this->primerObligatorioPendiente($taller) !== null) {
            throw ValidationException::withMessages(['paso' => 'Todavía falta completar un paso obligatorio.']);
        }

        DB::transaction(function () use ($taller, $actor): void {
            $primeraVez = self::pendiente($taller);

            // Con el alta terminada la verdad son las filas de capacidad, no la elección a medias.
            $taller->mergeCasts(['onboarding_tecnicas' => 'array']);
            $taller->forceFill([
                'onboarding_paso' => 'listo',
                'onboarding_completado_at' => $taller->onboarding_completado_at ?? now(),
                'onboarding_tecnicas' => null,
            ])->save();

            if ($primeraVez) {
                $this->bitacora->registrar(
                    Bitacora::CATEGORIA_TALLER,
                    'taller.onboarding_completado',
                    'Terminó la configuración inicial del taller',
                    sujeto: $taller,
                    actor: $actor,
                    tallerId: $taller->getKey(),
                );
            }
        });
    }

    private function estaCompleto(Taller $taller, string $paso): bool
    {
        return match ($paso) {
            'datos' => filled($taller->nombre) && filled($taller->direccion)
                && strlen((string) preg_replace('/\D/', '', (string) $taller->telefono)) === 8,
            'tecnicas' => $this->tecnicas->elegidas($taller) !== [],
            'capacidad' => $this->capacidadCompleta($taller),
            default => true,
        };
    }

    /**
     * Cada técnica elegida tiene su capacidad declarada.
     */
    private function capacidadCompleta(Taller $taller): bool
    {
        $elegidas = $this->tecnicas->elegidas($taller);

        return $elegidas !== [] && CapacidadTecnica::query()
            ->where('taller_id', $taller->getKey())
            ->where('declarada_piezas_semana', '>', 0)
            ->whereHas('tecnica', static fn (Builder $consulta) => $consulta->whereIn('clave', $elegidas))
            ->count() === count($elegidas);
    }
}
