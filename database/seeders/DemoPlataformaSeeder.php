<?php

namespace Database\Seeders;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Acceso\GestorSesiones;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Los talleres del prototipo de «Talleres» del panel de administración, con
 * su plan, su dueño y su equipo, sus fechas de alta y de última actividad, su
 * actividad reciente y, para los activos, la producción de la semana que
 * alimenta «Capacidad y carga».
 *
 * Reutiliza lo que sembró DemoSeeder (Mono Branding, Serigrafía El Quetzal,
 * Serigrafía La Ceiba) y no duplica nombres ni correos. Es idempotente: cada
 * taller y cada pieza se busca antes de crearse. La consola corre con ámbito
 * de plataforma, por eso cada fila lleva su `taller_id`. Las fechas son
 * relativas a hoy, así la lista siempre tiene actividad reciente y talleres
 * en riesgo que mostrar.
 */
class DemoPlataformaSeeder extends Seeder
{
    /** Marca de las filas de la bitácora que siembra esta clase. */
    private const MARCA = 'plataforma';

    /**
     * Talleres que se crean (nombre, departamento, zona, NIT, alta y última
     * actividad como texto de `modify()`, plan y ciclo, dueño y equipo).
     *
     * @var list<array<string, mixed>>
     */
    private const NUEVOS = [
        [
            'nombre' => 'Bordados Xela', 'departamento' => 'Quetzaltenango', 'zona' => 'Centro', 'nit' => 'CF',
            'alta' => '-12 days', 'actividad' => '-4 hours', 'plan' => 'pro', 'ciclo' => 'prueba',
            'dueno' => ['Elena Cocón', 'elena@bordadosxela.gt'],
            'equipo' => [['Byron Sac', 'byron@bordadosxela.gt', ClaveRol::Operario]],
        ],
        [
            'nombre' => 'Uniformes del Sur', 'departamento' => 'Escuintla', 'zona' => null, 'nit' => '6612900-8',
            'alta' => '2025-11-09', 'actividad' => 'ayer 16:20', 'plan' => 'pro', 'ciclo' => 'mensual',
            'dueno' => ['Cecilia Aguilar', 'cecilia@uniformesdelsur.gt'],
            'equipo' => [
                ['Diego Marroquín', 'diego@uniformesdelsur.gt', ClaveRol::Gerente],
                ['Ilse Fuentes', 'ilse@uniformesdelsur.gt', ClaveRol::Ventas],
                ['Josué Ren', 'josue@uniformesdelsur.gt', ClaveRol::Operario],
            ],
        ],
        [
            'nombre' => 'Rotulación Pérez', 'departamento' => 'Guatemala', 'zona' => 'Villa Nueva', 'nit' => 'CF',
            'alta' => '2026-01-18', 'actividad' => '-21 days', 'plan' => 'gratis', 'ciclo' => 'sin_cobro',
            'dueno' => ['Wilson Pérez', 'wilson@rotulacionperez.gt'],
            'equipo' => [],
        ],
        [
            'nombre' => 'Promocionales Antigua', 'departamento' => 'Sacatepéquez', 'zona' => 'Antigua', 'nit' => null,
            'alta' => '-40 minutes', 'actividad' => null, 'plan' => 'gratis', 'ciclo' => 'sin_cobro',
            'dueno' => ['Rodrigo Silva', 'info@promoantigua.com'],
            'pendiente' => true,
            'equipo' => [],
        ],
    ];

    /**
     * Producción de los talleres activos: [capacidad, usadas] en horas por
     * semana de cada técnica, pedidos del mes, porcentaje de entregas tarde,
     * servicios en catálogo y clientes. Mono Branding ya la trae de
     * DemoOperacionSeeder.
     *
     * @var array<string, array{tecnicas: array<string, array{0: int, 1: int}>, pedidos: int, tarde: int, servicios: int, clientes: int}>
     */
    private const PRODUCCION = [
        'Serigrafía El Quetzal' => ['tecnicas' => ['serigrafia' => [64, 44], 'vinil' => [24, 12], 'sublimacion' => [16, 5]], 'pedidos' => 21, 'tarde' => 4, 'servicios' => 6, 'clientes' => 14],
        'Bordados Xela' => ['tecnicas' => ['bordado' => [48, 21], 'dtf' => [24, 5]], 'pedidos' => 6, 'tarde' => 0, 'servicios' => 3, 'clientes' => 5],
        'Uniformes del Sur' => ['tecnicas' => ['serigrafia' => [60, 58], 'bordado' => [52, 51], 'dtf' => [24, 20], 'vinil' => [16, 12]], 'pedidos' => 17, 'tarde' => 14, 'servicios' => 8, 'clientes' => 22],
        'Rotulación Pérez' => ['tecnicas' => ['vinil' => [40, 3]], 'pedidos' => 0, 'tarde' => 0, 'servicios' => 2, 'clientes' => 3],
    ];

    /** Horas de trabajo que lleva, como mucho, cada programación sembrada. */
    private const HORAS_POR_TRABAJO = 8;

    private CarbonImmutable $ahora;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoPlataformaSeeder no se ejecuta en producción.');
        }

        $this->ahora = CarbonImmutable::now();

        DB::transaction(function (): void {
            $this->completarExistentes();

            foreach (self::NUEVOS as $datos) {
                $this->nuevo($datos);
            }

            foreach (self::PRODUCCION as $nombre => $produccion) {
                $this->produccion($nombre, $produccion);
            }

            $this->actividad();
        });
    }

    /**
     * Mono Branding, Serigrafía El Quetzal y Serigrafía La Ceiba: ya existen;
     * se completan su actividad, su equipo y su plan.
     */
    private function completarExistentes(): void
    {
        if ($mono = $this->taller('Mono Branding')) {
            $this->ultimaActividad($mono, $this->ahora->subMinutes(12));
        }

        if ($quetzal = $this->taller('Serigrafía El Quetzal')) {
            $quetzal->forceFill(['created_at' => Carbon::parse('2024-06-04')])->save();
            $this->ultimaActividad($quetzal, $this->ahora->subHours(2));

            $this->miembro($quetzal, 'Rosa Tzoc', 'rosa@serigrafiaelquetzal.gt', ClaveRol::Ventas);
            $this->miembro($quetzal, 'Mynor Ixcot', 'mynor@serigrafiaelquetzal.gt', ClaveRol::Operario);
            $this->suscripcion($quetzal, 'pro', 'mensual');
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function nuevo(array $datos): void
    {
        $taller = $this->taller($datos['nombre']);

        if ($taller === null) {
            $taller = new Taller([
                'nombre' => $datos['nombre'],
                'departamento' => $datos['departamento'],
                'municipio_zona' => $datos['zona'],
                'nit' => $datos['nit'],
            ]);

            $taller->forceFill([
                'estado' => isset($datos['pendiente']) ? EstadoTaller::Pendiente : EstadoTaller::Activo,
                'onboarding_completado_at' => isset($datos['pendiente']) ? null : $this->ahora,
                'created_at' => $this->momento($datos['alta']),
            ])->save();

            $this->horarios($taller);
        } else {
            $this->completar($taller, $datos);
        }

        [$nombre, $correo] = $datos['dueno'];
        $pendiente = isset($datos['pendiente']);

        $this->miembro($taller, $nombre, $correo, ClaveRol::Dueno, principal: true, pendiente: $pendiente);

        foreach ($datos['equipo'] as [$nombreMiembro, $correoMiembro, $rol]) {
            $this->miembro($taller, $nombreMiembro, $correoMiembro, $rol);
        }

        if ($datos['actividad'] !== null) {
            $this->ultimaActividad($taller, $this->momento($datos['actividad']));
        }

        $this->suscripcion($taller, $datos['plan'], $datos['ciclo']);
    }

    /**
     * Un taller que sembró otra semilla (DemoSoporteSeeder crea «Bordados Xela»
     * y «Uniformes del Sur»): se le pone su fecha de alta y su NIT si le faltan.
     *
     * @param  array<string, mixed>  $datos
     */
    private function completar(Taller $taller, array $datos): void
    {
        $alta = $this->momento($datos['alta']);

        $taller->forceFill([
            'nit' => $taller->nit ?? $datos['nit'],
            'created_at' => $taller->created_at->greaterThan($alta) ? $alta : $taller->created_at,
        ])->save();
    }

    // --- Producción --------------------------------------------------------

    /**
     * Máquinas, clientes, servicios, pedidos del mes y las horas programadas
     * esta semana de un taller. Si ya tiene máquinas no hace nada.
     *
     * @param  array{tecnicas: array<string, array{0: int, 1: int}>, pedidos: int, tarde: int, servicios: int, clientes: int}  $produccion
     */
    private function produccion(string $nombre, array $produccion): void
    {
        $taller = $this->taller($nombre);

        if ($taller === null || Maquina::query()->where('taller_id', $taller->getKey())->exists()) {
            return;
        }

        $tecnicas = Tecnica::query()->pluck('id', 'clave');
        $nombres = Tecnica::query()->pluck('nombre', 'clave');
        $maquinas = [];

        foreach ($produccion['tecnicas'] as $clave => [$capacidad]) {
            $maquinas[$clave] = Maquina::query()->create([
                'taller_id' => $taller->getKey(),
                'tecnica_id' => $tecnicas[$clave],
                'nombre' => 'Equipo de '.mb_strtolower($nombres[$clave]),
                'tipo' => 'Equipo del taller',
                'horas_por_semana' => $capacidad,
            ])->getKey();
        }

        $this->catalogo($taller, $produccion['servicios'], $tecnicas[array_key_first($produccion['tecnicas'])]);
        $clientes = $this->clientes($taller, $produccion['clientes']);
        $pedidos = $this->pedidos($taller, $clientes, $produccion['pedidos'], $produccion['tarde']);

        $this->horasDeLaSemana($taller, $produccion['tecnicas'], $maquinas, $pedidos);
    }

    private function catalogo(Taller $taller, int $servicios, int $tecnica): void
    {
        $categoria = Categoria::query()->create(['taller_id' => $taller->getKey(), 'tecnica_id' => $tecnica, 'nombre' => 'Servicios del taller', 'orden' => 0]);

        for ($i = 1; $i <= $servicios; $i++) {
            Servicio::query()->create([
                'taller_id' => $taller->getKey(),
                'categoria_id' => $categoria->getKey(),
                'nombre' => "Servicio {$i}",
                'tipo_producto' => 'otro',
                'dias_produccion' => 5,
                'cantidad_minima' => 12,
            ]);
        }
    }

    /**
     * @return list<int> Ids de los clientes.
     */
    private function clientes(Taller $taller, int $cantidad): array
    {
        $ids = [];

        for ($i = 1; $i <= $cantidad; $i++) {
            $ids[] = Cliente::query()->create([
                'taller_id' => $taller->getKey(),
                'nombre' => "Cliente {$i}",
                'tipo' => 'empresa',
                'telefono' => sprintf('5560 %04d', $i),
            ])->getKey();
        }

        return $ids;
    }

    /**
     * Los pedidos del mes: los que vencieron hace unos días y llegaron a
     * tiempo y, según el porcentaje de entregas tarde, los que siguen sin
     * entregarse pasada su fecha. Un taller sin pedidos este mes trae uno
     * del mes pasado, para que haya a qué programarle las horas.
     *
     * @param  list<int>  $clientes
     * @return list<Pedido>
     */
    private function pedidos(Taller $taller, array $clientes, int $cantidad, int $tarde): array
    {
        $deEsteMes = $cantidad > 0;
        $total = max(1, $cantidad);
        $tardes = (int) round($total * $tarde / 100);
        $numero = $taller->siguiente_numero_pedido;
        $pedidos = [];

        for ($i = 0; $i < $total; $i++) {
            $tardio = $i < $tardes;
            $entrega = $deEsteMes ? $this->ahora->subDays($tardio ? 5 : 3) : $this->ahora->addDays(5);

            $pedido = new Pedido([
                'taller_id' => $taller->getKey(),
                'numero' => $numero++,
                'cliente_id' => $clientes[$i % count($clientes)],
                'fecha_entrega' => $entrega->toDateString(),
                'total_centavos' => 150_000,
            ]);
            $pedido->forceFill([
                'estado' => $tardio || ! $deEsteMes ? EstadoPedido::EnProduccion : EstadoPedido::EntregadoEnTaller,
                'entregado_at' => $tardio || ! $deEsteMes ? null : $entrega->setTime(15, 0),
                'created_at' => $deEsteMes ? $this->ahora->startOfMonth()->addMinutes(10 * ($i + 1))->min($this->ahora) : $this->ahora->subMonth(),
            ])->save();

            $pedidos[] = $pedido;
        }

        $taller->forceFill(['siguiente_numero_pedido' => $numero])->save();

        return $pedidos;
    }

    /**
     * Reparte las horas usadas de cada técnica en trabajos de lunes a sábado.
     *
     * @param  array<string, array{0: int, 1: int}>  $tecnicas
     * @param  array<string, int>  $maquinas  Clave de la técnica → id de la máquina.
     * @param  list<Pedido>  $pedidos
     */
    private function horasDeLaSemana(Taller $taller, array $tecnicas, array $maquinas, array $pedidos): void
    {
        $lunes = $this->ahora->startOfWeek();
        $n = 0;

        foreach ($tecnicas as $clave => [, $usadas]) {
            for ($restantes = $usadas; $restantes > 0; $restantes -= self::HORAS_POR_TRABAJO) {
                Programacion::query()->create([
                    'taller_id' => $taller->getKey(),
                    'pedido_id' => $pedidos[$n % count($pedidos)]->getKey(),
                    'maquina_id' => $maquinas[$clave],
                    'fecha' => $lunes->addDays($n % 6)->toDateString(),
                    'horas' => min(self::HORAS_POR_TRABAJO, $restantes),
                ]);

                $n++;
            }
        }
    }

    // --- Actividad reciente --------------------------------------------------

    /**
     * Lo que se ve en «Actividad reciente» de cada taller. La bitácora es de
     * solo inserción: se siembra una sola vez por taller, con su marca.
     */
    private function actividad(): void
    {
        $registros = [
            'Mono Branding' => [
                ['pedido.creado', 'Registró el pedido PD-1052 (70 gorras bordadas)', 'Marta Cifuentes', $this->ahora->subMinutes(12)],
                ['soporte.ticket_abierto', 'Abrió el ticket #482 sobre la bordadora', 'Paolo López', $this->ahora->subHours(3)],
                ['usuario.invitado', 'Invitó a Elder Ramírez como Operario', 'Paolo López', $this->ahora->subDays(3)],
                ['factura.pagada', 'Pagó la factura del mes', null, $this->ahora->startOfMonth()],
                ['impersonacion.iniciada', 'Julio Mendoza entró como este taller para dar soporte', 'Julio Mendoza', $this->ahora->subDays(34)->setTime(10, 14)],
            ],
            'Serigrafía El Quetzal' => [
                ['pedido.cerrado', 'Cerró 3 pedidos entregados de la semana', 'Rosa Tzoc', $this->ahora->subHours(2)],
                ['soporte.ticket_resuelto', 'Ticket #479 resuelto: escalas de precio', 'soporte Crokis', $this->ahora->subDay()],
                ['usuario.invitado', 'Agregó a Mynor Ixcot como Operario', 'Sofía Morales', $this->ahora->subDays(11)],
            ],
            'Bordados Xela' => [
                ['onboarding.completado', 'Terminó el onboarding completo', 'Elena Cocón', $this->ahora->subHours(4)],
                ['pedido.creado', 'Registró sus primeros 6 pedidos', 'Elena Cocón', $this->ahora->subHours(5)],
                ['soporte.ticket_abierto', 'Abrió el ticket #476 sobre capacidad', 'Elena Cocón', $this->ahora->subDays(2)],
            ],
            'Uniformes del Sur' => [
                ['usuario.invitado', 'Agregó 2 usuarios a su taller', 'Cecilia Aguilar', $this->ahora->subDay()->setTime(16, 20)],
                ['produccion.programado', 'Programó 5 pedidos en la agenda de producción', 'Diego Marroquín', $this->ahora->subDay()->setTime(9, 10)],
            ],
            'Rotulación Pérez' => [
                ['pedido.creado', 'Último pedido registrado (PD-0012)', 'Wilson Pérez', $this->ahora->subDays(40)],
            ],
            'Promocionales Antigua' => [
                ['usuario.invitado', 'Invitó a info@promoantigua.com a Promocionales Antigua', 'Julio Mendoza', $this->ahora->subMinutes(40)],
                ['taller.creado', 'Creó el taller Promocionales Antigua', 'Julio Mendoza', $this->ahora->subMinutes(40)],
            ],
            'Serigrafía La Ceiba' => [
                ['taller.suspendido', 'Suspendió Serigrafía La Ceiba', 'Julio Mendoza', $this->ahora->subDays(3), '9 días sin activar la cuenta'],
                ['taller.enlace_reenviado', 'Reenvió el enlace de activación a ventas@serilaceiba.gt', 'Ana Ruano', $this->ahora->subDays(5)],
                ['taller.creado', 'Creó el taller Serigrafía La Ceiba', 'Ana Ruano', Carbon::parse('2026-08-26')->setTime(11, 5)],
            ],
        ];

        foreach ($registros as $nombre => $eventos) {
            $taller = $this->taller($nombre);

            if ($taller === null || $this->tieneActividadSembrada($taller)) {
                continue;
            }

            foreach ($eventos as $fila) {
                [$evento, $descripcion, $actor, $momento, $motivo] = array_pad($fila, 5, null);

                DB::table('auditoria.registros')->insert([
                    'taller_id' => $taller->getKey(),
                    'actor_nombre' => $actor,
                    'categoria' => Str::before($evento, '.'),
                    'evento' => $evento,
                    'descripcion' => $descripcion,
                    'detalle' => $motivo !== null ? "Motivo: {$motivo}" : null,
                    'datos' => json_encode(['demo' => self::MARCA]),
                    'created_at' => $momento->toIso8601String(),
                ]);
            }
        }
    }

    private function tieneActividadSembrada(Taller $taller): bool
    {
        return DB::table('auditoria.registros')
            ->where('taller_id', $taller->getKey())
            ->whereRaw("datos->>'demo' = ?", [self::MARCA])
            ->exists();
    }

    // --- Piezas --------------------------------------------------------------

    private function taller(string $nombre): ?Taller
    {
        return Taller::query()->where('nombre', $nombre)->first();
    }

    /**
     * «-12 days», «2025-11-09» o «ayer 16:20» como instante.
     */
    private function momento(string $texto): CarbonImmutable
    {
        if (str_starts_with($texto, 'ayer ')) {
            [$hora, $minuto] = explode(':', substr($texto, 5));

            return $this->ahora->subDay()->setTime((int) $hora, (int) $minuto);
        }

        return str_starts_with($texto, '-') ? $this->ahora->modify($texto) : CarbonImmutable::parse($texto);
    }

    /**
     * Fija la última actividad solo si el taller no tiene una: así no pisa la
     * que dejaron quienes entraron de verdad.
     */
    private function ultimaActividad(Taller $taller, CarbonImmutable $momento): void
    {
        if ($taller->ultima_actividad_at === null) {
            $taller->forceFill(['ultima_actividad_at' => $momento])->save();
        }
    }

    private function horarios(Taller $taller): void
    {
        foreach (TallerHorario::DIAS as $dia => $nombre) {
            $abierto = $dia <= 6;

            TallerHorario::query()->create([
                'taller_id' => $taller->getKey(),
                'dia_semana' => $dia,
                'abierto' => $abierto,
                'desde' => $abierto ? '08:00' : null,
                'hasta' => $abierto ? ($dia === 6 ? '12:00' : '17:30') : null,
                'horas_produccion' => match (true) {
                    $dia <= 5 => 22,
                    $dia === 6 => 12,
                    default => 0,
                },
            ]);
        }
    }

    /**
     * La persona con su membresía en el taller, si todavía no la tiene. Una
     * dueña pendiente trae también su invitación sin aceptar.
     */
    private function miembro(Taller $taller, string $nombre, string $correo, ClaveRol $rol, bool $principal = false, bool $pendiente = false): void
    {
        $usuario = Usuario::query()->where('correo', $correo)->first();

        if ($usuario === null) {
            $usuario = new Usuario(['nombre' => $nombre, 'correo' => $correo]);
            $usuario->forceFill([
                'tipo' => TipoUsuario::Taller,
                'estado' => $pendiente ? EstadoUsuario::Pendiente : EstadoUsuario::Activo,
                'password' => $pendiente ? null : DemoSeeder::PASSWORD,
                'activado_at' => $pendiente ? null : $this->ahora,
            ])->save();
        }

        // Ni la misma persona ni otra con el mismo nombre (otra semilla pudo sembrarla con otro correo).
        if (Membresia::query()->where('taller_id', $taller->getKey())
            ->where(fn ($consulta) => $consulta->where('usuario_id', $usuario->getKey())
                ->orWhereHas('usuario', fn ($persona) => $persona->where('nombre', $nombre)))
            ->exists()) {
            return;
        }

        $rolDelTaller = Rol::porClave($rol);

        Membresia::query()->create([
            'taller_id' => $taller->getKey(),
            'usuario_id' => $usuario->getKey(),
            'rol_id' => $rolDelTaller->getKey(),
            'estado' => $pendiente ? EstadoMembresia::Pendiente : EstadoMembresia::Activo,
            'es_principal' => $principal,
            'aceptada_at' => $pendiente ? null : $this->ahora,
        ]);

        if ($pendiente) {
            $envio = $this->ahora->subMinutes(40);

            Invitacion::query()->create([
                'token_hash' => GestorSesiones::hash(Str::random(64)),
                'usuario_id' => $usuario->getKey(),
                'taller_id' => $taller->getKey(),
                'rol_id' => $rolDelTaller->getKey(),
                'ultimo_envio_at' => $envio,
                'expira_at' => $envio->addDays((int) config('crokis.acceso.invitacion.dias_vigencia')),
            ]);
        }
    }

    /**
     * Deja vigente la suscripción al plan pedido; si el taller estaba en otro
     * plan, cierra esa suscripción y abre la nueva.
     */
    private function suscripcion(Taller $taller, string $clavePlan, string $ciclo): void
    {
        $plan = Plan::query()->where('clave', $clavePlan)->firstOrFail();
        $vigente = Suscripcion::query()->where('taller_id', $taller->getKey())->where('vigente', true)->first();

        if ($vigente?->plan_id === $plan->getKey()) {
            return;
        }

        $vigente?->forceFill(['vigente' => false])->save();

        $hoy = $this->ahora->startOfDay();
        $enPrueba = $ciclo === 'prueba';

        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => $ciclo,
            'estado' => $enPrueba ? EstadoSuscripcion::Prueba : EstadoSuscripcion::AlDia,
            'monto_centavos' => $ciclo === 'mensual' ? $plan->precio_mensual_centavos : 0,
            'inicia_el' => $taller->created_at->startOfDay()->max($hoy->subMonths(4)),
            'proximo_cobro_el' => match ($ciclo) {
                'mensual' => $hoy->startOfMonth()->addMonth(),
                'prueba' => $taller->created_at->startOfDay()->addDays(30),
                default => null,
            },
            'prueba_termina_el' => $enPrueba ? $taller->created_at->startOfDay()->addDays(30) : null,
            'vigente' => true,
        ]);
    }
}
