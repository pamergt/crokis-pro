<?php

namespace App\Livewire\Taller;

use App\Enums\EstadoDeProgramacion;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Programacion;
use App\Services\Produccion\CalendarioDeLaSemana;
use App\Services\Produccion\CalendarioDeProduccion;
use App\Services\Produccion\CalendarioSemana;
use App\Services\Produccion\ProgramadorDeProduccion;
use App\Services\Produccion\ProgramadorDestino;
use App\Services\Produccion\ProgramadorResultado;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Producción: la agenda semanal de trabajos por día y por máquina, el estado
 * de las máquinas y la carga contra la capacidad. Quien programa
 * (`produccion.programar`) arrastra trabajos entre días, máquinas y la bandeja
 * «sin asignar»; el Operario ve solo sus tareas y las avanza.
 *
 * El navegador solo propone: cada acción se autoriza y la valida
 * `ProgramadorDeProduccion`, que dice por qué no cuando no vale.
 *
 * Carga diferida: la página responde de una vez con el skeleton y la agenda
 * llega en una segunda petición.
 */
#[Lazy]
#[Layout('components.layouts.taller', ['seccion' => 'produccion'])]
class Produccion extends Component
{
    public const VISTAS = ['calendario', 'estaciones', 'carga'];

    #[Locked]
    public string $vista = 'calendario';

    /** Lunes de la semana que se ve (`2026-12-14`); vacío es la semana de hoy. */
    #[Url(as: 'semana', except: '')]
    public string $semana = '';

    /** La bandeja «sin asignar» está abierta. */
    public bool $bandeja = true;

    /**
     * Horas que se escriben al asignar un pedido que todavía no tiene programación (uuid del pedido → horas).
     *
     * @var array<string, int|string|null>
     */
    public array $horas = [];

    /** Lo que hay que leer después de una acción que salió bien (por ejemplo, que un día quedó saturado). */
    #[Locked]
    public string $aviso = '';

    public function mount(string $vista = 'calendario'): void
    {
        abort_unless(in_array($vista, self::VISTAS, true), 404);
        abort_if($vista !== 'calendario' && Gate::denies('produccion.ver'), 403);

        $this->vista = $vista;
    }

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        Gate::authorize('viewAny', Programacion::class);
    }

    /**
     * El skeleton: la barra sin cifras y columnas que pulsan.
     */
    public function placeholder(): View
    {
        $vista = request()->route('vista') ?? 'calendario';
        $hoy = CalendarioSemana::hoyDe($this->taller());
        $texto = request()->query('semana');
        $semana = CalendarioSemana::de(is_string($texto) ? $texto : null, $hoy);

        abort_if($vista !== 'calendario' && Gate::denies('produccion.ver'), 403);

        return view('livewire.taller.produccion-cargando', [
            'vista' => in_array($vista, self::VISTAS, true) ? $vista : 'calendario',
            'pestanas' => $this->pestanas(),
            'etiquetaDeSemana' => $semana->etiqueta(),
            'claveDeSemana' => $semana->esActual($hoy) ? '' : $semana->clave(),
        ]);
    }

    public function semanaAnterior(): void
    {
        $this->irA($this->semanaActual()->anterior());
    }

    public function semanaSiguiente(): void
    {
        $this->irA($this->semanaActual()->siguiente());
    }

    public function hoy(): void
    {
        $this->semana = '';
        $this->aviso = '';
        $this->resetErrorBag();
    }

    public function alternarBandeja(): void
    {
        $this->bandeja = ! $this->bandeja;
    }

    /**
     * Lo que dispara arrastrar una tarjeta o elegir un día o una máquina en
     * sus selectores. `$columna` es `dia|2026-12-14`, `maquina|<uuid>` o
     * `bandeja`. El navegador solo propone: el programador valida y, si no vale,
     * la tarjeta se queda donde estaba y se muestra el motivo.
     */
    public function mover(string $trabajo, string $columna, ProgramadorDeProduccion $programador): void
    {
        $this->authorize('produccion.programar');

        $destino = ProgramadorDestino::desde($columna, $this->taller()->zona_horaria ?? config('app.timezone'));

        if ($destino === null || ! Str::isUuid($trabajo)) {
            $this->resetErrorBag();
            $this->aviso = '';
            $this->addError(ProgramadorDeProduccion::CLAVE_DE_ERROR, 'Ese movimiento no es válido. Actualizá la pantalla.');

            return;
        }

        $this->intentar(fn (): ProgramadorResultado => $programador->mover($this->taller(), $trabajo, $destino, $this->semanaActual(), Auth::user()));
    }

    /**
     * «Asignar a …» en un trabajo de la bandeja: lo acomoda donde dice la sugerencia.
     */
    public function asignar(string $trabajo, ProgramadorDeProduccion $programador): void
    {
        $this->authorize('produccion.programar');

        $this->intentar(fn (): ProgramadorResultado => $programador->asignar($this->taller(), $trabajo, $this->semanaActual(), Auth::user()));
    }

    /**
     * «Asignar a …» en un pedido sin programación: crea el trabajo con las horas
     * escritas en su tarjeta y lo acomoda donde dice la sugerencia.
     */
    public function programarPedido(string $pedido, ProgramadorDeProduccion $programador): void
    {
        $this->authorize('produccion.programar');

        $programado = $this->intentar(function () use ($pedido, $programador): ProgramadorResultado {
            $horas = filter_var($this->horas[$pedido] ?? null, FILTER_VALIDATE_INT);

            return $programador->programarPedido($this->taller(), $pedido, $horas === false ? 0 : $horas, $this->semanaActual(), Auth::user());
        });

        // Si no se pudo, las horas escritas se quedan para corregirlas.
        if ($programado) {
            unset($this->horas[$pedido]);
        }
    }

    public function asignarTodos(ProgramadorDeProduccion $programador): void
    {
        $this->authorize('produccion.programar');

        $this->intentar(fn (): ProgramadorResultado => $programador->asignarTodos($this->taller(), $this->semanaActual(), Auth::user()));
    }

    public function iniciar(string $trabajo, ProgramadorDeProduccion $programador): void
    {
        $this->authorize('produccion.avanzar_tareas');

        $this->intentar(fn (): mixed => $programador->avanzar($this->taller(), $trabajo, EstadoDeProgramacion::EnCurso, Auth::user()));
    }

    public function terminar(string $trabajo, ProgramadorDeProduccion $programador): void
    {
        $this->authorize('produccion.avanzar_tareas');

        $this->intentar(fn (): mixed => $programador->avanzar($this->taller(), $trabajo, EstadoDeProgramacion::Terminada, Auth::user()));
    }

    public function render(CalendarioDeProduccion $calendario): View
    {
        $usuario = Auth::user();
        $veTodo = $usuario->can('produccion.ver');

        abort_if($this->vista !== 'calendario' && ! $veTodo, 403);

        $taller = $this->taller();
        $semana = $this->semanaActual();
        $hoy = CalendarioSemana::hoyDe($taller);

        $datos = null;

        try {
            $datos = $calendario->semana($taller, $usuario, $semana);
        } catch (QueryException|LostConnectionException $error) {
            // Una base caída no tumba la pantalla: la tarjeta de error ofrece reintentar.
            report($error);
        }

        if ($datos !== null) {
            $this->dispatch('subtitulo', texto: $veTodo ? $datos->subtitulo() : self::subtituloDelOperario($datos));
            $this->proponerHoras($datos);
        }

        return view('livewire.taller.produccion', [
            'vista' => $this->vista,
            'datos' => $datos,
            'veTodo' => $veTodo,
            'puedeProgramar' => $usuario->can('produccion.programar'),
            'pestanas' => $this->pestanas(),
            'etiquetaDeSemana' => $semana->etiqueta(),
            'claveDeSemana' => $semana->esActual($hoy) ? '' : $semana->clave(),
            'esActual' => $semana->esActual($hoy),
            'opciones' => $datos === null ? [] : self::opcionesDeMovimiento($datos, $hoy),
            'urlSoporte' => 'mailto:'.config('crokis.soporte.correo').'?subject='.rawurlencode('No carga la agenda de producción de '.$taller->nombre),
        ]);
    }

    /**
     * Las pestañas que ve la persona: el Operario solo tiene el calendario.
     *
     * @return list<string>
     */
    private function pestanas(): array
    {
        return Gate::allows('produccion.ver') ? self::VISTAS : ['calendario'];
    }

    /**
     * A dónde se puede llevar un trabajo con el teclado: los días abiertos que
     * todavía no pasaron, las máquinas disponibles y la bandeja. Las claves son
     * las «columnas» que entiende `mover`.
     *
     * @return array{dias: array<string, string>, maquinas: array<string, string>}
     */
    private static function opcionesDeMovimiento(CalendarioDeLaSemana $datos, CarbonImmutable $hoy): array
    {
        $dias = [];

        foreach ($datos->dias as $dia) {
            if ($dia->estaAbierto() && $dia->fecha->greaterThanOrEqualTo($hoy)) {
                $dias[ProgramadorDestino::columnaDelDia($dia->fecha)] = CalendarioSemana::nombreLargo($dia->fecha);
            }
        }

        $maquinas = [];

        foreach ($datos->estaciones as $estacion) {
            if ($estacion->activa) {
                $maquinas[ProgramadorDestino::columnaDeLaMaquina($estacion->uuid)] = $estacion->nombre;
            }
        }

        return ['dias' => $dias, 'maquinas' => $maquinas + [ProgramadorDestino::BANDEJA => 'Sin asignar (bandeja)']];
    }

    /**
     * «Tus tareas de la semana 15–21 sep · 3 tareas», la línea bajo el título del Operario.
     */
    private static function subtituloDelOperario(CalendarioDeLaSemana $datos): string
    {
        $tareas = $datos->trabajos === 1 ? '1 tarea' : $datos->trabajos.' tareas';

        return 'Tus tareas de la '.mb_strtolower($datos->semana()->etiqueta()).' · '.$tareas;
    }

    /**
     * Las tarjetas de los pedidos sin programación parten con las horas que
     * se estiman para su máquina; la persona las corrige antes de asignar.
     */
    private function proponerHoras(CalendarioDeLaSemana $datos): void
    {
        foreach ($datos->pendientes as $pendiente) {
            if ($pendiente->esNuevo() && ! array_key_exists($pendiente->pedido, $this->horas)) {
                $this->horas[$pendiente->pedido] = $pendiente->horasEstimadas;
            }
        }
    }

    /**
     * Corre una acción del programador y deja el aviso o el motivo por el que no se pudo.
     *
     * @param  Closure(): mixed  $accion
     * @return bool Si la acción salió bien.
     */
    private function intentar(Closure $accion): bool
    {
        $this->resetErrorBag();
        $this->aviso = '';

        try {
            $resultado = $accion();
        } catch (ValidationException $error) {
            $this->addError(ProgramadorDeProduccion::CLAVE_DE_ERROR, (string) collect($error->errors())->flatten()->first());

            return false;
        }

        if ($resultado instanceof ProgramadorResultado) {
            $this->aviso = $resultado->mensaje();
        }

        return true;
    }

    private function irA(CalendarioSemana $semana): void
    {
        $this->semana = $semana->esActual(CalendarioSemana::hoyDe($this->taller())) ? '' : $semana->clave();
        $this->aviso = '';
        $this->resetErrorBag();
    }

    /**
     * La semana que se ve, ya saneada: lo que viene de la URL no es de fiar.
     */
    private function semanaActual(): CalendarioSemana
    {
        return CalendarioSemana::de($this->semana, CalendarioSemana::hoyDe($this->taller()));
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
