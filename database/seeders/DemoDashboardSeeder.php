<?php

namespace Database\Seeders;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * La historia que necesita el dashboard del panel admin y que las demás
 * semillas no traen: talleres creados mes a mes (la gráfica «Talleres nuevos
 * por mes») e invitaciones pendientes de distintas edades. Complementa lo que
 * sembraron DemoSeeder y DemoPlataformaSeeder sin tocarlo.
 *
 * Es idempotente: cada taller se busca por nombre y, si ya existe, no se
 * toca; las invitaciones pendientes solo se completan hasta PENDIENTES_DESEADOS.
 * La consola corre con ámbito de plataforma, por eso cada fila lleva su
 * `taller_id`. Las fechas son relativas a hoy. Nunca corre en producción.
 */
class DemoDashboardSeeder extends Seeder
{
    /** Cuántos talleres con invitación pendiente debe haber en total. */
    private const PENDIENTES_DESEADOS = 4;

    /**
     * Talleres de meses pasados: nombre, departamento, zona, dueño, meses atrás
     * y día del mes en que se crearon.
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string, 4: int, 5: int}>
     */
    private const HISTORIA = [
        ['Serigrafía San Pedro', 'San Marcos', 'San Pedro', 'Hugo Tzul', 7, 9],
        ['Bordados Cobán', 'Alta Verapaz', 'Cobán', 'Lidia Pop', 6, 4],
        ['Uniformes Zona 18', 'Guatemala', 'Zona 18', 'Marvin Sic', 6, 21],
        ['Sublimados Zacapa', 'Zacapa', 'Zacapa', 'Carmen Ordóñez', 5, 12],
        ['Textiles Jalapa', 'Jalapa', 'Jalapa', 'Rubén Estrada', 4, 3],
        ['Promocionales Mazatenango', 'Suchitepéquez', 'Mazatenango', 'Gladys Barrios', 4, 15],
        ['Vinil Express', 'Guatemala', 'Mixco', 'Andrés Lemus', 4, 26],
        ['Estampados Totonicapán', 'Totonicapán', 'Totonicapán', 'Rosario Vásquez', 3, 7],
        ['Rótulos Huehuetenango', 'Huehuetenango', 'Huehuetenango', 'Édgar Morales', 3, 19],
        ['Transfer Print Gt', 'Guatemala', 'Zona 11', 'Mónica Reyes', 2, 2],
        ['Bordados Sololá', 'Sololá', 'Sololá', 'Tomás Ixcoy', 2, 13],
        ['Serigrafía Chiquimula', 'Chiquimula', 'Chiquimula', 'Alma Cardona', 2, 24],
        ['Uniformes Flores', 'Petén', 'Flores', 'Selvin Chocooj', 1, 6],
        ['Impresos Retalhuleu', 'Retalhuleu', 'Retalhuleu', 'Berta Ajú', 1, 18],
    ];

    /**
     * Talleres con la invitación sin aceptar: nombre, departamento, zona,
     * dueño, correo del dueño y días desde que se mandó el enlace.
     *
     * @var list<array{0: string, 1: string, 2: string|null, 3: string, 4: string, 5: int}>
     */
    private const PENDIENTES = [
        ['Estampados Chimaltenango', 'Chimaltenango', 'Chimaltenango', 'Iván Colop', 'ventas@estampadoschimal.gt', 3],
        ['Textiles Santa Lucía', 'Escuintla', 'Santa Lucía Cotzumalguapa', 'Dora Alvarado', 'info@textilessantalucia.gt', 9],
        ['Bordados Petén', 'Petén', 'San Benito', 'Julián Caal', 'contacto@bordadospeten.gt', 14],
    ];

    private CarbonImmutable $ahora;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoDashboardSeeder no se ejecuta en producción.');
        }

        $this->ahora = CarbonImmutable::now();

        DB::transaction(function (): void {
            $this->historia();
            $this->pendientes();
        });
    }

    private function historia(): void
    {
        foreach (self::HISTORIA as [$nombre, $departamento, $zona, $dueno, $mesesAtras, $dia]) {
            if ($this->existe($nombre)) {
                continue;
            }

            $alta = $this->ahora->startOfMonth()->subMonthsNoOverflow($mesesAtras)->setDay($dia)->setTime(10, 0);
            $taller = $this->crear($nombre, $departamento, $zona, EstadoTaller::Activo, $alta);

            $taller->forceFill([
                'onboarding_completado_at' => $alta->addDays(2),
                'ultima_actividad_at' => $this->ahora->subDays($dia % 9 + 1),
            ])->save();

            $this->dueno($taller, $dueno, $this->correoDe($nombre), EstadoMembresia::Activo);
            $this->suscripcionGratis($taller);
            $this->horarios($taller);
        }
    }

    private function pendientes(): void
    {
        $pendientes = Taller::query()->where('estado', EstadoTaller::Pendiente)->count();

        foreach (self::PENDIENTES as [$nombre, $departamento, $zona, $dueno, $correo, $dias]) {
            if ($pendientes >= self::PENDIENTES_DESEADOS) {
                return;
            }

            if ($this->existe($nombre)) {
                continue;
            }

            $envio = $this->ahora->subDays($dias)->setTime(9, 30);
            $taller = $this->crear($nombre, $departamento, $zona, EstadoTaller::Pendiente, $envio);

            $usuario = $this->dueno($taller, $dueno, $correo, EstadoMembresia::Pendiente);
            $this->suscripcionGratis($taller);
            $this->invitacion($taller, $usuario, $envio);

            $pendientes++;
        }
    }

    private function existe(string $nombre): bool
    {
        return Taller::query()->where('nombre', $nombre)->exists();
    }

    private function crear(string $nombre, string $departamento, ?string $zona, EstadoTaller $estado, CarbonImmutable $alta): Taller
    {
        $taller = new Taller(['nombre' => $nombre, 'departamento' => $departamento, 'municipio_zona' => $zona]);

        $taller->forceFill(['estado' => $estado, 'created_at' => $alta, 'updated_at' => $alta])->save();

        return $taller;
    }

    /**
     * El dueño del taller: su cuenta (activa, o pendiente hasta que acepte) y su membresía principal.
     */
    private function dueno(Taller $taller, string $nombre, string $correo, EstadoMembresia $estado): Usuario
    {
        $activo = $estado === EstadoMembresia::Activo;

        $usuario = Usuario::query()->where('correo', $correo)->first() ?? new Usuario(['nombre' => $nombre, 'correo' => $correo]);

        if (! $usuario->exists) {
            $usuario->forceFill([
                'tipo' => TipoUsuario::Taller,
                'estado' => $activo ? EstadoUsuario::Activo : EstadoUsuario::Pendiente,
                'password' => $activo ? DemoSeeder::PASSWORD : null,
                'activado_at' => $activo ? $taller->created_at : null,
            ])->save();
        }

        Membresia::query()->create([
            'taller_id' => $taller->getKey(),
            'usuario_id' => $usuario->getKey(),
            'rol_id' => Rol::porClave(ClaveRol::Dueno)->getKey(),
            'estado' => $estado,
            'es_principal' => true,
            'aceptada_at' => $activo ? $taller->created_at : null,
        ]);

        return $usuario;
    }

    /**
     * Invitación sin aceptar. El token es aleatorio y no se guarda: el enlace
     * original de esta invitación de demostración no existe (se puede reenviar).
     */
    private function invitacion(Taller $taller, Usuario $dueno, CarbonImmutable $envio): void
    {
        Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash(Str::random(64)),
            'usuario_id' => $dueno->getKey(),
            'taller_id' => $taller->getKey(),
            'rol_id' => Rol::porClave(ClaveRol::Dueno)->getKey(),
            'ultimo_envio_at' => $envio,
            'expira_at' => $envio->addDays((int) config('crokis.acceso.invitacion.dias_vigencia')),
        ]);
    }

    private function suscripcionGratis(Taller $taller): void
    {
        $plan = Plan::query()->where('clave', Plan::CLAVE_GRATIS)->first();

        if ($plan === null) {
            return;
        }

        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => 'sin_cobro',
            'estado' => EstadoSuscripcion::AlDia,
            'monto_centavos' => 0,
            'inicia_el' => $taller->created_at,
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

    /**
     * «Serigrafía San Pedro» → «contacto@serigrafiasanpedro.gt».
     */
    private function correoDe(string $nombre): string
    {
        return 'contacto@'.Str::slug($nombre, '').'.gt';
    }
}
