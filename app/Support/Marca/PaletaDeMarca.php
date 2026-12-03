<?php

namespace App\Support\Marca;

use InvalidArgumentException;

/**
 * La paleta del acento de un taller, derivada de un solo color de marca.
 *
 * El workspace pinta su acento con las variables `--color-primario*` (ver
 * `resources/css/app.css`). Esta clase, pura y sin estado, toma un
 * `#RRGGBB` y calcula el mismo juego de tonos que tiene el teal de Crokis,
 * conservando sus relaciones, para que el bloque `:root{…}` que sale de
 * `css()` reemplace al original sin tocar una sola clase:
 *
 *  - `primario`: el color de la marca, para botones, enlaces, bordes activos y barras;
 *  - `primario-fuerte`: el mismo color 19 % más oscuro, para hover y texto firme;
 *  - `primario-noche`: casi negro con el matiz de la marca (fondos oscuros con texto blanco);
 *  - `primario-suave`: tinte de fondo (píldoras, avatares, filas activas);
 *  - `primario-borde` y `primario-linea`: tintes intermedios claros, para bordes y separadores;
 *  - `primario-apagado` e `primario-inactivo`: tonos claros desaturados (barras y controles en reposo);
 *  - `primario-medio` y `primario-claro`: los tonos medios de las gráficas de Reportes.
 *
 * Los tonos claros son mezclas del primario con blanco y el fuerte, una mezcla
 * con negro; las proporciones salen de medir el teal original (`#0E7480`), de
 * modo que `desde(COLOR_DE_CROKIS)` cae a pocos puntos de cada canal de los
 * valores escritos a mano en `app.css`.
 *
 * Legibilidad: el primario nunca baja de 4.5:1 contra blanco (WCAG AA para
 * texto chico), porque con él se escribe texto y se rellenan botones de
 * texto blanco. Si el color que llega es demasiado claro (un amarillo, un
 * celeste pastel, el blanco mismo), se OSCURECE conservando su matiz y su
 * saturación, de a medio punto de luminosidad, hasta cumplirlo; `oscurecido`
 * avisa que el color no quedó tal cual. El fuerte parte del primario ya
 * ajustado y es más oscuro, así que también cumple. Un color que ya cumple
 * (el magenta `#E3007E` da 4.6:1) pasa sin cambios.
 *
 * El texto de acento sobre `primario-suave` pide más (4.5:1 entre el primario
 * y ese fondo); si el tinte estándar no lo alcanza, `suave` se aclara hasta
 * `TINTE_MINIMO_DEL_SUAVE` para acercarse todo lo que se pueda sin dejarlo
 * en blanco puro.
 */
final class PaletaDeMarca
{
    /** El color de Crokis (el teal de siempre): lo que se ve cuando el taller no eligió uno. */
    public const COLOR_DE_CROKIS = '#0E7480';

    /** WCAG AA para texto de tamaño normal. */
    public const CONTRASTE_MINIMO = 4.5;

    /** Cuánto del color de marca lleva el fondo suave (el resto es blanco) en el teal original. */
    private const TINTE_DEL_SUAVE = 0.103;

    /** Tinte más tenue al que se llega buscando contraste del primario sobre el suave. */
    private const TINTE_MINIMO_DEL_SUAVE = 0.06;

    /** Proporción del color de marca (el resto es blanco) en cada tono claro. */
    private const TINTES = [
        '--color-primario-borde' => 0.20,
        '--color-primario-linea' => 0.22,
        '--color-primario-apagado' => 0.532,
        '--color-primario-inactivo' => 0.30,
        '--color-primario-medio' => 0.78,
        '--color-primario-claro' => 0.56,
    ];

    /** Cuánto negro se mezcla en el fuerte. */
    private const NEGRO_DEL_FUERTE = 0.19;

    /** Luminosidad HSL del noche en el teal original, y su tope relativo al primario. */
    private const LUMINOSIDAD_DE_LA_NOCHE = 0.116;

    private const TOPE_RELATIVO_DE_LA_NOCHE = 0.42;

    private const SATURACION_DE_LA_NOCHE = 0.78;

    private const BLANCO = [255, 255, 255];

    private const NEGRO = [0, 0, 0];

    /**
     * @param  list<int>  $primario
     */
    private function __construct(
        /** El color pedido, normalizado a `#RRGGBB` en mayúsculas. */
        public readonly string $base,
        /** Verdadero si hubo que oscurecerlo para llegar a 4.5:1 contra blanco. */
        public readonly bool $oscurecido,
        private readonly array $primario,
    ) {}

    /**
     * @throws InvalidArgumentException si no es `#RRGGBB`
     */
    public static function desde(string $hex): self
    {
        if (! self::esColorValido($hex)) {
            throw new InvalidArgumentException("El color de marca debe ser #RRGGBB, llegó «{$hex}».");
        }

        $pedido = self::aRgb($hex);
        $primario = $pedido;

        if (self::contrasteRgb($primario, self::BLANCO) < self::CONTRASTE_MINIMO) {
            $primario = self::oscurecerHasta($primario, self::BLANCO);
        }

        return new self(strtoupper($hex), $primario !== $pedido, $primario);
    }

    /**
     * Lo mismo que `desde`, pero un valor que no sirve (vacío o corrupto) da nulo en lugar de romper la pantalla.
     */
    public static function intentar(?string $hex): ?self
    {
        return self::esColorValido($hex) ? self::desde($hex) : null;
    }

    public static function esColorValido(?string $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $hex) === 1;
    }

    /**
     * Razón de contraste WCAG 2.x entre dos colores `#RRGGBB`, de 1 a 21.
     */
    public static function contraste(string $a, string $b): float
    {
        return self::contrasteRgb(self::aRgb($a), self::aRgb($b));
    }

    /**
     * Los tonos de la paleta, listos para escribirlos como variables CSS (en minúsculas, como `app.css`).
     *
     * @return array<string, string> `--color-primario…` → `#rrggbb`
     */
    public function tokens(): array
    {
        [$matiz, $saturacion, $luminosidad] = self::aHsl($this->primario);

        $tokens = [
            '--color-primario' => self::aHex($this->primario),
            '--color-primario-fuerte' => self::aHex(self::mezclar($this->primario, self::NEGRO, self::NEGRO_DEL_FUERTE)),
            '--color-primario-noche' => self::aHex(self::deHsl(
                $matiz,
                $saturacion * self::SATURACION_DE_LA_NOCHE,
                min(self::LUMINOSIDAD_DE_LA_NOCHE, $luminosidad * self::TOPE_RELATIVO_DE_LA_NOCHE),
            )),
            '--color-primario-suave' => self::aHex($this->suave()),
        ];

        foreach (self::TINTES as $nombre => $proporcion) {
            $tokens[$nombre] = self::aHex(self::tinte($this->primario, $proporcion));
        }

        return $tokens;
    }

    /**
     * El bloque `:root{--color-primario:…;…}` que se emite en una sola línea dentro de un `<style>`.
     *
     * Solo contiene variables con valores `#rrggbb` calculados, nunca texto de la persona.
     */
    public function css(): string
    {
        $declaraciones = [];

        foreach ($this->tokens() as $nombre => $valor) {
            $declaraciones[] = "{$nombre}:{$valor}";
        }

        return ':root{'.implode(';', $declaraciones).'}';
    }

    /**
     * El tinte de fondo: el estándar del diseño, o el más tenue que logre 4.5:1 del primario sobre él.
     *
     * @return list<int>
     */
    private function suave(): array
    {
        $proporcion = self::TINTE_DEL_SUAVE;
        $suave = self::tinte($this->primario, $proporcion);

        while ($proporcion > self::TINTE_MINIMO_DEL_SUAVE && self::contrasteRgb($this->primario, $suave) < self::CONTRASTE_MINIMO) {
            $proporcion = max(self::TINTE_MINIMO_DEL_SUAVE, $proporcion - 0.005);
            $suave = self::tinte($this->primario, $proporcion);
        }

        return $suave;
    }

    // --- Color --------------------------------------------------------------

    /**
     * Baja la luminosidad HSL, de a medio punto, hasta que el color alcance el contraste mínimo contra el fondo.
     *
     * @param  list<int>  $rgb
     * @param  list<int>  $fondo
     * @return list<int>
     */
    private static function oscurecerHasta(array $rgb, array $fondo): array
    {
        [$matiz, $saturacion, $luminosidad] = self::aHsl($rgb);

        while ($luminosidad > 0 && self::contrasteRgb($rgb, $fondo) < self::CONTRASTE_MINIMO) {
            $luminosidad = max(0.0, $luminosidad - 0.005);
            $rgb = self::deHsl($matiz, $saturacion, $luminosidad);
        }

        return $rgb;
    }

    /**
     * El color mezclado con blanco, dejando `$proporcion` (0 a 1) del color.
     *
     * @param  list<int>  $rgb
     * @return list<int>
     */
    private static function tinte(array $rgb, float $proporcion): array
    {
        return self::mezclar($rgb, self::BLANCO, 1 - $proporcion);
    }

    /**
     * @param  list<int>  $rgb
     * @param  list<int>  $con
     * @param  float  $cantidad  cuánto de `$con` entra (0 = nada, 1 = todo)
     * @return list<int>
     */
    private static function mezclar(array $rgb, array $con, float $cantidad): array
    {
        return array_map(
            static fn (int $canal, int $otro): int => self::canal($canal * (1 - $cantidad) + $otro * $cantidad),
            $rgb,
            $con,
        );
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     */
    private static function contrasteRgb(array $a, array $b): float
    {
        $claro = max(self::luminancia($a), self::luminancia($b));
        $oscuro = min(self::luminancia($a), self::luminancia($b));

        return ($claro + 0.05) / ($oscuro + 0.05);
    }

    /**
     * Luminancia relativa de WCAG 2.x.
     *
     * @param  list<int>  $rgb
     */
    private static function luminancia(array $rgb): float
    {
        [$r, $g, $b] = array_map(static function (int $canal): float {
            $c = $canal / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * @return list<int>
     */
    private static function aRgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    /**
     * @param  list<int>  $rgb
     */
    private static function aHex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    /**
     * @param  list<int>  $rgb
     * @return array{float, float, float} matiz (0 a 360), saturación y luminosidad (0 a 1)
     */
    private static function aHsl(array $rgb): array
    {
        [$r, $g, $b] = array_map(static fn (int $canal): float => $canal / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $luminosidad = ($max + $min) / 2;
        $diferencia = $max - $min;

        if ($diferencia < 1e-9) {
            return [0.0, 0.0, $luminosidad];
        }

        $saturacion = $diferencia / (1 - abs(2 * $luminosidad - 1));

        if ($max === $r) {
            $matiz = 60 * fmod(($g - $b) / $diferencia, 6);
        } elseif ($max === $g) {
            $matiz = 60 * (($b - $r) / $diferencia + 2);
        } else {
            $matiz = 60 * (($r - $g) / $diferencia + 4);
        }

        return [$matiz < 0 ? $matiz + 360 : $matiz, $saturacion, $luminosidad];
    }

    /**
     * @return list<int>
     */
    private static function deHsl(float $matiz, float $saturacion, float $luminosidad): array
    {
        $croma = (1 - abs(2 * $luminosidad - 1)) * $saturacion;
        $x = $croma * (1 - abs(fmod($matiz / 60, 2) - 1));
        $m = $luminosidad - $croma / 2;

        [$r, $g, $b] = match (true) {
            $matiz < 60 => [$croma, $x, 0.0],
            $matiz < 120 => [$x, $croma, 0.0],
            $matiz < 180 => [0.0, $croma, $x],
            $matiz < 240 => [0.0, $x, $croma],
            $matiz < 300 => [$x, 0.0, $croma],
            default => [$croma, 0.0, $x],
        };

        return [self::canal(($r + $m) * 255), self::canal(($g + $m) * 255), self::canal(($b + $m) * 255)];
    }

    private static function canal(float $valor): int
    {
        return max(0, min(255, (int) round($valor)));
    }
}
