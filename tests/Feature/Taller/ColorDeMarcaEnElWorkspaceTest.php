<?php

namespace Tests\Feature\Taller;

use App\Enums\CategoriaDeGasto;
use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Support\Marca\PaletaDeMarca;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * El color de marca del taller pinta su workspace (y solo su workspace).
 */
class ColorDeMarcaEnElWorkspaceTest extends TestCase
{
    private const BLOQUE_MAGENTA = '<style>:root{--color-primario:#e3007e;--color-primario-fuerte:#b80066;';

    /**
     * @return array<string, array{string}>
     */
    public static function pantallasDelWorkspace(): array
    {
        return [
            'inicio' => ['taller.inicio'],
            'pedidos' => ['taller.pedidos'],
            'producción' => ['taller.produccion'],
            'configuración' => ['taller.configuracion'],
        ];
    }

    #[DataProvider('pantallasDelWorkspace')]
    public function test_el_workspace_emite_la_paleta_del_color_de_marca_del_taller(string $ruta): void
    {
        $taller = $this->crearTaller(['color_marca' => '#E3007E']);

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route($ruta))
            ->assertOk()
            ->assertSee(self::BLOQUE_MAGENTA, false);
    }

    public function test_el_bloque_es_exactamente_la_paleta_derivada(): void
    {
        $taller = $this->crearTaller(['color_marca' => '#e3007e']);

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route('taller.inicio'))
            ->assertOk()
            ->assertSee('<style>'.PaletaDeMarca::desde('#E3007E')->css().'</style>', false);
    }

    #[DataProvider('pantallasDelWorkspace')]
    public function test_sin_color_de_marca_no_se_emite_nada_y_queda_el_acento_de_crokis(string $ruta): void
    {
        $taller = $this->crearTaller();

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route($ruta))
            ->assertOk()
            ->assertDontSee('--color-primario:', false)
            ->assertDontSee(':root{', false);
    }

    public function test_cada_taller_ve_su_color_y_no_el_de_otro(): void
    {
        $magenta = $this->crearTaller(['color_marca' => '#E3007E']);
        $verde = $this->crearTaller(['color_marca' => '#0B6E4F']);
        $sinColor = $this->crearTaller();

        $this->entrarComo($this->duenoDe($verde), $verde)
            ->get(route('taller.inicio'))
            ->assertOk()
            ->assertSee('--color-primario:#0b6e4f;', false)
            ->assertDontSee('#e3007e', false);

        $this->entrarComo($this->duenoDe($sinColor), $sinColor)
            ->get(route('taller.inicio'))
            ->assertOk()
            ->assertDontSee('--color-primario:', false);

        $this->entrarComo($this->duenoDe($magenta), $magenta)
            ->get(route('taller.inicio'))
            ->assertOk()
            ->assertSee(self::BLOQUE_MAGENTA, false)
            ->assertDontSee('#0b6e4f', false);
    }

    public function test_una_persona_con_dos_talleres_ve_el_color_del_que_tiene_activo(): void
    {
        $magenta = $this->crearTaller(['color_marca' => '#E3007E']);
        $sinColor = $this->crearTaller();
        $persona = $this->crearMiembro($magenta, ClaveRol::Gerente);
        $this->crearMiembro($sinColor, ClaveRol::Gerente, usuario: $persona);

        $this->entrarComo($persona, $magenta)->get(route('taller.inicio'))->assertOk()->assertSee(self::BLOQUE_MAGENTA, false);
        $this->entrarComo($persona, $sinColor)->get(route('taller.inicio'))->assertOk()->assertDontSee('--color-primario:', false);
    }

    public function test_un_color_guardado_que_no_sirve_no_rompe_la_pantalla(): void
    {
        $taller = $this->crearTaller();
        // La base lo impide; así se comprueba que, si llegara algo raro, el workspace sigue en pie con el acento de Crokis.
        $taller->color_marca = 'rojo';

        $this->assertNull($taller->paletaDeMarca());

        $taller->color_marca = null;
        $this->assertNull($taller->paletaDeMarca());

        $taller->color_marca = '#E3007E';
        $this->assertSame(PaletaDeMarca::desde('#E3007E')->css(), $taller->paletaDeMarca()?->css());
    }

    public function test_el_panel_admin_no_se_pinta_con_el_color_de_un_taller(): void
    {
        $this->crearTaller(['color_marca' => '#E3007E']);

        $this->actingAs($this->crearInterno());
        $this->get(route('admin.inicio'))
            ->assertOk()
            ->assertDontSee('--color-primario:', false);
    }

    public function test_el_acceso_no_se_pinta_con_el_color_de_un_taller(): void
    {
        $this->crearTaller(['color_marca' => '#E3007E']);

        $this->get(route('acceso.ingresar'))
            ->assertOk()
            ->assertDontSee('--color-primario:', false);
    }

    public function test_el_acento_de_las_pildoras_sigue_la_marca_y_los_colores_semanticos_no(): void
    {
        $acento = [
            EstadoPedido::EnProduccion->colores(),
            EstadoPedido::ListoParaEntregar->colores(),
            FaseDeEnvio::Empacado->colores(),
            ModoDeEnvio::Mensajero->colores(),
            CategoriaDeGasto::from(CategoriaDeGasto::Insumos->value)->colores(),
        ];

        foreach ($acento as $colores) {
            foreach ($colores as $valor) {
                $this->assertStringStartsWith('var(--color-primario', $valor);
            }
        }

        // Éxito, ámbar, coral y gris no cambian con la marca.
        $this->assertSame('#2E9E6B', EstadoPedido::Listo->colores()['punto']);
        $this->assertSame('#F3A712', EstadoPedido::Aprobado->colores()['punto']);
        $this->assertSame('#FF5A3C', ModoDeEnvio::Nacional->colores()['punto']);
        $this->assertSame('#667A7E', EstadoPedido::Recibido->colores()['fg']);
    }
}
