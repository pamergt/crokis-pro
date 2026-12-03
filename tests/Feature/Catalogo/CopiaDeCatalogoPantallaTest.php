<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Catalogo;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Services\Catalogo\CopiaDeCatalogo;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * La ventana «Copiar de otra sucursal» en el Catálogo: el botón, la vista previa
 * en todos sus estados (sin elegir, con datos, vacío, todo existente, error con
 * reintento) y el aviso al terminar.
 */
class CopiaDeCatalogoPantallaTest extends TestCase
{
    use PreparaCopiaDeCatalogo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararSucursales();
    }

    private function pantalla(): Testable
    {
        $this->trabajarEn($this->destino, $this->persona);

        return Livewire::withoutLazyLoading()->test(Catalogo::class);
    }

    /**
     * Una segunda sucursal posible, para que la ventana no preseleccione el origen.
     */
    private function agregarOtraSucursal(string $nombre = 'Visión Digital · Mixco'): void
    {
        $this->crearMiembro($this->crearTaller(['nombre' => $nombre]), ClaveRol::Ventas, usuario: $this->persona);
    }

    /**
     * Si el botón de confirmar de la ventana se dibuja deshabilitado (el atributo, no las clases `disabled:`).
     */
    private function confirmarDeshabilitado(Testable $pantalla): bool
    {
        preg_match('#<button type="submit"[^>]*>#', $pantalla->html(), $boton);

        return preg_match('/\sdisabled[\s>]/', $boton[0] ?? $this->fail('La ventana no tiene botón de confirmar.')) === 1;
    }

    public function test_el_boton_esta_junto_a_agregar_servicio_y_en_el_catalogo_vacio(): void
    {
        $this->pantalla()
            ->assertSee('Tu catálogo está vacío')
            ->assertSee('Agregá tu primer servicio')
            ->assertSee('Copiar de otra sucursal')
            ->assertDontSee('Sucursal de origen');

        $this->crearServicio($this->crearCategoria($this->destino, 'Serigrafía'), 'Bolsa de manta');

        $this->pantalla()
            ->assertSee('Agregar servicio')
            ->assertSee('Copiar de otra sucursal')
            ->assertDontSee('Tu catálogo está vacío');
    }

    public function test_con_una_sola_sucursal_posible_ya_queda_elegida_con_su_vista_previa(): void
    {
        $pantalla = $this->pantalla()->call('abrirCopia');

        $pantalla
            ->assertSet('copiando', true)
            ->assertSet('origen', $this->origen->uuid)
            ->assertSee('Copiar de otra sucursal')
            ->assertSee('Sucursal de origen')
            ->assertSee('3 servicios en 3 categorías')
            ->assertSee('Vas a copiar 3 servicios y 3 categorías nuevas.')
            ->assertSee('No se copian los precios especiales por cliente, los pedidos ni los clientes.')
            ->assertSee('Copiar lo que falta')
            ->assertDontSee('Esa sucursal todavía no tiene catálogo');

        $this->assertFalse($this->confirmarDeshabilitado($pantalla));
        $this->assertSame([], $this->servicios($this->destino), 'abrir la ventana no copia nada');
    }

    public function test_con_varias_sucursales_hay_que_elegir_y_la_vista_previa_sigue_a_la_elegida(): void
    {
        $this->agregarOtraSucursal();

        $pantalla = $this->pantalla()->call('abrirCopia');

        $pantalla
            ->assertSet('origen', '')
            ->assertSee('Elegí la sucursal y te mostramos qué se va a copiar')
            ->assertSee('Visión Digital · Centro')
            ->assertSee('Visión Digital · Mixco')
            ->assertDontSee('Vas a copiar');
        $this->assertTrue($this->confirmarDeshabilitado($pantalla));

        $pantalla->set('origen', $this->origen->uuid)
            ->assertSee('3 servicios en 3 categorías')
            ->assertDontSee('Elegí la sucursal y te mostramos');
        $this->assertFalse($this->confirmarDeshabilitado($pantalla));

        // La otra sucursal no tiene catálogo.
        $pantalla->set('origen', $this->enPlataforma(fn () => Taller::query()->where('nombre', 'Visión Digital · Mixco')->value('uuid')))
            ->assertSee('Esa sucursal todavía no tiene catálogo')
            ->assertDontSee('3 servicios en 3 categorías');
        $this->assertTrue($this->confirmarDeshabilitado($pantalla));
    }

    public function test_la_vista_previa_cuenta_lo_que_se_salta(): void
    {
        $this->crearServicio($this->crearCategoria($this->destino, 'Serigrafía'), 'Playera serigrafía 1 color');

        $this->pantalla()->call('abrirCopia')
            ->assertSee('3 servicios en 3 categorías')
            ->assertSee('Vas a copiar 2 servicios y 2 categorías nuevas.')
            ->assertSee('1 servicio ya existe aquí por nombre y se salta.')
            ->assertSee('1 categoría ya existe aquí y no se toca.');
    }

    public function test_si_todo_ya_existe_no_hay_nada_que_copiar(): void
    {
        $this->trabajarEn($this->destino, $this->persona);
        app(CopiaDeCatalogo::class)->copiar($this->persona, $this->origen->uuid);

        $pantalla = $this->pantalla()->call('abrirCopia');

        $pantalla->assertSee('Todo ya está aquí')->assertDontSee('Vas a copiar');
        $this->assertTrue($this->confirmarDeshabilitado($pantalla));
    }

    public function test_un_origen_sin_catalogo_se_dice_y_no_deja_confirmar(): void
    {
        $this->enPlataforma(function (): void {
            DB::table('catalogo.servicios')->where('taller_id', $this->origen->id)->delete();
            DB::table('catalogo.categorias')->where('taller_id', $this->origen->id)->delete();
        });

        $pantalla = $this->pantalla()->call('abrirCopia');

        $pantalla->assertSee('Esa sucursal todavía no tiene catálogo')->assertDontSee('Vas a copiar');
        $this->assertTrue($this->confirmarDeshabilitado($pantalla));
    }

    public function test_si_no_se_puede_leer_el_origen_hay_error_con_reintento(): void
    {
        $pantalla = $this->pantalla()->call('abrirCopia')->assertSee('3 servicios en 3 categorías');

        $fallar = true;
        Servicio::retrieved(function (Servicio $servicio) use (&$fallar): void {
            if ($fallar && $servicio->taller_id === $this->origen->id) {
                throw new RuntimeException('falla de lectura de prueba');
            }
        });

        $pantalla->call('$refresh')
            ->assertSee('No pudimos leer el catálogo de esa sucursal. Probá de nuevo.')
            ->assertSee('Reintentar')
            ->assertDontSee('3 servicios en 3 categorías')
            ->assertDontSee('falla de lectura de prueba');
        $this->assertTrue($this->confirmarDeshabilitado($pantalla));

        $fallar = false;

        $pantalla->call('$refresh')
            ->assertSee('3 servicios en 3 categorías')
            ->assertDontSee('Reintentar');
        $this->assertFalse($this->confirmarDeshabilitado($pantalla));
    }

    public function test_una_sucursal_que_no_es_de_la_persona_se_muestra_como_error_no_como_dato(): void
    {
        $this->pantalla()->call('abrirCopia')
            ->set('origen', 'no-es-un-uuid')
            ->assertSee('Esa sucursal no está entre las tuyas, o ya no podés ver su catálogo.')
            ->assertSee('Reintentar');
    }

    public function test_confirmar_copia_cierra_la_ventana_y_avisa(): void
    {
        $this->pantalla()
            ->call('abrirCopia')
            ->call('copiar')
            ->assertHasNoErrors()
            ->assertSet('copiando', false)
            ->assertSet('origen', '')
            ->assertSet('aviso', 'Copiaste 3 servicios de Visión Digital · Centro. Se crearon 3 categorías nuevas.')
            ->assertSee('Copiaste 3 servicios de Visión Digital · Centro.')
            ->assertSee('Playera serigrafía 1 color')
            ->assertSee('Gorra bordada')
            ->assertDontSee('Sucursal de origen')
            ->assertDontSee('Tu catálogo está vacío');

        $this->assertSame($this->servicios($this->origen), $this->servicios($this->destino));
        $this->assertSame(1, $this->enPlataforma(fn () => RegistroAuditoria::query()->where('evento', 'catalogo.copiado')->where('taller_id', $this->destino->id)->count()));
    }

    public function test_confirmar_dos_veces_no_duplica_nada(): void
    {
        $pantalla = $this->pantalla()->call('abrirCopia')->call('copiar');
        $despues = $this->conteos($this->destino);

        $pantalla->call('abrirCopia')->call('copiar')
            ->assertSet('copiando', false)
            ->assertSet('aviso', 'No copiaste nada: lo de Visión Digital · Centro ya estaba aquí.');

        $this->assertSame($despues, $this->conteos($this->destino));
    }

    public function test_si_la_copia_falla_se_avisa_y_no_queda_nada(): void
    {
        $this->enPlataforma(function (): void {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION catalogo.prueba_fallar() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF NEW.precio_centavos = 3200 THEN RAISE EXCEPTION 'falla de prueba'; END IF;
                    RETURN NEW;
                END $$;
                SQL);
            DB::unprepared('CREATE TRIGGER prueba_fallar BEFORE INSERT ON catalogo.escalas_precio FOR EACH ROW EXECUTE FUNCTION catalogo.prueba_fallar()');
        });

        $this->pantalla()
            ->call('abrirCopia')
            ->call('copiar')
            ->assertHasErrors('copia')
            ->assertSet('copiando', true)
            ->assertSee('No pudimos copiar el catálogo y no se cambió nada. Probá de nuevo en un momento.')
            ->assertSee('3 servicios en 3 categorías')
            ->assertDontSee('falla de prueba');

        $this->assertSame(['categorias' => 0, 'servicios' => 0, 'escalas' => 0, 'caracteristicas' => 0], $this->conteos($this->destino));
    }

    public function test_cancelar_cierra_sin_copiar(): void
    {
        $this->pantalla()
            ->call('abrirCopia')
            ->call('cerrarCopia')
            ->assertSet('copiando', false)
            ->assertSet('origen', '')
            ->assertDontSee('Sucursal de origen')
            ->assertSee('Copiar de otra sucursal');

        $this->assertSame([], $this->servicios($this->destino));
    }
}
