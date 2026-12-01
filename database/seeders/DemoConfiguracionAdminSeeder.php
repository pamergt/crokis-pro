<?php

namespace Database\Seeders;

use App\Models\Comunicacion\EnvioCorreo;
use App\Models\Comunicacion\PlantillaCorreo;
use App\Models\Plataforma\FeatureFlag;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Datos de ejemplo de Configuración del panel admin, los que dibuja el
 * prototipo. Nunca corre en producción. Completa lo que sembró
 * `CatalogosSeeder` (no lo duplica) y es idempotente:
 *
 *  - Les pone a los tres correos críticos la nota del diseño, si no tienen.
 *  - Reparte «Multitaller en una cuenta» entre dos talleres en prueba, si no tiene ninguno.
 *  - Deja correos enviados en el mes (14 de activación, 8 de recuperar…), si hay pocos.
 *  - Deja registros de ejemplo en la bitácora SOLO si casi no tiene actividad de
 *    plataforma (menos de ocho registros de los tipos de Auditoría). La
 *    bitácora es de solo inserción: este seeder nunca la limpia, y una vez que
 *    hay actividad real no vuelve a agregar nada.
 */
class DemoConfiguracionAdminSeeder extends Seeder
{
    private const NOTAS = [
        'activacion' => 'Es el correo del alta: sin él, el taller no puede entrar por primera vez.',
        'recuperar' => 'No se puede apagar: es parte del acceso a la cuenta.',
        'invitacion' => 'Lo usan los talleres al invitar a su propio equipo.',
    ];

    /** Con tantos correos ya enviados en el mes no se agregan los de ejemplo. */
    private const ENVIOS_MINIMOS = 20;

    /** Con tanta actividad de plataforma ya anotada no se agregan los registros de ejemplo. */
    private const ACTIVIDAD_MINIMA = 8;

    /** Envíos de este mes por plantilla (los del prototipo). */
    private const ENVIOS_DEL_MES = ['activacion' => 14, 'recuperar' => 8, 'invitacion' => 11, 'stock' => 46, 'entrega' => 132, 'soporte' => 23];

    /** Talleres que prueban «Multitaller en una cuenta». */
    private const TALLERES_EN_PRUEBA = ['Serigrafía El Quetzal', 'Bordados La Antigua'];

    /** Eventos que ya cuentan como actividad de plataforma. */
    private const EVENTOS_DE_PLATAFORMA = ['taller.creado', 'taller.suspendido', 'taller.reactivado', 'taller.plan_cambiado'];

    /**
     * Registros de ejemplo: evento, actor (correo), minutos hacia atrás, taller (nombre, si existe),
     * descripción, detalle y datos. Del más nuevo al más viejo.
     *
     * @var list<array{0: string, 1: string, 2: int, 3: string|null, 4: string, 5: string|null, 6: array<string, mixed>}>
     */
    private const REGISTROS = [
        ['impersonacion.terminada', 'carlos@crokis.com', 38, 'Mono Branding', 'Salió de Mono Branding', 'Estuvo 14 min.', ['minutos' => 14, 'motivo' => 'ticket #482 sobre la bordadora']],
        ['impersonacion.iniciada', 'carlos@crokis.com', 52, 'Mono Branding', 'Entró como Mono Branding', 'Motivo: ticket #482 sobre la bordadora', ['minutos' => 30, 'motivo' => 'ticket #482 sobre la bordadora']],
        ['taller.creado', 'julio@crokis.com', 95, 'Promocionales Antigua', 'Creó el taller Promocionales Antigua', 'Plan Gratis · admin: Rodrigo Silva (info@promoantigua.com)', []],
        ['taller.plan_cambiado', 'ana@crokis.com', 130, 'Bordados Xela', 'Cambió el plan de Bordados Xela', 'De Gratis a Crokis Pro · Taller (prueba 30 días)', []],
        ['interno.invitado', 'julio@crokis.com', 22 * 60, null, 'Invitó a Fernanda Ríos al equipo interno', 'Rol: Soporte · fernanda@crokis.com', []],
        ['configuracion.flag', 'julio@crokis.com', 23 * 60, null, 'Apagó la función «Multitaller en una cuenta»', 'cuenta.multitaller', ['clave' => 'cuenta.multitaller']],
        ['impersonacion.iniciada', 'ana@crokis.com', 28 * 60, 'Uniformes del Sur', 'Entró como Uniformes del Sur', 'Motivo: revisar el cobro vencido del mes', ['minutos' => 30, 'motivo' => 'revisar el cobro vencido del mes']],
        ['impersonacion.terminada', 'ana@crokis.com', 28 * 60 - 6, 'Uniformes del Sur', 'Salió de Uniformes del Sur', 'Estuvo 6 min.', ['minutos' => 6, 'motivo' => 'revisar el cobro vencido del mes']],
        ['taller.suspendido', 'julio@crokis.com', 3 * 24 * 60, 'Serigrafía La Ceiba', 'Suspendió el taller Serigrafía La Ceiba', 'Motivo: 9 días sin activar la cuenta', ['motivo' => '9 días sin activar la cuenta']],
        ['taller.creado', 'ana@crokis.com', 5 * 24 * 60, 'Textiles Mixco', 'Creó el taller Textiles Mixco', 'Plan Gratis · admin: Karla Godínez (gerencia@textilesmixco.gt)', []],
        ['impersonacion.iniciada', 'carlos@crokis.com', 6 * 24 * 60, 'Serigrafía El Quetzal', 'Entró como Serigrafía El Quetzal', 'Motivo: ticket #474 sobre escalas de precio', ['minutos' => 30, 'motivo' => 'ticket #474 sobre escalas de precio']],
        ['taller.plan_cambiado', 'carlos@crokis.com', 12 * 24 * 60, 'Gráficas Petén', 'Cambió el plan de Gráficas Petén', 'De Crokis Pro · Taller a cancelado, a pedido del taller', []],
        ['interno.desactivado', 'julio@crokis.com', 40 * 24 * 60, null, 'Desactivó a Diego Solís', 'Dejó el equipo · rol Soporte', []],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoConfiguracionAdminSeeder no se ejecuta en producción.');
        }

        DB::transaction(function (): void {
            $this->notasDeLosCorreosCriticos();
            $this->multitallerEnPrueba();
            $this->enviosDelMes();
            $this->registrosDeAuditoria();
        });
    }

    private function notasDeLosCorreosCriticos(): void
    {
        foreach (self::NOTAS as $clave => $nota) {
            PlantillaCorreo::query()->where('clave', $clave)->whereNull('nota')->update(['nota' => $nota]);
        }
    }

    private function multitallerEnPrueba(): void
    {
        $flag = FeatureFlag::query()->where('clave', 'cuenta.multitaller')->where('alcance', FeatureFlag::ALCANCE_TALLERES)->first();

        if ($flag === null || $flag->talleres()->exists()) {
            return;
        }

        $flag->talleres()->sync(Taller::query()->whereIn('nombre', self::TALLERES_EN_PRUEBA)->pluck('id')->all());
    }

    private function enviosDelMes(): void
    {
        if (EnvioCorreo::query()->where('created_at', '>=', now()->startOfMonth())->count() >= self::ENVIOS_MINIMOS) {
            return;
        }

        $plantillas = PlantillaCorreo::query()->pluck('id', 'clave');
        $dias = max(1, (int) now()->day);
        $filas = [];

        foreach (self::ENVIOS_DEL_MES as $clave => $cantidad) {
            for ($n = 0; $n < $cantidad; $n++) {
                $filas[] = [
                    'plantilla_id' => $plantillas[$clave] ?? null,
                    'clave' => $clave,
                    'taller_id' => null,
                    'destinatario' => 'demo@crokis.com',
                    'estado' => 'enviado',
                    'es_prueba' => false,
                    'created_at' => now()->startOfMonth()->addMinutes(($n * 997) % ($dias * 24 * 60)),
                ];
            }
        }

        DB::table('comunicacion.envios_correo')->insert($filas);
    }

    private function registrosDeAuditoria(): void
    {
        $actividad = DB::table('auditoria.registros')
            ->where(fn ($consulta) => $consulta->whereIn('evento', self::EVENTOS_DE_PLATAFORMA)->orWhere('evento', 'like', 'impersonacion.%')->orWhere('evento', 'like', 'interno.%'))
            ->count();

        if ($actividad >= self::ACTIVIDAD_MINIMA) {
            return;
        }

        $actores = Usuario::query()->whereIn('correo', array_unique(array_column(self::REGISTROS, 1)))->pluck('nombre', 'correo');
        $talleres = Taller::query()->pluck('id', 'nombre');

        $filas = [];

        foreach (self::REGISTROS as [$evento, $correo, $minutos, $taller, $descripcion, $detalle, $datos]) {
            $filas[] = [
                'taller_id' => $taller !== null ? ($talleres[$taller] ?? null) : null,
                'usuario_id' => Usuario::query()->where('correo', $correo)->value('id'),
                'actor_nombre' => $actores[$correo] ?? null,
                'categoria' => self::categoriaDe($evento),
                'evento' => $evento,
                'descripcion' => $descripcion,
                'detalle' => $detalle,
                'datos' => $datos === [] ? null : json_encode($datos),
                'created_at' => now()->subMinutes($minutos),
            ];
        }

        DB::table('auditoria.registros')->insert($filas);
    }

    /**
     * La categoría con que cada módulo guarda el evento en la bitácora.
     */
    private static function categoriaDe(string $evento): string
    {
        return match (true) {
            $evento === 'taller.plan_cambiado' => 'plan',
            str_starts_with($evento, 'impersonacion.') => 'impersonacion',
            str_starts_with($evento, 'taller.') => 'taller',
            default => 'interno',
        };
    }
}
