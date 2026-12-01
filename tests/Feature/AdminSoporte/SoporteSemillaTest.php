<?php

namespace Tests\Feature\AdminSoporte;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\OrigenDeMensaje;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use Database\Seeders\DemoSoporteSeeder;
use RuntimeException;

/**
 * La semilla de demostración: los ocho tickets del prototipo de Soporte, de
 * varios talleres, sin duplicar nada al correrla otra vez.
 */
class SoporteSemillaTest extends PruebaDeSoporte
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pro' => 'Crokis Pro · Taller', 'gratis' => 'Gratis'] as $clave => $nombre) {
            Plan::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000]);
        }

        $mono = $this->crearTaller(['nombre' => 'Mono Branding']);
        $this->crearMiembro($mono, usuario: Usuario::factory()->create(['nombre' => 'Paolo López', 'correo' => 'paolo@monobranding.gt'])->refresh());
        foreach (['ana' => ClaveRol::SuperAdmin, 'julio' => ClaveRol::SuperAdmin, 'carlos' => ClaveRol::Soporte] as $nombre => $rol) {
            Usuario::factory()->interno($rol)->create(['nombre' => ucfirst($nombre), 'correo' => "{$nombre}@crokis.com"]);
        }
    }

    public function test_siembra_los_ocho_tickets_del_prototipo_con_su_hilo_estado_prioridad_y_asignado(): void
    {
        $this->seed(DemoSoporteSeeder::class);

        $this->assertSame([473, 474, 475, 476, 478, 480, 481, 482], Ticket::query()->orderBy('numero')->pluck('numero')->all());
        $this->assertSame(
            ['Bordados Xela', 'Mono Branding', 'Serigrafía El Quetzal', 'Textiles Mixco', 'Uniformes del Sur'],
            Ticket::query()->with('taller')->get()->pluck('taller.nombre')->unique()->sort()->values()->all(),
        );

        $sinAsignar = Ticket::query()->where('numero', 482)->sole();
        $this->assertSame(EstadoDeTicket::Abierto, $sinAsignar->estado);
        $this->assertNull($sinAsignar->asignado_a_id);
        $this->assertSame('alta', $sinAsignar->prioridad->value);

        $enProgreso = Ticket::query()->with(['mensajes', 'asignadoA', 'autor', 'taller'])->where('numero', 481)->sole();
        $this->assertSame(EstadoDeTicket::EnProgreso, $enProgreso->estado);
        $this->assertSame('Ana', $enProgreso->asignadoA->nombre);
        $this->assertSame('Cecilia Aguilar', $enProgreso->autor->nombre);
        $this->assertSame('Uniformes del Sur', $enProgreso->taller->nombre);
        $this->assertSame(
            [OrigenDeMensaje::Taller, OrigenDeMensaje::Crokis, OrigenDeMensaje::Taller],
            $enProgreso->mensajes->pluck('origen')->all(),
        );
        $this->assertNotNull($enProgreso->primera_respuesta_at);

        $porCorreo = Ticket::query()->where('numero', 475)->sole();
        $this->assertSame('correo', $porCorreo->canal->value);

        // Los resueltos llevan cuándo se resolvieron; los demás, no.
        $this->assertSame([473, 474, 476], Ticket::query()->whereNotNull('resuelto_at')->orderBy('numero')->pluck('numero')->all());
        $this->assertSame(0, MensajeTicket::query()->whereNull('autor_id')->count());
    }

    public function test_correrla_otra_vez_no_duplica_talleres_personas_ni_tickets(): void
    {
        $existente = $this->crearTaller(['nombre' => 'Bordados Xela']);

        $this->seed(DemoSoporteSeeder::class);
        $tickets = Ticket::query()->count();
        $mensajes = MensajeTicket::query()->count();
        $usuarios = Usuario::query()->count();
        $talleres = Taller::query()->count();

        $this->seed(DemoSoporteSeeder::class);

        $this->assertSame($tickets, Ticket::query()->count());
        $this->assertSame($mensajes, MensajeTicket::query()->count());
        $this->assertSame($usuarios, Usuario::query()->count());
        $this->assertSame($talleres, Taller::query()->count());

        // Un taller que ya existía (de otra semilla) se usa tal cual.
        $this->assertSame(1, Taller::query()->where('nombre', 'Bordados Xela')->count());
        $this->assertSame($existente->getKey(), Ticket::query()->where('numero', 478)->sole()->taller_id);
    }

    public function test_sin_mono_branding_no_siembra_nada_y_en_produccion_se_niega(): void
    {
        Taller::query()->where('nombre', 'Mono Branding')->delete();

        $this->seed(DemoSoporteSeeder::class);
        $this->assertSame(0, Ticket::query()->count());

        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        (new DemoSoporteSeeder)->run();
    }
}
