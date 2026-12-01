<?php

namespace Tests\Feature\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Models\Produccion\Programacion;
use App\Services\Produccion\CalendarioDeLaSemana;
use App\Services\Produccion\CalendarioDeProduccion;
use App\Services\Produccion\CalendarioSemana;
use App\Services\Produccion\CargaNivel;
use Tests\TestCase;

/**
 * Lo que la agenda calcula de una semana: horas por día, por máquina y por
 * técnica, el total contra la capacidad del taller, los atrasos y la bandeja.
 */
class ProduccionCalendarioTest extends TestCase
{
    use PruebaDeProduccion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararProduccion();
        $this->como($this->gerente);
    }

    private function semana(string $lunes = '2026-11-30', $usuario = null): CalendarioDeLaSemana
    {
        return app(CalendarioDeProduccion::class)->semana(
            $this->taller,
            $usuario ?? $this->gerente,
            CalendarioSemana::de($lunes, CalendarioSemana::hoyDe($this->taller)),
        );
    }

    public function test_los_dias_suman_sus_horas_contra_el_horario_y_el_total_contra_122_horas(): void
    {
        $pulpo = $this->maquina('serigrafia', 'Pulpo 8');
        $dtf = $this->maquina('dtf', 'Plotter DTF');
        $this->trabajo($this->pedido(), $pulpo, '2026-11-30', 6);
        $this->trabajo($this->pedido(), $dtf, '2026-11-30', 11);
        $this->trabajo($this->pedido(), $pulpo, '2026-12-01', 12);
        $this->trabajo($this->pedido(), $dtf, '2026-12-01', 13);
        $this->trabajo($this->pedido(), $pulpo, '2026-12-06', 2); // domingo: cerrado

        $semana = $this->semana();

        $this->assertSame([22, 22, 22, 22, 22, 12, 0], array_map(fn ($dia) => $dia->capacidad, $semana->dias));
        $this->assertSame([17, 25, 0, 0, 0, 0, 2], array_map(fn ($dia) => $dia->usadas, $semana->dias));
        $this->assertSame(122, $semana->carga->capacidadSemanal());
        $this->assertSame(44, $semana->carga->horasProgramadas());
        $this->assertSame('Agenda de la semana 30 nov–6 dic · 44 de 122 h ocupadas', $semana->subtitulo());
        $this->assertSame('Sin turno', $semana->dias[6]->textoDeCarga());
        $this->assertSame('17 de 22 h ocupadas', $semana->dias[0]->textoDeCarga());
        $this->assertCount(2, $semana->dias[0]->trabajos);
        $this->assertCount(2, $semana->dias[1]->trabajos);
    }

    public function test_un_dia_esta_al_limite_desde_el_85_por_ciento_y_saturado_al_pasar_de_la_capacidad(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $this->trabajo($this->pedido(), $maquina, '2026-11-30', 18); // 81.8 %
        $this->trabajo($this->pedido(), $maquina, '2026-12-01', 19); // 86.4 %
        $this->trabajo($this->pedido(), $maquina, '2026-12-02', 22); // 100 %
        $this->trabajo($this->pedido(), $maquina, '2026-12-03', 23); // 104.5 %

        $niveles = array_map(fn ($dia) => $dia->nivel(), $this->semana()->dias);

        $this->assertSame([CargaNivel::Normal, CargaNivel::AlLimite, CargaNivel::AlLimite, CargaNivel::Saturado, CargaNivel::Normal], array_slice($niveles, 0, 5));
        $this->assertSame(100, $this->semana()->dias[3]->porcentaje(), 'La barra no pasa de 100.');
    }

    public function test_cada_maquina_suma_sus_horas_contra_las_de_la_semana_y_unidades(): void
    {
        $prensa = $this->maquina('dtf', 'Prensa', ['cantidad' => 2, 'horas_por_semana' => 36]);
        $this->trabajo($this->pedido(), $prensa, '2026-12-01', 5);
        $this->trabajo($this->pedido(), $prensa, '2026-12-04', 4);
        $this->trabajo($this->pedido(), $prensa, '2026-12-08', 9); // otra semana

        [$estacion] = $this->semana()->estaciones;

        $this->assertSame(72, $estacion->capacidad);
        $this->assertSame(9, $estacion->usadas);
        $this->assertSame('9/72 h', $estacion->textoDeCarga());
        $this->assertCount(2, $estacion->trabajos);
    }

    public function test_una_maquina_en_mantenimiento_muestra_su_nota_y_no_suma_capacidad(): void
    {
        $this->maquina('bordado', 'Bordadora 1');
        $this->maquina('bordado', 'Bordadora 2', ['activa' => false, 'mantenimiento_desde' => '2026-12-01', 'nota_mantenimiento' => 'esperando lente']);

        $semana = $this->semana();
        $parada = collect($semana->estaciones)->firstWhere('activa', false);

        $this->assertSame('En mantenimiento desde el 1 dic · esperando lente', $parada->nota);
        $this->assertSame('En mantenimiento', $parada->textoDeCarga());
        $this->assertSame(40, $semana->carga->capacidadDeTecnica($this->tecnica('bordado')->getKey()));
    }

    public function test_un_trabajo_esta_atrasado_si_paso_su_fecha_sin_terminar_o_su_pedido_termina_despues_de_su_entrega(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $vencido = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-20']), $maquina, '2026-12-01');
        $terminado = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-20']), $maquina, '2026-12-01', estado: EstadoDeProgramacion::Terminada);
        $enTiempo = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-20']), $maquina, '2026-12-03');
        $tardeEntrega = $this->pedido(atributos: ['entrega' => '2026-12-03']);
        $tarde = $this->trabajo($tardeEntrega, $maquina, '2026-12-03');
        $this->trabajo($tardeEntrega, $maquina, '2026-12-09'); // la última de ese pedido cae después de su entrega

        $trabajos = collect($this->semana()->dias)->flatMap(fn ($dia) => $dia->trabajos)->keyBy('uuid');

        $this->assertTrue($trabajos[$vencido->uuid]->atrasado);
        $this->assertFalse($trabajos[$terminado->uuid]->atrasado, 'Lo terminado no se atrasa.');
        $this->assertFalse($trabajos[$enTiempo->uuid]->atrasado);
        $this->assertTrue($trabajos[$tarde->uuid]->atrasado);
    }

    public function test_la_semana_vacia_se_distingue_y_no_cuenta_pedidos_descartados_ni_de_otro_taller(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $this->trabajo($this->pedido(EstadoPedido::Rechazado), $maquina, '2026-12-01');
        $this->trabajo($this->pedido(EstadoPedido::Borrador), $maquina, '2026-12-01');
        $borrado = $this->pedido();
        $this->trabajo($borrado, $maquina, '2026-12-01');
        $borrado->delete();

        $semana = $this->semana();

        $this->assertTrue($semana->estaVacia());
        $this->assertSame(0, $semana->carga->horasProgramadas());
    }

    public function test_la_bandeja_trae_trabajos_sin_asignar_y_pedidos_aprobados_sin_programacion_el_de_entrega_mas_cercana_primero(): void
    {
        $this->maquina('serigrafia', 'Pulpo 8');
        $tardio = $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-20', 'cliente' => 'Tardío']), horas: 3);
        $this->pedido(EstadoPedido::Aprobado, ['entrega' => '2026-12-05', 'cliente' => 'Aprobado sin horas']);
        $this->trabajo($this->pedido(atributos: ['entrega' => '2026-12-10', 'cliente' => 'Con fecha sin máquina']), null, '2026-12-03', 2);
        // Lo que no debe aparecer:
        $this->pedido(EstadoPedido::Recibido, ['cliente' => 'Recibido']);
        $this->trabajo($this->pedido(EstadoPedido::Listo, ['cliente' => 'Listo']), horas: 2);
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Terminado']), horas: 2, estado: EstadoDeProgramacion::Terminada);
        $this->trabajo($this->pedido(atributos: ['cliente' => 'Ya agendado']), $this->maquina('bordado', 'Bordadora 1'), '2026-12-03');

        $semana = $this->semana();

        $this->assertSame(['Aprobado sin horas', 'Con fecha sin máquina', 'Tardío'], array_map(fn ($tarjeta) => $tarjeta->cliente, $semana->pendientes));
        $this->assertTrue($semana->pendientes[0]->esNuevo());
        $this->assertNull($semana->pendientes[0]->horas);
        $this->assertSame($tardio->uuid, $semana->pendientes[2]->trabajo);
        $this->assertSame('Pulpo 8', $semana->pendientes[2]->sugerencia);
        $this->assertSame(3, $semana->pedidosSinAsignar());
    }

    public function test_el_operario_solo_ve_sus_tareas_y_ninguna_bandeja_ni_tarjeta_de_carga(): void
    {
        $maquina = $this->maquina('serigrafia', 'Pulpo 8');
        $suya = $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->operario);
        $this->trabajo($this->pedido(), $maquina, '2026-12-03', responsable: $this->gerente);
        $this->trabajo($this->pedido(), horas: 3, responsable: $this->operario);

        $this->como($this->operario);
        $semana = $this->semana(usuario: $this->operario);

        $this->assertSame(1, $semana->trabajos);
        $this->assertSame([], $semana->pendientes);
        $this->assertSame([], $semana->tecnicas);
        $this->assertSame($suya->uuid, $semana->dias[3]->trabajos[0]->uuid);
        $this->assertTrue($semana->dias[3]->trabajos[0]->puedeAvanzar);
    }

    public function test_otro_taller_no_aparece_en_la_agenda(): void
    {
        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller()->refresh();
        $this->horario($otro);
        $this->trabajo($this->pedido(atributos: ['taller' => $otro, 'cliente' => 'Ajeno']), $this->maquina('serigrafia', 'Pulpo ajeno', taller: $otro), '2026-12-01');
        $this->como($this->gerente);

        $semana = $this->semana();

        $this->assertTrue($semana->estaVacia());
        $this->assertSame([], $semana->estaciones);
    }

    public function test_una_copia_de_un_trabajo_es_otro_trabajo_con_su_propio_uuid(): void
    {
        $trabajo = $this->trabajo($this->pedido(), $this->maquina('serigrafia', 'Pulpo 8'), '2026-12-03');

        $copia = $trabajo->replicate(['estado'])->forceFill(['estado' => EstadoDeProgramacion::Pendiente, 'fecha' => '2026-12-04']);
        $copia->save();

        $this->assertNotSame($trabajo->uuid, $copia->uuid);
        $this->assertSame(2, Programacion::query()->count());
    }

    public function test_la_agenda_se_arma_con_un_numero_fijo_de_consultas(): void
    {
        $maquinas = [$this->maquina('serigrafia', 'Pulpo 8'), $this->maquina('bordado', 'Bordadora 1'), $this->maquina('dtf', 'Plotter')];
        foreach (range(1, 12) as $i) {
            $this->trabajo($this->pedido(), $maquinas[$i % 3], '2026-12-0'.(($i % 5) + 1), 2, responsable: $this->operario);
            $this->trabajo($this->pedido(), horas: 2);
        }

        $this->semana(); // la primera vez carga además los permisos de la persona
        \DB::enableQueryLog();
        $this->semana();
        $antes = count(\DB::getQueryLog());

        foreach (range(1, 6) as $i) {
            $this->trabajo($this->pedido(), $maquinas[$i % 3], '2026-12-04', 1);
        }
        \DB::flushQueryLog();
        $this->semana();

        $this->assertSame($antes, count(\DB::getQueryLog()), 'Más trabajos no deben traer más consultas.');
    }
}
