<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoDeCupon;
use App\Enums\TipoDeCupon;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Cupon;
use App\Services\Plataforma\Planes\GestorDeCupones;
use Illuminate\Validation\ValidationException;

class GestorDeCuponesTest extends PruebaDePlanes
{
    private function gestor(): GestorDeCupones
    {
        return app(GestorDeCupones::class);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'codigo' => 'TALLER2026', 'tipo' => 'porcentaje', 'valor' => 50, 'limite_usos' => 20,
            'valido_desde' => today()->toDateString(), 'valido_hasta' => today()->addMonths(3)->toDateString(),
            'planes' => [$this->pro()->uuid],
            ...$cambios,
        ];
    }

    private function errorDe(callable $accion, string $campo): string
    {
        try {
            $accion();
        } catch (ValidationException $excepcion) {
            return $excepcion->errors()[$campo][0] ?? $this->fail("No hubo error en «{$campo}»: ".json_encode($excepcion->errors()));
        }

        $this->fail('Se esperaba una ValidationException.');
    }

    public function test_crear_un_cupon_lo_deja_activo_sin_usos_y_con_su_plan(): void
    {
        $this->gratis();
        $this->multi();
        $admin = $this->crearInterno();

        $cupon = $this->gestor()->crear($this->datos(['codigo' => ' taller2026 ']), $admin);

        $this->assertSame('TALLER2026', $cupon->codigo);
        $this->assertSame(TipoDeCupon::Porcentaje, $cupon->tipo);
        $this->assertSame(50, $cupon->valor);
        $this->assertSame(20, $cupon->limite_usos);
        $this->assertSame(0, $cupon->usos);
        $this->assertTrue($cupon->activo);
        $this->assertFalse($cupon->aplica_a_todos);
        $this->assertSame([$this->pro()->id], $cupon->planes()->pluck('plataforma.planes.id')->all());
        $this->assertSame(EstadoDeCupon::Activo, $cupon->estado());

        $registro = RegistroAuditoria::query()->where('evento', 'plan.cupon_creado')->sole();
        $this->assertSame($admin->id, $registro->usuario_id);
        $this->assertSame('plan', $registro->categoria);
    }

    public function test_el_codigo_son_mayusculas_y_numeros_de_al_menos_cuatro_y_no_se_repite(): void
    {
        $admin = $this->crearInterno();

        foreach (['', 'AB1', 'MI CUPON', 'CÓDIGO', 'CUPON-1', str_repeat('A', 41)] as $codigo) {
            $this->errorDe(fn () => $this->gestor()->crear($this->datos(['codigo' => $codigo]), $admin), 'codigo');
        }

        $this->gestor()->crear($this->datos(), $admin);

        $this->assertSame('Ya existe un cupón con ese código.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['codigo' => 'taller2026']), $admin),
            'codigo',
        ));
        $this->assertSame(1, Cupon::query()->count());
    }

    public function test_el_valor_se_valida_segun_el_tipo(): void
    {
        $admin = $this->crearInterno();

        $this->assertSame('El porcentaje va de 1 a 100.', $this->errorDe(fn () => $this->gestor()->crear($this->datos(['valor' => 101]), $admin), 'valor'));
        $this->assertSame('Pueden ser hasta 24 meses gratis.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['tipo' => 'meses_gratis', 'valor' => 25]), $admin),
            'valor',
        ));
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['valor' => 0]), $admin), 'valor');
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['tipo' => 'regalo']), $admin), 'tipo');

        $montoFijo = $this->gestor()->crear($this->datos(['codigo' => 'MONTO100', 'tipo' => 'monto_fijo', 'valor' => 10_000]), $admin);
        $this->assertSame(10_000, $montoFijo->valor);

        $meses = $this->gestor()->crear($this->datos(['codigo' => 'MESES2', 'tipo' => 'meses_gratis', 'valor' => 2]), $admin);
        $this->assertSame(2, $meses->valor);
    }

    public function test_el_limite_de_usos_cero_o_vacio_es_sin_limite(): void
    {
        $admin = $this->crearInterno();

        $this->assertNull($this->gestor()->crear($this->datos(['codigo' => 'SINLIMITE', 'limite_usos' => 0]), $admin)->limite_usos);
        $this->assertNull($this->gestor()->crear($this->datos(['codigo' => 'VACIOLIM', 'limite_usos' => null]), $admin)->limite_usos);
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['codigo' => 'NEGATIVO', 'limite_usos' => -3]), $admin), 'limite_usos');
    }

    public function test_la_vigencia_no_termina_antes_de_empezar_ni_nace_vencida(): void
    {
        $admin = $this->crearInterno();

        $this->assertSame('La vigencia no puede terminar antes de empezar.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['valido_desde' => today()->addDays(5)->toDateString(), 'valido_hasta' => today()->addDay()->toDateString()]), $admin),
            'valido_hasta',
        ));
        $this->assertSame('Esa fecha ya pasó: elegí una de hoy en adelante.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['valido_desde' => today()->subMonth()->toDateString(), 'valido_hasta' => today()->subDay()->toDateString()]), $admin),
            'valido_hasta',
        ));
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['valido_hasta' => 'mañana']), $admin), 'valido_hasta');

        // Un cupón que vence hoy todavía vale.
        $this->assertSame(EstadoDeCupon::Activo, $this->gestor()->crear($this->datos(['valido_hasta' => today()->toDateString()]), $admin)->estado());
    }

    public function test_aplica_a_uno_o_mas_planes_de_pago_y_nunca_al_gratuito(): void
    {
        $gratis = $this->gratis();
        $pro = $this->pro();
        $multi = $this->multi();
        $admin = $this->crearInterno();

        $this->assertSame('Elegí al menos un plan de pago.', $this->errorDe(fn () => $this->gestor()->crear($this->datos(['planes' => []]), $admin), 'planes'));
        $this->assertSame('Alguno de los planes no existe o es gratuito.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['planes' => [$gratis->uuid]]), $admin),
            'planes',
        ));
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['planes' => [$pro->uuid, 'no-existe']]), $admin), 'planes');
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['planes' => [$pro->id]]), $admin), 'planes');

        $uno = $this->gestor()->crear($this->datos(['codigo' => 'SOLOPRO', 'planes' => [$pro->uuid]]), $admin);
        $this->assertFalse($uno->aplica_a_todos);
        $this->assertTrue($uno->aplicaA($pro));
        $this->assertFalse($uno->aplicaA($multi));
        $this->assertFalse($uno->aplicaA($gratis));
    }

    public function test_elegir_todos_los_planes_de_pago_es_todos_los_planes(): void
    {
        $this->gratis();
        $pro = $this->pro();
        $multi = $this->multi();

        $cupon = $this->gestor()->crear($this->datos(['planes' => [$pro->uuid, $multi->uuid]]), $this->crearInterno());

        $this->assertTrue($cupon->aplica_a_todos);
        $this->assertSame(0, $cupon->planes()->count());
        $this->assertTrue($cupon->aplicaA($pro));
        $this->assertTrue($cupon->aplicaA($multi));
    }

    public function test_con_la_oferta_solo_gratis_no_se_crean_cupones(): void
    {
        $this->pro();
        $this->soloGratis();

        $this->assertSame('Con solo el plan Gratis no hay nada que descontar.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(), $this->crearInterno()),
            'codigo',
        ));
        $this->assertSame(0, Cupon::query()->count());
    }

    public function test_el_estado_sale_de_la_vigencia_el_limite_y_el_interruptor_en_ese_orden(): void
    {
        $pro = $this->pro();

        $activo = $this->cupon('ACTIVO', plan: $pro);
        $pausado = $this->cupon('PAUSADO', ['activo' => false], $pro);
        $agotado = $this->cupon('AGOTADO', ['usos' => 20], $pro);
        $vencido = $this->cupon('VENCIDO', ['valido_hasta' => today()->subDay()], $pro);
        // Vencido y además agotado y pausado: gana «Vencido».
        $todoJunto = $this->cupon('TODOJUNTO', ['valido_hasta' => today()->subDay(), 'usos' => 20, 'activo' => false], $pro);
        $sinLimite = $this->cupon('SINLIMITE', ['limite_usos' => null, 'usos' => 9_999], $pro);

        $this->assertSame(EstadoDeCupon::Activo, $activo->estado());
        $this->assertSame(EstadoDeCupon::Pausado, $pausado->estado());
        $this->assertSame(EstadoDeCupon::Agotado, $agotado->estado());
        $this->assertSame(EstadoDeCupon::Vencido, $vencido->estado());
        $this->assertSame(EstadoDeCupon::Vencido, $todoJunto->estado());
        $this->assertSame(EstadoDeCupon::Activo, $sinLimite->estado());
    }

    public function test_pausar_y_activar_dejan_su_registro_y_no_valen_para_uno_cerrado(): void
    {
        $pro = $this->pro();
        $admin = $this->crearInterno();
        $cupon = $this->cupon('LANZAMIENTO50', plan: $pro);

        $this->gestor()->pausar($cupon, $admin);
        $this->assertFalse($cupon->refresh()->activo);
        $this->gestor()->activar($cupon, $admin);
        $this->assertTrue($cupon->refresh()->activo);

        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.cupon_pausado')->count());
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.cupon_activado')->count());

        $vencido = $this->cupon('VENCIDO', ['valido_hasta' => today()->subDay()], $pro);
        $this->assertStringContainsString('vencido no se pausa ni se activa', $this->errorDe(fn () => $this->gestor()->pausar($vencido, $admin), 'cupon'));

        $agotado = $this->cupon('AGOTADO', ['usos' => 20], $pro);
        $this->assertStringContainsString('agotado no se pausa ni se activa', $this->errorDe(fn () => $this->gestor()->activar($agotado, $admin), 'cupon'));
    }

    public function test_extender_la_vigencia_de_un_cupon_vencido_lo_vuelve_a_activar(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('FERIAXELA', ['valido_hasta' => today()->subDays(10)], $pro);
        $this->assertSame(EstadoDeCupon::Vencido, $cupon->estado());

        $this->gestor()->actualizar($cupon, [
            'limite_usos' => 20, 'valido_desde' => $cupon->valido_desde->toDateString(),
            'valido_hasta' => today()->addMonths(3)->toDateString(), 'planes' => [$pro->uuid],
        ], $this->crearInterno());

        $this->assertSame(EstadoDeCupon::Activo, $cupon->refresh()->estado());
        $registro = RegistroAuditoria::query()->where('evento', 'plan.cupon_actualizado')->sole();
        $this->assertArrayHasKey('valido_hasta', $registro->datos['despues']);
    }

    public function test_subir_el_limite_de_un_cupon_agotado_lo_vuelve_a_activar(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('AMIGOTALLER', ['limite_usos' => 10, 'usos' => 10], $pro);
        $this->assertSame(EstadoDeCupon::Agotado, $cupon->estado());

        $this->gestor()->actualizar($cupon, [
            'limite_usos' => 20, 'valido_desde' => $cupon->valido_desde->toDateString(),
            'valido_hasta' => $cupon->valido_hasta->toDateString(), 'planes' => [$pro->uuid],
        ], $this->crearInterno());

        $this->assertSame(EstadoDeCupon::Activo, $cupon->refresh()->estado());
        $this->assertSame(20, $cupon->limite_usos);
    }

    public function test_el_limite_no_baja_de_los_usos_que_ya_tiene_y_no_se_toca_lo_demas(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('AMIGOTALLER', ['limite_usos' => 10, 'usos' => 6, 'valor' => 30], $pro);
        $datos = ['limite_usos' => 5, 'valido_desde' => $cupon->valido_desde->toDateString(), 'valido_hasta' => $cupon->valido_hasta->toDateString(), 'planes' => [$pro->uuid]];

        $this->assertSame('El límite no puede ser menor a los 6 usos que ya tiene.', $this->errorDe(fn () => $this->gestor()->actualizar($cupon, $datos, $this->crearInterno()), 'limite_usos'));

        // Sin límite sí se puede; el código, el tipo, el valor y los usos nunca cambian por acá.
        $this->gestor()->actualizar($cupon, [...$datos, 'limite_usos' => 0, 'codigo' => 'OTRO', 'tipo' => 'monto_fijo', 'valor' => 1, 'usos' => 0], $this->crearInterno());
        $cupon->refresh();
        $this->assertNull($cupon->limite_usos);
        $this->assertSame('AMIGOTALLER', $cupon->codigo);
        $this->assertSame(TipoDeCupon::Porcentaje, $cupon->tipo);
        $this->assertSame(30, $cupon->valor);
        $this->assertSame(6, $cupon->usos);
    }

    public function test_un_cupon_vencido_puede_editarse_sin_extenderlo_pero_no_extenderse_al_pasado(): void
    {
        $pro = $this->pro();
        $cupon = $this->cupon('PRIMEROS10', ['valido_desde' => today()->subMonths(3), 'valido_hasta' => today()->subMonth()], $pro);
        $datos = ['limite_usos' => 30, 'valido_desde' => $cupon->valido_desde->toDateString(), 'valido_hasta' => $cupon->valido_hasta->toDateString(), 'planes' => [$pro->uuid]];

        $this->gestor()->actualizar($cupon, $datos, $this->crearInterno());
        $this->assertSame(30, $cupon->refresh()->limite_usos);

        $this->errorDe(fn () => $this->gestor()->actualizar($cupon, [...$datos, 'valido_hasta' => today()->subDay()->toDateString()], $this->crearInterno()), 'valido_hasta');
    }
}
