<?php

namespace Database\Seeders;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Enums\TonoNotificacion;
use App\Models\Comunicacion\Notificacion;
use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\MetodoPago;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Datos de ejemplo de los prototipos, para ver el sistema funcionando en
 * local. Nunca corre en producción.
 *
 * Todas las cuentas de demostración usan la contraseña de PASSWORD.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'CrokisDemo2026';

    /**
     * Semillas opcionales, en este orden (después de DemoOperacionSeeder).
     * Cada una es idempotente y no corre en producción.
     */
    private const SEMILLAS_DE_MODULOS = [
        DemoCatalogoSeeder::class,
        DemoClientesSeeder::class,
        DemoMaquinasSeeder::class,
        DemoPedidosSeeder::class,
        DemoEntregasSeeder::class,
        DemoProduccionSeeder::class,
        DemoInventarioSeeder::class,
        DemoFinanzasSeeder::class,
        DemoReportesSeeder::class,
        DemoSoporteSeeder::class,
        DemoPlataformaSeeder::class,
        DemoPlanesSeeder::class,
        DemoConfiguracionAdminSeeder::class,
        DemoOnboardingSeeder::class,
        DemoDashboardSeeder::class,
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoSeeder no se ejecuta en producción.');
        }

        DB::transaction(function (): void {
            $this->equipoInterno();

            $paolo = $this->monoBranding();
            $this->tallerSuspendido();
            $this->personaConVariosTalleres();

            $this->notificaciones($paolo);
            $this->call(DemoOperacionSeeder::class);

            // Datos de demostración propios de cada módulo (los agrega quien porte la pantalla).
            foreach (self::SEMILLAS_DE_MODULOS as $semilla) {
                if (class_exists($semilla)) {
                    $this->call($semilla);
                }
            }
        });
    }

    private function equipoInterno(): void
    {
        $julio = $this->usuario('Julio Mendoza', 'julio@crokis.com', TipoUsuario::Interno, rolInterno: ClaveRol::SuperAdmin);
        $ana = $this->usuario('Ana Ruano', 'ana@crokis.com', TipoUsuario::Interno, rolInterno: ClaveRol::SuperAdmin);
        $carlos = $this->usuario('Carlos Batz', 'carlos@crokis.com', TipoUsuario::Interno, rolInterno: ClaveRol::Soporte);
        $fernanda = $this->usuario('Fernanda Ríos', 'fernanda@crokis.com', TipoUsuario::Interno, EstadoUsuario::Pendiente, ClaveRol::Soporte);
        $diego = $this->usuario('Diego Solís', 'diego@crokis.com', TipoUsuario::Interno, EstadoUsuario::Desactivado, ClaveRol::Soporte);

        $ana->forceFill(['ultimo_ingreso_at' => now()->subHours(2)])->save();
        $carlos->forceFill(['ultimo_ingreso_at' => now()->subMinutes(20)])->save();
        $diego->forceFill(['ultimo_ingreso_at' => now()->subMonths(4)])->save();

        $this->invitacionPendiente($fernanda, null, ClaveRol::Soporte, $julio, diasAtras: 3);
    }

    private function monoBranding(): Usuario
    {
        $taller = $this->taller([
            'nombre' => 'Mono Branding',
            'descripcion' => 'Taller de serigrafía y bordado en la ciudad de Guatemala. Uniformes, promocionales y trabajo por mayoreo.',
            'nit' => '2841902-6',
            'departamento' => 'Guatemala',
            'municipio_zona' => 'Zona 9',
            'direccion' => '5a avenida 12-40, zona 9, Guatemala',
            'radio_entrega' => '15',
            'zonas_entrega' => ['Zona 4', 'Zona 9', 'Zona 10', 'Mixco'],
            'telefono' => '2245 8890',
            'whatsapp' => '5548 2210',
            'correo' => 'hola@monobranding.gt',
        ], creado: '2023-03-12');

        $paolo = $this->usuario('Paolo López', 'paolo@monobranding.gt');
        $this->miembro($taller, $paolo, ClaveRol::Dueno, principal: true);
        $this->miembro($taller, $this->usuario('Luis Pérez', 'luis@monobranding.gt'), ClaveRol::Gerente, invitador: $paolo);
        $this->miembro($taller, $this->usuario('Marta Cifuentes', 'marta@monobranding.gt'), ClaveRol::Ventas, invitador: $paolo);
        $elder = $this->usuario('Elder Ramírez', 'elder.ramirez@gmail.com', estado: EstadoUsuario::Pendiente);
        $this->miembro($taller, $elder, ClaveRol::Operario, EstadoMembresia::Pendiente, invitador: $paolo);
        $this->invitacionPendiente($elder, $taller, ClaveRol::Operario, $paolo, diasAtras: 1);
        $this->miembro($taller, $this->usuario('Sandra Coc', 'sandra@monobranding.gt'), ClaveRol::Ventas, EstadoMembresia::Desactivado, invitador: $paolo);

        $this->horarios($taller);
        $this->plantillas($taller);
        $this->suscripcionPro($taller);

        return $paolo;
    }

    private function tallerSuspendido(): void
    {
        $taller = $this->taller([
            'nombre' => 'Serigrafía La Ceiba',
            'departamento' => 'Alta Verapaz',
            'municipio_zona' => 'Cobán',
        ], EstadoTaller::Suspendido, '2026-08-26');

        $taller->forceFill([
            'estado_previo' => EstadoTaller::Activo,
            'suspendido_at' => now()->subDays(3),
            'motivo_suspension' => '9 días sin activar la cuenta',
        ])->save();

        $this->miembro($taller, $this->usuario('Mario Cahuec', 'ventas@serilaceiba.gt'), ClaveRol::Dueno, principal: true);
        $this->suscripcionGratis($taller);
    }

    /**
     * Para probar «Elegí tu taller».
     */
    private function personaConVariosTalleres(): void
    {
        $sofia = $this->usuario('Sofía Morales', 'sofia@elquetzal.gt');

        $talleres = [
            ['Serigrafía El Quetzal', 'Guatemala', 'Zona 12', ClaveRol::Dueno, true],
            ['Bordados La Antigua', 'Sacatepéquez', 'Antigua', ClaveRol::Operario, false],
            ['Textiles Xela Print', 'Quetzaltenango', 'Quetzaltenango', ClaveRol::Ventas, false],
        ];

        foreach ($talleres as [$nombre, $departamento, $zona, $rol, $principal]) {
            $taller = $this->taller(['nombre' => $nombre, 'departamento' => $departamento, 'municipio_zona' => $zona]);

            if (! $principal) {
                $duenio = $this->usuario("Dueño de {$nombre}", 'dueno@'.str($nombre)->slug('').'.gt');
                $this->miembro($taller, $duenio, ClaveRol::Dueno, principal: true);
            }

            $this->miembro($taller, $sofia, $rol, principal: $principal);
            $this->horarios($taller);
            $this->suscripcionGratis($taller);
        }
    }

    private function notificaciones(Usuario $usuario): void
    {
        $tallerId = $usuario->membresias()->value('taller_id');

        $avisos = [
            ['pedido.atrasado', TonoNotificacion::Alerta, 'Maratón Xela pasó a atrasado: la entrega era ayer.', now()->subMinutes(20)],
            ['inventario.stock_bajo', TonoNotificacion::Aviso, 'Queda poca tinta blanca plastisol (3 de 20 galones).', now()->subHours(2)],
            ['mockup.aprobado', TonoNotificacion::Exito, 'Cervecería Zona 4 aprobó el mockup de las gorras.', now()->subDay()->setTime(17, 12)],
        ];

        foreach ($avisos as [$tipo, $tono, $titulo, $momento]) {
            $notificacion = new Notificacion(['usuario_id' => $usuario->getKey(), 'taller_id' => $tallerId, 'tipo' => $tipo, 'tono' => $tono, 'titulo' => $titulo]);
            $notificacion->forceFill(['created_at' => $momento, 'leida_at' => $tono === TonoNotificacion::Exito ? $momento : null])->save();
        }
    }

    // --- Piezas ------------------------------------------------------------

    private function usuario(
        string $nombre,
        string $correo,
        TipoUsuario $tipo = TipoUsuario::Taller,
        EstadoUsuario $estado = EstadoUsuario::Activo,
        ?ClaveRol $rolInterno = null,
    ): Usuario {
        $usuario = new Usuario(['nombre' => $nombre, 'correo' => $correo]);
        $activo = $estado !== EstadoUsuario::Pendiente;

        $usuario->forceFill([
            'tipo' => $tipo,
            'estado' => $estado,
            'password' => $activo ? self::PASSWORD : null,
            'activado_at' => $activo ? now() : null,
            'rol_interno_id' => $rolInterno !== null ? Rol::porClave($rolInterno)->getKey() : null,
        ])->save();

        return $usuario;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function taller(array $datos, EstadoTaller $estado = EstadoTaller::Activo, ?string $creado = null): Taller
    {
        $taller = new Taller($datos);

        $taller->forceFill([
            'estado' => $estado,
            'onboarding_completado_at' => now(),
            'created_at' => $creado !== null ? Carbon::parse($creado) : now(),
        ])->save();

        return $taller;
    }

    private function miembro(
        Taller $taller,
        Usuario $usuario,
        ClaveRol $rol,
        EstadoMembresia $estado = EstadoMembresia::Activo,
        bool $principal = false,
        ?Usuario $invitador = null,
    ): Membresia {
        return Membresia::query()->create([
            'taller_id' => $taller->getKey(),
            'usuario_id' => $usuario->getKey(),
            'rol_id' => Rol::porClave($rol)->getKey(),
            'estado' => $estado,
            'es_principal' => $principal,
            'invitado_por_id' => $invitador?->getKey(),
            'aceptada_at' => $estado === EstadoMembresia::Pendiente ? null : now(),
        ]);
    }

    /**
     * Invitación sin aceptar, para que «Reenviar» tenga sobre qué actuar. El
     * token es aleatorio y no se guarda en ningún lado: el enlace original
     * de esta invitación de demostración no existe.
     */
    private function invitacionPendiente(Usuario $usuario, ?Taller $taller, ClaveRol $rol, Usuario $invitador, int $diasAtras): void
    {
        $envio = now()->subDays($diasAtras);

        Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash(Str::random(64)),
            'usuario_id' => $usuario->getKey(),
            'taller_id' => $taller?->getKey(),
            'rol_id' => Rol::porClave($rol)->getKey(),
            'invitado_por_id' => $invitador->getKey(),
            'ultimo_envio_at' => $envio,
            'expira_at' => $envio->copy()->addDays((int) config('crokis.acceso.invitacion.dias_vigencia')),
        ]);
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

    private function plantillas(Taller $taller): void
    {
        $plantillas = [
            'confirmado' => ['Pedido confirmado', 'Hola {cliente}, recibimos tu pedido {pedido} de {producto}. Lo tenemos programado para entregar el {fecha}. Cualquier cambio nos avisás.'],
            'produccion' => ['En producción', 'Hola {cliente}, tu pedido {pedido} ya entró a producción en {taller}. Seguimos con la fecha de entrega del {fecha}.'],
            'listo' => ['Listo para entrega', 'Hola {cliente}, tu pedido {pedido} ya está listo. Podés pasar a recogerlo a {taller} o decinos si preferís que lo llevemos.'],
            'saldo' => ['Recordatorio de saldo', 'Hola {cliente}, te recordamos que el pedido {pedido} tiene un saldo pendiente de {saldo}. Gracias por tu preferencia.'],
        ];

        foreach ($plantillas as $clave => [$etiqueta, $texto]) {
            PlantillaMensaje::query()->create(['taller_id' => $taller->getKey(), 'clave' => $clave, 'etiqueta' => $etiqueta, 'texto' => $texto]);
        }
    }

    private function suscripcionGratis(Taller $taller): void
    {
        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => Plan::query()->where('clave', Plan::CLAVE_GRATIS)->value('id'),
            'ciclo' => 'sin_cobro',
            'estado' => EstadoSuscripcion::AlDia,
            'monto_centavos' => 0,
            'inicia_el' => $taller->created_at,
        ]);
    }

    private function suscripcionPro(Taller $taller): void
    {
        $plan = Plan::query()->where('clave', 'pro')->firstOrFail();
        $inicioDeMes = now()->startOfMonth();

        $suscripcion = Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => 'mensual',
            'estado' => EstadoSuscripcion::AlDia,
            'monto_centavos' => $plan->precio_mensual_centavos,
            'inicia_el' => $inicioDeMes->copy()->subMonths(4),
            'proximo_cobro_el' => $inicioDeMes->copy()->addMonth(),
        ]);

        MetodoPago::query()->create([
            'taller_id' => $taller->getKey(),
            'marca' => 'visa',
            'ultimos4' => '4242',
            'mes_vence' => 9,
            'anio_vence' => 2028,
            'nombre_titular' => 'Paolo López',
            'principal' => true,
        ]);

        // Q 349.00 + 12 % de IVA = Q 390.88, cuatro meses hacia atrás.
        $iva = (int) round($plan->precio_mensual_centavos * 0.12);

        for ($mes = 0; $mes < 4; $mes++) {
            $fecha = $inicioDeMes->copy()->subMonths($mes);

            Factura::query()->create([
                'taller_id' => $taller->getKey(),
                'suscripcion_id' => $suscripcion->getKey(),
                'fecha' => $fecha,
                'concepto' => "{$plan->nombre} — {$fecha->translatedFormat('F')}",
                'nit' => $taller->nit,
                'subtotal_centavos' => $plan->precio_mensual_centavos,
                'iva_centavos' => $iva,
                'total_centavos' => $plan->precio_mensual_centavos + $iva,
                'estado' => 'pagada',
                'pagada_at' => $fecha,
            ]);
        }
    }
}
