<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Usuario;
use App\Services\Produccion\GestionDeMaquinas;
use App\Services\Produccion\TiposDeMaquina;
use Illuminate\Validation\ValidationException;

/**
 * El paso «Máquinas»: el catálogo de equipos del asistente (los grupos de
 * equipos textiles y de impresión, y «Otra») traducido a lo que entiende el
 * módulo Máquinas y capacidad.
 *
 * Cada tipo del asistente se guarda con la técnica y el tipo de
 * `TiposDeMaquina` que le corresponden; si el módulo no tiene ese tipo, la
 * máquina se guarda con el nombre libre del asistente (lo que el módulo llama
 * «Otra»). Los equipos de apoyo (compresor, mesa de acabado…) no son de
 * ninguna técnica: se anotan en la primera técnica con máquinas que el
 * taller eligió. Todo se escribe por `GestionDeMaquinas`; acá no se toca la
 * tabla.
 *
 * Quien llama ya comprobó `maquinas.gestionar` y validó la forma de los datos.
 *
 * @phpstan-type DatosDelFormulario array{tipo: string, otra: string, cantidad: int, marca: string, detalles: string}
 */
final class MaquinasDelAsistente
{
    /** Lo que el módulo llama «Otra»: el taller escribe cómo se llama su máquina. */
    public const OTRA = TiposDeMaquina::OTRA;

    public const MAXIMO_DE_UNIDADES = 99;

    /** Largo máximo de lo que se anota de la máquina: el límite de cada especificación en Máquinas y capacidad. */
    public const MAXIMO_DE_TEXTO = 60;

    private const ETIQUETA_DE_MARCA = 'Marca y modelo';

    private const ETIQUETA_DE_DETALLES = 'Detalles';

    private const PISTA_GENERAL = 'Por ejemplo: ancho máximo, colores, cabezas';

    /**
     * Grupo del asistente → tipo → [técnica del módulo (nulo = equipo de apoyo), tipo del módulo (nulo = nombre libre)].
     *
     * @var array<string, array<string, array{0: string|null, 1: string|null}>>
     */
    private const GRUPOS = [
        'Serigrafía' => [
            'Pulpo manual de serigrafía' => ['serigrafia', 'Pulpo manual'],
            'Pulpo automático de serigrafía' => ['serigrafia', 'Pulpo automático'],
            'Mesa de impresión plana' => ['serigrafia', 'Mesa de impresión plana'],
            'Horno de secado (túnel)' => ['serigrafia', null],
            'Flash de secado' => ['serigrafia', null],
            'Insoladora de marcos' => ['serigrafia', 'Insoladora de marcos'],
            'Lavadora de marcos' => ['serigrafia', null],
            'Tensadora de marcos' => ['serigrafia', null],
        ],
        'Bordado' => [
            'Bordadora de una cabeza' => ['bordado', 'Bordadora industrial'],
            'Bordadora de varias cabezas' => ['bordado', 'Bordadora industrial'],
            'Bordadora de gorras' => ['bordado', 'Bordadora industrial'],
            'Digitalizadora de diseños' => ['bordado', null],
            'Perforadora de aplicaciones' => ['bordado', null],
        ],
        'Impresión en transfer y directa' => [
            'Impresora de transfer (película)' => ['dtf', 'Plotter DTF'],
            'Impresora directa a la prenda' => ['dtf', null],
            'Horno de polvo adhesivo' => ['dtf', null],
            'Impresora de sublimación' => ['sublimacion', 'Impresora de sublimación'],
            'Calandra de sublimación' => ['sublimacion', null],
        ],
        'Planchas y prensas' => [
            'Plancha plana de calor' => ['dtf', 'Prensa de calor plana'],
            'Plancha de gorras' => ['dtf', 'Prensa de calor para gorras'],
            'Plancha de tazas' => ['sublimacion', 'Prensa de tazas'],
            'Plancha neumática' => ['dtf', null],
            'Prensa de tampografía' => [null, null],
        ],
        'Corte y grabado' => [
            'Plotter de corte de vinil' => ['vinil', 'Plotter de corte'],
            'Plotter de impresión y corte' => ['vinil', null],
            'Grabadora láser de CO2' => ['laser', 'Láser CO2'],
            'Grabadora láser de fibra' => ['laser', 'Láser de fibra'],
            'Router CNC' => ['laser', null],
            'Cortadora de tela' => [null, null],
        ],
        'Costura y confección' => [
            'Máquina plana' => [null, null],
            'Máquina overlock' => [null, null],
            'Collareta' => [null, null],
            'Recubridora' => [null, null],
            'Ojaladora' => [null, null],
            'Botonera' => [null, null],
            'Cortadora de moldes' => [null, null],
        ],
        'Litografía offset' => [
            'Prensa offset de 4 colores' => ['offset', 'Prensa offset de 4 colores'],
            'Prensa offset de 2 colores' => ['offset', 'Prensa offset de 2 colores'],
            'Procesadora de planchas (CTP)' => ['offset', 'Procesadora de planchas (CTP)'],
        ],
        'Impresión digital' => [
            'Impresora digital de producción' => ['digital', 'Impresora digital de producción'],
            'Impresora láser a color' => ['digital', 'Impresora láser a color'],
            'Fotocopiadora de producción' => ['digital', 'Fotocopiadora de producción'],
        ],
        'Gran formato' => [
            'Plotter de impresión' => ['gran_formato', 'Plotter de impresión'],
            'Impresora UV de cama plana' => ['gran_formato', 'Impresora UV de cama plana'],
            'Plotter de corte' => ['gran_formato', 'Plotter de corte'],
        ],
        'Corte, laminado y acabados' => [
            'Guillotina' => ['acabados', 'Guillotina'],
            'Laminadora' => ['acabados', 'Laminadora'],
            'Troqueladora' => ['acabados', 'Troqueladora'],
            'Máquina de foil' => ['acabados', 'Máquina de foil'],
            'Plegadora' => ['acabados', 'Plegadora'],
            'Encuadernadora' => ['acabados', 'Encuadernadora'],
        ],
        'Acabado y taller' => [
            'Mesa de acabado' => [null, null],
            'Etiquetadora' => [null, null],
            'Empacadora al vacío' => [null, null],
            'Compresor de aire' => [null, null],
            'Extractor de humos' => [null, null],
        ],
    ];

    /**
     * Piezas por hora y horas por semana con las que arranca una máquina nueva,
     * porque el asistente no las pregunta: son aproximados prudentes para que
     * entren en la capacidad, y el dueño los ajusta en Máquinas y capacidad.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const RENDIMIENTO = [
        'serigrafia' => [60, 40],
        'bordado' => [30, 40],
        'dtf' => [60, 40],
        'sublimacion' => [40, 40],
        'vinil' => [30, 40],
        'laser' => [20, 40],
        'offset' => [1500, 40],
        'digital' => [600, 40],
        'gran_formato' => [20, 40],
        'acabados' => [500, 40],
    ];

    /** @var array<string, string> */
    private const PISTAS = [
        'Pulpo manual de serigrafía' => 'Por ejemplo: 6 colores, 4 estaciones',
        'Pulpo automático de serigrafía' => 'Por ejemplo: 8 colores, 10 estaciones',
        'Bordadora de varias cabezas' => 'Por ejemplo: 4 cabezas, 12 agujas',
        'Bordadora de una cabeza' => 'Por ejemplo: 15 agujas, área 30 x 50 cm',
        'Impresora de transfer (película)' => 'Por ejemplo: ancho 60 cm',
        'Impresora directa a la prenda' => 'Por ejemplo: área 40 x 50 cm',
        'Plotter de corte de vinil' => 'Por ejemplo: ancho de corte 60 cm',
        'Grabadora láser de CO2' => 'Por ejemplo: 80 W, área 90 x 60 cm',
        'Plancha plana de calor' => 'Por ejemplo: 40 x 50 cm',
        'Prensa offset de 4 colores' => 'Por ejemplo: pliego 70 x 100 cm, 4 colores',
        'Impresora digital de producción' => 'Por ejemplo: formato 32 x 45 cm, 60 páginas por minuto',
        'Plotter de impresión' => 'Por ejemplo: ancho de impresión 160 cm',
        'Guillotina' => 'Por ejemplo: corte de 90 cm',
    ];

    public function __construct(
        private readonly GestionDeMaquinas $gestion,
        private readonly TecnicasDelAsistente $tecnicas,
    ) {}

    /**
     * Los grupos de la lista «Tipo de máquina».
     *
     * @return array<string, list<string>>
     */
    public static function grupos(): array
    {
        return array_map(static fn (array $tipos): array => array_keys($tipos), self::GRUPOS);
    }

    /**
     * Todos los tipos del asistente, sin «Otra».
     *
     * @return list<string>
     */
    public static function tipos(): array
    {
        return array_merge(...array_values(self::grupos()));
    }

    /**
     * Qué se sugiere escribir en «Detalles útiles» para ese tipo.
     */
    public static function pista(string $tipo): string
    {
        return self::PISTAS[$tipo] ?? self::PISTA_GENERAL;
    }

    /**
     * Las máquinas del taller, listas para la pantalla.
     *
     * @return list<array{uuid: string, nombre: string, detalle: string}>
     */
    public function lista(): array
    {
        return Maquina::query()->orderBy('id')->get()
            ->map(function (Maquina $maquina): array {
                $partes = [
                    $maquina->cantidad === 1 ? '1 unidad' : "{$maquina->cantidad} unidades",
                    $this->especificacion($maquina, self::ETIQUETA_DE_MARCA),
                    $this->especificacion($maquina, self::ETIQUETA_DE_DETALLES),
                ];

                return [
                    'uuid' => $maquina->uuid,
                    'nombre' => $maquina->nombre,
                    'detalle' => implode(' · ', array_filter($partes)),
                ];
            })
            ->all();
    }

    /**
     * Lo que muestra el formulario al editar una máquina.
     *
     * @return DatosDelFormulario
     */
    public function formulario(string $uuid): array
    {
        $maquina = $this->buscar($uuid);
        $tipo = $this->tipoDelAsistente($maquina);

        return [
            'tipo' => $tipo,
            'otra' => $tipo === self::OTRA ? $maquina->tipo : '',
            'cantidad' => $maquina->cantidad,
            'marca' => $this->especificacion($maquina, self::ETIQUETA_DE_MARCA),
            'detalles' => $this->especificacion($maquina, self::ETIQUETA_DE_DETALLES),
        ];
    }

    /**
     * @param  DatosDelFormulario  $datos
     *
     * @throws ValidationException Si el tipo no existe, el taller no tiene dónde anotarla o el plan no admite más.
     */
    public function crear(Taller $taller, array $datos, Usuario $actor): Maquina
    {
        [$tecnica, $tipo] = $this->destino($taller, $datos);
        [$piezas, $horas] = self::RENDIMIENTO[$tecnica];

        return $this->gestion->crear($taller, [
            'tecnica' => $tecnica,
            'tipo' => $tipo,
            'cantidad' => $datos['cantidad'],
            'piezas_por_hora' => $piezas,
            'horas_por_semana' => $horas,
            'especificaciones' => $this->especificaciones($datos, []),
            'activa' => true,
            'nota_mantenimiento' => null,
        ], $actor);
    }

    /**
     * Cambia lo que el asistente pregunta de la máquina; lo demás (rendimiento,
     * estado, especificaciones que puso Máquinas y capacidad) se conserva.
     *
     * @param  DatosDelFormulario  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(Taller $taller, string $uuid, array $datos, Usuario $actor): Maquina
    {
        $maquina = $this->buscar($uuid);

        [$tecnica, $tipo] = $this->destino($taller, $datos, $maquina->tecnica->clave);
        [$piezas, $horas] = self::RENDIMIENTO[$tecnica];

        return $this->gestion->actualizar($maquina, [
            'tecnica' => $tecnica,
            'tipo' => $tipo,
            'cantidad' => $datos['cantidad'],
            'piezas_por_hora' => $maquina->piezas_por_hora ?: $piezas,
            'horas_por_semana' => $maquina->horas_por_semana ?: $horas,
            'especificaciones' => $this->especificaciones($datos, $maquina->especificaciones),
            'activa' => $maquina->activa,
            'nota_mantenimiento' => $maquina->nota_mantenimiento,
        ], $actor);
    }

    /**
     * @throws ValidationException Si todavía tiene trabajos programados.
     */
    public function eliminar(string $uuid, Usuario $actor): void
    {
        $this->gestion->eliminar($this->buscar($uuid), $actor);
    }

    /**
     * La técnica y el tipo con los que se guarda lo que se eligió.
     *
     * @param  DatosDelFormulario  $datos
     * @param  string|null  $actual  Técnica de la máquina que se edita: la conserva si el tipo no es de ninguna.
     * @return array{0: string, 1: string}
     *
     * @throws ValidationException
     */
    private function destino(Taller $taller, array $datos, ?string $actual = null): array
    {
        if ($datos['tipo'] === self::OTRA) {
            return [$actual ?? $this->tecnicaDeApoyo($taller), trim($datos['otra'])];
        }

        $tipos = array_merge(...array_values(self::GRUPOS));

        if (! isset($tipos[$datos['tipo']])) {
            throw ValidationException::withMessages(['tipo' => 'Elegí un tipo de máquina de la lista.']);
        }

        [$tecnica, $tipoDelModulo] = $tipos[$datos['tipo']];

        return [$tecnica ?? $actual ?? $this->tecnicaDeApoyo($taller), $tipoDelModulo ?? $datos['tipo']];
    }

    /**
     * Dónde se anota un equipo que no es de ninguna técnica: la primera de las
     * que el taller eligió que lleva máquinas en Crokis.
     *
     * @throws ValidationException Si ninguna de sus técnicas lleva máquinas.
     */
    private function tecnicaDeApoyo(Taller $taller): string
    {
        $elegidas = $this->tecnicas->elegidas($taller);

        foreach (TiposDeMaquina::tecnicas() as $clave) {
            if (in_array($clave, $elegidas, true)) {
                return $clave;
            }
        }

        throw ValidationException::withMessages([
            'tipo' => 'Esta máquina se anota en una de tus técnicas, y las que elegiste todavía no llevan máquinas en Crokis. Podés agregarla después desde Máquinas.',
        ]);
    }

    /**
     * La opción de la lista que le corresponde a una máquina ya guardada, o «Otra».
     */
    private function tipoDelAsistente(Maquina $maquina): string
    {
        foreach (self::GRUPOS as $tipos) {
            foreach ($tipos as $nombre => [$tecnica, $tipoDelModulo]) {
                $coincide = $tipoDelModulo === null
                    ? $nombre === $maquina->tipo
                    : $tecnica === $maquina->tecnica->clave && $tipoDelModulo === $maquina->tipo;

                if ($coincide) {
                    return $nombre;
                }
            }
        }

        return self::OTRA;
    }

    /**
     * Marca y detalles van como especificaciones; las demás de la máquina se dejan como están.
     *
     * @param  DatosDelFormulario  $datos
     * @param  list<array{0: string, 1: string}>  $previas
     * @return list<array{0: string, 1: string}>
     */
    private function especificaciones(array $datos, array $previas): array
    {
        $especificaciones = array_values(array_filter(
            $previas,
            static fn (array $par): bool => ! in_array($par[0], [self::ETIQUETA_DE_MARCA, self::ETIQUETA_DE_DETALLES], true),
        ));

        foreach ([self::ETIQUETA_DE_MARCA => $datos['marca'], self::ETIQUETA_DE_DETALLES => $datos['detalles']] as $etiqueta => $valor) {
            if (trim($valor) !== '') {
                $especificaciones[] = [$etiqueta, trim($valor)];
            }
        }

        return $especificaciones;
    }

    private function especificacion(Maquina $maquina, string $etiqueta): string
    {
        return (string) (array_column($maquina->especificaciones, 1, 0)[$etiqueta] ?? '');
    }

    private function buscar(string $uuid): Maquina
    {
        return Maquina::query()->with('tecnica')->where('uuid', $uuid)->firstOrFail();
    }
}
