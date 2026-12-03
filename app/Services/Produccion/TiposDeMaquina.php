<?php

namespace App\Services\Produccion;

use App\Models\Catalogo\Tecnica;
use Illuminate\Support\Collection;

/**
 * Qué máquinas puede registrar un taller: los tipos de cada técnica (listas
 * cerradas que terminan en «Otra», que pide un nombre libre) y las
 * especificaciones que se anotan de cada una.
 *
 * Hay dos líneas de técnicas: las textiles (serigrafía, bordado, transfer,
 * sublimación, vinil y láser) y las gráficas (litografía offset, impresión
 * digital, gran formato y acabados). Las técnicas que no están acá
 * (confección, impresión directa a la prenda…) no tienen máquinas en Crokis
 * Pro todavía.
 */
final class TiposDeMaquina
{
    /** Último tipo de cada lista: la persona escribe cómo se llama su máquina. */
    public const OTRA = 'Otra';

    /**
     * Clave de la técnica → tipos de máquina, sin «Otra».
     *
     * @var array<string, list<string>>
     */
    private const POR_TECNICA = [
        'serigrafia' => ['Pulpo automático', 'Pulpo manual', 'Mesa de impresión plana', 'Insoladora de marcos'],
        'bordado' => ['Bordadora industrial', 'Bordadora doméstica'],
        'dtf' => ['Plotter DTF', 'Prensa de calor plana', 'Prensa de calor para gorras'],
        'sublimacion' => ['Impresora de sublimación', 'Prensa de tazas', 'Horno de sublimación'],
        'vinil' => ['Plotter de corte', 'Prensa de calor plana'],
        'laser' => ['Láser CO2', 'Láser de fibra'],
        'offset' => ['Prensa offset de 4 colores', 'Prensa offset de 2 colores', 'Procesadora de planchas (CTP)'],
        'digital' => ['Impresora digital de producción', 'Impresora láser a color', 'Fotocopiadora de producción'],
        'gran_formato' => ['Plotter de impresión', 'Impresora UV de cama plana', 'Plotter de corte'],
        'acabados' => ['Guillotina', 'Laminadora', 'Troqueladora', 'Máquina de foil', 'Plegadora', 'Encuadernadora'],
    ];

    /**
     * Las técnicas gráficas: el resto de las de arriba son textiles. Sirve para
     * que «N de M técnicas activas» cuente las de la línea del taller y no todas.
     *
     * @var list<string>
     */
    private const GRAFICAS = ['offset', 'digital', 'gran_formato', 'acabados'];

    /**
     * Etiquetas de las cuatro especificaciones de cada técnica.
     *
     * @var array<string, list<string>>
     */
    private const ESPECIFICACIONES = [
        'serigrafia' => ['Estaciones', 'Colores por pasada', 'Área de impresión', 'Marcos disponibles'],
        'bordado' => ['Cabezales', 'Hilos por cabezal', 'Área de bordado', 'Velocidad'],
        'dtf' => ['Ancho de impresión', 'Colores', 'Resolución', 'Horno'],
        'sublimacion' => ['Ancho de impresión', 'Colores', 'Tintas', 'Sustratos'],
        'vinil' => ['Ancho de corte', 'Fuerza de corte', 'Colores por diseño', 'Sensor de registro'],
        'laser' => ['Área de trabajo', 'Potencia', 'Materiales', 'Extractor'],
        'offset' => ['Formato máximo', 'Colores por pasada', 'Velocidad', 'Gramaje máximo'],
        'digital' => ['Formato máximo', 'Resolución', 'Velocidad (pág/min)', 'Gramaje máximo'],
        'gran_formato' => ['Ancho de impresión', 'Colores', 'Resolución', 'Materiales'],
        'acabados' => ['Ancho o formato de trabajo', 'Capacidad', 'Velocidad', 'Operarios'],
    ];

    private const ESPECIFICACIONES_DE_PRENSA = ['Área de prensa', 'Temperatura máx.', 'Presión', 'Tiempo de ciclo'];

    private const ESPECIFICACIONES_DE_PULPO_MANUAL = ['Estaciones', 'Colores por pasada', 'Área de impresión', 'Operarios'];

    /**
     * Claves de las técnicas que admiten máquinas, en el orden de la pantalla.
     *
     * @return list<string>
     */
    public static function tecnicas(): array
    {
        return array_keys(self::POR_TECNICA);
    }

    /**
     * Cuántas técnicas con máquinas tiene la línea de un taller: las textiles,
     * las gráficas o ambas, según en cuáles tiene máquinas. Es el «M» de «N de
     * M técnicas activas»; un taller textil sigue contando sus seis de siempre.
     *
     * @param  list<string>  $conMaquinas  Claves de las técnicas en las que el taller tiene máquinas.
     */
    public static function totalDeLaLinea(array $conMaquinas): int
    {
        $total = count(self::POR_TECNICA);
        $graficas = count(self::GRAFICAS);

        $conGraficas = array_intersect($conMaquinas, self::GRAFICAS) !== [];
        $conTextiles = array_diff($conMaquinas, self::GRAFICAS) !== [];

        return match (true) {
            $conGraficas && ! $conTextiles => $graficas,
            $conTextiles && ! $conGraficas => $total - $graficas,
            default => $total,
        };
    }

    /**
     * Las técnicas del catálogo que admiten máquinas. Para agregar una
     * máquina nueva solo sirven las que siguen activas.
     *
     * @return Collection<int, Tecnica>
     */
    public static function tecnicasDisponibles(bool $soloActivas = true): Collection
    {
        return Tecnica::query()
            ->whereIn('clave', self::tecnicas())
            ->when($soloActivas, static fn ($consulta) => $consulta->where('activa', true))
            ->orderBy('orden')
            ->orderBy('id')
            ->get();
    }

    /**
     * Opciones de la lista «Máquina» de una técnica, con «Otra» al final.
     *
     * @return list<string>
     */
    public static function tiposDe(string $tecnica): array
    {
        return [...(self::POR_TECNICA[$tecnica] ?? []), self::OTRA];
    }

    /**
     * Un tipo guardado que no está en la lista de su técnica es un nombre
     * libre escrito bajo «Otra».
     */
    public static function esLibre(string $tecnica, string $tipo): bool
    {
        return ! in_array($tipo, self::POR_TECNICA[$tecnica] ?? [], true);
    }

    /**
     * Etiquetas de las especificaciones que se anotan para ese tipo de máquina.
     *
     * @return list<string>
     */
    public static function etiquetasDeEspecificacion(string $tecnica, string $tipo): array
    {
        if (str_starts_with($tipo, 'Prensa de calor')) {
            return self::ESPECIFICACIONES_DE_PRENSA;
        }

        if ($tecnica === 'serigrafia' && $tipo === 'Pulpo manual') {
            return self::ESPECIFICACIONES_DE_PULPO_MANUAL;
        }

        return self::ESPECIFICACIONES[$tecnica] ?? self::ESPECIFICACIONES['serigrafia'];
    }
}
