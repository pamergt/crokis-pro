<?php

namespace Database\Seeders;

use App\Enums\EstadoTaller;
use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Tecnica;
use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Rol;
use App\Services\Taller\ConfiguracionDelTaller;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Database\Seeders\VisionDigital\Avisos;
use Database\Seeders\VisionDigital\Azar;
use Database\Seeders\VisionDigital\CatalogoCorporativo;
use Database\Seeders\VisionDigital\Clientes;
use Database\Seeders\VisionDigital\Equipo;
use Database\Seeders\VisionDigital\Existencias;
use Database\Seeders\VisionDigital\Gastos;
use Database\Seeders\VisionDigital\Nit;
use Database\Seeders\VisionDigital\Pedidos;
use Database\Seeders\VisionDigital\Planta;
use Database\Seeders\VisionDigital\Plaza;
use Database\Seeders\VisionDigital\Sucursal;
use Database\Seeders\VisionDigital\Suscripcion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Demostración de una empresa con varias sucursales: «Visión Digital», una
 * litografía, imprenta digital y librería con tres tiendas (Cayalá, Las Majadas
 * y Vista Hermosa) y una Planta Litográfica. Cada sucursal es un taller de
 * Crokis (un tenant aislado) y las mismas personas entran a varias con un rol
 * en cada una.
 *
 * Lo público de la empresa (nombre, marca, color, direcciones, teléfono, los
 * servicios que anuncia y tres de sus precios) viene de su sitio web. Todo lo demás es
 * inventado para la demostración: horarios, máquinas, el resto de los precios, los
 * clientes, las personas, los gastos y las cifras. Se cambian en SUCURSALES y en las
 * constantes de `VisionDigital/`. Nada de lo que siembra es una persona o una empresa real.
 *
 * Se corre aparte del `DemoSeeder` y no lo toca (ni a Mono Branding ni a los
 * demás talleres):
 *
 *     php artisan db:seed --class='Database\Seeders\DemoVisionDigitalSeeder'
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
 * `cayala`, `majadas`, `vistahermosa` y `planta`.
 *
 * Si existe `storage/app/private/demo/visiondigital-logo.png` (el archivo no va en el
 * repositorio, que es público), cada taller queda con ese logo; si no, sin logo.
 */
class DemoVisionDigitalSeeder extends Seeder
{
    /** Dominio de los correos de la demostración. */
    public const DOMINIO_DE_CORREO = 'visiondigital.demo';

    /** Plan que tienen todas las sucursales. */
    public const PLAN = 'multi';

    /** El magenta de la marca de Visión Digital: el color con que se pinta el workspace de cada sucursal. */
    public const COLOR_DE_MARCA = '#E3007E';

    /** Dónde se deja el logo (en el disco privado, fuera del repositorio) para que la siembra lo copie al disco público. */
    public const LOGO_DE_LA_DEMO = 'demo/visiondigital-logo.png';

    /**
     * Variante del azar de cada sucursal: con la misma sucursal y la misma variante siempre salen los
     * mismos datos. Se escogieron para que la historia de la demostración se vea en los reportes
     * (Cayalá crece fuerte, Las Majadas se mantiene, Vista Hermosa se recupera y la Planta Litográfica,
     * la de mayor venta, es la única que cae). Si se cambian los volúmenes o los perfiles, hay que volver a escoger.
     *
     * @var array<string, int>
     */
    private const VARIANTES = ['cayala' => 450, 'majadas' => 453, 'vistahermosa' => 117, 'planta' => 288];

    /** Cuántos días atrás se dieron de alta las sucursales en Crokis. */
    private const DIAS_DE_ALTA = 140;

    /**
     * Las sucursales: perfil del taller, técnicas que trabaja, horario de atención y su volumen de operación.
     *
     * `jornada`: horario de atención (y de producción) entre semana y el sábado; el domingo cierran.
     * Es un supuesto de la demostración.
     *
     * `volumen`: pedidos entregados en cada uno de los últimos cuatro meses (de más viejo a más nuevo;
     * el último es la ventana de 30 días de los reportes); los que están en curso hoy por estado
     * (`en_curso` y `listo_para_entregar`, este último con [forma de entrega, fase del envío,
     * modo, transportista] de cada pedido); borradores y rechazados; días entre que se pide y se entrega;
     * qué parte se entrega a tiempo; qué parte va a domicilio y, de esa, a otra ciudad; qué parte de lo
     * entregado queda con saldo por cobrar; cuántos están atrasados hoy y hasta cuántos días; el tamaño
     * de los pedidos contra el habitual; qué parte de las piezas por hora de las máquinas rinde de verdad
     * en cada técnica (menos rinde, más horas pide cada pedido); el peso de cada técnica en las ventas;
     * cuánto sobrecarga la producción (1 = a la medida de las máquinas); qué parte de la capacidad
     * declarada se usa de verdad (más de 1 = produce más de lo que declaró); si se deja un cobro pagado de
     * más; y el tamaño de los gastos contra la planta.
     *
     * @var array<string, array{taller: array<string, mixed>, tecnicas: list<string>, jornada: array<string, mixed>, volumen: array<string, mixed>}>
     */
    public const SUCURSALES = [
        'cayala' => [
            'taller' => [
                'nombre' => 'Visión Digital · Cayalá',
                'descripcion' => 'Tienda de Cayalá: tarjetas, volantes, fotocopias, photobooks, laminados y todo lo que se imprime en digital y pequeño formato. La que más crece mes a mes.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Zona 16',
                'direccion' => 'Boulevard Rafael Landívar 10-05, local A1, zona 16, Ciudad de Guatemala',
                'radio_entrega' => 'ciudad',
                'zonas_entrega' => ['Zona 10', 'Zona 11', 'Zona 13', 'Zona 14', 'Zona 15', 'Zona 16'],
                'telefono' => '2320 3000',
                'whatsapp' => '2320 3000',
                'correo' => 'cayala@visiondigital.demo',
                'horario_texto' => 'Lunes a sábado, 9:00 a 19:00',
            ],
            'tecnicas' => ['digital', 'acabados'],
            'jornada' => ['semana' => ['09:00', '19:00'], 'sabado' => ['09:00', '19:00']],
            'volumen' => [
                'entregados' => [30, 38, 46, 60],
                'en_curso' => ['recibido' => 4, 'aprobado' => 5, 'en_produccion' => 6, 'listo' => 3],
                'listo_para_entregar' => [['domicilio', 'por_empacar', 'mensajero', 'moto'], ['domicilio', 'en_transito', 'mensajero', 'propio'], ['taller'], ['taller']],
                'borradores' => 3,
                'rechazados' => 2,
                'plazo' => [2, 6],
                'puntualidad' => 0.93,
                'domicilio' => 0.16,
                'nacional' => 0.10,
                'cobros_pendientes' => 0.05,
                'atrasados' => 1,
                'maximo_atraso' => 3,
                'escala_de_cantidades' => 1.4,
                'rendimiento' => ['digital' => 0.045, 'acabados' => 0.15],
                'pesos' => ['digital' => 1.0, 'acabados' => 0.9],
                'sobrecarga' => 1.0,
                'uso_de_capacidad' => 0.85,
                'sobrepago' => false,
                'gastos' => 0.22,
            ],
        ],
        'majadas' => [
            'taller' => [
                'nombre' => 'Visión Digital · Las Majadas',
                'descripcion' => 'Tienda del Parque Comercial Las Majadas: impresión digital, acabados de mostrador y librería. Estable y con todo en orden.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Zona 11',
                'direccion' => 'Diagonal 12 25-85, Parque Comercial Las Majadas, local 11-12, zona 11, Ciudad de Guatemala',
                'radio_entrega' => 'ciudad',
                'zonas_entrega' => ['Zona 7', 'Zona 11', 'Zona 12', 'Zona 13', 'Zona 14', 'Mixco'],
                'telefono' => '2320 3000',
                'whatsapp' => '2320 3000',
                'correo' => 'majadas@visiondigital.demo',
                'horario_texto' => 'Lunes a sábado, 9:00 a 19:00',
            ],
            'tecnicas' => ['digital', 'acabados'],
            'jornada' => ['semana' => ['09:00', '19:00'], 'sabado' => ['09:00', '19:00']],
            'volumen' => [
                'entregados' => [32, 34, 38, 43],
                'en_curso' => ['recibido' => 3, 'aprobado' => 4, 'en_produccion' => 6, 'listo' => 3],
                'listo_para_entregar' => [['domicilio', 'en_transito', 'nacional', 'guatex'], ['taller'], ['taller']],
                'borradores' => 2,
                'rechazados' => 2,
                'plazo' => [2, 7],
                'puntualidad' => 0.90,
                'domicilio' => 0.18,
                'nacional' => 0.15,
                'cobros_pendientes' => 0.06,
                'atrasados' => 1,
                'maximo_atraso' => 3,
                'escala_de_cantidades' => 1.4,
                'rendimiento' => ['digital' => 0.08, 'acabados' => 0.20],
                'pesos' => ['digital' => 1.0, 'acabados' => 1.2],
                'sobrecarga' => 1.0,
                'uso_de_capacidad' => 0.70,
                'sobrepago' => true,
                'gastos' => 0.15,
            ],
        ],
        'vistahermosa' => [
            'taller' => [
                'nombre' => 'Visión Digital · Vista Hermosa',
                'descripcion' => 'Tienda del centro comercial Pacific Vista Hermosa: impresión digital y acabados de mostrador. Se está recuperando y todavía repone insumos.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Zona 15',
                'direccion' => '2a calle 17-88, zona 15 Vista Hermosa II, CC. Pacific Vista Hermosa, Ciudad de Guatemala',
                'radio_entrega' => 'ciudad',
                'zonas_entrega' => ['Zona 9', 'Zona 10', 'Zona 13', 'Zona 14', 'Zona 15', 'Zona 16'],
                'telefono' => '2320 3000',
                'whatsapp' => '2320 3000',
                'correo' => 'vistahermosa@visiondigital.demo',
                'horario_texto' => 'Lunes a sábado, 9:00 a 19:00',
            ],
            'tecnicas' => ['digital', 'acabados'],
            'jornada' => ['semana' => ['09:00', '19:00'], 'sabado' => ['09:00', '19:00']],
            'volumen' => [
                'entregados' => [22, 24, 26, 28],
                'en_curso' => ['recibido' => 2, 'aprobado' => 3, 'en_produccion' => 4, 'listo' => 2],
                'listo_para_entregar' => [['domicilio', 'guia_generada', 'nacional', 'cargo'], ['taller']],
                'borradores' => 1,
                'rechazados' => 1,
                'plazo' => [3, 8],
                'puntualidad' => 0.88,
                'domicilio' => 0.20,
                'nacional' => 0.20,
                'cobros_pendientes' => 0.08,
                'atrasados' => 1,
                'maximo_atraso' => 3,
                'escala_de_cantidades' => 1.4,
                'rendimiento' => ['digital' => 0.06, 'acabados' => 0.18],
                'pesos' => ['digital' => 1.0, 'acabados' => 1.0],
                'sobrecarga' => 1.0,
                'uso_de_capacidad' => 0.45,
                'sobrepago' => false,
                'gastos' => 0.10,
            ],
        ],
        'planta' => [
            'taller' => [
                'nombre' => 'Visión Digital · Planta Litográfica',
                'descripcion' => 'Planta Litográfica: litografía offset, gran formato y acabados, además de impresión digital. Es el centro de producción de la empresa y la que concentra el trabajo pesado.',
                'departamento' => 'Guatemala',
                'municipio_zona' => 'Zona 12',
                'direccion' => 'Calzada Atanasio Tzul 47-05, zona 12, Guatemala',
                'radio_entrega' => 'pais',
                'zonas_entrega' => [],
                'telefono' => '2320 3000',
                'whatsapp' => '2320 3000',
                'correo' => 'planta@visiondigital.demo',
                'horario_texto' => 'Lunes a viernes, 7:30 a 17:30 · Sábados, 8:00 a 12:00',
            ],
            'tecnicas' => ['offset', 'digital', 'gran_formato', 'acabados'],
            'jornada' => ['semana' => ['07:30', '17:30'], 'sabado' => ['08:00', '12:00']],
            'volumen' => [
                'entregados' => [44, 48, 42, 36],
                'en_curso' => ['recibido' => 2, 'aprobado' => 3, 'en_produccion' => 30, 'listo' => 3],
                'listo_para_entregar' => [['domicilio', 'por_empacar', 'mensajero', 'propio'], ['domicilio', 'en_transito', 'nacional', 'forza'], ['taller']],
                'borradores' => 2,
                'rechazados' => 1,
                'plazo' => [8, 16],
                'puntualidad' => 0.55,
                'domicilio' => 0.35,
                'nacional' => 0.35,
                'cobros_pendientes' => 0.18,
                'atrasados' => 10,
                'maximo_atraso' => 9,
                'escala_de_cantidades' => 1.5,
                'rendimiento' => ['offset' => 0.03, 'digital' => 0.03, 'gran_formato' => 0.06, 'acabados' => 0.04],
                'pesos' => ['offset' => 2.2, 'digital' => 0.7, 'gran_formato' => 1.4, 'acabados' => 1.3],
                'sobrecarga' => 1.8,
                'uso_de_capacidad' => 1.18,
                'sobrepago' => false,
                'gastos' => 0.40,
            ],
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoVisionDigitalSeeder no se ejecuta en producción.');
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

        if (! Plan::query()->where('clave', self::PLAN)->exists() || $this->faltanTecnicasDeImprenta() || ! DB::table('plataforma.transportistas')->exists()) {
            $this->call(CatalogosSeeder::class);
        }

        if (! Plan::query()->where('clave', self::PLAN)->exists() || $this->faltanTecnicasDeImprenta()) {
            throw new RuntimeException('Faltan los catálogos de la plataforma (plan Multitaller, técnicas y características de imprenta): corré primero `php artisan db:seed --class=CatalogosSeeder`.');
        }
    }

    /**
     * El catálogo de una base sembrada antes de las técnicas de imprenta (offset, digital, gran formato y
     * acabados) y de sus características (papel, caras, material) todavía no las tiene.
     */
    private function faltanTecnicasDeImprenta(): bool
    {
        $tecnicas = array_values(CatalogoCorporativo::CATEGORIAS);

        return Tecnica::query()->whereIn('clave', $tecnicas)->count() < count($tecnicas)
            || Caracteristica::query()->whereIn('clave', ['papel', 'caras', 'material'])->count() < 3;
    }

    private function sembrar(): void
    {
        $ahora = CarbonImmutable::now('America/Guatemala');
        $alta = $ahora->startOfDay()->subDays(self::DIAS_DE_ALTA)->setTime(10, 0);
        $plan = Plan::query()->where('clave', self::PLAN)->firstOrFail();
        $tecnicas = Tecnica::query()->pluck('id', 'clave')->all();

        $equipo = new Equipo(self::DOMINIO_DE_CORREO, $ahora, $alta);
        $equipo->crearCuentas(new Azar('visiondigital|equipo'));

        $nit = Nit::nuevo(new Azar('visiondigital|empresa'));
        $pedidos = new Pedidos;
        $creadas = [];

        foreach (self::SUCURSALES as $clave => $datos) {
            $sucursal = Sucursal::desde($clave, $datos);
            $existente = Taller::withTrashed()->where('nombre', $sucursal->nombre())->first();

            if ($existente !== null) {
                // Ya está sembrada: solo se confirma que su equipo tenga acceso.
                $equipo->vincular($existente, $sucursal, new Azar("visiondigital|{$clave}|equipo"));

                continue;
            }

            $taller = $this->crearTaller($sucursal, $nit, $ahora, $alta->addDays(match ($clave) {
                'planta' => 0, 'majadas' => 4, 'cayala' => 9, default => 14,
            }));
            $plaza = new Plaza($sucursal, $taller, $ahora, new Azar("visiondigital|{$clave}|v".self::VARIANTES[$clave]));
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
            $this->command?->info('Visión Digital ya estaba sembrada: no se cambió nada.');
        }
    }

    private function crearTaller(Sucursal $sucursal, string $nit, CarbonImmutable $ahora, CarbonImmutable $creado): Taller
    {
        $datos = $sucursal->taller;
        $horario = $datos['horario_texto'];
        unset($datos['horario_texto']);

        $taller = new Taller([...$datos, 'nit' => $nit]);
        $taller->forceFill([
            // El color de la marca es de una migración posterior: en una base que todavía no la tiene, la siembra sigue sin color.
            ...(Schema::hasColumn('plataforma.talleres', 'color_marca') ? ['color_marca' => self::COLOR_DE_MARCA] : []),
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
        $taller->refresh();
        $this->logo($taller);

        return $taller;
    }

    /**
     * Si el logo de la empresa está en el disco privado (no va en el repositorio), se copia al disco
     * público, que es donde Configuración → Perfil guarda los logos de los talleres. Sin el archivo, el
     * taller queda sin logo y la pantalla muestra sus iniciales.
     */
    private function logo(Taller $taller): void
    {
        if (! Storage::disk('local')->exists(self::LOGO_DE_LA_DEMO)) {
            return;
        }

        $ruta = "talleres/{$taller->uuid}/logo-demo.png";

        Storage::disk('public')->put($ruta, Storage::disk('local')->get(self::LOGO_DE_LA_DEMO), 'public');
        $taller->forceFill(['logo_ruta' => $ruta])->save();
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
