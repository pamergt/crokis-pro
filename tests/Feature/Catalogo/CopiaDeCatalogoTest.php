<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Seguridad\Rol;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\PrecioCliente;
use App\Services\Acceso\GestorSesiones;
use App\Services\Catalogo\CopiaDeCatalogo;
use App\Services\Catalogo\CopiaDeCatalogoNoDisponible;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * «Copiar de otra sucursal» (el servicio): qué copia, qué respeta, que no se
 * puede repetir ni dejar a medias y que nunca cruza datos entre talleres.
 */
class CopiaDeCatalogoTest extends TestCase
{
    use PreparaCopiaDeCatalogo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararSucursales();
    }

    private function copia(): CopiaDeCatalogo
    {
        return app(CopiaDeCatalogo::class);
    }

    private function enElDestino(): void
    {
        $this->trabajarEn($this->destino, $this->persona);
    }

    // --- Qué copia ---------------------------------------------------------

    public function test_copia_las_categorias_con_su_tecnica_y_sus_caracteristicas(): void
    {
        $this->enElDestino();

        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->assertSame([
            ['nombre' => 'Serigrafía', 'tecnica' => 'serigrafia', 'orden' => 1, 'caracteristicas' => ['tintas', 'ubicacion']],
            ['nombre' => 'Bordado', 'tecnica' => 'bordado', 'orden' => 2, 'caracteristicas' => ['hilos', 'posicion', 'acabado']],
            ['nombre' => 'Sublimación', 'tecnica' => 'sublimacion', 'orden' => 3, 'caracteristicas' => ['area', 'color_base']],
        ], $this->categorias($this->destino));
    }

    public function test_copia_los_servicios_con_todos_sus_campos_y_sus_escalas(): void
    {
        $this->enElDestino();

        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $copiados = $this->servicios($this->destino);

        $this->assertSame($this->servicios($this->origen), $copiados, 'cada campo, valor y escala llegan igual que en el origen');
        $this->assertSame(['Playera serigrafía 1 color', 'Bolsa de manta', 'Gorra bordada'], array_column($copiados, 'nombre'));

        // Un par de campos a la vista, para que la prueba se lea sola.
        $this->assertSame([[1, 49, 4_500, 0], [50, 99, 3_800, 1], [100, null, 3_200, 2]], $copiados[0]['escalas']);
        $this->assertEquals(['hilos' => 'Hasta 12 hilos', 'posicion' => 'Frente', 'acabado' => 'Mate'], $copiados[2]['valores_caracteristicas']);
        $this->assertFalse($copiados[1]['activo']);
        $this->assertFalse($copiados[1]['requiere_mockup']);
    }

    public function test_lo_copiado_es_del_destino_y_tiene_su_propio_uuid_e_id(): void
    {
        $this->enElDestino();

        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->enPlataforma(function (): void {
            foreach ([Categoria::class, Servicio::class] as $modelo) {
                $delOrigen = $modelo::query()->where('taller_id', $this->origen->id)->get();
                $delDestino = $modelo::query()->where('taller_id', $this->destino->id)->get();

                $this->assertCount($delOrigen->count(), $delDestino);
                $this->assertEmpty($delOrigen->pluck('uuid')->intersect($delDestino->pluck('uuid')));
                $this->assertEmpty($delOrigen->pluck('id')->intersect($delDestino->pluck('id')));
            }

            $this->assertSame(0, DB::table('catalogo.escalas_precio')->where('taller_id', $this->destino->id)->whereIn('servicio_id', Servicio::query()->where('taller_id', $this->origen->id)->pluck('id'))->count(), 'las escalas del destino cuelgan de servicios del destino');
            $this->assertSame(0, DB::table('catalogo.categoria_caracteristica')->where('taller_id', $this->destino->id)->whereIn('categoria_id', Categoria::query()->where('taller_id', $this->origen->id)->pluck('id'))->count());
        });
    }

    public function test_no_copia_los_precios_especiales_por_cliente_ni_nada_operativo(): void
    {
        $this->enPlataforma(function (): void {
            $cliente = Cliente::query()->create(['taller_id' => $this->origen->id, 'nombre' => 'Colegio Belén', 'telefono' => '5548 2210']);
            PrecioCliente::query()->create([
                'taller_id' => $this->origen->id,
                'cliente_id' => $cliente->id,
                'servicio_id' => Servicio::query()->where('taller_id', $this->origen->id)->where('nombre', 'Gorra bordada')->value('id'),
                'precio_centavos' => 3_000,
            ]);
        });

        $this->enElDestino();
        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->enPlataforma(function (): void {
            $this->assertSame(0, PrecioCliente::query()->where('taller_id', $this->destino->id)->count());
            $this->assertSame(0, Cliente::query()->where('taller_id', $this->destino->id)->count());
            $this->assertSame(1, PrecioCliente::query()->where('taller_id', $this->origen->id)->count(), 'el origen conserva el suyo');
        });
    }

    public function test_el_origen_no_se_modifica(): void
    {
        $antes = [$this->servicios($this->origen), $this->categorias($this->origen), $this->conteos($this->origen)];
        $actualizadoAntes = $this->enPlataforma(fn () => Servicio::query()->where('taller_id', $this->origen->id)->orderBy('id')->pluck('updated_at')->map->toIso8601String()->all());
        $registrosAntes = $this->enPlataforma(fn () => RegistroAuditoria::query()->where('taller_id', $this->origen->id)->count());

        $this->enElDestino();
        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->assertSame($antes, [$this->servicios($this->origen), $this->categorias($this->origen), $this->conteos($this->origen)]);
        $this->assertSame($actualizadoAntes, $this->enPlataforma(fn () => Servicio::query()->where('taller_id', $this->origen->id)->orderBy('id')->pluck('updated_at')->map->toIso8601String()->all()));
        $this->assertSame($registrosAntes, $this->enPlataforma(fn () => RegistroAuditoria::query()->where('taller_id', $this->origen->id)->count()), 'nada queda anotado en la bitácora del origen');
    }

    public function test_un_tercer_taller_no_se_toca_y_el_ambito_vuelve_al_destino(): void
    {
        $tercero = $this->crearTaller();
        $this->crearServicio($this->crearCategoria($tercero, 'Serigrafía'), 'Servicio del tercero');
        $antes = $this->servicios($tercero);

        $this->enElDestino();
        $this->copia()->vistaPrevia($this->persona, $this->origen->uuid);
        $this->assertSame($this->destino->id, $this->contexto()->tallerId(), 'después de leer, el ámbito vuelve al destino');

        $this->copia()->copiar($this->persona, $this->origen->uuid);
        $this->assertSame($this->destino->id, $this->contexto()->tallerId());

        $this->assertSame($antes, $this->servicios($tercero));
        $this->assertSame(0, Servicio::query()->where('nombre', 'Servicio del tercero')->count(), 'el destino no ve filas ajenas');
    }

    // --- Vista previa ------------------------------------------------------

    public function test_la_vista_previa_dice_exactamente_lo_que_hace_la_copia(): void
    {
        $this->enElDestino();

        $previa = $this->copia()->vistaPrevia($this->persona, $this->origen->uuid);

        $this->assertSame('Visión Digital · Centro', $previa->origen);
        $this->assertSame(3, $previa->categorias);
        $this->assertSame(3, $previa->servicios);
        $this->assertSame(3, $previa->categoriasNuevas);
        $this->assertSame(3, $previa->serviciosNuevos);
        $this->assertSame(0, $previa->serviciosSaltados);
        $this->assertSame('3 servicios en 3 categorías', $previa->titular());
        $this->assertSame([], $this->servicios($this->destino), 'la vista previa no escribe nada');

        $this->assertEquals($previa, $this->copia()->copiar($this->persona, $this->origen->uuid));
    }

    public function test_lo_que_ya_existe_por_nombre_se_salta_y_la_vista_previa_lo_cuenta(): void
    {
        // En el destino ya están «serigrafia» (sin tilde ni mayúscula) y una de sus playeras, con otro precio.
        $existente = $this->crearCategoria($this->destino, 'serigrafia');
        $this->crearServicio($existente, 'PLAYERA SERIGRAFÍA 1 COLOR', ['dias_produccion' => 9, 'cantidad_minima' => 99], [[1, null, 1_111]]);
        $antes = $this->servicios($this->destino);

        $this->enElDestino();
        $previa = $this->copia()->vistaPrevia($this->persona, $this->origen->uuid);

        $this->assertSame(3, $previa->servicios);
        $this->assertSame(2, $previa->serviciosNuevos);
        $this->assertSame(1, $previa->serviciosSaltados);
        $this->assertSame(2, $previa->categoriasNuevas);
        $this->assertSame(1, $previa->categoriasSaltadas());
        $this->assertSame(['1 servicio ya existe aquí por nombre y se salta.', '1 categoría ya existe aquí y no se toca.'], $previa->saltos());

        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $despues = $this->servicios($this->destino);
        $this->assertSame($antes[0], $despues[0], 'el servicio que ya existía no se pisa');
        $this->assertSame(['PLAYERA SERIGRAFÍA 1 COLOR', 'Bolsa de manta', 'Gorra bordada'], array_column($despues, 'nombre'));
        $this->assertSame('serigrafia', $this->categorias($this->destino)[0]['nombre'], 'la categoría existente conserva su nombre');
        $this->assertCount(3, $this->categorias($this->destino), 'la categoría que ya existía no se duplica');
        $this->assertSame(['serigrafia', 'serigrafia', 'Bordado'], array_column($despues, 'categoria'), 'la bolsa de manta entra a la categoría que ya existía');
    }

    public function test_el_servicio_se_compara_dentro_de_su_categoria(): void
    {
        // «Gorra bordada» existe en OTRA categoría del destino: en Bordado sigue faltando.
        $otra = $this->crearCategoria($this->destino, 'Gorras', 'bordado');
        $this->crearServicio($otra, 'Gorra bordada');

        $this->enElDestino();
        $resumen = $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->assertSame(3, $resumen->serviciosNuevos);
        $this->assertSame(['Gorras', 'Bordado'], array_column(array_filter($this->servicios($this->destino), fn (array $s): bool => $s['nombre'] === 'Gorra bordada'), 'categoria'));
    }

    public function test_en_una_categoria_que_ya_existe_solo_se_guardan_valores_de_sus_caracteristicas(): void
    {
        // La Serigrafía del destino pide «medida» y «acabado»: los valores de tintas y ubicación no tienen dónde mostrarse.
        $existente = $this->crearCategoria($this->destino, 'Serigrafía', 'otra');
        $this->enPlataforma(function () use ($existente): void {
            $existente->caracteristicas()->detach();
            foreach (['medida', 'acabado'] as $orden => $clave) {
                $existente->caracteristicas()->attach(Caracteristica::query()->where('clave', $clave)->value('id'), ['orden' => $orden + 1, 'taller_id' => $this->destino->id]);
            }
        });

        $this->enElDestino();
        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $playera = collect($this->servicios($this->destino))->firstWhere('nombre', 'Playera serigrafía 1 color');
        $this->assertSame([], $playera['valores_caracteristicas']);
        $this->assertSame(['medida', 'acabado'], $this->categorias($this->destino)[0]['caracteristicas'], 'la categoría existente no cambia');
    }

    public function test_dos_del_origen_con_el_mismo_nombre_se_copian_una_sola_vez(): void
    {
        $serigrafia = $this->enPlataforma(fn () => Categoria::query()->where('taller_id', $this->origen->id)->where('nombre', 'Serigrafía')->firstOrFail());
        $this->crearServicio($serigrafia, 'playera serigrafia 1 color', [], [[1, null, 100]]);
        $this->crearCategoria($this->origen, 'serigrafia');

        $this->enElDestino();
        $previa = $this->copia()->vistaPrevia($this->persona, $this->origen->uuid);
        $resumen = $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->assertEquals($previa, $resumen);
        $this->assertSame(1, $resumen->serviciosSaltados);
        $this->assertSame(3, $resumen->categoriasNuevas, 'Serigrafía y serigrafia son la misma categoría');
        $this->assertSame(['Serigrafía', 'Bordado', 'Sublimación'], array_column($this->categorias($this->destino), 'nombre'));
    }

    // --- Idempotencia, transacción y bitácora -------------------------------

    public function test_correr_la_copia_dos_veces_no_cambia_nada_la_segunda(): void
    {
        $this->enElDestino();

        $primera = $this->copia()->copiar($this->persona, $this->origen->uuid);
        $despues = [$this->servicios($this->destino), $this->categorias($this->destino), $this->conteos($this->destino)];
        $registros = $this->enPlataforma(fn () => RegistroAuditoria::query()->where('evento', 'catalogo.copiado')->count());

        $segunda = $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->assertFalse($primera->nadaQueCopiar());
        $this->assertTrue($segunda->nadaQueCopiar());
        $this->assertSame(3, $segunda->serviciosSaltados);
        $this->assertSame(3, $segunda->categoriasSaltadas());
        $this->assertSame($despues, [$this->servicios($this->destino), $this->categorias($this->destino), $this->conteos($this->destino)]);
        $this->assertSame($registros, $this->enPlataforma(fn () => RegistroAuditoria::query()->where('evento', 'catalogo.copiado')->count()), 'una copia que no cambia nada no se anota');
        $this->assertSame('No copiaste nada: lo de Visión Digital · Centro ya estaba aquí.', $segunda->aviso());
    }

    public function test_si_algo_falla_a_la_mitad_no_queda_nada(): void
    {
        // El precio 666 hace fallar la inserción de la última escala: para entonces ya se escribieron dos categorías y sus servicios.
        $this->enPlataforma(function (): void {
            $gorra = Servicio::query()->where('taller_id', $this->origen->id)->where('nombre', 'Gorra bordada')->firstOrFail();
            $gorra->escalas()->update(['precio_centavos' => 666]);

            DB::unprepared(<<<'SQL'
                CREATE FUNCTION catalogo.prueba_fallar() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF NEW.precio_centavos = 666 THEN RAISE EXCEPTION 'falla de prueba'; END IF;
                    RETURN NEW;
                END $$;
                SQL);
            DB::unprepared('CREATE TRIGGER prueba_fallar BEFORE INSERT ON catalogo.escalas_precio FOR EACH ROW EXECUTE FUNCTION catalogo.prueba_fallar()');
        });

        $this->enElDestino();
        $antes = $this->conteos($this->destino);

        try {
            $this->copia()->copiar($this->persona, $this->origen->uuid);
            $this->fail('La copia debió fallar.');
        } catch (QueryException $excepcion) {
            $this->assertStringContainsString('falla de prueba', $excepcion->getMessage());
        }

        $this->assertSame($antes, $this->conteos($this->destino));
        $this->assertSame(['categorias' => 0, 'servicios' => 0, 'escalas' => 0, 'caracteristicas' => 0], $this->conteos($this->destino));
        $this->assertSame(0, $this->enPlataforma(fn () => RegistroAuditoria::query()->where('evento', 'catalogo.copiado')->count()));
        $this->assertSame($this->destino->id, $this->contexto()->tallerId());
    }

    public function test_la_copia_queda_en_la_bitacora_del_destino(): void
    {
        $this->crearServicio($this->crearCategoria($this->destino, 'Serigrafía'), 'Bolsa de manta');

        $this->enElDestino();
        $this->copia()->copiar($this->persona, $this->origen->uuid);

        $registro = $this->enPlataforma(fn () => RegistroAuditoria::query()->where('evento', 'catalogo.copiado')->sole());

        $this->assertSame($this->destino->id, $registro->taller_id);
        $this->assertSame($this->persona->id, $registro->usuario_id);
        $this->assertSame('taller', $registro->categoria);
        $this->assertSame('Copió el catálogo de «Visión Digital · Centro»', $registro->descripcion);
        $this->assertSame('Creó 2 servicios y 2 categorías nuevas. Saltó 1 servicio que ya existía.', $registro->detalle);
        $this->assertEquals([
            'origen' => ['uuid' => $this->origen->uuid, 'nombre' => 'Visión Digital · Centro'],
            'categorias_creadas' => 2,
            'servicios_creados' => 2,
            'categorias_saltadas' => 1,
            'servicios_saltados' => 1,
        ], $registro->datos);
    }

    // --- Quién puede leer qué -----------------------------------------------

    public function test_una_sucursal_que_no_es_de_la_persona_no_se_puede_leer(): void
    {
        $ajeno = $this->crearTaller();
        $this->crearServicio($this->crearCategoria($ajeno, 'Serigrafía'), 'Secreto del ajeno');

        $this->enElDestino();

        foreach ([$ajeno->uuid, 'no-es-un-uuid', '', (string) $this->origen->id, $this->destino->uuid] as $origen) {
            try {
                $this->copia()->copiar($this->persona, $origen);
                $this->fail("Debió rechazar el origen «{$origen}».");
            } catch (CopiaDeCatalogoNoDisponible) {
                $this->assertSame([], $this->servicios($this->destino));
            }
        }

        $this->assertSame([['uuid' => $this->origen->uuid, 'nombre' => 'Visión Digital · Centro']], $this->copia()->origenes($this->persona));
    }

    public function test_hace_falta_catalogo_ver_en_la_sucursal_de_origen(): void
    {
        $operaria = $this->persona;
        $this->enPlataforma(fn () => $this->origen->membresias()->where('usuario_id', $operaria->id)->update(['rol_id' => Rol::porClave(ClaveRol::Operario)->id]));

        $this->enElDestino();

        $this->assertSame([], $this->copia()->origenes($this->persona), 'el rol es por sucursal: dueña aquí no la habilita allá');
        $this->expectException(CopiaDeCatalogoNoDisponible::class);
        $this->copia()->copiar($this->persona, $this->origen->uuid);
    }

    public function test_una_membresia_desactivada_o_pendiente_no_cuenta(): void
    {
        foreach ([EstadoMembresia::Desactivado, EstadoMembresia::Pendiente] as $estado) {
            $this->enPlataforma(fn () => $this->origen->membresias()->where('usuario_id', $this->persona->id)->update(['estado' => $estado]));
            $this->enElDestino();

            $this->assertSame([], $this->copia()->origenes($this->persona), "membresía {$estado->value}");
        }
    }

    public function test_una_sucursal_suspendida_o_eliminada_no_se_ofrece_ni_se_lee(): void
    {
        $this->enPlataforma(fn () => $this->origen->forceFill(['estado' => 'suspendido'])->save());
        $this->enElDestino();

        $this->assertSame([], $this->copia()->origenes($this->persona));
        $this->assertThrows(fn () => $this->copia()->vistaPrevia($this->persona, $this->origen->uuid), CopiaDeCatalogoNoDisponible::class);

        $this->enPlataforma(function (): void {
            $this->origen->forceFill(['estado' => 'activo'])->save();
            $this->origen->delete();
        });
        $this->enElDestino();

        $this->assertSame([], $this->copia()->origenes($this->persona));
        $this->assertThrows(fn () => $this->copia()->copiar($this->persona, $this->origen->uuid), CopiaDeCatalogoNoDisponible::class);
        $this->assertSame([], $this->servicios($this->destino));
    }

    public function test_el_soporte_de_crokis_dentro_del_taller_no_copia_entre_las_sucursales_de_la_persona(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        app(GestorSesiones::class)->emitirImpersonacion($this->persona, $soporte, $this->destino->id, 'Ayudar con el catálogo', request(), 60);

        $this->enElDestino();

        $this->assertSame([], $this->copia()->origenes($this->persona));
        $this->assertThrows(fn () => $this->copia()->copiar($this->persona, $this->origen->uuid), CopiaDeCatalogoNoDisponible::class);
        $this->assertSame([], $this->servicios($this->destino));
    }

    public function test_un_origen_sin_catalogo_no_tiene_nada_que_copiar(): void
    {
        $vacio = $this->crearTaller(['nombre' => 'Visión Digital · Mixco']);
        $this->crearMiembro($vacio, ClaveRol::Ventas, usuario: $this->persona);

        $this->enElDestino();
        $previa = $this->copia()->vistaPrevia($this->persona, $vacio->uuid);
        $resumen = $this->copia()->copiar($this->persona, $vacio->uuid);

        $this->assertTrue($previa->estaVacio());
        $this->assertTrue($resumen->nadaQueCopiar());
        $this->assertSame([], $this->categorias($this->destino));
    }

    public function test_un_origen_con_categorias_pero_sin_servicios_copia_las_categorias(): void
    {
        $soloCategorias = $this->crearTaller(['nombre' => 'Visión Digital · Mixco']);
        $this->crearMiembro($soloCategorias, ClaveRol::Ventas, usuario: $this->persona);
        $this->crearCategoria($soloCategorias, 'Vinil', 'vinil');

        $this->enElDestino();
        $resumen = $this->copia()->copiar($this->persona, $soloCategorias->uuid);

        $this->assertSame('1 categoría sin servicios', $resumen->titular());
        $this->assertSame('Copiaste 1 categoría de Visión Digital · Mixco.', $resumen->aviso());
        $this->assertSame([['nombre' => 'Vinil', 'tecnica' => 'vinil', 'orden' => 1, 'caracteristicas' => ['vinil', 'nombres']]], $this->categorias($this->destino));
    }

    public function test_sin_una_sucursal_de_destino_en_el_ambito_no_se_puede_copiar(): void
    {
        $this->expectException(LogicException::class);

        $this->copia()->origenes($this->persona);
    }

    public function test_el_aviso_de_exito_lleva_el_nombre_de_la_sucursal(): void
    {
        $this->enElDestino();

        $resumen = $this->copia()->copiar($this->persona, $this->origen->uuid);

        $this->assertSame('Copiaste 3 servicios de Visión Digital · Centro. Se crearon 3 categorías nuevas.', $resumen->aviso());
    }
}
