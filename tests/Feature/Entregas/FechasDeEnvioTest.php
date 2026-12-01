<?php

namespace Tests\Feature\Entregas;

use App\Services\Logistica\FechasDeEnvio;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cómo se escriben y se leen las fechas del campo «Fecha comprometida de llegada».
 */
class FechasDeEnvioTest extends TestCase
{
    private function hoy(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-01 10:00:00', 'America/Guatemala');
    }

    public function test_la_fecha_corta_es_dia_y_mes_con_tres_letras(): void
    {
        $fechas = new FechasDeEnvio;

        $this->assertSame('17 sep', $fechas->corta(CarbonImmutable::parse('2026-09-17')));
        $this->assertSame('1 dic', $fechas->corta(CarbonImmutable::parse('2026-12-01')));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function escritos(): array
    {
        return [
            'día y mes corto' => ['18 dic', '2026-12-18'],
            'día y mes largo' => ['18 de diciembre', '2026-12-18'],
            'con año' => ['18 dic 2027', '2027-12-18'],
            'con tildes y mayúsculas' => ['18 SEPTIEMBRE 2026', '2026-09-18'],
            'diagonales' => ['18/12/2026', '2026-12-18'],
            'diagonales con año corto' => ['18/12/26', '2026-12-18'],
            'sin año, el mes que viene' => ['5/01', '2027-01-05'],
            'sin año, de hace poco' => ['15 nov', '2026-11-15'],
            'sin año, de hace mucho se entiende del año que viene' => ['3 ago', '2027-08-03'],
            'ISO' => ['2026-12-18', '2026-12-18'],
            'septiembre abreviado de otra forma' => ['9 sept', '2026-09-09'],
            'día inexistente' => ['31 nov', null],
            'mes que no existe' => ['12 xyz', null],
            'no es una fecha' => ['pronto', null],
            'vacío' => ['   ', null],
        ];
    }

    #[DataProvider('escritos')]
    public function test_lee_lo_que_la_persona_escribe(string $texto, ?string $esperada): void
    {
        $leida = (new FechasDeEnvio)->leer($texto, $this->hoy());

        $this->assertSame($esperada, $leida?->toDateString());
    }

    public function test_el_campo_lleva_el_año_solo_cuando_sin_el_se_leeria_otra_fecha(): void
    {
        $fechas = new FechasDeEnvio;

        $this->assertSame('18 dic', $fechas->paraCampo(CarbonImmutable::parse('2026-12-18'), $this->hoy()));
        $this->assertSame('5 ene', $fechas->paraCampo(CarbonImmutable::parse('2027-01-05'), $this->hoy()));
        // Un envío de hace meses: sin el año se leería como el del año que viene.
        $this->assertSame('3 ago 2026', $fechas->paraCampo(CarbonImmutable::parse('2026-08-03'), $this->hoy()));
        $this->assertSame('18 dic 2027', $fechas->paraCampo(CarbonImmutable::parse('2027-12-18'), $this->hoy()));
    }

    public function test_la_fecha_de_un_mensaje_sigue_el_formato_del_taller(): void
    {
        $fechas = new FechasDeEnvio;
        $dia = CarbonImmutable::parse('2026-09-18');

        $this->assertSame('18/09/2026', $fechas->enFormato($dia, 'DD/MM/AAAA'));
        $this->assertSame('2026-09-18', $fechas->enFormato($dia, 'AAAA-MM-DD'));
        $this->assertSame('18 de sep de 2026', $fechas->enFormato($dia, 'D MMM AAAA'));
    }
}
