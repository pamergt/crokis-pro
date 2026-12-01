<?php

namespace App\Livewire\Taller\Configuracion;

use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Plataforma\Taller;
use App\Services\Taller\ConfiguracionDelTaller;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Configuración → Preferencias: moneda, impuestos, formatos y las
 * plantillas de los mensajes que el taller le manda a sus clientes.
 */
class Preferencias extends Component
{
    use EdicionDelTaller;

    private const LARGO_MAXIMO_DE_PLANTILLA = 600;

    /** La plantilla que el diseño trae abierta al entrar. */
    private const PLANTILLA_INICIAL = 'listo';

    /** Fecha de ejemplo del diseño (18 de septiembre de 2026) en cada formato. */
    private const FECHAS_DE_EJEMPLO = [
        'DD/MM/AAAA' => '18/09/2026',
        'AAAA-MM-DD' => '2026-09-18',
        'D MMM AAAA' => '18 de sep de 2026',
    ];

    /** Datos de muestra del diseño para la vista previa de un mensaje. */
    private const MUESTRAS = ['cliente' => 'Ana Gómez', 'pedido' => 'PD-1042', 'producto' => '120 camisas cuello redondo'];

    /** Un saldo de ejemplo en cada formato de número. */
    private const SALDOS_DE_EJEMPLO = [
        '1,234.56' => 'Q 7,000.00',
        '1.234,56' => 'Q 7.000,00',
        '1 234.56' => 'Q 7 000.00',
    ];

    private const MENSAJES = [
        'ivaModo.in' => 'Elegí una opción de impuestos de la lista.',
        'formatoFecha.in' => 'Elegí un formato de fecha de la lista.',
        'formatoNumero.in' => 'Elegí un formato de número de la lista.',
        'zonaHoraria.in' => 'Elegí una zona horaria de la lista.',
        'plantillas.*.required' => 'El mensaje no puede quedar vacío.',
        'plantillas.*.max' => 'El mensaje no puede tener más de :max caracteres.',
    ];

    public string $ivaModo = '';

    public string $formatoFecha = '';

    public string $formatoNumero = '';

    public string $zonaHoraria = '';

    public bool $redondearTotales = false;

    /** @var array<string, string> clave de la plantilla → texto */
    public array $plantillas = [];

    /** Plantilla que se está viendo. Es solo de interfaz: nunca se guarda. */
    public string $plantillaActual = self::PLANTILLA_INICIAL;

    public function mount(): void
    {
        $this->cargar();
    }

    public function guardar(ConfiguracionDelTaller $configuracion): void
    {
        $this->authorize('taller.editar');

        if (! $this->editando) {
            return;
        }

        $taller = $this->taller();

        try {
            $datos = $this->validarParaGuardar($this->reglas($configuracion, $taller), self::MENSAJES);
        } catch (ValidationException $error) {
            $this->abrirPlantillaConError($error);

            throw $error;
        }

        $configuracion->guardarPreferencias($taller, [
            'iva_modo' => $datos['ivaModo'],
            'redondear_totales' => $datos['redondearTotales'],
            'formato_fecha' => $datos['formatoFecha'],
            'formato_numero' => $datos['formatoNumero'],
            'zona_horaria' => $datos['zonaHoraria'],
        ], $datos['plantillas'], Auth::user());

        $this->cerrarEdicion();
    }

    public function render(ConfiguracionDelTaller $configuracion): View
    {
        $taller = $this->taller();
        $etiquetas = array_map(static fn (array $plantilla): string => $plantilla['etiqueta'], $configuracion->plantillasDe($taller));

        return view('livewire.taller.configuracion.preferencias', [
            'modosDeIva' => Taller::MODOS_IVA,
            'formatosDeFecha' => ConfiguracionDelTaller::FORMATOS_FECHA,
            'formatosDeNumero' => ConfiguracionDelTaller::FORMATOS_NUMERO,
            'zonasHorarias' => $configuracion->zonasHorarias($taller),
            'etiquetas' => $etiquetas,
            'actual' => array_key_exists($this->plantillaActual, $this->plantillas) ? $this->plantillaActual : array_key_first($this->plantillas),
            'variables' => PlantillaMensaje::VARIABLES,
            'vistaPrevia' => $this->vistaPrevia($taller),
            'largoMaximo' => self::LARGO_MAXIMO_DE_PLANTILLA,
            'ejemplo' => 'Q '.$this->formatoNumero.' · '.(self::FECHAS_DE_EJEMPLO[$this->formatoFecha] ?? ''),
            'muestras' => [
                'etiquetas' => $etiquetas,
                'fijas' => [...self::MUESTRAS, 'taller' => $taller->nombre],
                'fechas' => self::FECHAS_DE_EJEMPLO,
                'saldos' => self::SALDOS_DE_EJEMPLO,
            ],
        ]);
    }

    protected function cargar(): void
    {
        $taller = $this->taller();

        $this->ivaModo = $taller->iva_modo;
        $this->formatoFecha = $taller->formato_fecha;
        $this->formatoNumero = $taller->formato_numero;
        $this->zonaHoraria = $taller->zona_horaria;
        $this->redondearTotales = $taller->redondear_totales;
        $this->plantillas = array_map(
            static fn (array $plantilla): string => $plantilla['texto'],
            app(ConfiguracionDelTaller::class)->plantillasDe($taller),
        );
    }

    /**
     * El mensaje que se está viendo, con datos de muestra en lugar de las variables.
     */
    private function vistaPrevia(Taller $taller): string
    {
        return strtr($this->plantillas[$this->plantillaActual] ?? '', [
            '{cliente}' => self::MUESTRAS['cliente'],
            '{pedido}' => self::MUESTRAS['pedido'],
            '{producto}' => self::MUESTRAS['producto'],
            '{fecha}' => self::FECHAS_DE_EJEMPLO[$this->formatoFecha] ?? '',
            '{saldo}' => self::SALDOS_DE_EJEMPLO[$this->formatoNumero] ?? '',
            '{taller}' => $taller->nombre,
        ]);
    }

    /**
     * Si el error está en una plantilla que no se está viendo, la abre para que se note.
     */
    private function abrirPlantillaConError(ValidationException $error): void
    {
        $conError = collect(array_keys($error->errors()))
            ->filter(static fn (string $campo): bool => str_starts_with($campo, 'plantillas.'))
            ->map(static fn (string $campo): string => substr($campo, strlen('plantillas.')));

        if ($conError->isNotEmpty() && ! $conError->contains($this->plantillaActual)) {
            $this->plantillaActual = $conError->first();
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(ConfiguracionDelTaller $configuracion, Taller $taller): array
    {
        $claves = array_keys($configuracion->plantillasDe($taller));

        return [
            'ivaModo' => ['required', 'string', Rule::in(array_keys(Taller::MODOS_IVA))],
            'formatoFecha' => ['required', 'string', Rule::in(array_keys(ConfiguracionDelTaller::FORMATOS_FECHA))],
            'formatoNumero' => ['required', 'string', Rule::in(ConfiguracionDelTaller::FORMATOS_NUMERO)],
            'zonaHoraria' => ['required', 'string', Rule::in(array_keys($configuracion->zonasHorarias($taller)))],
            'redondearTotales' => ['required', 'boolean'],
            'plantillas' => ['required', 'array:'.implode(',', $claves)],
            'plantillas.*' => ['required', 'string', 'max:'.self::LARGO_MAXIMO_DE_PLANTILLA, self::soloVariablesConocidas()],
        ];
    }

    /**
     * Una variable mal escrita le llegaría al cliente tal cual, con llaves y todo.
     */
    private static function soloVariablesConocidas(): Closure
    {
        return static function (string $atributo, mixed $texto, Closure $fallar): void {
            preg_match_all('/\{[^{}]*\}/u', (string) $texto, $encontradas);

            $desconocidas = array_diff(array_unique($encontradas[0]), PlantillaMensaje::VARIABLES);

            if ($desconocidas !== []) {
                $fallar('No conocemos la variable '.implode(', ', $desconocidas).'. Usá las de la lista.');
            }
        };
    }
}
