<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoSuscripcion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Services\Plataforma\Planes\GestorDePlanes;
use Illuminate\Validation\ValidationException;

class GestorDePlanesTest extends PruebaDePlanes
{
    private function gestor(): GestorDePlanes
    {
        return app(GestorDePlanes::class);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'nombre' => 'Crokis Pro · Cadena', 'descripcion' => 'Para varias sedes.',
            'precio_mensual_centavos' => 99_900, 'precio_anual_centavos' => 999_000,
            'limite_usuarios' => 0, 'limite_pedidos_mes' => 0, 'limite_maquinas' => 10,
            'incluye_reportes' => true, 'incluye_inventario' => true, 'incluye_capacidad' => true, 'incluye_soporte_prioritario' => false,
            'visible' => true,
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

    public function test_crear_un_plan_le_pone_clave_orden_y_deja_el_limite_cero_como_ilimitado(): void
    {
        $this->gratis();
        $this->pro();
        $admin = $this->crearInterno();

        $plan = $this->gestor()->crear($this->datos(), $admin);

        $this->assertSame('crokis-pro-cadena', $plan->clave);
        $this->assertSame(2, $plan->orden);
        $this->assertFalse($plan->es_base);
        $this->assertSame(1, $plan->limite_talleres);
        $this->assertNull($plan->limite_usuarios);
        $this->assertNull($plan->limite_pedidos_mes);
        $this->assertSame(10, $plan->limite_maquinas);
        $this->assertSame(99_900, $plan->precio_mensual_centavos);
        $this->assertNotEmpty($plan->uuid);

        $registro = RegistroAuditoria::query()->where('evento', 'plan.creado')->sole();
        $this->assertSame('plan', $registro->categoria);
        $this->assertSame($admin->id, $registro->usuario_id);
    }

    public function test_dos_planes_con_el_mismo_nombre_o_la_misma_clave_no_chocan(): void
    {
        $this->gratis();
        $this->gestor()->crear($this->datos(['nombre' => 'Plan a la medida']), $this->crearInterno());

        $this->assertSame('Ya hay un plan con ese nombre.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['nombre' => 'Plan a la medida']), $this->crearInterno()),
            'nombre',
        ));

        // Mismo texto con otros signos: la clave se desambigua.
        $otro = $this->gestor()->crear($this->datos(['nombre' => 'Plan a la medida!']), $this->crearInterno());
        $this->assertSame('plan-a-la-medida-2', $otro->clave);
    }

    public function test_la_clave_de_un_plan_eliminado_no_se_reutiliza(): void
    {
        $admin = $this->crearInterno();
        $primero = $this->gestor()->crear($this->datos(['nombre' => 'Temporal']), $admin);
        $this->gestor()->eliminar($primero, $admin);

        $segundo = $this->gestor()->crear($this->datos(['nombre' => 'Temporal']), $admin);

        $this->assertSame('temporal', $primero->clave);
        $this->assertSame('temporal-2', $segundo->clave);
    }

    public function test_el_nombre_pide_mas_de_dos_letras(): void
    {
        foreach (['', '  ', 'ab'] as $nombre) {
            $this->assertNotSame('', $this->errorDe(fn () => $this->gestor()->crear($this->datos(['nombre' => $nombre]), $this->crearInterno()), 'nombre'));
        }

        $this->assertSame('El nombre necesita al menos 3 letras.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['nombre' => 'ab']), $this->crearInterno()),
            'nombre',
        ));
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_los_precios_son_enteros_en_centavos_sin_negativos_ni_excesos(): void
    {
        $admin = $this->crearInterno();

        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['precio_mensual_centavos' => -1]), $admin), 'precio_mensual_centavos');
        $this->errorDe(fn () => $this->gestor()->crear($this->datos(['precio_mensual_centavos' => 34.5]), $admin), 'precio_mensual_centavos');
        $this->assertSame('El precio es demasiado alto.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['precio_anual_centavos' => GestorDePlanes::PRECIO_MAXIMO_CENTAVOS + 1]), $admin),
            'precio_anual_centavos',
        ));
    }

    public function test_un_plan_sin_precio_mensual_es_gratuito_y_no_lleva_precio_anual(): void
    {
        $admin = $this->crearInterno();

        $this->assertSame('Un plan sin precio mensual es gratuito: dejá el anual en 0.', $this->errorDe(
            fn () => $this->gestor()->crear($this->datos(['precio_mensual_centavos' => 0, 'precio_anual_centavos' => 100]), $admin),
            'precio_anual_centavos',
        ));

        $gratuito = $this->gestor()->crear($this->datos(['nombre' => 'Cortesía', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0]), $admin);
        $this->assertTrue($gratuito->esGratis());
    }

    public function test_un_anual_mas_caro_que_doce_meses_se_permite(): void
    {
        // Solo se avisa en la pantalla: el servicio no lo impide.
        $plan = $this->gestor()->crear($this->datos(['precio_anual_centavos' => 99_900 * 12 + 1]), $this->crearInterno());

        $this->assertSame(99_900 * 12 + 1, $plan->precio_anual_centavos);
    }

    public function test_editar_un_plan_guarda_los_cambios_y_deja_antes_y_despues_en_la_bitacora(): void
    {
        $pro = $this->pro();
        $admin = $this->crearInterno();

        $this->gestor()->actualizar($pro, $this->datos([
            'nombre' => 'Crokis Pro · Taller', 'precio_mensual_centavos' => 39_900, 'precio_anual_centavos' => 399_000, 'limite_maquinas' => 0,
        ]), $admin);

        $pro->refresh();
        $this->assertSame(39_900, $pro->precio_mensual_centavos);
        $this->assertSame('pro', $pro->clave);
        $this->assertSame(1, $pro->limite_talleres);

        $registro = RegistroAuditoria::query()->where('evento', 'plan.actualizado')->sole();
        $this->assertSame(34_900, $registro->datos['antes']['precio_mensual_centavos']);
        $this->assertSame(39_900, $registro->datos['despues']['precio_mensual_centavos']);
    }

    public function test_editar_sin_cambiar_nada_no_deja_rastro(): void
    {
        $pro = $this->pro();

        $this->gestor()->actualizar($pro, $this->datos([
            'nombre' => $pro->nombre, 'descripcion' => $pro->descripcion, 'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000,
            'limite_maquinas' => 0, 'incluye_soporte_prioritario' => true,
        ]), $this->crearInterno());

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'plan.actualizado')->count());
    }

    public function test_un_cambio_de_precio_no_toca_el_monto_de_las_suscripciones_en_curso(): void
    {
        $pro = $this->pro();
        $suscripcion = $this->tallerCon('Mono Branding', $pro)->suscripcionVigente()->firstOrFail();

        $this->gestor()->actualizar($pro, $this->datos(['nombre' => $pro->nombre, 'precio_mensual_centavos' => 44_900, 'precio_anual_centavos' => 449_000]), $this->crearInterno());

        $this->assertSame(34_900, $suscripcion->refresh()->monto_centavos);
    }

    public function test_no_se_oculta_un_plan_visible_con_talleres_suscritos(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Mono Branding', $pro);
        $this->tallerCon('Bordados Xela', $pro);
        $admin = $this->crearInterno();

        $this->assertSame('No se puede ocultar: tiene 2 talleres suscritos.', $this->errorDe(fn () => $this->gestor()->ocultar($pro, $admin), 'visible'));
        $this->assertSame('No se puede ocultar: tiene 2 talleres suscritos.', $this->errorDe(
            fn () => $this->gestor()->actualizar($pro, $this->datos(['nombre' => $pro->nombre, 'visible' => false]), $admin),
            'visible',
        ));
        $this->assertTrue($pro->refresh()->visible);
    }

    public function test_los_talleres_cancelados_o_con_suscripcion_anterior_no_impiden_ocultar(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Gráficas Petén', $pro, EstadoSuscripcion::Cancelada);
        $anterior = $this->tallerCon('Mono Branding', $pro)->suscripcionVigente()->firstOrFail();
        $anterior->forceFill(['vigente' => false])->save();

        $this->gestor()->ocultar($pro, $this->crearInterno());

        $this->assertFalse($pro->refresh()->visible);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.ocultado')->count());
    }

    public function test_el_singular_cuando_hay_un_solo_taller(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Mono Branding', $pro);

        $this->assertSame('No se puede ocultar: tiene 1 taller suscrito.', $this->errorDe(fn () => $this->gestor()->ocultar($pro, $this->crearInterno()), 'visible'));
    }

    public function test_el_plan_base_no_se_oculta_ni_se_elimina_ni_lleva_precio(): void
    {
        $gratis = $this->gratis();
        $admin = $this->crearInterno();

        $this->assertSame('El plan base no se puede ocultar.', $this->errorDe(fn () => $this->gestor()->ocultar($gratis, $admin), 'visible'));
        $this->assertSame('El plan base no se puede eliminar.', $this->errorDe(fn () => $this->gestor()->eliminar($gratis, $admin), 'plan'));
        $this->assertSame('El plan base es gratuito: no se le puede poner precio.', $this->errorDe(
            fn () => $this->gestor()->actualizar($gratis, $this->datos(['nombre' => 'Gratis']), $admin),
            'precio_mensual_centavos',
        ));
        $this->assertNull(Plan::query()->find($gratis->id)->deleted_at);
    }

    public function test_publicar_un_plan_oculto_lo_deja_visible(): void
    {
        $multi = $this->multi();

        $this->gestor()->publicar($multi, $this->crearInterno());

        $this->assertTrue($multi->refresh()->visible);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.publicado')->count());
    }

    public function test_no_se_elimina_un_plan_con_suscripciones_aunque_sean_historial(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Mono Branding', $pro)->suscripcionVigente()->firstOrFail()->forceFill(['vigente' => false])->save();

        $this->assertStringContainsString('tiene suscripciones', $this->errorDe(fn () => $this->gestor()->eliminar($pro, $this->crearInterno()), 'plan'));
        $this->assertNull($pro->refresh()->deleted_at);
    }

    public function test_un_plan_sin_suscripciones_se_elimina_de_forma_logica_y_pausa_sus_cupones_huerfanos(): void
    {
        $this->gratis();
        $pro = $this->pro();
        $multi = $this->multi();
        $soloMulti = $this->cupon('SOLOMULTI', plan: $multi);
        $ambos = $this->cupon('AMBOSPLANES');
        $ambos->forceFill(['aplica_a_todos' => false])->save();
        $ambos->planes()->attach([$pro->id, $multi->id]);
        $todos = $this->cupon('PARATODOS');

        $this->gestor()->eliminar($multi, $this->crearInterno());

        $this->assertSoftDeleted('plataforma.planes', ['id' => $multi->id]);
        $this->assertFalse($soloMulti->refresh()->activo);
        $this->assertTrue($ambos->refresh()->activo);
        $this->assertTrue($todos->refresh()->activo);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.eliminado')->count());
    }

    public function test_cuenta_los_talleres_suscritos_sin_contar_cancelados(): void
    {
        $pro = $this->pro();
        $this->tallerCon('Mono Branding', $pro);
        $this->tallerCon('Uniformes del Sur', $pro, EstadoSuscripcion::Pendiente);
        $this->tallerCon('Gráficas Petén', $pro, EstadoSuscripcion::Cancelada);

        $this->assertSame(2, $this->gestor()->talleresSuscritos($pro));
    }
}
