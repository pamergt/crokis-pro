<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\MotivoDeMovimiento;
use App\Enums\TipoDeMovimiento;
use App\Enums\TonoNotificacion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\Notificacion;
use App\Models\Comunicacion\PreferenciaNotificacion;
use App\Models\Inventario\Insumo;
use App\Models\Inventario\Movimiento;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Auditoria\Bitacora;
use App\Services\Inventario\RegistradorDeMovimientos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Las reglas de negocio de los movimientos: cómo cambia la existencia, qué se
 * rechaza, lo que queda en el historial y en la bitácora, y a quién se avisa.
 */
class RegistradorDeMovimientosTest extends TestCase
{
    use CreaInventario;

    private Usuario $gerente;

    private Taller $otro;

    private Pedido $pedidoAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTaller();
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        // Todo lo de otro taller se crea antes de limitar el ámbito a este: la base no deja escribir en el ajeno.
        $this->otro = $this->crearTaller();
        $this->pedidoAjeno = $this->pedido($this->otro, 1, 'Cliente ajeno');

        $this->trabajarEn($this->taller, $this->gerente);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function registrar(Insumo $insumo, string $tipo, string $cantidad, string $motivo, array $datos = []): Movimiento
    {
        return app(RegistradorDeMovimientos::class)->registrar($this->gerente, $insumo, ['tipo' => $tipo, 'cantidad' => $cantidad, 'motivo' => $motivo, ...$datos]);
    }

    private function assertRechaza(string $campo, callable $accion): void
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campo, $e->errors(), 'Faltó el error de «'.$campo.'»: '.json_encode($e->errors()));

            return;
        }

        $this->fail('Debió rechazar el movimiento.');
    }

    // --- Existencia -----------------------------------------------------------

    public function test_una_entrada_suma_y_deja_el_historial(): void
    {
        $insumo = $this->insumo(existencia: 3, reorden: 5);

        $movimiento = $this->registrar($insumo, 'entrada', '6', 'compra', ['nota' => '  Factura 8841  ']);

        $this->assertSame(9.0, $insumo->refresh()->existencia);
        $this->assertSame(TipoDeMovimiento::Entrada, $movimiento->tipo);
        $this->assertSame(MotivoDeMovimiento::Compra, $movimiento->motivo);
        $this->assertSame(6.0, $movimiento->cantidad);
        $this->assertSame(9.0, $movimiento->existencia_resultante);
        $this->assertSame('Factura 8841', $movimiento->nota);
        $this->assertSame($this->gerente->id, $movimiento->usuario_id);
        $this->assertSame($this->taller->id, $movimiento->taller_id);
        $this->assertNull($movimiento->pedido_id);
        $this->assertNotNull($movimiento->ocurrido_at);
        // 6 galones × Q385.
        $this->assertSame(231_000, $movimiento->costo_centavos);
    }

    public function test_una_salida_resta_y_se_carga_al_costo(): void
    {
        $insumo = $this->insumo(existencia: 10);

        $movimiento = $this->registrar($insumo, 'salida', '2.5', 'merma');

        $this->assertSame(7.5, $insumo->refresh()->existencia);
        $this->assertSame(7.5, $movimiento->existencia_resultante);
        $this->assertSame(96_250, $movimiento->costo_centavos);
    }

    public function test_un_ajuste_reemplaza_la_existencia_con_lo_contado_y_no_lleva_costo(): void
    {
        $insumo = $this->insumo(existencia: 10);

        $movimiento = $this->registrar($insumo, 'ajuste', '7', 'conteo_fisico');

        $this->assertSame(7.0, $insumo->refresh()->existencia);
        $this->assertSame(7.0, $movimiento->cantidad);
        $this->assertSame(7.0, $movimiento->existencia_resultante);
        $this->assertNull($movimiento->costo_centavos);

        // Se puede contar cero: el insumo queda agotado.
        $this->registrar($insumo, 'ajuste', '0', 'correccion_captura');
        $this->assertSame(0.0, $insumo->refresh()->existencia);
    }

    public function test_acepta_decimales_y_separador_de_miles(): void
    {
        $insumo = $this->insumo(existencia: 0.1);

        $this->registrar($insumo, 'entrada', '1,250.25', 'compra');

        $this->assertSame(1_250.35, $insumo->refresh()->existencia);
    }

    public function test_se_puede_sacar_todo_lo_que_hay(): void
    {
        $insumo = $this->insumo(existencia: 4);

        $this->registrar($insumo, 'salida', '4', 'consumo_pedido');

        $this->assertSame(0.0, $insumo->refresh()->existencia);
    }

    // --- Lo que se rechaza ----------------------------------------------------

    public function test_una_salida_mayor_que_la_existencia_se_rechaza_y_no_cambia_nada(): void
    {
        $insumo = $this->insumo(existencia: 3);

        try {
            $this->registrar($insumo, 'salida', '3.01', 'consumo_pedido');
            $this->fail('Debió rechazar la salida.');
        } catch (ValidationException $e) {
            $this->assertSame(['cantidad' => ['No podés sacar más de lo que hay: solo quedan 3 galones.']], $e->errors());
        }

        $this->assertSame(3.0, $insumo->refresh()->existencia);
        $this->assertSame(0, Movimiento::query()->count());
        $this->assertSame(0, RegistroAuditoria::query()->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cantidadesInvalidas(): array
    {
        return [
            'vacía' => ['entrada', ''],
            'letras' => ['entrada', 'doce'],
            'tres decimales' => ['entrada', '1.234'],
            'negativa' => ['salida', '-3'],
            'cero en una entrada' => ['entrada', '0'],
            'cero en una salida' => ['salida', '0.00'],
            'con punto final' => ['entrada', '12.'],
            'demasiado grande' => ['entrada', '10000000'],
            'vacía en un ajuste' => ['ajuste', ''],
        ];
    }

    #[DataProvider('cantidadesInvalidas')]
    public function test_rechaza_las_cantidades_que_no_son_validas(string $tipo, string $cantidad): void
    {
        $insumo = $this->insumo(existencia: 10);
        $motivo = TipoDeMovimiento::from($tipo)->motivoInicial()->value;

        $this->assertRechaza('cantidad', fn () => $this->registrar($insumo, $tipo, $cantidad, $motivo));

        $this->assertSame(10.0, $insumo->refresh()->existencia);
        $this->assertSame(0, Movimiento::query()->count());
    }

    public function test_la_existencia_no_puede_pasar_de_lo_que_cabe_en_la_columna(): void
    {
        $insumo = $this->insumo(existencia: 9_999_999);

        $this->assertRechaza('cantidad', fn () => $this->registrar($insumo, 'entrada', '1', 'compra'));
        $this->assertSame(9_999_999.0, $insumo->refresh()->existencia);
    }

    public function test_cada_tipo_solo_admite_sus_motivos(): void
    {
        $insumo = $this->insumo();

        $this->assertRechaza('motivo', fn () => $this->registrar($insumo, 'entrada', '1', 'merma'));
        $this->assertRechaza('motivo', fn () => $this->registrar($insumo, 'salida', '1', 'compra'));
        $this->assertRechaza('motivo', fn () => $this->registrar($insumo, 'ajuste', '1', 'consumo_pedido'));
        $this->assertRechaza('motivo', fn () => $this->registrar($insumo, 'ajuste', '1', 'inventado'));
        $this->assertRechaza('tipo', fn () => $this->registrar($insumo, 'traslado', '1', 'otro'));

        foreach (TipoDeMovimiento::cases() as $tipo) {
            foreach ($tipo->motivos() as $motivo) {
                $this->registrar($insumo, $tipo->value, '1', $motivo->value);
            }
        }

        $this->assertSame(11, Movimiento::query()->count(), '4 entradas, 4 salidas y 3 ajustes.');
    }

    public function test_la_nota_tiene_un_largo_maximo(): void
    {
        $insumo = $this->insumo();

        $this->assertRechaza('nota', fn () => $this->registrar($insumo, 'entrada', '1', 'compra', ['nota' => str_repeat('a', 256)]));
        $this->registrar($insumo, 'entrada', '1', 'compra', ['nota' => str_repeat('a', 255)]);
    }

    // --- Concurrencia ---------------------------------------------------------

    public function test_parte_de_la_existencia_que_hay_en_la_base_y_no_de_la_que_trae_el_modelo(): void
    {
        $insumo = $this->insumo(existencia: 10);

        // Otro movimiento ya dejó 4 mientras este modelo todavía dice 10.
        DB::table('inventario.insumos')->where('id', $insumo->id)->update(['existencia' => 4]);

        $this->assertSame(10.0, $insumo->existencia);
        $this->assertRechaza('cantidad', fn () => $this->registrar($insumo, 'salida', '5', 'consumo_pedido'));

        $movimiento = $this->registrar($insumo, 'salida', '3', 'consumo_pedido');

        $this->assertSame(1.0, $movimiento->existencia_resultante);
        $this->assertSame(1.0, Insumo::query()->find($insumo->id)->existencia);
    }

    public function test_dos_salidas_seguidas_no_venden_lo_que_no_hay(): void
    {
        $insumo = $this->insumo(existencia: 10);

        $this->registrar($insumo, 'salida', '6', 'consumo_pedido');
        $this->assertRechaza('cantidad', fn () => $this->registrar($insumo, 'salida', '6', 'consumo_pedido'));

        $this->assertSame(4.0, $insumo->refresh()->existencia);
        $this->assertSame([4.0], Movimiento::query()->pluck('existencia_resultante')->all());
    }

    public function test_la_base_rechaza_existencias_negativas_aunque_el_codigo_falle(): void
    {
        $insumo = $this->insumo(existencia: 10);

        $this->expectException(QueryException::class);

        DB::table('inventario.insumos')->where('id', $insumo->id)->update(['existencia' => -1]);
    }

    public function test_la_base_rechaza_movimientos_con_existencia_negativa(): void
    {
        $insumo = $this->insumo();

        $this->expectException(QueryException::class);

        Movimiento::query()->create([
            'taller_id' => $this->taller->id, 'insumo_id' => $insumo->id, 'tipo' => 'salida', 'cantidad' => 1,
            'existencia_resultante' => -1, 'motivo' => 'merma', 'ocurrido_at' => now(),
        ]);
    }

    public function test_un_movimiento_que_falla_a_medias_no_deja_nada(): void
    {
        $insumo = $this->insumo(existencia: 10);

        // El pedido es de otro taller: el movimiento entero se deshace.
        $this->assertRechaza('nota', fn () => $this->registrar($insumo, 'salida', '2', 'consumo_pedido', ['pedido' => $this->pedidoAjeno->uuid]));

        $this->assertSame(10.0, $insumo->refresh()->existencia);
        $this->assertSame(0, Movimiento::query()->count());
    }

    // --- Pedido ---------------------------------------------------------------

    public function test_un_consumo_en_pedido_queda_atado_al_pedido_y_deja_la_nota_vacia(): void
    {
        $insumo = $this->insumo(existencia: 10);
        $pedido = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $movimiento = $this->registrar($insumo, 'salida', '2', 'consumo_pedido', ['pedido' => $pedido->uuid, 'nota' => 'PD-1042 · Colegio Belén']);

        $this->assertSame($pedido->id, $movimiento->pedido_id);
        $this->assertNull($movimiento->nota);
        $this->assertSame(77_000, $movimiento->costo_centavos);
        $this->assertSame($movimiento->id, Movimiento::query()->where('pedido_id', $pedido->id)->sole()->id);
    }

    public function test_un_consumo_puede_registrarse_sin_pedido(): void
    {
        $insumo = $this->insumo(existencia: 10);

        $movimiento = $this->registrar($insumo, 'salida', '2', 'consumo_pedido', ['nota' => 'Pedido de mostrador']);

        $this->assertNull($movimiento->pedido_id);
        $this->assertSame('Pedido de mostrador', $movimiento->nota);
    }

    public function test_el_pedido_de_otro_taller_o_descartado_no_se_acepta(): void
    {
        $insumo = $this->insumo(existencia: 10);
        $borrador = $this->pedido($this->taller, 2, 'Cliente', EstadoPedido::Borrador);

        $this->assertRechaza('nota', fn () => $this->registrar($insumo, 'salida', '1', 'consumo_pedido', ['pedido' => $this->pedidoAjeno->uuid]));
        $this->assertRechaza('nota', fn () => $this->registrar($insumo, 'salida', '1', 'consumo_pedido', ['pedido' => $borrador->uuid]));
        $this->assertRechaza('nota', fn () => $this->registrar($insumo, 'salida', '1', 'consumo_pedido', ['pedido' => 'no-es-un-uuid']));
    }

    public function test_el_pedido_solo_cuenta_en_un_consumo(): void
    {
        $insumo = $this->insumo(existencia: 10);
        $pedido = $this->pedido($this->taller, 1042, 'Colegio Belén');

        $movimiento = $this->registrar($insumo, 'salida', '1', 'merma', ['pedido' => $pedido->uuid, 'nota' => 'Se cayó']);

        $this->assertNull($movimiento->pedido_id);
        $this->assertSame('Se cayó', $movimiento->nota);
    }

    // --- Bitácora -------------------------------------------------------------

    public function test_cada_movimiento_deja_su_rastro_en_la_bitacora(): void
    {
        $insumo = $this->insumo(existencia: 3, reorden: 5);

        $movimiento = $this->registrar($insumo, 'entrada', '6', 'compra');

        $registro = RegistroAuditoria::query()->where('evento', 'inventario.movimiento_registrado')->sole();

        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->gerente->id, $registro->usuario_id);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($insumo->id, $registro->sujeto_id);
        $this->assertSame('Registró una entrada de 6 galones de «Tinta blanca plastisol»', $registro->descripcion);
        $this->assertSame('Compra a proveedor · existencia: 3 → 9 galones', $registro->detalle);
        $this->assertSame($movimiento->id, $registro->datos['movimiento']);
    }

    // --- Avisos ---------------------------------------------------------------

    private function avisos(): Collection
    {
        return Notificacion::query()->where('tipo', 'inventario.stock_bajo')->orderBy('id')->get();
    }

    public function test_al_caer_al_punto_de_reorden_avisa_a_quien_gestiona_el_inventario_y_a_nadie_mas(): void
    {
        $insumo = $this->insumo(existencia: 10, reorden: 5);
        $dueno = $this->duenoDe($this->taller);
        $ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $operario = $this->crearMiembro($this->taller, ClaveRol::Operario);
        $desactivado = $this->crearMiembro($this->taller, ClaveRol::Gerente, EstadoMembresia::Desactivado);
        $deOtroTaller = $this->duenoDe($this->otro);

        $this->registrar($insumo, 'salida', '5', 'consumo_pedido');

        $avisos = $this->avisos();

        $this->assertEqualsCanonicalizing([$this->gerente->id, $dueno->id], $avisos->pluck('usuario_id')->all());
        $this->assertNotContains($ventas->id, $avisos->pluck('usuario_id')->all());
        $this->assertNotContains($operario->id, $avisos->pluck('usuario_id')->all());
        $this->assertNotContains($desactivado->id, $avisos->pluck('usuario_id')->all());
        $this->assertNotContains($deOtroTaller->id, $avisos->pluck('usuario_id')->all());

        $aviso = $avisos->first();
        $this->assertSame('Queda poco stock de tinta blanca plastisol (5 de 5 galones).', $aviso->titulo);
        $this->assertSame(TonoNotificacion::Aviso, $aviso->tono);
        $this->assertSame($this->taller->id, $aviso->taller_id);
        $this->assertSame(route('taller.inventario'), $aviso->url);
        $this->assertSame($insumo->uuid, $aviso->datos['insumo']);
    }

    public function test_avisa_una_sola_vez_al_caer_y_no_mientras_siga_igual_de_bajo(): void
    {
        $insumo = $this->insumo(existencia: 10, reorden: 5);

        $this->registrar($insumo, 'salida', '6', 'consumo_pedido');
        $this->assertCount(2, $this->avisos(), 'Dueño y gerente.');

        // Sigue bajo: otra salida, una entrada que no lo saca de ahí.
        $this->registrar($insumo, 'salida', '1', 'consumo_pedido');
        $this->registrar($insumo, 'entrada', '1', 'compra');
        $this->assertCount(2, $this->avisos());

        // Se repone y vuelve a caer: otro aviso.
        $this->registrar($insumo, 'entrada', '10', 'compra');
        $this->registrar($insumo, 'salida', '9', 'consumo_pedido');
        $this->assertCount(4, $this->avisos());
    }

    public function test_al_agotarse_el_aviso_es_una_alerta_aunque_ya_estuviera_bajo(): void
    {
        $insumo = $this->insumo(existencia: 4, reorden: 5);

        $this->registrar($insumo, 'salida', '4', 'consumo_pedido');

        $aviso = $this->avisos()->first();
        $this->assertCount(2, $this->avisos());
        $this->assertSame('Se agotó tinta blanca plastisol.', $aviso->titulo);
        $this->assertSame(TonoNotificacion::Alerta, $aviso->tono);

        // Contar cero en un ajuste también agota; seguir en cero ya no avisa.
        $otro = $this->insumo(nombre: 'Hilo', existencia: 9, reorden: 5);
        $this->registrar($otro, 'ajuste', '0', 'conteo_fisico');
        $this->assertCount(4, $this->avisos());
        $this->registrar($otro, 'ajuste', '0', 'conteo_fisico');
        $this->assertCount(4, $this->avisos());
    }

    public function test_un_ajuste_que_deja_bajo_avisa_y_una_entrada_que_repone_no(): void
    {
        $insumo = $this->insumo(existencia: 10, reorden: 5);

        $this->registrar($insumo, 'ajuste', '5', 'conteo_fisico');
        $this->assertCount(2, $this->avisos());

        $this->registrar($insumo, 'entrada', '20', 'compra');
        $this->assertCount(2, $this->avisos());
    }

    public function test_sin_el_aviso_encendido_no_avisa(): void
    {
        $insumo = $this->insumo(existencia: 10, reorden: 5, atributos: ['avisar_reorden' => false]);

        $this->registrar($insumo, 'salida', '9', 'consumo_pedido');

        $this->assertCount(0, $this->avisos());
    }

    public function test_quien_apagó_el_aviso_de_stock_bajo_en_su_cuenta_no_lo_recibe(): void
    {
        $insumo = $this->insumo(existencia: 10, reorden: 5);
        $dueno = $this->duenoDe($this->taller);
        PreferenciaNotificacion::query()->create(['usuario_id' => $dueno->id, 'aviso' => 'stock_bajo', 'en_app' => false, 'por_correo' => false]);

        $this->registrar($insumo, 'salida', '6', 'consumo_pedido');

        $this->assertSame([$this->gerente->id], $this->avisos()->pluck('usuario_id')->all());
    }

    public function test_una_salida_rechazada_no_avisa(): void
    {
        $insumo = $this->insumo(existencia: 10, reorden: 5);

        $this->assertRechaza('cantidad', fn () => $this->registrar($insumo, 'salida', '11', 'consumo_pedido'));

        $this->assertCount(0, $this->avisos());
    }
}
