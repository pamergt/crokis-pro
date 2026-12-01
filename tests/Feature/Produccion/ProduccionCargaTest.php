<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoPedido;
use App\Services\Produccion\CalendarioSemana;
use App\Services\Produccion\CargaDeProduccion;
use App\Services\Produccion\CargaDeTecnica;
use App\Services\Produccion\CargaNivel;
use App\Services\Produccion\ProgramadorDestino;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La carga por técnica (programado ÷ capacidad, con lo pendiente) y las piezas
 * pequeñas que la agenda usa: la semana, los niveles de carga y las columnas.
 */
class ProduccionCargaTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
        $this->como($this->gerente);
    }

    private function tarjetas(array $porAsignar = []): array
    {
        $carga = app(CargaDeProduccion::class)->deLaSemana($this->taller, CalendarioSemana::de('2026-11-30', CalendarioSemana::hoyDe($this->taller)));

        return app(CargaDeProduccion::class)->porTecnica($carga, $porAsignar);
    }

    // --- Carga por técnica -------------------------------------------------------

    public function test_cada_tecnica_con_maquinas_suma_las_horas_de_sus_maquinas_disponibles(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8', ['horas_por_semana' => 40]);
        $this->maquina('serigrafia', 'Pulpo 6', ['horas_por_semana' => 30]);
        $this->maquina('serigrafia', 'Pulpo viejo', ['horas_por_semana' => 20, 'activa' => false]);
        $this->maquina('dtf', 'Prensa', ['horas_por_semana' => 36, 'cantidad' => 2]);

        [$serigrafia, $dtf] = $this->tarjetas();

        $this->assertSame('Serigrafía', $serigrafia->nombre);
        $this->assertSame(70, $serigrafia->capacidad);
        $this->assertSame(['Pulpo 8', 'Pulpo 6', 'Pulpo viejo (parada)'], $serigrafia->maquinas);
        $this->assertSame(72, $dtf->capacidad);
    }

    public function test_lo_programado_y_lo_pendiente_salen_de_los_trabajos_de_la_semana_y_de_la_bandeja(): void
    {
        $pulpo = $this->maquina('serigrafia', 'Pulpo 8', ['horas_por_semana' => 70]);
        $this->trabajo($this->pedido(), $pulpo, '2026-12-01', 16);
        $this->trabajo($this->pedido(), $pulpo, '2026-12-02', 15);
        $this->trabajo($this->pedido(), $pulpo, '2026-12-09', 10); // otra semana: no cuenta
        $this->trabajo($this->pedido(EstadoPedido::Aprobado), horas: 3);

        $carga = app(CargaDeProduccion::class)->deLaSemana($this->taller, CalendarioSemana::de('2026-11-30', CalendarioSemana::hoyDe($this->taller)));
        [$serigrafia] = app(CargaDeProduccion::class)->porTecnica($carga, [$this->tecnica('serigrafia')->getKey() => 3]);

        $this->assertSame(31, $serigrafia->programado);
        $this->assertSame(3, $serigrafia->porAsignar);
        $this->assertSame(44, $serigrafia->porcentaje());
        $this->assertSame(49, $serigrafia->porcentajeConPendiente());
        $this->assertSame(39, $serigrafia->disponible());
    }

    #[DataProvider('umbrales')]
    public function test_el_aviso_y_el_color_dependen_de_lo_programado_mas_lo_pendiente(int $programado, int $pendiente, bool $alta, bool $media, ?string $aviso): void
    {
        $tarjeta = new CargaDeTecnica('Transfer DTF', ['Plotter'], 24, $programado, $pendiente);

        $this->assertSame($alta, $tarjeta->estaAlta());
        $this->assertSame($media, $tarjeta->estaMedia());
        $this->assertSame($aviso, $tarjeta->aviso());
    }

    /**
     * @return array<string, array{int, int, bool, bool, ?string}>
     */
    public static function umbrales(): array
    {
        return [
            'con margen (17 de 24)' => [17, 0, false, false, null],
            'medio desde el 75 % (18 de 24)' => [18, 0, false, true, 'Con lo pendiente quedás en 75%. Todavía cabe, pero sin margen para urgencias.'],
            'alto desde el 90 % con lo pendiente (17 + 5 = 92 %)' => [17, 5, true, false, 'Si asignás lo pendiente llegás al 92% de la semana. Considerá mover algo al sábado o subcontratar.'],
            'justo en el 90 % (21,6 de 24)' => [22, 0, true, false, 'Si asignás lo pendiente llegás al 92% de la semana. Considerá mover algo al sábado o subcontratar.'],
            'pasada de capacidad' => [30, 0, true, false, 'Si asignás lo pendiente llegás al 125% de la semana. Considerá mover algo al sábado o subcontratar.'],
        ];
    }

    public function test_una_tecnica_sin_maquinas_disponibles_avisa_y_la_barra_no_se_sale(): void
    {
        $sinMaquinas = new CargaDeTecnica('Grabado láser', ['Láser (parada)'], 0, 0, 0);
        $llena = new CargaDeTecnica('Transfer DTF', ['Plotter'], 24, 20, 20);

        $this->assertTrue($sinMaquinas->estaAlta());
        $this->assertStringContainsString('en mantenimiento', $sinMaquinas->aviso());
        $this->assertSame(0, $sinMaquinas->porcentaje());
        $this->assertSame(0.0, $sinMaquinas->anchoProgramado());
        $this->assertEqualsWithDelta(100.0, $llena->anchoProgramado() + $llena->anchoPendiente(), 0.001);
        $this->assertSame(4, $llena->disponible());
        $this->assertSame(0, (new CargaDeTecnica('Transfer DTF', ['Plotter'], 24, 30, 0))->disponible(), 'Lo disponible no baja de cero.');
    }

    // --- Niveles ------------------------------------------------------------------

    #[DataProvider('niveles')]
    public function test_el_nivel_de_carga_marca_el_limite_desde_el_85_y_la_saturacion_al_pasar_el_100(int $usadas, int $capacidad, CargaNivel $nivel, ?string $etiqueta): void
    {
        $this->assertSame($nivel, CargaNivel::de($usadas, $capacidad));
        $this->assertSame($etiqueta, $nivel->etiqueta());
    }

    /**
     * @return array<string, array{int, int, CargaNivel, ?string}>
     */
    public static function niveles(): array
    {
        return [
            'holgado' => [17, 22, CargaNivel::Normal, null],
            'justo debajo del 85 %' => [18, 22, CargaNivel::Normal, null],
            'desde el 85 %' => [19, 22, CargaNivel::AlLimite, 'Al límite'],
            'lleno' => [22, 22, CargaNivel::AlLimite, 'Al límite'],
            'pasado' => [23, 22, CargaNivel::Saturado, 'Saturado'],
            'día cerrado' => [0, 0, CargaNivel::Normal, null],
        ];
    }

    // --- La semana ------------------------------------------------------------------

    public function test_la_semana_va_de_lunes_a_domingo_y_se_nombra_como_en_el_diseno(): void
    {
        $hoy = CarbonImmutable::parse('2026-12-02');

        $semana = CalendarioSemana::de(null, $hoy);

        $this->assertSame('2026-11-30', $semana->clave());
        $this->assertSame('2026-12-06', $semana->domingo()->toDateString());
        $this->assertSame(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'], array_map(CalendarioSemana::nombreCorto(...), $semana->dias()));
        $this->assertSame('Semana 30 nov–6 dic', $semana->etiqueta());
        $this->assertSame('Semana 7–13 dic', $semana->siguiente()->etiqueta());
        $this->assertSame('Semana 23–29 nov', $semana->anterior()->etiqueta());
        $this->assertSame('Semana 28 dic–3 ene', CalendarioSemana::de('2026-12-28', $hoy)->etiqueta());
        $this->assertSame('Semana 21–27 dic', CalendarioSemana::de('2026-12-24', $hoy)->etiqueta());
        $this->assertTrue($semana->esActual($hoy));
        $this->assertFalse($semana->siguiente()->esActual($hoy));
        $this->assertTrue($semana->contiene(CarbonImmutable::parse('2026-12-06')));
        $this->assertFalse($semana->contiene(CarbonImmutable::parse('2026-12-07')));
    }

    public function test_un_texto_que_no_es_una_fecha_vale_como_la_semana_de_hoy(): void
    {
        $hoy = CarbonImmutable::parse('2026-12-02');

        foreach (['', 'hola', '2026-13-01', '2026-02-30', '12/02/2026', '2026-12-2', str_repeat('9', 300)] as $texto) {
            $this->assertSame('2026-11-30', CalendarioSemana::de($texto, $hoy)->clave(), "«{$texto}»");
        }
    }

    // --- Columnas -------------------------------------------------------------------

    public function test_las_columnas_que_manda_el_navegador_se_leen_con_cuidado(): void
    {
        $zona = 'America/Guatemala';
        $uuid = '0198c1b2-7d3a-7f4e-9a1c-5b6d7e8f9a0b';

        $this->assertSame(ProgramadorDestino::BANDEJA, ProgramadorDestino::desde('bandeja', $zona)->tipo);
        $this->assertSame('2026-12-03', ProgramadorDestino::desde('dia|2026-12-03', $zona)->fecha->toDateString());
        $this->assertSame($uuid, ProgramadorDestino::desde("maquina|{$uuid}", $zona)->maquina);

        foreach (['', 'dia', 'dia|', 'dia|2026-12-3', 'dia|2026-02-30', 'dia|2026-12-03|x', 'maquina|', 'maquina|7', 'maquina|'.$uuid.'x', 'Bandeja', 'otro|x'] as $columna) {
            $this->assertNull(ProgramadorDestino::desde($columna, $zona), "«{$columna}»");
        }

        $this->assertSame('dia|2026-12-03', ProgramadorDestino::columnaDelDia(CarbonImmutable::parse('2026-12-03')));
        $this->assertSame("maquina|{$uuid}", ProgramadorDestino::columnaDeLaMaquina($uuid));
    }
}
