<?php

namespace Tests\Feature\Ayuda;

use App\Enums\EstadoDeTicket;
use App\Enums\OrigenDeMensaje;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\PreguntaFrecuente;
use App\Models\Soporte\TemaAyuda;
use App\Models\Soporte\Ticket;
use Database\Seeders\AyudaSeeder;
use Database\Seeders\DemoSoporteSeeder;
use RuntimeException;
use Tests\TestCase;

/**
 * Las semillas del módulo: el contenido real del centro de ayuda (corre en
 * todos los entornos) y los tickets de demostración de «Mono Branding».
 */
class AyudaSemillasTest extends TestCase
{
    use PruebaDeAyuda;

    public function test_la_semilla_trae_los_siete_temas_y_las_21_preguntas_del_diseno(): void
    {
        $this->sembrarAyuda();

        $this->assertSame(
            ['empezar' => 'Primeros pasos', 'pedidos' => 'Pedidos y entregas', 'catalogo' => 'Catálogo y precios', 'produccion' => 'Producción y capacidad', 'inventario' => 'Inventario', 'dinero' => 'Cobros', 'cuenta' => 'Cuenta y equipo'],
            TemaAyuda::query()->enOrden()->pluck('nombre', 'clave')->all(),
        );
        $this->assertSame(21, PreguntaFrecuente::query()->activas()->count());
        $this->assertSame(21, PreguntaFrecuente::query()->distinct()->count('clave'));
    }

    public function test_cada_enlace_apunta_a_un_modulo_conocido_y_trae_su_etiqueta(): void
    {
        $this->sembrarAyuda();

        $enlaces = PreguntaFrecuente::query()->whereNotNull('enlace_modulo')->orderBy('id')->pluck('enlace_etiqueta', 'enlace_modulo');

        $this->assertSame(
            ['maquinas' => 'Ir a Máquinas y capacidad', 'pedidos' => 'Ir a Pedidos', 'catalogo' => 'Ir a Catálogo', 'produccion' => 'Ir a Producción', 'inventario' => 'Ir a Inventario', 'finanzas' => 'Ir a Finanzas', 'config' => 'Ir a Configuración', 'cuenta' => 'Ir a Mi cuenta'],
            $enlaces->all(),
        );
        $this->assertSame(0, PreguntaFrecuente::query()->whereNull('enlace_modulo')->whereNotNull('enlace_etiqueta')->count());
    }

    public function test_es_idempotente_y_actualiza_el_texto_por_clave(): void
    {
        $this->sembrarAyuda();
        PreguntaFrecuente::query()->where('clave', 'punto-de-reorden')->update(['pregunta' => 'Texto viejo', 'activa' => false]);

        $this->seed(AyudaSeeder::class);

        $this->assertSame(7, TemaAyuda::query()->count());
        $this->assertSame(21, PreguntaFrecuente::query()->count());
        $pregunta = PreguntaFrecuente::query()->where('clave', 'punto-de-reorden')->sole();
        $this->assertSame('¿Cómo funciona el punto de reorden?', $pregunta->pregunta);
        $this->assertTrue($pregunta->activa);
    }

    public function test_las_preguntas_guardan_sus_pasos_y_el_orden_dentro_del_tema(): void
    {
        $this->sembrarAyuda();

        $pedido = PreguntaFrecuente::query()->where('clave', 'registrar-un-pedido-nuevo')->sole();
        $this->assertCount(4, $pedido->pasos);
        $this->assertSame('Elegí el cliente, o creálo ahí mismo.', $pedido->pasos[0]);
        $this->assertSame([], PreguntaFrecuente::query()->where('clave', 'sin-llenar-todo-de-una-vez')->sole()->pasos);

        $this->assertSame(
            ['registrar-un-pedido-nuevo', 'entregado-o-listo-para-entregar', 'rastreo-con-el-transportista', 'cambiar-la-fecha-de-entrega'],
            TemaAyuda::query()->where('clave', 'pedidos')->sole()->preguntas()->enOrden()->pluck('clave')->all(),
        );
    }

    public function test_la_semilla_de_demostracion_crea_los_ocho_tickets_del_prototipo_sin_duplicarlos(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $paolo = Usuario::factory()->create(['correo' => 'paolo@monobranding.gt'])->refresh();
        $this->crearMiembro($taller, usuario: $paolo);
        $ana = Usuario::factory()->create(['correo' => 'ana@crokis.com'])->refresh();
        $otro = $this->crearTaller(['nombre' => 'Otro taller']);

        $this->seed(DemoSoporteSeeder::class);
        $this->seed(DemoSoporteSeeder::class);

        $this->assertSame(8, Ticket::query()->count());
        $this->assertSame(2, Ticket::query()->where('taller_id', $taller->id)->count());
        $this->assertSame(0, Ticket::query()->where('taller_id', $otro->id)->count());

        $abierto = Ticket::query()->with('mensajes')->where('numero', 482)->sole();
        $this->assertSame($taller->id, $abierto->taller_id);
        $this->assertSame($paolo->id, $abierto->autor_id);
        $this->assertSame(EstadoDeTicket::Abierto, $abierto->estado);
        $this->assertNull($abierto->asignado_a_id);
        $this->assertCount(2, $abierto->mensajes);
        $this->assertTrue($abierto->mensajes->every(fn (MensajeTicket $mensaje): bool => $mensaje->origen === OrigenDeMensaje::Taller));

        $resuelto = Ticket::query()->with('mensajes')->where('numero', 473)->sole();
        $this->assertTrue($resuelto->estaResuelto());
        $this->assertSame($ana->id, $resuelto->asignado_a_id);
        $this->assertSame([OrigenDeMensaje::Taller, OrigenDeMensaje::Crokis], $resuelto->mensajes->pluck('origen')->all());
        $this->assertNotNull($resuelto->primera_respuesta_at);
        $this->assertSame(2, MensajeTicket::query()->where('ticket_id', $abierto->id)->count());
    }

    public function test_la_semilla_de_demostracion_no_corre_en_produccion_ni_sin_el_taller(): void
    {
        $this->seed(DemoSoporteSeeder::class);
        $this->assertSame(0, Ticket::query()->count(), 'sin «Mono Branding» no hace nada');

        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        (new DemoSoporteSeeder)->run();
    }
}
