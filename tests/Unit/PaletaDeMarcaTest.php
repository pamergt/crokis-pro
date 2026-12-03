<?php

namespace Tests\Unit;

use App\Support\Marca\PaletaDeMarca;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * La paleta que se deriva del color de marca de un taller.
 */
class PaletaDeMarcaTest extends TestCase
{
    private const NOMBRES = [
        '--color-primario',
        '--color-primario-fuerte',
        '--color-primario-noche',
        '--color-primario-suave',
        '--color-primario-borde',
        '--color-primario-linea',
        '--color-primario-apagado',
        '--color-primario-inactivo',
        '--color-primario-medio',
        '--color-primario-claro',
    ];

    /** Los valores que `resources/css/app.css` escribe a mano para el teal de Crokis. */
    private const TEAL_ORIGINAL = [
        '--color-primario' => '#0e7480',
        '--color-primario-fuerte' => '#0b5f68',
        '--color-primario-noche' => '#0b2a30',
        '--color-primario-suave' => '#e4f1f2',
        '--color-primario-borde' => '#cfe1e3',
        '--color-primario-linea' => '#c9e2e5',
        '--color-primario-apagado' => '#7fb5bb',
        '--color-primario-inactivo' => '#b9d4d7',
        '--color-primario-medio' => '#3b94a0',
        '--color-primario-claro' => '#66b2bc',
    ];

    public function test_el_magenta_de_vision_digital_pasa_el_contraste_tal_cual(): void
    {
        $paleta = PaletaDeMarca::desde('#E3007E');
        $tokens = $paleta->tokens();

        $this->assertFalse($paleta->oscurecido);
        $this->assertSame('#E3007E', $paleta->base);
        $this->assertSame('#e3007e', $tokens['--color-primario']);
        $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($tokens['--color-primario'], '#ffffff'));
        $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($tokens['--color-primario-fuerte'], '#ffffff'));
    }

    public function test_el_magenta_conserva_la_relacion_de_tonos(): void
    {
        $t = PaletaDeMarca::desde('#E3007E')->tokens();

        // De más oscuro a más claro: noche < fuerte < primario < apagado < inactivo < borde/línea < suave.
        $orden = ['--color-primario-noche', '--color-primario-fuerte', '--color-primario', '--color-primario-medio', '--color-primario-claro', '--color-primario-apagado', '--color-primario-inactivo', '--color-primario-linea', '--color-primario-borde', '--color-primario-suave'];
        $luminancias = array_map(fn (string $nombre): float => self::luminancia($t[$nombre]), $orden);

        $ordenadas = $luminancias;
        sort($ordenadas);

        $this->assertSame($ordenadas, $luminancias);
        // El matiz sigue siendo el magenta: más rojo que verde y más azul que verde en todos los tonos.
        foreach ($t as $nombre => $hex) {
            [$r, $g, $b] = self::canales($hex);
            $this->assertGreaterThan($g, $r, $nombre);
            $this->assertGreaterThanOrEqual($g, $b, $nombre);
        }
    }

    public function test_el_teal_de_crokis_reproduce_los_tokens_actuales(): void
    {
        $paleta = PaletaDeMarca::desde(PaletaDeMarca::COLOR_DE_CROKIS);
        $tokens = $paleta->tokens();

        $this->assertFalse($paleta->oscurecido);
        $this->assertSame(self::TEAL_ORIGINAL['--color-primario'], $tokens['--color-primario']);

        foreach (self::TEAL_ORIGINAL as $nombre => $esperado) {
            // Los ocho de siempre caen a pocos puntos por canal; los dos tonos medios de Reportes, a algo más.
            $tolerancia = in_array($nombre, ['--color-primario-medio', '--color-primario-claro'], true) ? 20 : 6;

            foreach (self::canales($tokens[$nombre]) as $i => $canal) {
                $this->assertEqualsWithDelta(self::canales($esperado)[$i], $canal, $tolerancia, "{$nombre} {$tokens[$nombre]} vs {$esperado}");
            }
        }
    }

    public function test_el_teal_de_crokis_deja_el_texto_de_acento_legible_sobre_su_fondo_suave(): void
    {
        $t = PaletaDeMarca::desde('#0E7480')->tokens();

        $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($t['--color-primario'], $t['--color-primario-suave']));
    }

    public function test_el_magenta_aclara_su_fondo_suave_para_acercar_el_texto_de_acento_a_4_5(): void
    {
        $t = PaletaDeMarca::desde('#E3007E')->tokens();
        $estandar = PaletaDeMarca::contraste('#e3007e', '#fde5f2'); // el tinte de 10.3 % de siempre

        $this->assertGreaterThan($estandar, PaletaDeMarca::contraste($t['--color-primario'], $t['--color-primario-suave']));
        $this->assertGreaterThanOrEqual(4.0, PaletaDeMarca::contraste($t['--color-primario'], $t['--color-primario-suave']));
        // Sigue siendo un tinte rosado, no blanco.
        $this->assertNotSame('#ffffff', $t['--color-primario-suave']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function coloresDemasiadoClaros(): array
    {
        return [
            'blanco' => ['#FFFFFF'],
            'amarillo' => ['#FFD600'],
            'amarillo puro' => ['#FFFF00'],
            'celeste pastel' => ['#7FD6FF'],
            'gris claro' => ['#F5F5F5'],
            'verde limón' => ['#00FF00'],
            'rojo vivo' => ['#FF0000'],
            'gris medio' => ['#808080'],
        ];
    }

    #[DataProvider('coloresDemasiadoClaros')]
    public function test_un_color_demasiado_claro_se_oscurece_hasta_dar_4_5_contra_blanco(string $hex): void
    {
        $paleta = PaletaDeMarca::desde($hex);
        $tokens = $paleta->tokens();

        $this->assertTrue($paleta->oscurecido, $hex);
        $this->assertSame(strtoupper($hex), $paleta->base);
        $this->assertNotSame(strtolower($hex), $tokens['--color-primario']);
        $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($tokens['--color-primario'], '#ffffff'), $hex);
        $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($tokens['--color-primario-fuerte'], '#ffffff'), $hex);
        // Oscurecer no tiene que pasarse: queda cerca del límite, no en negro.
        $this->assertLessThan(5.5, PaletaDeMarca::contraste($tokens['--color-primario'], '#ffffff'), $hex);
    }

    public function test_oscurecer_conserva_el_matiz(): void
    {
        [$r, $g, $b] = self::canales(PaletaDeMarca::desde('#FFD600')->tokens()['--color-primario']);

        // Un amarillo oscurecido sigue siendo amarillo (oliva): rojo ≥ verde, y mucho más que el azul.
        $this->assertGreaterThanOrEqual($g, $r);
        $this->assertGreaterThan($b * 3, $g);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function coloresOscuros(): array
    {
        return [
            'negro' => ['#000000'],
            'casi negro' => ['#0A0A0A'],
            'gris carbón' => ['#1A1A1A'],
            'azul noche' => ['#0B1F4D'],
            'vino' => ['#5B0A2E'],
        ];
    }

    #[DataProvider('coloresOscuros')]
    public function test_un_color_oscuro_pasa_sin_cambios_y_la_paleta_sigue_ordenada(string $hex): void
    {
        $paleta = PaletaDeMarca::desde($hex);
        $t = $paleta->tokens();

        $this->assertFalse($paleta->oscurecido, $hex);
        $this->assertSame(strtolower($hex), $t['--color-primario']);
        $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($t['--color-primario-fuerte'], '#ffffff'));
        // La noche nunca es más clara que el primario, y los fondos tenues siguen siendo claros.
        $this->assertLessThanOrEqual(self::luminancia($t['--color-primario']) + 0.001, self::luminancia($t['--color-primario-noche']), $hex);
        $this->assertGreaterThan(0.7, self::luminancia($t['--color-primario-suave']), $hex);
        $this->assertGreaterThan(0.5, self::luminancia($t['--color-primario-borde']), $hex);
    }

    public function test_todo_el_espectro_cumple_la_garantia_de_contraste(): void
    {
        for ($r = 0; $r <= 255; $r += 51) {
            for ($g = 0; $g <= 255; $g += 51) {
                for ($b = 0; $b <= 255; $b += 51) {
                    $hex = sprintf('#%02X%02X%02X', $r, $g, $b);
                    $t = PaletaDeMarca::desde($hex)->tokens();

                    $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($t['--color-primario'], '#ffffff'), $hex);
                    $this->assertGreaterThanOrEqual(4.5, PaletaDeMarca::contraste($t['--color-primario-fuerte'], '#ffffff'), $hex);
                    $this->assertCount(count(self::NOMBRES), $t, $hex);
                }
            }
        }
    }

    public function test_el_bloque_css_trae_solo_las_variables_con_valores_hexadecimales(): void
    {
        $css = PaletaDeMarca::desde('#E3007E')->css();

        $this->assertStringStartsWith(':root{--color-primario:#e3007e;', $css);
        $this->assertStringEndsWith('}', $css);
        $this->assertStringNotContainsString("\n", $css);
        $this->assertSame(1, preg_match('/^:root\{(--color-primario[a-z-]*:#[0-9a-f]{6};)*--color-primario[a-z-]*:#[0-9a-f]{6}\}$/', $css));

        foreach (self::NOMBRES as $nombre) {
            $this->assertStringContainsString("{$nombre}:#", $css);
        }
    }

    public function test_acepta_minusculas_y_normaliza_la_base(): void
    {
        $this->assertSame('#E3007E', PaletaDeMarca::desde('#e3007e')->base);
        $this->assertSame(PaletaDeMarca::desde('#e3007e')->css(), PaletaDeMarca::desde('#E3007E')->css());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function valoresInvalidos(): array
    {
        return [
            'sin numeral' => ['E3007E'],
            'abreviado' => ['#E07'],
            'cinco dígitos' => ['#E3007'],
            'siete dígitos' => ['#E3007E0'],
            'no hexadecimal' => ['#GGGGGG'],
            'nombre de color' => ['magenta'],
            'rgb()' => ['rgb(227, 0, 126)'],
            'vacío' => [''],
            'espacio al final' => ['#E3007E '],
            'salto de línea al final' => ["#E3007E\n"],
            'inyección de CSS' => ['#E3007E;}body{display:none'],
            'nulo' => [null],
        ];
    }

    #[DataProvider('valoresInvalidos')]
    public function test_un_valor_que_no_es_rrggbb_no_es_un_color_valido(?string $valor): void
    {
        $this->assertFalse(PaletaDeMarca::esColorValido($valor));
        $this->assertNull(PaletaDeMarca::intentar($valor));
    }

    public function test_desde_rechaza_un_valor_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PaletaDeMarca::desde('#E3007E;}body{display:none');
    }

    public function test_el_contraste_coincide_con_los_valores_conocidos_de_wcag(): void
    {
        $this->assertEqualsWithDelta(21.0, PaletaDeMarca::contraste('#000000', '#FFFFFF'), 0.001);
        $this->assertEqualsWithDelta(1.0, PaletaDeMarca::contraste('#336699', '#336699'), 0.001);
        $this->assertEqualsWithDelta(4.54, PaletaDeMarca::contraste('#767676', '#FFFFFF'), 0.01);
        // Simétrico.
        $this->assertSame(PaletaDeMarca::contraste('#0e7480', '#ffffff'), PaletaDeMarca::contraste('#ffffff', '#0e7480'));
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * @return list<int>
     */
    private static function canales(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    private static function luminancia(string $hex): float
    {
        [$r, $g, $b] = array_map(static function (int $canal): float {
            $c = $canal / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::canales($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
