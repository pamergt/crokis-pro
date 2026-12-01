<?php

namespace Tests\Feature\Produccion;

use App\Models\Catalogo\Categoria;
use App\Models\Produccion\CapacidadTecnica;
use App\Services\Produccion\FechaSugeridaDeEntrega;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * La fecha de entrega que Pedidos sugiere según la carga de la técnica del servicio.
 *
 * Con las máquinas de estas pruebas (una de 40 h por semana y 100 piezas por
 * hora) la técnica tiene 7.2 h libres un día entre semana (40 × 22 ÷ 122) y
 * 3.9 h un sábado.
 */
class FechaSugeridaDeEntregaTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
        $this->como($this->gerente);
        $this->capacidadDeTecnica('serigrafia', 4_000);
    }

    private function fecha(int $cantidad, ?string $desde = '2026-12-07', int $dias = 3): string
    {
        $servicio = $this->servicio('serigrafia', $dias);

        return app(FechaSugeridaDeEntrega::class)
            ->para($servicio, $cantidad, $desde === null ? null : CarbonImmutable::parse($desde))
            ->toDateString();
    }

    public function test_con_el_taller_libre_manda_el_tiempo_de_produccion_del_servicio_en_dias_abiertos(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');

        // Lunes 7: tres días abiertos después son jueves 10.
        $this->assertSame('2026-12-10', $this->fecha(100, '2026-12-07'));
        // Desde el jueves 10, tres días abiertos: viernes, sábado y lunes (el domingo está cerrado).
        $this->assertSame('2026-12-14', $this->fecha(100, '2026-12-10'));
    }

    public function test_si_la_carga_no_deja_lugar_la_fecha_es_el_primer_dia_en_que_cabe_la_produccion(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        // 4,000 piezas por semana entre 40 h son 100 piezas por hora: 2,000 piezas son 20 h.
        // Lunes 7, martes 8 y miércoles 9 quedan con 1.2 h libres de la técnica.
        foreach (['2026-12-07', '2026-12-08', '2026-12-09'] as $dia) {
            $this->trabajo($this->pedido(), $maquina, $dia, 6);
        }

        // 1.2 + 1.2 + 1.2 + 7.2 (jueves) + 7.2 (viernes) = 18 h; con el sábado (3.9 h) llega a 21.9 h.
        $this->assertSame('2026-12-12', $this->fecha(2_000, '2026-12-07'));
    }

    public function test_la_fecha_nunca_es_anterior_a_los_dias_de_produccion_del_servicio(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');

        // 100 piezas caben el mismo lunes, pero el servicio pide cinco días abiertos.
        $this->assertSame('2026-12-12', $this->fecha(100, '2026-12-07', dias: 5));
    }

    public function test_un_dia_ya_lleno_de_horas_del_taller_no_da_lugar_aunque_la_tecnica_tenga(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $bordadora = $this->maquina('bordado', 'Bordadora 1');
        // Otras técnicas llenan de lunes a miércoles el horario del taller.
        foreach (['2026-12-07', '2026-12-08', '2026-12-09'] as $dia) {
            $this->trabajo($this->pedido(), $bordadora, $dia, 22);
        }

        // De lunes a miércoles no queda ninguna hora del taller. Jueves y viernes dan 7.2 h cada uno y el
        // sábado 3.9 (18.3 h): las 20 h del pedido caben recién el lunes 14.
        $this->assertSame('2026-12-14', $this->fecha(2_000, '2026-12-07'));
        // Y un pedido pequeño que cabe el primer día libre queda en lo que manda el servicio.
        $this->assertSame('2026-12-10', $this->fecha(100, '2026-12-07'));
    }

    public function test_programa_con_la_capacidad_real_si_hay_una_maquina_parada(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $this->maquina('serigrafia', 'Pulpo 6', ['activa' => false]);

        // Lo declarado son 4,000 piezas: 100 por hora, y 1,500 piezas son 15 h (caben el miércoles 9).
        $this->assertSame('2026-12-10', $this->fecha(1_500, '2026-12-07'));

        // Con una máquina parada y 1,000 piezas reales a la semana el ritmo es de 25 por hora:
        // 1,500 piezas son 60 h, que recién caben el miércoles 16.
        CapacidadTecnica::query()->where('taller_id', $this->taller->getKey())->update(['real_piezas_semana' => 1_000]);

        $this->assertSame('2026-12-16', $this->fecha(1_500, '2026-12-07'));
    }

    public function test_sin_maquinas_disponibles_de_la_tecnica_se_devuelve_el_tiempo_del_servicio(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8', ['activa' => false]);
        $this->maquina('bordado', 'Bordadora 1');

        $this->assertSame('2026-12-10', $this->fecha(5_000, '2026-12-07'));
    }

    public function test_un_taller_sin_horario_usa_los_dias_de_lunes_a_viernes(): void
    {
        $this->contexto()->usarPlataforma();
        $this->horario($this->taller, [0, 0, 0, 0, 0, 0, 0]);
        $this->como($this->gerente);
        $this->maquina('serigrafia', 'Pulpo 8');

        $this->assertSame('2026-12-10', $this->fecha(100, '2026-12-07'));
        // Tres días hábiles desde el jueves 10: viernes 11, lunes 14 y martes 15.
        $this->assertSame('2026-12-15', $this->fecha(100, '2026-12-10'));
    }

    public function test_sin_fecha_de_inicio_parte_de_hoy_y_un_domingo_arranca_el_lunes(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');

        // Hoy es el miércoles 2: tres días abiertos después son jueves, viernes y sábado 5.
        $this->assertSame('2026-12-05', $this->fecha(100, null));
        // Desde el domingo 6 (cerrado) se cuenta a partir del lunes: martes 8… el tercer día abierto es el miércoles 9.
        $this->assertSame('2026-12-09', $this->fecha(100, '2026-12-06'));
    }

    public function test_solo_cuenta_la_carga_del_taller_del_servicio(): void
    {
        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller()->refresh();
        $this->horario($otro);
        $this->maquina('serigrafia', 'Pulpo 8');
        $ajena = $this->maquina('serigrafia', 'Pulpo ajeno', taller: $otro);
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $dia) {
            $this->trabajo($this->pedido(atributos: ['taller' => $otro]), $ajena, $dia, 22);
        }
        $this->como($this->gerente);

        $this->assertSame('2026-12-10', $this->fecha(100, '2026-12-07'));
    }

    public function test_las_piezas_de_un_servicio_sin_tecnica_se_calculan_con_todas_las_maquinas_disponibles(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $this->maquina('bordado', 'Bordadora 1');
        $servicio = $this->servicio('serigrafia');
        Categoria::query()->whereKey($servicio->categoria_id)->update(['tecnica_id' => null]);

        $fecha = app(FechaSugeridaDeEntrega::class)->para($servicio->refresh(), 100, CarbonImmutable::parse('2026-12-07'));

        $this->assertSame('2026-12-10', $fecha->toDateString());
    }
}
