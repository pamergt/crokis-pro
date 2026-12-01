<?php

namespace Database\Seeders;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * «Textiles Mixco»: un taller recién activado con el asistente de alta a
 * medias, para ver «Onboarding» funcionando. Ya pasó por «Datos del taller»,
 * «Técnicas» y «Capacidad» (serigrafía, transfer y bordado) y se quedó en
 * «Máquinas»: todavía no tiene máquinas, equipo ni documento de verificación.
 *
 * Su dueña entra con `gerencia@textilesmixco.gt` y la contraseña de
 * demostración. Es idempotente: si el taller ya existe no toca nada. La
 * consola corre con ámbito de plataforma, por eso cada fila lleva su `taller_id`.
 */
class DemoOnboardingSeeder extends Seeder
{
    private const TALLER = 'Textiles Mixco';

    private const CORREO = 'gerencia@textilesmixco.gt';

    /** Clave de la técnica → piezas por semana y límites. */
    private const CAPACIDADES = [
        'serigrafia' => [1200, [['Máx. colores', '6']]],
        'dtf' => [900, [['Ancho máx.', '58 cm']]],
        'bordado' => [600, [['Área máx.', '20 x 30 cm'], ['Máx. hilos', '12']]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoOnboardingSeeder no se ejecuta en producción.');
        }

        if (Taller::query()->where('nombre', self::TALLER)->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $taller = $this->taller();
            $this->duena($taller);
            $this->suscripcion($taller);
            $this->capacidades($taller);
        });
    }

    private function taller(): Taller
    {
        $taller = new Taller([
            'nombre' => self::TALLER,
            'departamento' => 'Guatemala',
            'municipio_zona' => 'Mixco',
            'direccion' => '4a calle 8-32, zona 1, Mixco, Guatemala',
            'radio_entrega' => '15',
            'telefono' => '5512 8890',
        ]);

        $taller->mergeCasts(['onboarding_tecnicas' => 'array']);
        $taller->forceFill([
            'estado' => EstadoTaller::Activo,
            'horario_texto' => 'Lunes a viernes, 8:00 a 17:00',
            'onboarding_paso' => 'maquinas',
            'onboarding_tecnicas' => array_keys(self::CAPACIDADES),
        ])->save();

        return $taller;
    }

    private function duena(Taller $taller): void
    {
        $usuario = new Usuario(['nombre' => 'Daniela Estrada', 'correo' => self::CORREO]);

        $usuario->forceFill([
            'tipo' => TipoUsuario::Taller,
            'estado' => EstadoUsuario::Activo,
            'password' => DemoSeeder::PASSWORD,
            'activado_at' => now(),
        ])->save();

        Membresia::query()->create([
            'taller_id' => $taller->getKey(),
            'usuario_id' => $usuario->getKey(),
            'rol_id' => Rol::porClave(ClaveRol::Dueno)->getKey(),
            'estado' => EstadoMembresia::Activo,
            'es_principal' => true,
            'aceptada_at' => now(),
        ]);
    }

    private function suscripcion(Taller $taller): void
    {
        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => Plan::query()->where('clave', Plan::CLAVE_GRATIS)->value('id'),
            'ciclo' => 'sin_cobro',
            'estado' => EstadoSuscripcion::AlDia,
            'monto_centavos' => 0,
            'inicia_el' => now(),
        ]);
    }

    private function capacidades(Taller $taller): void
    {
        $tecnicas = Tecnica::query()->whereIn('clave', array_keys(self::CAPACIDADES))->pluck('id', 'clave');

        foreach (self::CAPACIDADES as $clave => [$piezas, $limites]) {
            CapacidadTecnica::query()->create([
                'taller_id' => $taller->getKey(),
                'tecnica_id' => $tecnicas[$clave],
                'declarada_piezas_semana' => $piezas,
                'limites' => $limites,
            ]);
        }
    }
}
