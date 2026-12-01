<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Livewire\Admin\Talleres;
use App\Livewire\Admin\TalleresCrear;
use App\Livewire\Admin\TalleresDetalle;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Acceso\GestorSesiones;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lo común de las pruebas de Talleres del panel de administración: planes,
 * talleres con su dueño y su suscripción, máquinas con horas programadas y
 * las pantallas ya cargadas. Fechas fijas: miércoles 9 de septiembre de 2026.
 */
abstract class PruebaDeTalleres extends TestCase
{
    private int $numeroDePedido = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
    }

    protected function plan(string $clave): Plan
    {
        $planes = [
            'gratis' => ['nombre' => 'Gratis', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0, 'limite_usuarios' => 2, 'limite_pedidos_mes' => 20, 'es_base' => true, 'orden' => 0],
            'pro' => ['nombre' => 'Crokis Pro · Taller', 'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000, 'orden' => 1],
            'multi' => ['nombre' => 'Crokis Pro · Multitaller', 'precio_mensual_centavos' => 59_900, 'precio_anual_centavos' => 599_000, 'limite_talleres' => 5, 'visible' => false, 'orden' => 2],
        ];

        return Plan::query()->firstOrCreate(['clave' => $clave], $planes[$clave]);
    }

    /**
     * Un taller con su dueño principal y su suscripción vigente.
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function tallerDe(string $nombre, array $atributos = [], string $plan = 'gratis', string $ciclo = 'sin_cobro'): Taller
    {
        $taller = Taller::factory()->create(['nombre' => $nombre, ...$atributos]);

        $this->crearMiembro($taller, ClaveRol::Dueno, principal: true);
        $this->suscribir($taller, $plan, $ciclo);

        return $taller;
    }

    protected function suscribir(Taller $taller, string $plan, string $ciclo = 'sin_cobro', bool $vigente = true): Suscripcion
    {
        $plan = $this->plan($plan);

        return Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => $ciclo,
            'estado' => $ciclo === 'prueba' ? EstadoSuscripcion::Prueba : EstadoSuscripcion::AlDia,
            'monto_centavos' => $ciclo === 'mensual' ? $plan->precio_mensual_centavos : 0,
            'inicia_el' => now()->toDateString(),
            'prueba_termina_el' => $ciclo === 'prueba' ? now()->addDays(18)->toDateString() : null,
            'vigente' => $vigente,
        ]);
    }

    /**
     * Un taller cuyo dueño todavía no activó su cuenta, con su invitación enviada hace `$dias`.
     */
    protected function tallerPendiente(string $nombre, int $dias = 2): Taller
    {
        $taller = Taller::factory()->pendiente()->create(['nombre' => $nombre]);
        $dueno = Usuario::factory()->pendiente()->create()->refresh();

        $this->crearMiembro($taller, ClaveRol::Dueno, EstadoMembresia::Pendiente, principal: true, usuario: $dueno);
        $this->suscribir($taller, 'gratis');

        Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash('token-'.$taller->getKey()),
            'usuario_id' => $dueno->getKey(),
            'taller_id' => $taller->getKey(),
            'rol_id' => Rol::porClave(ClaveRol::Dueno)->getKey(),
            'envios' => 1,
            'ultimo_envio_at' => now()->subDays($dias),
            'expira_at' => now()->addDays(7 - $dias),
        ]);

        return $taller;
    }

    protected function tecnica(string $clave): Tecnica
    {
        $nombres = ['serigrafia' => 'Serigrafía', 'bordado' => 'Bordado', 'dtf' => 'Transfer DTF', 'sublimacion' => 'Sublimación', 'vinil' => 'Vinil textil'];

        return Tecnica::query()->firstOrCreate(
            ['clave' => $clave],
            ['nombre' => $nombres[$clave], 'orden' => array_search($clave, array_keys($nombres), true), 'activa' => true],
        );
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function maquina(Taller $taller, string $tecnica, int $horas, array $atributos = []): Maquina
    {
        return Maquina::query()->create([
            'taller_id' => $taller->getKey(),
            'tecnica_id' => $this->tecnica($tecnica)->getKey(),
            'nombre' => 'Equipo de '.$tecnica,
            'tipo' => 'Equipo',
            'horas_por_semana' => $horas,
            ...$atributos,
        ]);
    }

    /**
     * Un pedido del taller y, si se pide, un trabajo de esas horas en la máquina.
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function pedido(Taller $taller, array $atributos = [], string $estado = 'en_produccion'): Pedido
    {
        $cliente = Cliente::query()->firstOrCreate(['taller_id' => $taller->getKey(), 'nombre' => 'Cliente'], ['telefono' => '5550 1001']);

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => $this->numeroDePedido++,
            'cliente_id' => $cliente->getKey(),
            'fecha_entrega' => '2026-09-20',
        ]);
        $pedido->forceFill(['estado' => $estado, ...$atributos])->save();

        return $pedido;
    }

    protected function trabajo(Taller $taller, Maquina $maquina, string $fecha, int $horas): Programacion
    {
        return Programacion::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $this->pedido($taller)->getKey(),
            'maquina_id' => $maquina->getKey(),
            'fecha' => $fecha,
            'horas' => $horas,
        ]);
    }

    /**
     * Programa `$horas` horas en la máquina ese día, en los trabajos que haga falta (cada uno de hasta 24 h).
     */
    protected function horas(Taller $taller, Maquina $maquina, string $fecha, int $horas): void
    {
        for ($restantes = $horas; $restantes > 0; $restantes -= 24) {
            $this->trabajo($taller, $maquina, $fecha, min(24, $restantes));
        }
    }

    protected function registro(Taller $taller, string $evento, string $descripcion, ?string $actor = null, ?string $cuando = null): RegistroAuditoria
    {
        $registro = new RegistroAuditoria([
            'taller_id' => $taller->getKey(),
            'actor_nombre' => $actor,
            'categoria' => 'taller',
            'evento' => $evento,
            'descripcion' => $descripcion,
        ]);
        $registro->forceFill(['created_at' => $cuando ?? now()])->save();

        return $registro;
    }

    protected function darPermisosASoporte(string ...$claves): void
    {
        Rol::porClave(ClaveRol::Soporte)->sincronizarPermisos(
            Permiso::query()->whereIn('clave', $claves)->pluck('id')->all(),
        );
    }

    protected function lista(Usuario $interno, string $vista = 'lista'): Testable
    {
        $this->actingAs($interno);

        return Livewire::withoutLazyLoading()->test(Talleres::class, ['vista' => $vista]);
    }

    protected function detalle(Usuario $interno, Taller $taller): Testable
    {
        $this->actingAs($interno);

        return Livewire::test(TalleresDetalle::class, ['taller' => $taller]);
    }

    protected function crear(Usuario $interno): Testable
    {
        $this->actingAs($interno);

        return Livewire::test(TalleresCrear::class);
    }
}
