<?php

namespace Database\Seeders;

use App\Enums\EstadoTaller;
use App\Models\Catalogo\Tecnica;
use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Rol;
use App\Services\Taller\ConfiguracionDelTaller;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Database\Seeders\VisonDigital\Avisos;
use Database\Seeders\VisonDigital\Azar;
use Database\Seeders\VisonDigital\CatalogoCorporativo;
use Database\Seeders\VisonDigital\Clientes;
use Database\Seeders\VisonDigital\Equipo;
use Database\Seeders\VisonDigital\Existencias;
use Database\Seeders\VisonDigital\Gastos;
use Database\Seeders\VisonDigital\Nit;
use Database\Seeders\VisonDigital\Pedidos;
use Database\Seeders\VisonDigital\Planta;
use Database\Seeders\VisonDigital\Plaza;
use Database\Seeders\VisonDigital\Sucursal;
use Database\Seeders\VisonDigital\Suscripcion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Demostración de una empresa con varias sucursales: «Visón Digital», un
 * negocio de impresión digital y personalización textil y promocional. Cada
 * sucursal es un taller de Crokis (un tenant aislado) y las mismas personas
 * entran a varias con un rol en cada una.
 *
 * Los nombres de las sucursales, las personas y los clientes son de prueba:
 * se cambian en SUCURSALES y en las constantes de `VisonDigital/` cuando se
 * conozcan los reales. Nada de lo que siembra es una persona o una empresa real.
 *
 * Se corre aparte del `DemoSeeder` y no lo toca (ni a Mono Branding ni a los
 * demás talleres):
 *
 *     php artisan db:seed --class='Database\Seeders\DemoVisonDigitalSeeder'
 *
 * Es idempotente: las personas se buscan por correo y las sucursales por su
 * nombre; si el taller ya existe no se vuelve a sembrar nada de lo suyo. Las
 * fechas son relativas al día en que se corre. Escribe con ámbito de
 * plataforma, por eso cada fila lleva su `taller_id`. Nunca corre en producción.
 *
 * Todas las cuentas usan la contraseña de `DemoSeeder::PASSWORD`:
 * `direccion@` (Dueña de las cuatro sucursales), `regional@` (Gerente de tres),
 * `gerencia.<sucursal>@`, `ventas1.<sucursal>@`, `ventas2.<sucursal>@`,
 * `operario1.<sucursal>@` y `operario2.<sucursal>@`, con `<sucursal>` en
 * `zona10`, `mixco`, `villanueva` y `xela`.
 */
class DemoVisonDigitalSeeder extends Seeder
{
    /** Dominio de los correos de la demostración. */
    public const DOMINIO_DE_CORREO = 'visondigital.demo';

    /** Plan que tienen todas las sucursales. */
    public const PLAN = 'multi';

    /**
     * Variante del azar de cada sucursal: con la misma sucursal y la misma variante siempre salen los
     * mismos datos. Se escogieron para que la historia de la demostración se vea en los reportes
     * (Zona 10 crece un poco, Mixco crece fuerte, Villa Nueva cae por su capacidad y Quetzaltenango
     * se recupera). Si se cambian los volúmenes o los perfiles, hay que volver a escoger.
     *
     * @var array<string, int>
     */
    private const VARIANTES = ['zona10' => 16, 'mixco' => 20, 'villanueva' => 9, 'xela' => 19];

    /** Cuántos días atrás se dieron de alta las sucursales en Crokis. */
    private const DIAS_DE_ALTA = 140;

    /**
     * Las sucursales: perfil del taller, técnicas que trabaja y su volumen de operación.
     *
     * `volumen`: pedidos de los últimos cuatro meses; los que están en curso hoy por estado
     * (`en_curso` y `listo_para_entregar`, este último con [forma de entrega, fase del envío,
     * modo, transportista] de cada pedido); borradores y rechazados; qué parte del volumen cae
     * en cada mes (de más viejo a más nuevo); días de producción; qué parte se entrega a tiempo;
     * qué parte va a domicilio y, de esa, a otra ciudad; qué parte de lo entregado queda con
     * saldo por cobrar; cuántos están atrasados hoy y hasta cuántos días; el tamaño de los pedidos
     * contra el habitual; qué parte de las piezas por hora de las máquinas rinde de verdad (menos
     * rinde, más horas pide cada pedido); el peso de cada técnica en las ventas; cuánto sobrecarga la
     * producción (1 = a la medida de las máquinas); qué parte de la capacidad declarada se usa de
     * verdad (más de 1 = produce más de lo que declaró); si se deja un cobro pagado de más; y el
     * tamaño de los gastos contra la matriz.
     *
     * @var array<string, array{taller: array<string, mixed>, tecnicas: list<string>, volumen: array<string, mixed>}>
     */
    public const SUCURSALES = [
        'zona10' => [
            'taller' => [
                'nombre' => 'Visón Digital · Zona 10',
                'descripcion' => 'Casa matriz de Visón Digital: impresión digital y personalización textil y promocional. Serigrafía, bordado, sublimación, transfer DTF y vinil de corte para empresas, colegios y equipos.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Zona 10',
                'direccion' => '6a avenida 12-45, zona 10, Ciudad de Guatemala',
                'radio_entrega' => 'ciudad',
                'zonas_entrega' => ['Zona 1', 'Zona 4', 'Zona 9', 'Zona 10', 'Zona 11', 'Mixco'],
                'telefono' => '2366 4100',
                'whatsapp' => '5512 4100',
                'correo' => 'zona10@visondigital.demo',
                'horario_texto' => 'Lunes a viernes, 8:00 a 18:00 · Sábados, 8:00 a 13:00',
            ],
            'tecnicas' => ['serigrafia', 'bordado', 'sublimacion', 'dtf', 'vinil'],
            'volumen' => [
                'pedidos' => 82,
                'en_curso' => ['recibido' => 2, 'aprobado' => 3, 'en_produccion' => 5, 'listo' => 1],
                'listo_para_entregar' => [['domicilio', 'por_empacar', 'mensajero', 'propio'], ['domicilio', 'en_transito', 'nacional', 'guatex'], ['taller']],
                'borradores' => 2,
                'rechazados' => 2,
                'tendencia' => [0.22, 0.24, 0.26, 0.28],
                'plazo' => [6, 11],
                'puntualidad' => 0.90,
                'domicilio' => 0.20,
                'nacional' => 0.25,
                'cobros_pendientes' => 0.08,
                'atrasados' => 2,
                'maximo_atraso' => 4,
                'escala_de_cantidades' => 2.2,
                'rendimiento' => 0.12,
                'pesos' => [],
                'sobrecarga' => 1.0,
                'uso_de_capacidad' => 0.72,
                'sobrepago' => true,
                'gastos' => 1.0,
            ],
        ],
        'mixco' => [
            'taller' => [
                'nombre' => 'Visón Digital · Mixco',
                'descripcion' => 'Sucursal de Mixco: sublimación, vinil de corte y bordado. La que más crece mes a mes.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Mixco',
                'direccion' => 'Calzada San Juan 24-30, zona 4 de Mixco, Guatemala',
                'radio_entrega' => '15',
                'zonas_entrega' => ['Mixco', 'Zona 4', 'Zona 11'],
                'telefono' => '2431 7720',
                'whatsapp' => '5524 7720',
                'correo' => 'mixco@visondigital.demo',
                'horario_texto' => 'Lunes a viernes, 8:00 a 18:00 · Sábados, 8:00 a 13:00',
            ],
            'tecnicas' => ['sublimacion', 'vinil', 'bordado'],
            'volumen' => [
                'pedidos' => 54,
                'en_curso' => ['recibido' => 2, 'aprobado' => 3, 'en_produccion' => 4, 'listo' => 1],
                'listo_para_entregar' => [['domicilio', 'guia_generada', 'nacional', 'cargo'], ['taller']],
                'borradores' => 1,
                'rechazados' => 1,
                'tendencia' => [0.12, 0.20, 0.30, 0.38],
                'plazo' => [6, 10],
                'puntualidad' => 0.88,
                'domicilio' => 0.18,
                'nacional' => 0.30,
                'cobros_pendientes' => 0.07,
                'atrasados' => 1,
                'maximo_atraso' => 3,
                'escala_de_cantidades' => 2.0,
                'rendimiento' => 0.12,
                'pesos' => ['sublimacion' => 1.5],
                'sobrecarga' => 1.0,
                'uso_de_capacidad' => 1.06,
                'sobrepago' => false,
                'gastos' => 0.62,
            ],
        ],
        'villanueva' => [
            'taller' => [
                'nombre' => 'Visón Digital · Villa Nueva',
                'descripcion' => 'Sucursal de Villa Nueva: serigrafía en volumen y transfer DTF. Trabaja al límite de su capacidad.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Villa Nueva',
                'direccion' => 'Avenida Petapa 8-52, zona 12 de Villa Nueva, Guatemala',
                'radio_entrega' => '15',
                'zonas_entrega' => ['Villa Nueva', 'Zona 12'],
                'telefono' => '2634 2815',
                'whatsapp' => '5536 2815',
                'correo' => 'villanueva@visondigital.demo',
                'horario_texto' => 'Lunes a viernes, 7:30 a 17:30 · Sábados, 7:30 a 12:30',
            ],
            'tecnicas' => ['serigrafia', 'dtf'],
            'volumen' => [
                'pedidos' => 48,
                'en_curso' => ['recibido' => 1, 'aprobado' => 2, 'en_produccion' => 10, 'listo' => 2],
                'listo_para_entregar' => [['domicilio', 'por_empacar', 'mensajero', 'moto'], ['taller']],
                'borradores' => 1,
                'rechazados' => 1,
                'tendencia' => [0.26, 0.27, 0.25, 0.22],
                'plazo' => [9, 16],
                'puntualidad' => 0.62,
                'domicilio' => 0.12,
                'nacional' => 0.10,
                'cobros_pendientes' => 0.14,
                'atrasados' => 8,
                'maximo_atraso' => 10,
                'escala_de_cantidades' => 2.0,
                'rendimiento' => 0.07,
                'pesos' => ['serigrafia' => 1.3],
                'sobrecarga' => 2.2,
                'uso_de_capacidad' => 1.12,
                'sobrepago' => false,
                'gastos' => 0.53,
            ],
        ],
        'xela' => [
            'taller' => [
                'nombre' => 'Visón Digital · Quetzaltenango',
                'descripcion' => 'Sucursal de Quetzaltenango: bordado, vinil de corte y sublimación para el occidente del país.',
                'departamento' => 'Quetzaltenango',
                'municipio_zona' => 'Quetzaltenango',
                'direccion' => '12 avenida 5-48, zona 3, Quetzaltenango',
                'radio_entrega' => 'pais',
                'zonas_entrega' => [],
                'telefono' => '2761 3340',
                'whatsapp' => '5548 3340',
                'correo' => 'xela@visondigital.demo',
                'horario_texto' => 'Lunes a viernes, 8:00 a 17:30 · Sábados, 8:00 a 12:00',
            ],
            'tecnicas' => ['bordado', 'vinil', 'sublimacion'],
            'volumen' => [
                'pedidos' => 31,
                'en_curso' => ['recibido' => 1, 'aprobado' => 1, 'en_produccion' => 3, 'listo' => 1],
                'listo_para_entregar' => [['domicilio', 'en_transito', 'nacional', 'guatex']],
                'borradores' => 1,
                'rechazados' => 1,
                'tendencia' => [0.23, 0.24, 0.25, 0.28],
                'plazo' => [7, 12],
                'puntualidad' => 0.94,
                'domicilio' => 0.30,
                'nacional' => 0.60,
                'cobros_pendientes' => 0.05,
                'atrasados' => 1,
                'maximo_atraso' => 3,
                'escala_de_cantidades' => 1.6,
                'rendimiento' => 0.18,
                'pesos' => [],
                'sobrecarga' => 1.0,
                'uso_de_capacidad' => 0.45,
                'sobrepago' => false,
                'gastos' => 0.40,
            ],
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoVisonDigitalSeeder no se ejecuta en producción.');
        }

        $this->prepararCatalogosDeLaPlataforma();

        // Escribir en todas las sucursales a la vez pide el ámbito de plataforma, aunque se llame desde otro lado.
        app(ContextoTaller::class)->comoPlataforma(fn () => DB::transaction($this->sembrar(...)));
    }

    /**
     * Roles, planes, técnicas, características y transportistas son datos de la plataforma: si
     * faltan se siembran (sin pisar lo que ya haya) y, si aun así no están, se avisa con claridad.
     */
    private function prepararCatalogosDeLaPlataforma(): void
    {
        if (! Rol::query()->where('clave', 'dueno')->exists()) {
            $this->call(RolesYPermisosSeeder::class);
        }

        if (! Plan::query()->where('clave', self::PLAN)->exists() || ! Tecnica::query()->exists() || ! DB::table('plataforma.transportistas')->exists()) {
            $this->call(CatalogosSeeder::class);
        }

        if (! Plan::query()->where('clave', self::PLAN)->exists() || ! Tecnica::query()->exists()) {
            throw new RuntimeException('Faltan los catálogos de la plataforma (plan Multitaller y técnicas): corré primero `php artisan db:seed --class=CatalogosSeeder`.');
        }
    }

    private function sembrar(): void
    {
        $ahora = CarbonImmutable::now('America/Guatemala');
        $alta = $ahora->startOfDay()->subDays(self::DIAS_DE_ALTA)->setTime(10, 0);
        $plan = Plan::query()->where('clave', self::PLAN)->firstOrFail();
        $tecnicas = Tecnica::query()->pluck('id', 'clave')->all();

        $equipo = new Equipo(self::DOMINIO_DE_CORREO, $ahora, $alta);
        $equipo->crearCuentas(new Azar('visondigital|equipo'));

        $nit = Nit::nuevo(new Azar('visondigital|empresa'));
        $pedidos = new Pedidos;
        $creadas = [];

        foreach (self::SUCURSALES as $clave => $datos) {
            $sucursal = Sucursal::desde($clave, $datos);
            $existente = Taller::withTrashed()->where('nombre', $sucursal->nombre())->first();

            if ($existente !== null) {
                // Ya está sembrada: solo se confirma que su equipo tenga acceso.
                $equipo->vincular($existente, $sucursal, new Azar("visondigital|{$clave}|equipo"));

                continue;
            }

            $taller = $this->crearTaller($sucursal, $nit, $ahora, $alta->addDays(match ($clave) {
                'zona10' => 0, 'mixco' => 5, 'villanueva' => 8, default => 14,
            }));
            $plaza = new Plaza($sucursal, $taller, $ahora, new Azar("visondigital|{$clave}|v".self::VARIANTES[$clave]));
            $plaza->tecnicas = $tecnicas;
            $plaza->personal = $equipo->vincular($taller, $sucursal, $plaza->azar);

            $this->plantillasDeMensajes($taller);
            $planta = new Planta;
            $planta->sembrar($plaza);
            (new CatalogoCorporativo)->sembrar($plaza);
            (new Clientes)->sembrar($plaza);
            $pedidos->sembrar($plaza);
            $planta->capacidades($plaza);
            (new Existencias)->sembrar($plaza);
            (new Gastos)->sembrar($plaza);
            (new Suscripcion)->sembrar($plaza, $plan);
            (new Avisos)->sembrar($plaza);

            $creadas[] = $sucursal->nombre().': '.count($plaza->pedidos).' pedidos, '.count($plaza->clientes).' clientes';
        }

        foreach ($creadas as $linea) {
            $this->command?->info($linea);
        }

        if ($creadas === []) {
            $this->command?->info('Visón Digital ya estaba sembrada: no se cambió nada.');
        }
    }

    private function crearTaller(Sucursal $sucursal, string $nit, CarbonImmutable $ahora, CarbonImmutable $creado): Taller
    {
        $datos = $sucursal->taller;
        $horario = $datos['horario_texto'];
        unset($datos['horario_texto']);

        $taller = new Taller([...$datos, 'nit' => $nit]);
        $taller->forceFill([
            'estado' => EstadoTaller::Activo,
            'horario_texto' => $horario,
            'onboarding_paso' => 'listo',
            'onboarding_completado_at' => $creado,
            'verificacion_estado' => 'verificado',
            'ultima_actividad_at' => $ahora->subMinutes(12),
            'created_at' => $creado,
            'updated_at' => $creado,
        ])->save();

        // Que lea lo que puso la base por defecto: IVA incluido, zona horaria de Guatemala y el correlativo desde PD-1001.
        return $taller->refresh();
    }

    /**
     * Los textos de WhatsApp con que arranca un taller, como los de Configuración.
     */
    private function plantillasDeMensajes(Taller $taller): void
    {
        foreach (ConfiguracionDelTaller::PLANTILLAS_BASE as $clave => [$etiqueta, $texto]) {
            PlantillaMensaje::query()->create([
                'taller_id' => $taller->getKey(),
                'clave' => $clave,
                'etiqueta' => $etiqueta,
                'texto' => $texto,
            ]);
        }
    }
}
