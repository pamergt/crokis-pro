<?php

namespace Tests\Feature\Entregas;

use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Logistica\Envio;
use App\Models\Logistica\EnvioHistorial;
use App\Models\Plataforma\Transportista;
use App\Services\Logistica\GestorDeEnvios;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Las reglas de los envíos: qué pedidos tienen envío, cómo se mueven las
 * fases y qué se exige para guardar uno.
 */
class GestorDeEnviosTest extends PruebaDeEntregas
{
    private GestorDeEnvios $envios;

    protected function setUp(): void
    {
        parent::setUp();

        $this->envios = app(GestorDeEnvios::class);
        $this->trabajarEn($this->taller, $this->duenio);
    }

    private function envioDe(): Envio
    {
        return Envio::query()->with('transportista')->sole()->refresh();
    }

    // --- Abrir el envío -------------------------------------------------------

    public function test_el_primer_movimiento_abre_el_envio_en_por_empacar_con_lo_que_se_sabe_del_pedido(): void
    {
        $pedido = $this->pedido(['fecha_entrega' => '2026-12-18']);

        $this->envios->mover($pedido, FaseDeEnvio::Empacado, $this->duenio);

        $envio = $this->envioDe();
        $this->assertSame(FaseDeEnvio::Empacado, $envio->fase);
        $this->assertSame(ModoDeEnvio::Mensajero, $envio->modo);
        $this->assertSame('propio', $envio->transportista->clave);
        $this->assertSame('Zona 4, Ciudad de Guatemala', $envio->destino);
        $this->assertSame('2026-12-18', $envio->llegada_comprometida_el->toDateString());
        $this->assertSame($this->taller->getKey(), $envio->taller_id);

        $this->assertSame(
            [[null, 'por_empacar', 'Envío registrado'], ['por_empacar', 'empacado', 'Movido a mano en el tablero']],
            EnvioHistorial::query()->orderBy('id')->get()->map(fn (EnvioHistorial $linea) => [$linea->fase_anterior?->value, $linea->fase_nueva->value, $linea->nota])->all(),
        );
    }

    public function test_solo_abre_envio_un_pedido_a_domicilio_que_llego_a_listo_para_entregar(): void
    {
        $enTaller = $this->pedido(['forma_entrega' => 'taller']);
        $enProduccion = $this->pedido(['estado' => EstadoPedido::EnProduccion]);

        foreach ([$enTaller, $enProduccion] as $pedido) {
            try {
                $this->envios->mover($pedido, FaseDeEnvio::Empacado, $this->duenio);
                $this->fail('No debería abrirse un envío.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('pedido', $error->errors());
            }
        }

        $this->assertSame(0, Envio::query()->count());
        $this->assertFalse($this->envios->puedeTenerEnvio($enTaller));
        $this->assertFalse($this->envios->puedeTenerEnvio($enProduccion));
    }

    public function test_un_pedido_con_envio_sigue_en_entregas_aunque_cambie_su_estado(): void
    {
        $pedido = $this->pedido();
        $this->envios->mover($pedido, FaseDeEnvio::Empacado, $this->duenio);

        $pedido->forceFill(['estado' => EstadoPedido::EntregadoEnTaller])->save();

        $this->assertTrue($this->envios->puedeTenerEnvio($pedido));
        $this->envios->mover($pedido, FaseDeEnvio::Recolectado, $this->duenio);
        $this->assertSame(FaseDeEnvio::Recolectado, $this->envioDe()->fase);
    }

    public function test_el_pedido_de_otro_taller_no_se_puede_mover(): void
    {
        $this->contexto()->usarPlataforma();
        $otro = $this->crearTaller();
        $ajeno = $this->pedido(['taller' => $otro]);

        $this->trabajarEn($this->taller, $this->duenio);

        $this->expectException(ModelNotFoundException::class);
        $this->envios->mover($ajeno, FaseDeEnvio::Empacado, $this->duenio);
    }

    // --- Mover fases ----------------------------------------------------------

    public function test_se_puede_mover_a_cualquier_fase_y_cada_cambio_deja_historial_y_bitacora(): void
    {
        $pedido = $this->pedido();

        $this->envios->mover($pedido, FaseDeEnvio::EnTransito, $this->duenio);
        $this->envios->mover($pedido, FaseDeEnvio::PorEmpacar, $this->duenio, 'Faltaba un bulto');

        $ultima = EnvioHistorial::query()->orderByDesc('id')->first();
        $this->assertSame(FaseDeEnvio::EnTransito, $ultima->fase_anterior);
        $this->assertSame(FaseDeEnvio::PorEmpacar, $ultima->fase_nueva);
        $this->assertSame('Faltaba un bulto', $ultima->nota);
        $this->assertSame($this->duenio->getKey(), $ultima->usuario_id);

        $bitacora = RegistroAuditoria::query()->where('evento', 'entrega.fase')->orderByDesc('id')->first();
        $this->assertSame('entrega', $bitacora->categoria);
        $this->assertSame($this->taller->getKey(), $bitacora->taller_id);
        $this->assertSame($this->duenio->getKey(), $bitacora->usuario_id);
        $this->assertEquals(['pedido' => $pedido->numero, 'fase_anterior' => 'en_transito', 'fase_nueva' => 'por_empacar'], $bitacora->datos); // jsonb no conserva el orden de las claves
        $this->assertSame(2, RegistroAuditoria::query()->where('evento', 'entrega.fase')->count());
    }

    public function test_mover_a_la_fase_en_que_ya_esta_no_cambia_nada(): void
    {
        $pedido = $this->pedido();
        $this->envios->mover($pedido, FaseDeEnvio::Empacado, $this->duenio);
        $lineas = EnvioHistorial::query()->count();

        $this->envios->mover($pedido, FaseDeEnvio::Empacado, $this->duenio);

        $this->assertSame($lineas, EnvioHistorial::query()->count());
    }

    public function test_un_envio_nacional_sin_guia_no_pasa_de_empacado_a_guia_generada_en_adelante(): void
    {
        $pedido = $this->pedido();
        $this->envios->guardar($pedido, $this->formulario(['modo' => 'nacional', 'transportista' => 'cargo', 'fase' => 'empacado']), $this->duenio);

        foreach ([FaseDeEnvio::GuiaGenerada, FaseDeEnvio::Recolectado, FaseDeEnvio::EnTransito, FaseDeEnvio::Entregado, FaseDeEnvio::Devuelto] as $fase) {
            try {
                $this->envios->mover($pedido, $fase, $this->duenio);
                $this->fail("«{$fase->etiqueta()}» no debería dejarse sin guía.");
            } catch (ValidationException $error) {
                $this->assertStringContainsString('poné su número de guía', $error->errors()['guia'][0]);
            }
        }

        $this->assertSame(FaseDeEnvio::Empacado, $this->envioDe()->fase);

        // Hacia atrás, o hasta «Empacado», no hace falta.
        $this->envios->mover($pedido, FaseDeEnvio::PorEmpacar, $this->duenio);
        $this->assertSame(FaseDeEnvio::PorEmpacar, $this->envioDe()->fase);
    }

    public function test_con_guia_el_envio_nacional_avanza_y_el_de_mensajero_no_la_necesita(): void
    {
        $nacional = $this->pedido();
        $this->envios->guardar($nacional, $this->formulario(['modo' => 'nacional', 'transportista' => 'cargo', 'guia' => 'CE-884120', 'fase' => 'guia_generada']), $this->duenio);
        $this->envios->mover($nacional, FaseDeEnvio::EnTransito, $this->duenio);

        $local = $this->pedido(['cliente' => 'Maratón Xela']);
        $this->envios->mover($local, FaseDeEnvio::Recolectado, $this->duenio);

        $this->assertSame([FaseDeEnvio::EnTransito, FaseDeEnvio::Recolectado], Envio::query()->orderBy('id')->get()->map->fase->all());
    }

    public function test_un_movimiento_rechazado_no_deja_ni_el_envio_abierto(): void
    {
        $pedido = $this->pedido();

        // Un pedido sin envío es de mensajero por omisión: nunca falta guía. Se fuerza el modo.
        $this->envios->mover($pedido, FaseDeEnvio::PorEmpacar, $this->duenio);
        Envio::query()->update(['modo' => 'nacional']);

        try {
            $this->envios->mover($pedido, FaseDeEnvio::GuiaGenerada, $this->duenio);
            $this->fail('Debería faltar la guía.');
        } catch (ValidationException) {
            // Esperado.
        }

        $this->assertSame(FaseDeEnvio::PorEmpacar, $this->envioDe()->fase);
        $this->assertSame(1, EnvioHistorial::query()->count());
    }

    public function test_al_entregar_se_fija_entregado_at_y_cerrado_at(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $pedido = $this->pedido();

        $this->envios->mover($pedido, FaseDeEnvio::Entregado, $this->duenio);

        $envio = $this->envioDe();
        $this->assertTrue($envio->entregado_at->equalTo(now()));
        $this->assertTrue($envio->cerrado_at->equalTo(now()));
    }

    public function test_al_salir_de_devuelto_se_limpian_las_marcas_de_cierre(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $pedido = $this->pedido();

        $this->envios->mover($pedido, FaseDeEnvio::Devuelto, $this->duenio, 'El cliente lo rechazó');
        $envio = $this->envioDe();
        $this->assertNull($envio->entregado_at);
        $this->assertTrue($envio->cerrado_at->equalTo(now()));
        $this->assertSame('El cliente lo rechazó', EnvioHistorial::query()->orderByDesc('id')->value('nota'));

        $this->envios->mover($pedido, FaseDeEnvio::EnTransito, $this->duenio);
        $envio = $this->envioDe();
        $this->assertNull($envio->entregado_at);
        $this->assertNull($envio->cerrado_at);
    }

    public function test_mover_un_envio_a_una_fase_intermedia_no_toca_el_pedido_y_solo_entregado_lo_cierra(): void
    {
        $pedido = $this->pedido();

        $this->envios->mover($pedido, FaseDeEnvio::EnTransito, $this->duenio);

        $pedido->refresh();
        $this->assertSame(EstadoPedido::ListoParaEntregar, $pedido->estado);
        $this->assertNull($pedido->entregado_at);

        $this->envios->mover($pedido, FaseDeEnvio::Entregado, $this->duenio);

        $this->assertSame(EstadoPedido::EntregadoEnTaller, $pedido->fresh()->estado);
    }

    // --- Guardar el envío -----------------------------------------------------

    public function test_guarda_los_datos_del_envio_y_los_normaliza(): void
    {
        $pedido = $this->pedido();

        $this->envios->guardar($pedido, $this->formulario([
            'modo' => 'nacional', 'transportista' => 'guatex', 'guia' => '  GTX-1 ', 'destino' => ' Quetzaltenango, zona 3 · Ana Recinos ',
            'llegada' => '18 dic', 'bultos' => '4', 'peso' => '32,5', 'costoCentavos' => 28_500, 'paga' => 'taller', 'fase' => 'guia_generada',
            'mensajero' => 'Luis Pérez',
        ]), $this->duenio);

        $envio = $this->envioDe();
        $this->assertSame(ModoDeEnvio::Nacional, $envio->modo);
        $this->assertSame('guatex', $envio->transportista->clave);
        $this->assertSame('GTX-1', $envio->guia);
        $this->assertSame('Quetzaltenango, zona 3 · Ana Recinos', $envio->destino);
        $this->assertSame('2026-12-18', $envio->llegada_comprometida_el->toDateString());
        $this->assertSame(4, $envio->bultos);
        $this->assertSame('32.50', $envio->peso_kg);
        $this->assertSame(28_500, $envio->costo_centavos);
        $this->assertSame('taller', $envio->paga);
        $this->assertSame(FaseDeEnvio::GuiaGenerada, $envio->fase);
        // El nombre del mensajero solo cuenta cuando sale con el mensajero.
        $this->assertNull($envio->mensajero_nombre);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'entrega.envio')->count());
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'entrega.fase')->count());
    }

    public function test_un_costo_en_cero_es_un_envio_sin_costo_registrado(): void
    {
        $this->envios->guardar($this->pedido(), $this->formulario(['costoCentavos' => 0]), $this->duenio);

        $this->assertNull($this->envioDe()->costo_centavos);
    }

    public function test_un_envio_nacional_en_guia_generada_pide_la_guia_al_guardar(): void
    {
        $pedido = $this->pedido();

        try {
            $this->envios->guardar($pedido, $this->formulario(['modo' => 'nacional', 'transportista' => 'cargo', 'fase' => 'guia_generada']), $this->duenio);
            $this->fail('Debería pedir la guía.');
        } catch (ValidationException $error) {
            $this->assertSame(['guia'], array_keys($error->errors()));
        }

        $this->assertSame(0, Envio::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function datosInvalidos(): array
    {
        return [
            'sin destino' => [['destino' => '  '], 'destino'],
            'fecha ilegible' => [['llegada' => 'pronto'], 'llegada'],
            'bultos con letras' => [['bultos' => 'tres'], 'bultos'],
            'cero bultos' => [['bultos' => '0'], 'bultos'],
            'peso con letras' => [['peso' => 'mucho'], 'peso'],
            'peso en cero' => [['peso' => '0'], 'peso'],
            'quién paga inventado' => [['paga' => 'el banco'], 'paga'],
            'fase inventada' => [['fase' => 'volando'], 'fase'],
            'modo inventado' => [['modo' => 'dron'], 'modo'],
            'costo negativo' => [['costoCentavos' => -5], 'costoCentavos'],
            'guía de más de 60 caracteres' => [['guia' => str_repeat('A', 61)], 'guia'],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_los_datos_invalidos_con_el_error_en_su_campo(array $cambios, string $campo): void
    {
        try {
            $this->envios->guardar($this->pedido(), $this->formulario($cambios), $this->duenio);
            $this->fail('Debería rechazar los datos.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($campo, $error->errors());
        }

        $this->assertSame(0, Envio::query()->count());
    }

    public function test_el_transportista_tiene_que_estar_activo_en_la_lista_global(): void
    {
        $pedido = $this->pedido();

        foreach (['servi', 'no-existe'] as $clave) {
            try {
                $this->envios->guardar($pedido, $this->formulario(['transportista' => $clave]), $this->duenio);
                $this->fail('Debería rechazar el transportista.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('transportista', $error->errors());
            }
        }
    }

    public function test_un_transportista_apagado_despues_se_conserva_en_los_envios_ya_registrados(): void
    {
        $pedido = $this->pedido();
        $this->envios->guardar($pedido, $this->formulario(['modo' => 'nacional', 'transportista' => 'forza', 'guia' => 'FZ-70518', 'fase' => 'guia_generada']), $this->duenio);

        Transportista::query()->where('clave', 'forza')->update(['activo' => false]);

        // Se sigue pudiendo editar el envío sin cambiarle el transportista…
        $this->envios->guardar($pedido, $this->formulario(['modo' => 'nacional', 'transportista' => 'forza', 'guia' => 'FZ-70519', 'fase' => 'recolectado']), $this->duenio);
        $envio = $this->envioDe();
        $this->assertSame('FZ-70519', $envio->guia);
        $this->assertSame('forza', $envio->transportista->clave);

        // …pero el apagado ya no se ofrece a otros envíos.
        $this->assertNotContains('forza', $this->envios->transportistasDisponibles()->pluck('clave')->all());
        $this->assertContains('forza', $this->envios->transportistasDisponibles('forza')->pluck('clave')->all());

        $otro = $this->pedido(['cliente' => 'Maratón Xela']);
        $this->expectException(ValidationException::class);
        $this->envios->guardar($otro, $this->formulario(['transportista' => 'forza']), $this->duenio);
    }

    public function test_al_elegir_un_modo_se_propone_su_transportista_de_siempre(): void
    {
        $this->assertSame('propio', $this->envios->transportistaPorDefecto(ModoDeEnvio::Mensajero)->clave);
        $this->assertSame('cargo', $this->envios->transportistaPorDefecto(ModoDeEnvio::Nacional)->clave);

        // Si el de siempre se apaga, se ofrece el primero de la lista.
        Transportista::query()->where('clave', 'cargo')->update(['activo' => false]);
        $this->assertSame('forza', $this->envios->transportistaPorDefecto(ModoDeEnvio::Nacional)->clave);
    }

    public function test_guardar_dos_veces_no_duplica_el_envio_ni_el_historial_sin_cambios(): void
    {
        $pedido = $this->pedido();
        $formulario = $this->formulario(['fase' => 'empacado', 'bultos' => '2']);

        $this->envios->guardar($pedido, $formulario, $this->duenio);
        $lineas = EnvioHistorial::query()->count();
        $this->envios->guardar($pedido, $formulario, $this->duenio);

        $this->assertSame(1, Envio::query()->count());
        $this->assertSame($lineas, EnvioHistorial::query()->count());
    }

    public function test_el_boton_del_pedido_dice_registrar_guia_o_ver_envio(): void
    {
        $pedido = $this->pedido();
        $this->assertSame('Registrar guía', $this->envios->etiquetaDeAccion($pedido));

        $this->envios->guardar($pedido, $this->formulario(), $this->duenio);
        $this->assertSame('Registrar guía', $this->envios->etiquetaDeAccion($pedido));

        $this->envios->guardar($pedido, $this->formulario(['guia' => 'MP-1']), $this->duenio);
        $this->assertSame('Ver envío', $this->envios->etiquetaDeAccion($pedido));
    }

    public function test_avisar_al_cliente_fija_la_hora_y_deja_bitacora(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $pedido = $this->pedido();

        $this->envios->guardar($pedido, $this->formulario(), $this->duenio);
        $this->assertNull($this->envioDe()->cliente_avisado_at);

        $this->envios->guardar($pedido, $this->formulario(), $this->duenio, avisado: true);

        $this->assertTrue($this->envioDe()->cliente_avisado_at->equalTo(now()));
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'entrega.aviso')->count());
    }

    public function test_a_un_envio_nacional_sin_guia_no_se_le_avisa_al_cliente(): void
    {
        $pedido = $this->pedido();

        try {
            $this->envios->guardar($pedido, $this->formulario(['modo' => 'nacional', 'transportista' => 'cargo']), $this->duenio, avisado: true);
            $this->fail('Debería pedir la guía.');
        } catch (ValidationException $error) {
            $this->assertSame(['guia' => ['Poné la guía para poder enviarlo.']], $error->errors());
        }

        $this->assertSame(0, Envio::query()->count());

        $this->envios->guardar($pedido, $this->formulario(['modo' => 'nacional', 'transportista' => 'cargo', 'guia' => 'CE-1']), $this->duenio, avisado: true);
        $this->assertNotNull($this->envioDe()->cliente_avisado_at);
    }
}
