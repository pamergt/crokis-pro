<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeInsumo;
use App\Livewire\Taller\Inventario;
use App\Models\Inventario\Insumo;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Services\Inventario\ConsultaDeInventario;
use App\Services\Inventario\PanoramaDeInventario;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La lista de inventario: estados, alertas, conteos de los chips, valor,
 * filtros y búsqueda.
 */
class InventarioListaTest extends TestCase
{
    use CreaInventario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTaller();

        $this->insumo(nombre: 'Playera blanca algodón talla M', existencia: 240, reorden: 100, atributos: ['categoria' => 'prendas', 'unidad' => 'unidades', 'costo_unitario_centavos' => 2_250, 'proveedor' => 'Textiles del Sur']);
        $this->insumo(nombre: 'Tinta blanca plastisol', existencia: 3, reorden: 20);
        $this->insumo(nombre: 'Gorra 5 paneles negra', existencia: 0, reorden: 40, atributos: ['categoria' => 'prendas', 'unidad' => 'unidades', 'costo_unitario_centavos' => 3_100, 'proveedor' => 'Gorras GT']);
        $this->insumo(nombre: 'Film DTF 60 cm', existencia: 1, reorden: 3, atributos: ['categoria' => 'films_transfers', 'unidad' => 'rollos', 'costo_unitario_centavos' => 72_000, 'avisar_reorden' => false, 'proveedor' => 'DTF Guate']);
        $this->insumo(nombre: 'Emulsión fotosensible', existencia: 8, reorden: 3, atributos: ['categoria' => 'consumibles', 'unidad' => 'litros', 'costo_unitario_centavos' => 16_500, 'proveedor' => null]);
    }

    private function lista(?ClaveRol $rol = ClaveRol::Dueno): Testable
    {
        $this->trabajarEn($this->taller, $this->miembro($rol));

        return Livewire::withoutLazyLoading()->test(Inventario::class);
    }

    private function panorama(Testable $lista): PanoramaDeInventario
    {
        return $lista->viewData('panorama');
    }

    /**
     * @return list<string>
     */
    private function nombres(Testable $lista): array
    {
        return array_map(static fn ($fila): string => $fila->insumo->nombre, $this->panorama($lista)->filas);
    }

    public function test_el_estado_sale_de_la_existencia_y_del_punto_de_reorden(): void
    {
        $this->assertSame(EstadoDeInsumo::Agotado, EstadoDeInsumo::de(0, 40));
        $this->assertSame(EstadoDeInsumo::Agotado, EstadoDeInsumo::de(0, 0));
        $this->assertSame(EstadoDeInsumo::Bajo, EstadoDeInsumo::de(20, 20), 'En el punto de reorden ya es bajo.');
        $this->assertSame(EstadoDeInsumo::Bajo, EstadoDeInsumo::de(0.5, 20));
        $this->assertSame(EstadoDeInsumo::Ok, EstadoDeInsumo::de(20.01, 20));
        $this->assertSame(EstadoDeInsumo::Ok, EstadoDeInsumo::de(1, 0));
    }

    public function test_cuenta_los_insumos_por_estado_y_suma_lo_que_valen(): void
    {
        $panorama = $this->panorama($this->lista());

        $this->assertSame(['todos' => 5, 'ok' => 2, 'bajo' => 2, 'agotado' => 1], $panorama->conteos);
        $this->assertSame(5, $panorama->insumos);
        // 240 × Q22.50 + 3 × Q385 + 0 + 1 × Q720 + 8 × Q165 = Q 5,400 + 1,155 + 720 + 1,320
        $this->assertSame(859_500, $panorama->valorCentavos);
        $this->assertSame(['insumos' => 5, 'valorCentavos' => 859_500], app(ConsultaDeInventario::class)->totales());
    }

    public function test_la_lista_va_por_categoria_y_nombre_con_el_valor_de_cada_fila(): void
    {
        $lista = $this->lista();

        $this->assertSame(
            ['Gorra 5 paneles negra', 'Playera blanca algodón talla M', 'Tinta blanca plastisol', 'Film DTF 60 cm', 'Emulsión fotosensible'],
            $this->nombres($lista),
        );

        $lista->assertSee('Q 5,400.00')
            ->assertSee('240 unidades')
            ->assertSee('reorden 100')
            ->assertSee('Prendas · Textiles del Sur')
            ->assertSee('Consumibles')
            ->assertSee('Agotado')
            ->assertSee('OK');
    }

    public function test_el_bloque_de_alertas_trae_los_bajos_y_agotados_con_el_aviso_encendido_el_mas_escaso_primero(): void
    {
        $lista = $this->lista();
        $alertas = array_map(static fn ($fila): string => $fila->insumo->nombre, $this->panorama($lista)->alertas);

        // El film está bajo, pero sin aviso: cuenta en los chips y no en las alertas.
        $this->assertSame(['Gorra 5 paneles negra', 'Tinta blanca plastisol'], $alertas);
        $this->assertSame('1 insumo bajo y 1 agotado', $this->panorama($lista)->tituloDeAlertas());

        $lista->assertSee('1 insumo bajo y 1 agotado')
            ->assertSee('Te faltan 40 unidades para volver al punto de reorden.')
            ->assertSee('Te faltan 17 galones para llegar al reorden.')
            ->assertSee('Ver solo los bajos');
    }

    public function test_los_titulos_de_alertas_siguen_los_textos_del_diseno(): void
    {
        Insumo::query()->update(['avisar_reorden' => true]);
        $poner = fn (string $nombre, float $existencia) => Insumo::query()->where('nombre', $nombre)->update(['existencia' => $existencia]);

        // Tinta y film bajos, gorra agotada.
        $this->assertSame('2 insumos bajos y 1 agotado', $this->panorama($this->lista())->tituloDeAlertas());

        $poner('Gorra 5 paneles negra', 10);
        $this->assertSame('3 insumos por debajo del punto de reorden', $this->panorama($this->lista())->tituloDeAlertas());

        $poner('Film DTF 60 cm', 0);
        $poner('Tinta blanca plastisol', 0);
        $this->assertSame('1 insumo bajo y 2 agotados', $this->panorama($this->lista())->tituloDeAlertas());

        $poner('Gorra 5 paneles negra', 50);
        $this->assertSame('2 insumos agotados', $this->panorama($this->lista())->tituloDeAlertas());

        $poner('Tinta blanca plastisol', 50);
        $this->assertSame('1 insumo agotado', $this->panorama($this->lista())->tituloDeAlertas());

        $poner('Film DTF 60 cm', 2);
        $this->assertSame('1 insumo por debajo del punto de reorden', $this->panorama($this->lista())->tituloDeAlertas());
    }

    public function test_sin_alertas_no_se_dibuja_el_bloque(): void
    {
        Insumo::query()->update(['existencia' => 500]);

        $this->lista()
            ->assertDontSee('Con esto no terminás los pedidos de esta semana')
            ->assertDontSee('Ver solo los bajos');
    }

    public function test_el_atajo_de_alertas_filtra_los_agotados_si_no_hay_bajos(): void
    {
        Insumo::query()->where('nombre', 'Tinta blanca plastisol')->update(['existencia' => 50]);

        $lista = $this->lista();

        $this->assertSame(EstadoDeInsumo::Agotado, $this->panorama($lista)->estadoDelAtajo());
        $lista->assertSee('Ver solo los agotados')->assertDontSee('Ver solo los bajos');
    }

    public function test_filtra_por_estado_categoria_y_texto_sin_distinguir_tildes_ni_mayusculas(): void
    {
        $lista = $this->lista();

        $this->assertSame(['Tinta blanca plastisol', 'Film DTF 60 cm'], $this->nombres($lista->call('filtrarPorEstado', 'bajo')));
        $this->assertSame(['Gorra 5 paneles negra'], $this->nombres($lista->call('filtrarPorEstado', 'agotado')));
        $this->assertSame(5, count($this->nombres($lista->call('filtrarPorEstado', 'todos'))));

        $this->assertSame(['Gorra 5 paneles negra', 'Playera blanca algodón talla M'], $this->nombres($lista->set('categoria', 'prendas')));
        $this->assertSame(['Playera blanca algodón talla M'], $this->nombres($lista->set('busqueda', 'ALGODON')));
        $this->assertSame(['Gorra 5 paneles negra'], $this->nombres($lista->set('busqueda', 'gorras gt')), 'Busca también en el proveedor.');

        $lista->set('categoria', 'todas');
        $this->assertSame(['Emulsión fotosensible'], $this->nombres($lista->set('busqueda', 'emulsion')));
        $this->assertSame(['Emulsión fotosensible'], $this->nombres($lista->set('busqueda', 'consumibles')), 'Busca también en la categoría.');
    }

    public function test_los_conteos_de_los_chips_no_cambian_con_los_filtros(): void
    {
        $lista = $this->lista()->set('categoria', 'tintas')->set('busqueda', 'tinta');

        $this->assertSame(['todos' => 5, 'ok' => 2, 'bajo' => 2, 'agotado' => 1], $this->panorama($lista)->conteos);
    }

    public function test_ver_solo_los_bajos_limpia_la_busqueda_y_la_categoria(): void
    {
        $lista = $this->lista()->set('busqueda', 'playera')->set('categoria', 'prendas')
            ->call('verSoloAlertas', 'bajo')
            ->assertSet('estado', 'bajo')
            ->assertSet('busqueda', '')
            ->assertSet('categoria', 'todas');

        $this->assertSame(['Tinta blanca plastisol', 'Film DTF 60 cm'], $this->nombres($lista));
    }

    public function test_sin_resultados_dice_que_ningun_insumo_coincide(): void
    {
        $this->lista()->set('busqueda', 'no existe')
            ->assertSee('Ningún insumo coincide')
            ->assertSee('Probá con otra categoría o borrá lo que escribiste en el buscador.');
    }

    public function test_lo_desconocido_en_la_url_cuenta_como_todos(): void
    {
        $lista = $this->lista()->set('estado', 'roto')->set('categoria', 'inexistente');

        $this->assertSame(5, count($this->nombres($lista)));
        $lista->assertSet('estado', 'todos')->assertSet('categoria', 'todas');
    }

    public function test_sin_insumos_dibuja_el_estado_vacio(): void
    {
        Insumo::query()->forceDelete();

        $this->lista()
            ->assertSee('Todavía no llevás inventario')
            ->assertSee('Agregá tu primer insumo')
            ->assertDontSee('Buscá un insumo');
    }

    public function test_el_estado_vacio_no_ofrece_agregar_a_quien_no_gestiona(): void
    {
        Rol::porClave(ClaveRol::Operario)->sincronizarPermisos(Permiso::query()->whereIn('clave', ['inventario.ver'])->pluck('id')->all());
        Insumo::query()->forceDelete();

        $this->lista(ClaveRol::Operario)
            ->assertSee('Todavía no llevás inventario')
            ->assertDontSee('Agregá tu primer insumo');
    }

    public function test_los_insumos_eliminados_no_aparecen(): void
    {
        Insumo::query()->where('nombre', 'Gorra 5 paneles negra')->first()->delete();

        $panorama = $this->panorama($this->lista());

        $this->assertSame(4, $panorama->insumos);
        $this->assertNotContains('Gorra 5 paneles negra', array_map(static fn ($fila): string => $fila->insumo->nombre, $panorama->filas));
    }

    public function test_el_aviso_de_la_pantalla_anterior_se_muestra_una_sola_vez(): void
    {
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Dueno));
        session()->put('inventario.aviso', 'Agregaste «Hilo» a tu inventario.');

        Livewire::withoutLazyLoading()->test(Inventario::class)->assertSee('Agregaste «Hilo» a tu inventario.');

        $this->assertNull(session('inventario.aviso'));
    }

    public function test_lee_todo_el_inventario_con_una_sola_consulta_a_los_insumos(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->insumo(nombre: "Insumo {$i}", existencia: $i, reorden: 10);
        }

        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Dueno));
        DB::enableQueryLog();
        app(ConsultaDeInventario::class)->panorama();
        $consultas = array_filter(DB::getQueryLog(), static fn (array $consulta): bool => str_contains($consulta['query'], 'inventario"."insumos'));
        DB::disableQueryLog();

        $this->assertCount(1, $consultas);
    }

    public function test_el_porcentaje_de_la_barra_va_contra_el_doble_del_punto_de_reorden(): void
    {
        $filas = collect($this->panorama($this->lista())->filas)->keyBy(fn ($fila): string => $fila->insumo->nombre);

        $this->assertSame(100, $filas['Playera blanca algodón talla M']->porcentaje(), 'Pasó el doble del reorden.');
        $this->assertSame(8, $filas['Tinta blanca plastisol']->porcentaje(), '3 de 40.');
        $this->assertSame(3, $filas['Gorra 5 paneles negra']->porcentaje(), 'Nunca menos de 3 %.');
    }
}
