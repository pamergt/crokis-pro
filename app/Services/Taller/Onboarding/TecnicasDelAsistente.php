<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use Illuminate\Validation\ValidationException;

/**
 * Las técnicas que ofrece el asistente de alta, textiles y de impresión, tal
 * como las dibuja el diseño (nombre, descripción, ícono y los límites que se
 * piden de cada una), y la elección que hace el taller entre el paso
 * «Técnicas» y el paso «Capacidad», que es cuando se crean sus filas en
 * `capacidades_tecnica`.
 *
 * @phpstan-type Limite array{etiqueta: string, unidad: string, ejemplo: string, guardada: string}
 * @phpstan-type Definicion array{etiqueta: string, descripcion: string, icono: array{0: string, 1: string}, limites: list<Limite>}
 */
final class TecnicasDelAsistente
{
    /**
     * Clave de `catalogo.tecnicas` → cómo se ve en el asistente, en el orden del diseño.
     * `guardada` es la etiqueta con la que el límite queda en la capacidad del taller.
     *
     * @var array<string, Definicion>
     */
    private const DEFINICIONES = [
        'serigrafia' => [
            'etiqueta' => 'Serigrafía', 'descripcion' => 'Con marcos y pulpo, tinta directa a la prenda',
            'icono' => ['M4 5h16v11H4z', 'M7 20l3-3M17 20l-3-3'],
            'limites' => [['etiqueta' => 'Máximo de colores', 'unidad' => 'colores', 'ejemplo' => '6', 'guardada' => 'Máx. colores']],
        ],
        'dtf' => [
            'etiqueta' => 'Impresión en transfer', 'descripcion' => 'Se imprime en película y se pega con plancha',
            'icono' => ['M6 3h9l4 4v14H6z', 'M12 10v6M9 13l3 3 3-3'],
            'limites' => [['etiqueta' => 'Ancho máximo de la película', 'unidad' => 'cm', 'ejemplo' => '58', 'guardada' => 'Ancho máx.']],
        ],
        'dtg' => [
            'etiqueta' => 'Impresión directa a la prenda', 'descripcion' => 'La impresora imprime sobre la tela, sin transfer',
            'icono' => ['M7 8V4h10v4', 'M4 8h16v7H4zM8 15h8v5H8z'],
            'limites' => [['etiqueta' => 'Área máxima de impresión', 'unidad' => 'cm', 'ejemplo' => '35 x 45', 'guardada' => 'Área máx.']],
        ],
        'sublimacion' => [
            'etiqueta' => 'Sublimación', 'descripcion' => 'Para tazas, gorras y telas de poliéster',
            'icono' => ['M5 16h14v3H5z', 'M7 12c0-3 5-3 5-6 0 3 5 3 5 6'],
            'limites' => [['etiqueta' => 'Ancho máximo', 'unidad' => 'cm', 'ejemplo' => '100', 'guardada' => 'Ancho máx.']],
        ],
        'bordado' => [
            'etiqueta' => 'Bordado', 'descripcion' => 'Con bordadora, hilo sobre la prenda',
            'icono' => ['M4 20 20 4', 'M14 4h6v6M8 14a3 3 0 1 0 4 4'],
            'limites' => [
                ['etiqueta' => 'Área máxima de bordado', 'unidad' => 'cm', 'ejemplo' => '20 x 30', 'guardada' => 'Área máx.'],
                ['etiqueta' => 'Máximo de hilos', 'unidad' => 'hilos', 'ejemplo' => '12', 'guardada' => 'Máx. hilos'],
            ],
        ],
        'vinil' => [
            'etiqueta' => 'Vinil textil', 'descripcion' => 'Se corta el vinil y se plancha, ideal para números',
            'icono' => ['M4 6h16v4H4z', 'M6 10v9M18 10v9M6 19h12'],
            'limites' => [['etiqueta' => 'Ancho de corte', 'unidad' => 'cm', 'ejemplo' => '60', 'guardada' => 'Ancho de corte']],
        ],
        'laser' => [
            'etiqueta' => 'Grabado láser', 'descripcion' => 'Graba madera, cuero, acrílico y metal',
            'icono' => ['M12 3v8', 'M8 11h8l-4 5zM5 20h14'],
            'limites' => [['etiqueta' => 'Área de trabajo', 'unidad' => 'cm', 'ejemplo' => '60 x 40', 'guardada' => 'Área de trabajo']],
        ],
        'confeccion' => [
            'etiqueta' => 'Costura y confección', 'descripcion' => 'Hacés la prenda completa o le hacés arreglos',
            'icono' => ['M6 4l12 12', 'M18 4L6 16M7 19a2 2 0 1 0 .01 0M17 19a2 2 0 1 0 .01 0'],
            'limites' => [['etiqueta' => 'Tallas que manejás', 'unidad' => '', 'ejemplo' => 'De la más chica a la más grande', 'guardada' => 'Tallas']],
        ],
        'offset' => [
            'etiqueta' => 'Litografía offset', 'descripcion' => 'Planchas y prensa para tirajes grandes a todo color',
            'icono' => ['M5 5h14v5H5z', 'M8 10v9h8v-9M10 14h4'],
            'limites' => [
                ['etiqueta' => 'Formato máximo de pliego', 'unidad' => 'cm', 'ejemplo' => '70 x 100', 'guardada' => 'Formato máx.'],
                ['etiqueta' => 'Máximo de colores', 'unidad' => 'colores', 'ejemplo' => '4', 'guardada' => 'Máx. colores'],
            ],
        ],
        'digital' => [
            'etiqueta' => 'Impresión digital', 'descripcion' => 'Tirajes cortos y a pedido, sin planchas',
            'icono' => ['M6 3h9l3 3v15H6z', 'M9 11h6M9 15h6'],
            'limites' => [['etiqueta' => 'Formato máximo', 'unidad' => 'cm', 'ejemplo' => '32 x 45', 'guardada' => 'Formato máx.']],
        ],
        'gran_formato' => [
            'etiqueta' => 'Gran formato', 'descripcion' => 'Lonas, afiches, rótulos y planos en rollo',
            'icono' => ['M3 5h18v10H3z', 'M8 15v5M16 15v5'],
            'limites' => [['etiqueta' => 'Ancho máximo de impresión', 'unidad' => 'cm', 'ejemplo' => '160', 'guardada' => 'Ancho máx.']],
        ],
        'acabados' => [
            'etiqueta' => 'Corte, laminado y acabados', 'descripcion' => 'Guillotina, laminado, troquel, foil, plegado y encuadernado',
            'icono' => ['M5 14h14v5H5z', 'M12 3v8M9 8l3 3 3-3'],
            'limites' => [['etiqueta' => 'Formato máximo de trabajo', 'unidad' => 'cm', 'ejemplo' => '66 x 100', 'guardada' => 'Formato máx.']],
        ],
        'otra' => [
            'etiqueta' => 'Otra técnica', 'descripcion' => 'Contanos qué más hacés en tu taller',
            'icono' => ['M12 4a8 8 0 1 0 .01 0', 'M12 8v8M8 12h8'],
            'limites' => [['etiqueta' => 'Contanos cuál', 'unidad' => '', 'ejemplo' => 'Por ejemplo: tampografía', 'guardada' => 'Técnica']],
        ],
    ];

    /**
     * Las técnicas que se ofrecen hoy: las del diseño que siguen activas en el catálogo.
     *
     * @return array<string, Definicion>
     */
    public function disponibles(): array
    {
        $activas = Tecnica::query()->where('activa', true)->pluck('clave')->all();

        return array_intersect_key(self::DEFINICIONES, array_flip($activas));
    }

    /**
     * Cómo se dibuja una técnica; nulo si el asistente no la conoce.
     *
     * @return Definicion|null
     */
    public static function definicion(string $clave): ?array
    {
        return self::DEFINICIONES[$clave] ?? null;
    }

    /**
     * Claves de las técnicas que el taller tiene marcadas: la elección en
     * curso o, si ya pasó por «Capacidad» y nunca volvió a elegir, las que
     * tienen capacidad declarada.
     *
     * @return list<string>
     */
    public function elegidas(Taller $taller): array
    {
        $taller->mergeCasts(['onboarding_tecnicas' => 'array']);

        $claves = $taller->onboarding_tecnicas ?? CapacidadTecnica::query()
            ->join('catalogo.tecnicas', 'catalogo.tecnicas.id', '=', 'produccion.capacidades_tecnica.tecnica_id')
            ->where('produccion.capacidades_tecnica.taller_id', $taller->getKey())
            ->orderBy('catalogo.tecnicas.orden')
            ->pluck('catalogo.tecnicas.clave')
            ->all();

        $disponibles = $this->disponibles();

        // En el orden del diseño y solo las que todavía se ofrecen.
        return array_values(array_filter(array_keys($disponibles), static fn (string $clave): bool => in_array($clave, $claves, true)));
    }

    /**
     * Deja marcadas estas técnicas hasta que se llene la capacidad de cada una.
     *
     * @param  list<string>  $claves
     *
     * @throws ValidationException Si no marca ninguna o marca una que no se ofrece.
     */
    public function guardar(Taller $taller, array $claves): void
    {
        $disponibles = array_keys($this->disponibles());

        if ($claves === []) {
            throw ValidationException::withMessages(['elegidas' => 'Elegí al menos una técnica para seguir.']);
        }

        if (array_diff($claves, $disponibles) !== []) {
            throw ValidationException::withMessages(['elegidas' => 'Elegí las técnicas de la lista.']);
        }

        $this->guardarBorrador($taller, $claves);
    }

    /**
     * Igual que `guardar()`, pero sin exigir nada: es lo que queda al salir a medio paso.
     *
     * @param  list<string>  $claves
     */
    public function guardarBorrador(Taller $taller, array $claves): void
    {
        $taller->mergeCasts(['onboarding_tecnicas' => 'array']);

        $ordenadas = array_values(array_filter(
            array_keys($this->disponibles()),
            static fn (string $clave): bool => in_array($clave, $claves, true),
        ));

        $taller->forceFill(['onboarding_tecnicas' => $ordenadas])->save();
    }

    /**
     * «Serigrafía, impresión en transfer y bordado»: el nombre de la primera con su mayúscula.
     *
     * @param  list<string>  $claves
     */
    public static function enLista(array $claves): string
    {
        $nombres = array_map(
            static fn (string $clave): string => mb_strtolower(self::DEFINICIONES[$clave]['etiqueta'] ?? $clave),
            $claves,
        );

        $ultima = array_pop($nombres);
        $texto = $nombres === [] ? (string) $ultima : implode(', ', $nombres).' y '.$ultima;

        return mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }
}
