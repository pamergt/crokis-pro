<?php

namespace Tests\Feature\Demo;

use App\Enums\CategoriaDeInsumo;
use App\Enums\ClaveRol;
use App\Enums\EstadoDeInsumo;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\RangoDeReporte;
use App\Enums\UnidadDeInsumo;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Finanzas\Pago;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Finanzas\SaldoDePedidos;
use App\Services\Produccion\TiposDeMaquina;
use App\Services\Reportes\ReporteDelTaller;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use App\Services\Sucursales\FilaDeSucursal;
use App\Services\Sucursales\TotalesDelGrupo;
use App\Services\Taller\ResumenDelTaller;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoVisionDigitalSeeder;
use Database\Seeders\VisionDigital\CatalogoCorporativo;
use Database\Seeders\VisionDigital\Cobros;
use Database\Seeders\VisionDigital\Nit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * La demostración de «Visión Digital»: tres tiendas (Cayalá, Las Majadas y Vista Hermosa) y
 * la Planta Litográfica, cuatro talleres con su equipo, catálogo de imprenta, clientes, pedidos,
 * cobros, producción e inventario. Reloj fijo en el jueves 3 de diciembre de 2026, 12:00 (hora
 * de Guatemala).
 */
class DemoVisionDigitalSeederTest extends TestCase
{
    private const SUCURSALES = ['cayala', 'majadas', 'vistahermosa', 'planta'];

    private const TIENDAS = ['cayala', 'majadas', 'vistahermosa'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-03 12:00:00');
        // El arte de ejemplo y el logo se escriben en discos de prueba: la prueba no deja archivos.
        Storage::fake('local');
        Storage::fake('public');
    }

    private function sembrar(): void
    {
        $this->seed(DemoVisionDigitalSeeder::class);
    }

    private function taller(string $clave): Taller
    {
        return Taller::query()->where('nombre', DemoVisionDigitalSeeder::SUCURSALES[$clave]['taller']['nombre'])->sole();
    }

    private function persona(string $local): Usuario
    {
        return Usuario::query()->where('correo', "{$local}@visiondigital.demo")->sole();
    }

    /**
     * @return list<string> los nombres de las tablas que dependen de un taller y que la siembra llena
     */
    private function tablasDeLaSiembra(): array
    {
        return [
            'ventas.clientes', 'ventas.pedidos', 'ventas.pedido_items', 'ventas.pedido_historial', 'ventas.mockups', 'ventas.archivos_arte',
            'ventas.precios_cliente', 'produccion.maquinas', 'produccion.programaciones', 'produccion.capacidades_tecnica',
            'catalogo.categorias', 'catalogo.servicios', 'catalogo.escalas_precio', 'finanzas.pagos', 'finanzas.gastos',
            'logistica.envios', 'logistica.envio_historial', 'inventario.insumos', 'inventario.movimientos', 'soporte.tickets',
            'soporte.mensajes', 'plataforma.suscripciones', 'plataforma.facturas', 'plataforma.metodos_pago', 'plataforma.taller_horarios',
            'comunicacion.plantillas_mensaje', 'comunicacion.notificaciones', 'auditoria.registros',
        ];
    }

    /**
     * @return array<string, int>
     */
    private function conteos(): array
    {
        $conteos = [
            'talleres' => Taller::query()->count(),
            'usuarios' => Usuario::query()->count(),
            'membresias' => Membresia::query()->count(),
        ];

        foreach ($this->tablasDeLaSiembra() as $tabla) {
            $conteos[$tabla] = DB::table($tabla)->count();
        }

        return $conteos;
    }

    /**
     * @param  array{0: int, 1: int}  $rango
     */
    private function assertBetween(array $rango, int|float $valor, string $mensaje = ''): void
    {
        $this->assertGreaterThanOrEqual($rango[0], $valor, $mensaje);
        $this->assertLessThanOrEqual($rango[1], $valor, $mensaje);
    }

    /**
     * Lo que ve Dirección General en «Todas las sucursales»: una fila por sucursal, por clave.
     *
     * @return array{0: array<string, FilaDeSucursal>, 1: TotalesDelGrupo}
     */
    private function consolidado(): array
    {
        $direccion = $this->persona('direccion');
        $this->trabajarEn($this->taller('cayala'), $direccion);

        $consolidado = app(ConsolidadoDeSucursales::class)->para($direccion, RangoDeReporte::Dias30);
        $uuids = array_map(fn (string $clave): string => $this->taller($clave)->uuid, self::SUCURSALES);
        $filas = [];

        foreach ($consolidado->sucursales as $fila) {
            $filas[self::SUCURSALES[array_search($fila->uuid, $uuids, true)]] = $fila;
        }

        $this->assertCount(4, $filas);

        return [$filas, $consolidado->totales];
    }

    public function test_crea_las_cuatro_sucursales_listas_para_trabajar(): void
    {
        $this->sembrar();

        $this->assertSame(4, Taller::query()->count());
        $this->assertEqualsCanonicalizing(
            ['Visión Digital · Cayalá', 'Visión Digital · Las Majadas', 'Visión Digital · Vista Hermosa', 'Visión Digital · Planta Litográfica'],
            Taller::query()->pluck('nombre')->all(),
        );

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);

            $this->assertSame(EstadoTaller::Activo, $taller->estado);
            $this->assertNotNull($taller->onboarding_completado_at, 'El alta está completa.');
            $this->assertSame('America/Guatemala', $taller->zona_horaria);
            $this->assertSame('incluido', $taller->iva_modo);
            // Teléfono y WhatsApp públicos de la empresa (PBX): 2320 3000.
            $this->assertSame('2320 3000', $taller->telefono);
            $this->assertSame('2320 3000', $taller->whatsapp);
            $this->assertSame("{$clave}@visiondigital.demo", $taller->correo);
            $this->assertTrue(Nit::esValido($taller->nit));
            $this->assertCount(7, $taller->horarios);
            $this->assertFalse((bool) $taller->horarios->last()->abierto, 'El domingo cierra.');
            $this->assertGreaterThan(0, $taller->horarios->first()->horas_produccion);
        }

        // Direcciones públicas de la empresa.
        $this->assertSame('Boulevard Rafael Landívar 10-05, local A1, zona 16, Ciudad de Guatemala', $this->taller('cayala')->direccion);
        $this->assertSame('Diagonal 12 25-85, Parque Comercial Las Majadas, local 11-12, zona 11, Ciudad de Guatemala', $this->taller('majadas')->direccion);
        $this->assertSame('2a calle 17-88, zona 15 Vista Hermosa II, CC. Pacific Vista Hermosa, Ciudad de Guatemala', $this->taller('vistahermosa')->direccion);
        $this->assertSame('Calzada Atanasio Tzul 47-05, zona 12, Guatemala', $this->taller('planta')->direccion);
    }

    public function test_los_horarios_son_los_supuestos_de_la_demostracion(): void
    {
        $this->sembrar();

        $hora = fn ($valor): ?string => $valor === null ? null : substr((string) $valor, 0, 5);

        foreach (self::TIENDAS as $clave) {
            $horarios = $this->taller($clave)->horarios->sortBy('dia_semana')->values();

            // Lunes a sábado de 9:00 a 19:00; el domingo cierra.
            foreach ($horarios->take(6) as $dia) {
                $this->assertTrue((bool) $dia->abierto, "{$clave}: día {$dia->dia_semana}");
                $this->assertSame('09:00', $hora($dia->desde), $clave);
                $this->assertSame('19:00', $hora($dia->hasta), $clave);
                $this->assertGreaterThan(0, $dia->horas_produccion);
            }

            $this->assertFalse((bool) $horarios[6]->abierto, $clave);
            $this->assertSame(0, $horarios[6]->horas_produccion);
        }

        // La planta: lunes a viernes de 7:30 a 17:30, sábado de 8:00 a 12:00 y domingo cerrado.
        $planta = $this->taller('planta')->horarios->sortBy('dia_semana')->values();

        foreach ($planta->take(5) as $dia) {
            $this->assertTrue((bool) $dia->abierto);
            $this->assertSame('07:30', $hora($dia->desde));
            $this->assertSame('17:30', $hora($dia->hasta));
        }

        $this->assertTrue((bool) $planta[5]->abierto);
        $this->assertSame('08:00', $hora($planta[5]->desde));
        $this->assertSame('12:00', $hora($planta[5]->hasta));
        $this->assertSame((int) round($planta[0]->horas_produccion / 2), $planta[5]->horas_produccion);
        $this->assertFalse((bool) $planta[6]->abierto);
    }

    public function test_cada_sucursal_lleva_el_magenta_de_la_marca_y_sin_el_archivo_no_hay_logo(): void
    {
        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);

            $this->assertSame('#E3007E', $taller->color_marca, $clave);
            $this->assertNotNull($taller->paletaDeMarca(), "{$clave}: el color de marca es válido para el layout");
            // El logo de la empresa no está en el repositorio: sin el archivo, el taller no lleva logo.
            $this->assertNull($taller->logo_ruta, $clave);
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_si_el_logo_esta_en_el_disco_privado_cada_sucursal_lo_lleva_en_el_disco_publico(): void
    {
        Storage::disk('local')->put(DemoVisionDigitalSeeder::LOGO_DE_LA_DEMO, 'contenido-del-logo');

        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);

            $this->assertSame("talleres/{$taller->uuid}/logo-demo.png", $taller->logo_ruta, $clave);
            Storage::disk('public')->assertExists($taller->logo_ruta);
            $this->assertSame('contenido-del-logo', Storage::disk('public')->get($taller->logo_ruta));
        }

        // El original sigue donde estaba: la siembra copia, no mueve.
        Storage::disk('local')->assertExists(DemoVisionDigitalSeeder::LOGO_DE_LA_DEMO);
    }

    public function test_el_equipo_tiene_sus_roles_en_cada_sucursal(): void
    {
        $this->sembrar();

        $direccion = $this->persona('direccion');
        $membresias = Membresia::query()->with('rol', 'taller')->where('usuario_id', $direccion->id)->get();

        $this->assertCount(4, $membresias);
        $this->assertSame([ClaveRol::Dueno->value], $membresias->pluck('rol.clave')->unique()->all());
        $this->assertTrue($membresias->every(fn (Membresia $membresia): bool => $membresia->es_principal && $membresia->estado === EstadoMembresia::Activo));

        // La gerencia regional supervisa Cayalá, Las Majadas y la planta, pero no Vista Hermosa.
        $regional = Membresia::query()->with('rol', 'taller')->where('usuario_id', $this->persona('regional')->id)->get();
        $this->assertEqualsCanonicalizing(
            [$this->taller('cayala')->id, $this->taller('majadas')->id, $this->taller('planta')->id],
            $regional->pluck('taller_id')->all(),
        );
        $this->assertSame([ClaveRol::Gerente->value], $regional->pluck('rol.clave')->unique()->all());

        // Una persona de Ventas trabaja en dos tiendas.
        $compartida = Membresia::query()->with('rol')->where('usuario_id', $this->persona('ventas1.cayala')->id)->get();
        $this->assertEqualsCanonicalizing([$this->taller('cayala')->id, $this->taller('majadas')->id], $compartida->pluck('taller_id')->all());
        $this->assertSame([ClaveRol::Ventas->value], $compartida->pluck('rol.clave')->unique()->all());

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $roles = Membresia::query()->with('rol')->where('taller_id', $taller->id)->get()->countBy('rol.clave');

            // Dirección, uno o dos con gerencia (la regional), dos o más de Ventas y dos operarios.
            $this->assertSame(1, $taller->membresias()->where('es_principal', true)->count());
            $this->assertSame(1, $roles[ClaveRol::Dueno->value]);
            $this->assertGreaterThanOrEqual(2, $roles[ClaveRol::Ventas->value]);
            $this->assertSame(2, $roles[ClaveRol::Operario->value]);
            $this->assertSame($clave === 'vistahermosa' ? 1 : 2, $roles[ClaveRol::Gerente->value], $clave);
            $this->assertNotNull($this->persona("gerencia.{$clave}"));
        }
    }

    public function test_las_cuentas_estan_activas_con_la_contrasena_de_demostracion(): void
    {
        $this->sembrar();

        $cuentas = Usuario::query()->where('correo', 'like', '%@visiondigital.demo')->get();

        $this->assertCount(22, $cuentas);

        foreach ($cuentas as $cuenta) {
            $this->assertSame(EstadoUsuario::Activo, $cuenta->estado, $cuenta->correo);
            $this->assertTrue($cuenta->esDeTaller());
            $this->assertTrue(Hash::check('CrokisDemo2026', $cuenta->password), $cuenta->correo);
            $this->assertNotNull($cuenta->password_cambiada_at, "{$cuenta->correo} no debería pedir cambio de contraseña.");
            $this->assertNotNull($cuenta->ultimo_ingreso_at);
            $this->assertMatchesRegularExpression('/^5\d{3} \d{4}$/', $cuenta->telefono);
        }

        $this->assertSame(0, Membresia::query()->where('estado', '!=', EstadoMembresia::Activo)->count());
        $this->assertSame(0, Membresia::query()->whereNull('ultimo_acceso_at')->count());
    }

    public function test_cada_sucursal_tiene_su_suscripcion_multitaller_al_dia(): void
    {
        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $suscripcion = $taller->suscripcionVigente()->with('plan')->sole();

            $this->assertSame('multi', $suscripcion->plan->clave);
            $this->assertSame('mensual', $suscripcion->ciclo);
            $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);
            $this->assertSame($suscripcion->plan->precio_mensual_centavos, $suscripcion->monto_centavos);
            $this->assertSame('2026-12-18', $suscripcion->proximo_cobro_el->toDateString());

            $facturas = Factura::query()->where('taller_id', $taller->id)->orderBy('fecha')->get();
            $this->assertCount(3, $facturas);

            foreach ($facturas as $factura) {
                $this->assertSame('pagada', $factura->estado);
                $this->assertSame($factura->subtotal_centavos + $factura->iva_centavos, $factura->total_centavos);
                $this->assertSame((int) round($factura->subtotal_centavos * 0.12), $factura->iva_centavos);
                $this->assertSame($suscripcion->plan->precio_mensual_centavos, $factura->subtotal_centavos);
                $this->assertGreaterThanOrEqual($factura->periodo_inicia_el, $factura->periodo_termina_el);
            }

            // Lo último facturado cubre hasta el día antes del próximo cobro.
            $this->assertSame($suscripcion->proximo_cobro_el->toDateString(), $facturas->last()->periodo_termina_el->addDay()->toDateString());

            // Un periodo de cobro detrás del otro, sin huecos ni solapes.
            $this->assertSame(
                $facturas[0]->periodo_termina_el->addDay()->toDateString(),
                $facturas[1]->periodo_inicia_el->toDateString(),
            );
            $this->assertCount(1, $taller->metodosPago);
        }
    }

    public function test_siembra_las_cifras_de_cada_sucursal(): void
    {
        $this->sembrar();

        $esperado = [
            // pedidos, clientes, servicios, máquinas, insumos
            'cayala' => [[185, 220], [25, 30], 19, 6, [10, 13]],
            'majadas' => [[155, 190], [30, 36], 19, 6, [11, 15]],
            'vistahermosa' => [[100, 130], [18, 22], 18, 5, [9, 12]],
            'planta' => [[195, 235], [32, 38], 38, 13, [15, 19]],
        ];

        foreach ($esperado as $clave => [$pedidos, $clientes, $servicios, $maquinas, $insumos]) {
            $taller = $this->taller($clave);

            $this->assertBetween($pedidos, Pedido::query()->where('taller_id', $taller->id)->count(), "pedidos de {$clave}");
            $this->assertBetween($clientes, Cliente::query()->where('taller_id', $taller->id)->count(), "clientes de {$clave}");
            $this->assertSame($servicios, Servicio::query()->where('taller_id', $taller->id)->count(), "servicios de {$clave}");
            $this->assertSame($maquinas, Maquina::query()->where('taller_id', $taller->id)->count(), "máquinas de {$clave}");
            $this->assertBetween($insumos, Insumo::query()->where('taller_id', $taller->id)->count(), "insumos de {$clave}");
            $this->assertBetween([14, 16], DB::table('finanzas.gastos')->where('taller_id', $taller->id)->whereNull('anulado_at')->count(), "gastos de {$clave}");
        }
    }

    public function test_las_maquinas_son_las_de_una_imprenta_con_los_tipos_de_la_aplicacion(): void
    {
        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $tecnicas = DemoVisionDigitalSeeder::SUCURSALES[$clave]['tecnicas'];
            $maquinas = Maquina::query()->where('taller_id', $taller->id)->with('tecnica')->get();

            foreach ($maquinas as $maquina) {
                $tecnica = $maquina->tecnica->clave;

                $this->assertContains($tecnica, $tecnicas, "{$clave}: {$maquina->nombre}");
                // El tipo es uno de la lista de su técnica (no un nombre libre) y trae las cuatro especificaciones de ese tipo.
                $this->assertFalse(TiposDeMaquina::esLibre($tecnica, $maquina->tipo), "{$clave}: tipo {$maquina->tipo}");
                $this->assertSame(
                    TiposDeMaquina::etiquetasDeEspecificacion($tecnica, $maquina->tipo),
                    array_column($maquina->especificaciones, 0),
                    "{$clave}: especificaciones de {$maquina->nombre}",
                );
                $this->assertCount(4, $maquina->especificaciones);
                $this->assertGreaterThan(0, $maquina->horas_por_semana);
            }

            // Cada técnica que trabaja la sucursal tiene al menos una máquina.
            $this->assertEqualsCanonicalizing($tecnicas, $maquinas->pluck('tecnica.clave')->unique()->values()->all(), $clave);
        }

        // La planta tiene las prensas offset (dos de 4 colores) y la procesadora de planchas; las tiendas no.
        $planta = Maquina::query()->where('taller_id', $this->taller('planta')->id)->get();
        $this->assertSame(2, $planta->firstWhere('tipo', 'Prensa offset de 4 colores')->cantidad);
        $this->assertTrue($planta->contains('tipo', 'Procesadora de planchas (CTP)'));
        $this->assertTrue($planta->contains('tipo', 'Impresora UV de cama plana'));

        foreach (self::TIENDAS as $clave) {
            $this->assertFalse(Maquina::query()->where('taller_id', $this->taller($clave)->id)->where('tipo', 'like', 'Prensa offset%')->exists(), $clave);
        }

        // Una máquina en mantenimiento: la impresora láser de Vista Hermosa, esperando el fusor.
        $paradas = Maquina::query()->where('activa', false)->get();
        $this->assertCount(1, $paradas);
        $this->assertSame($this->taller('vistahermosa')->id, $paradas->first()->taller_id);
        $this->assertSame('Impresora láser a color', $paradas->first()->tipo);
        $this->assertNotNull($paradas->first()->mantenimiento_desde);
        $this->assertNotNull($paradas->first()->nota_mantenimiento);
    }

    public function test_el_inventario_es_de_imprenta_y_vista_hermosa_es_la_que_repone(): void
    {
        $this->sembrar();

        $unidades = array_column(UnidadDeInsumo::cases(), 'value');
        $categorias = array_column(CategoriaDeInsumo::cases(), 'value');

        foreach (self::SUCURSALES as $clave) {
            $insumos = Insumo::query()->where('taller_id', $this->taller($clave)->id)->get();

            $this->assertGreaterThanOrEqual(10, $insumos->count(), $clave);

            foreach ($insumos as $insumo) {
                $this->assertContains($insumo->unidad, $unidades, "{$clave}: {$insumo->nombre}");
                $this->assertContains($insumo->categoria, $categorias, "{$clave}: {$insumo->nombre}");
                $this->assertGreaterThanOrEqual(0, $insumo->existencia, "{$clave}: {$insumo->nombre}");
            }

            // Nada de prendas: un taller de imprenta no compra camisas.
            $this->assertFalse($insumos->contains('categoria', 'prendas'), $clave);

            // El papel y la cartulina tienen su categoría; las planchas y demás materiales, no.
            foreach ($insumos as $insumo) {
                $esPapel = str_starts_with($insumo->nombre, 'Papel ') || str_starts_with($insumo->nombre, 'Cartulina ');

                $this->assertSame($esPapel, $insumo->categoria === 'papel', "{$clave}: {$insumo->nombre}");
            }
        }

        $porReponer = fn (string $clave): int => Insumo::query()->where('taller_id', $this->taller($clave)->id)->porReponer()->count();

        $this->assertBetween([3, 4], $porReponer('vistahermosa'), 'Vista Hermosa tiene varios insumos por reponer.');
        $this->assertSame(0, $porReponer('cayala'));
        $this->assertSame(0, $porReponer('majadas'));
        $this->assertLessThan($porReponer('vistahermosa'), $porReponer('planta'));
        $this->assertTrue(Insumo::query()->where('taller_id', $this->taller('vistahermosa')->id)->get()->contains(fn (Insumo $insumo): bool => $insumo->estado() === EstadoDeInsumo::Agotado), 'Uno de Vista Hermosa está agotado.');

        // La planta tiene lo suyo (planchas, tinta offset); las tiendas, tóner y papel de mostrador.
        $this->assertTrue(Insumo::query()->where('taller_id', $this->taller('planta')->id)->where('nombre', 'like', 'Plancha offset%')->exists());
        $this->assertFalse(Insumo::query()->where('taller_id', $this->taller('cayala')->id)->where('nombre', 'like', 'Plancha offset%')->exists());
        $this->assertTrue(Insumo::query()->where('taller_id', $this->taller('cayala')->id)->where('nombre', 'like', 'Tóner%')->exists());
    }

    public function test_correrlo_dos_veces_no_duplica_nada(): void
    {
        $this->sembrar();
        $primera = $this->conteos();

        $this->sembrar();

        $this->assertSame($primera, $this->conteos());
        $this->assertSame(4, Taller::query()->where('nombre', 'like', 'Visión Digital%')->count());
        $this->assertSame(22, Usuario::query()->count());
    }

    public function test_una_segunda_corrida_devuelve_el_acceso_que_faltaba_sin_resembrar(): void
    {
        $this->sembrar();
        $pedidos = Pedido::query()->count();
        $taller = $this->taller('planta');

        Membresia::query()->where('taller_id', $taller->id)->where('usuario_id', $this->persona('operario2.planta')->id)->delete();

        $this->sembrar();

        $this->assertSame($pedidos, Pedido::query()->count());
        $this->assertTrue(Membresia::query()->where('taller_id', $taller->id)->where('usuario_id', $this->persona('operario2.planta')->id)->exists());
    }

    public function test_es_determinista_con_el_mismo_reloj(): void
    {
        // La primera siembra se deshace por completo; la segunda tiene que dejar exactamente lo mismo.
        DB::beginTransaction();
        $this->sembrar();
        $primera = $this->huella();
        DB::rollBack();

        $this->assertSame(0, Taller::query()->count());

        $this->sembrar();

        $this->assertSame($primera, $this->huella());
    }

    /**
     * Lo que la historia cuenta, sin los números que cambian de una corrida a otra (ids, uuids y marcas de tiempo
     * que salen de la base): pedidos, totales, cobros y gastos por sucursal.
     *
     * @return array<string, array<string, int>>
     */
    private function huella(): array
    {
        $huella = [];

        foreach (self::SUCURSALES as $clave) {
            $id = $this->taller($clave)->id;

            $huella[$clave] = [
                'pedidos' => DB::table('ventas.pedidos')->where('taller_id', $id)->count(),
                'total_pedidos' => (int) DB::table('ventas.pedidos')->where('taller_id', $id)->sum('total_centavos'),
                'renglones' => DB::table('ventas.pedido_items')->where('taller_id', $id)->count(),
                'cobros' => (int) DB::table('finanzas.pagos')->where('taller_id', $id)->sum('monto_centavos'),
                'gastos' => (int) DB::table('finanzas.gastos')->where('taller_id', $id)->sum('monto_centavos'),
                'horas_programadas' => (int) DB::table('produccion.programaciones')->where('taller_id', $id)->sum('horas'),
                'clientes' => DB::table('ventas.clientes')->where('taller_id', $id)->count(),
                'insumos' => (int) DB::table('inventario.insumos')->where('taller_id', $id)->sum('existencia'),
            ];
        }

        return $huella;
    }

    /**
     * Desde cualquier día de la semana y a cualquier hora los datos son coherentes: la demostración
     * se corre el día que se necesite.
     *
     * @return array<string, array{0: string}>
     */
    public static function momentos(): array
    {
        return [
            'jueves al mediodía' => ['2026-12-03 12:00:00'],
            'lunes temprano' => ['2026-12-07 06:30:00'],
            'sábado por la tarde' => ['2026-12-05 16:45:00'],
            'domingo en la noche' => ['2026-12-06 22:10:00'],
            'primer día del mes' => ['2027-01-01 09:00:00'],
        ];
    }

    #[DataProvider('momentos')]
    public function test_totales_saldos_y_correlativos_son_coherentes(string $momento): void
    {
        $this->travelTo($momento);
        $this->sembrar();

        $ahora = CarbonImmutable::now('America/Guatemala');
        $pagadosDeMas = 0;

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $pedidos = Pedido::query()->where('taller_id', $taller->id)->with('items')->orderBy('numero')->get();

            // Correlativos únicos, desde PD-1001 y sin saltos; el taller sigue por encima del mayor.
            $numeros = $pedidos->pluck('numero');
            $this->assertSame(range(1001, 1000 + $pedidos->count()), $numeros->all(), $clave);
            $this->assertSame($numeros->max() + 1, (int) $taller->siguiente_numero_pedido, $clave);

            $saldos = app(SaldoDePedidos::class)->deVarios($pedidos);

            foreach ($pedidos as $pedido) {
                $suma = $pedido->items->sum(fn ($renglon): int => $renglon->cantidad * $renglon->precioAplicadoCentavos());
                $this->assertSame($suma, $pedido->total_centavos, "{$clave} PD-{$pedido->numero}: el total es la suma de sus renglones");
                $this->assertGreaterThan(0, $pedido->total_centavos);
                $this->assertGreaterThanOrEqual(0, $saldos[$pedido->id]->saldoCentavos(), "{$clave} PD-{$pedido->numero}: saldo negativo");

                $pagado = (int) Pago::query()->vigentes()->where('pedido_id', $pedido->id)->sum('monto_centavos');
                $pagadosDeMas += $pagado > $pedido->total_centavos ? 1 : 0;

                if (in_array($pedido->estado, EstadoPedido::descartados(), true)) {
                    $this->assertSame(0, $pagado, "{$clave} PD-{$pedido->numero}: un borrador o rechazado no se cobra");
                }

                // Ningún pedido nace en el futuro ni se entrega antes de crearse.
                $this->assertLessThanOrEqual($ahora, $pedido->created_at);
                $this->assertTrue($pedido->entregado_at === null || ($pedido->entregado_at >= $pedido->created_at && $pedido->entregado_at <= $ahora));
                $this->assertSame($pedido->estado === EstadoPedido::EntregadoEnTaller, $pedido->entregado_at !== null);
            }
        }

        $this->assertSame(1, $pagadosDeMas, 'Solo el cobro dejado a propósito pasa del total.');
        $this->assertSame(
            Cobros::SOBREPAGO_CENTAVOS,
            (int) DB::table('finanzas.pagos as g')->join('ventas.pedidos as p', 'p.id', '=', 'g.pedido_id')->whereNull('g.anulado_at')
                ->groupBy('p.id', 'p.total_centavos')->havingRaw('sum(g.monto_centavos) > p.total_centavos')
                ->selectRaw('sum(g.monto_centavos) - p.total_centavos as exceso')->value('exceso'),
        );

        // Nada ocurre en el futuro: ni el historial, ni los mockups, ni los cobros, ni los movimientos, ni los avisos.
        $hasta = $ahora->toIso8601String();
        $this->assertSame(0, DB::table('ventas.pedido_historial')->where('ocurrido_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('ventas.mockups')->where(fn ($consulta) => $consulta->where('enviado_at', '>', $hasta)->orWhere('aprobado_at', '>', $hasta))->count());
        $this->assertSame(0, DB::table('finanzas.pagos')->where('fecha', '>', $ahora->toDateString())->count());
        $this->assertSame(0, DB::table('inventario.movimientos')->where('ocurrido_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('logistica.envio_historial')->where('ocurrido_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('comunicacion.notificaciones')->where('created_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('finanzas.gastos')->where('fecha', '>', $ahora->toDateString())->count());
        $this->assertSame(0, DB::table('ventas.pedido_historial as h')->join('ventas.pedidos as p', 'p.id', '=', 'h.pedido_id')->whereColumn('h.ocurrido_at', '<', 'p.created_at')->count());
        // Y ningún trabajo cae en domingo, cuando las sucursales cierran.
        $this->assertSame(0, DB::table('produccion.programaciones')->whereRaw('extract(isodow from fecha) = 7')->count());

        // Sea cual sea el día, la historia apunta para el mismo lado: la planta es la de mayor venta y la única que cae.
        [$filas] = $this->consolidado();

        foreach (self::TIENDAS as $clave) {
            $this->assertGreaterThan($filas[$clave]->cifras->ventasCentavos, $filas['planta']->cifras->ventasCentavos, "{$clave} vende menos que la planta");
            $this->assertGreaterThan(0, $filas[$clave]->variacionDeVentas(), "{$clave} crece");
        }

        $this->assertLessThan(0, $filas['planta']->variacionDeVentas(), 'La planta cae.');
        $this->assertGreaterThanOrEqual(8, $filas['planta']->cifras->atrasados);
    }

    public function test_los_pedidos_en_marcha_tienen_lo_que_el_flujo_exige(): void
    {
        $this->sembrar();

        // Un servicio que pide mockup no entra a producción sin uno aprobado.
        $sinMockup = DB::table('ventas.pedidos as p')
            ->whereIn('p.estado', ['en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'])
            ->whereExists(fn ($consulta) => $consulta->from('ventas.pedido_items as i')->join('catalogo.servicios as s', 's.id', '=', 'i.servicio_id')
                ->whereColumn('i.pedido_id', 'p.id')->where('s.requiere_mockup', true))
            ->whereNotExists(fn ($consulta) => $consulta->from('ventas.mockups as m')->whereColumn('m.pedido_id', 'p.id')->where('m.estado', 'aprobado'))
            ->count();
        $this->assertSame(0, $sinMockup);

        // Un pedido a domicilio listo para entregar o entregado tiene su envío, y solo esos.
        $this->assertSame(0, DB::table('ventas.pedidos as p')->where('p.forma_entrega', 'domicilio')->whereIn('p.estado', ['listo_para_entregar', 'entregado_en_taller'])
            ->whereNotExists(fn ($consulta) => $consulta->from('logistica.envios as e')->whereColumn('e.pedido_id', 'p.id'))->count());
        $this->assertSame(0, DB::table('logistica.envios as e')->join('ventas.pedidos as p', 'p.id', '=', 'e.pedido_id')
            ->where(fn ($consulta) => $consulta->where('p.forma_entrega', '!=', 'domicilio')->orWhereNotIn('p.estado', ['listo_para_entregar', 'entregado_en_taller']))->count());
        $this->assertSame(0, DB::table('logistica.envios as e')->join('ventas.pedidos as p', 'p.id', '=', 'e.pedido_id')
            ->where('p.estado', 'entregado_en_taller')->where('e.fase', '!=', 'entregado')->count());
        // Un envío nacional con guía desde «Guía generada».
        $this->assertSame(0, DB::table('logistica.envios')->where('modo', 'nacional')->whereIn('fase', ['guia_generada', 'recolectado', 'en_transito', 'entregado'])->whereNull('guia')->count());
        // Hay envíos en más de una fase.
        $this->assertGreaterThanOrEqual(4, DB::table('logistica.envios')->distinct()->count('fase'));

        // El operario principal de cada sucursal tiene tareas pendientes en Producción.
        foreach (self::SUCURSALES as $clave) {
            $operario = $this->persona("operario1.{$clave}");
            $pendientes = DB::table('produccion.programaciones')->where('responsable_id', $operario->id)->whereIn('estado', ['pendiente', 'en_curso'])->count();
            $this->assertGreaterThan(0, $pendientes, "{$clave}: sin tareas para el operario");
        }

        // Todos los estados del flujo están representados en la demostración.
        foreach (['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller', 'borrador', 'rechazado'] as $estado) {
            $this->assertTrue(Pedido::query()->where('estado', $estado)->exists(), $estado);
        }

        // Mockups en los tres estados, arte descargable y precios especiales de las cadenas.
        $this->assertSame(['aprobado', 'esperando_aprobacion', 'rechazado'], DB::table('ventas.mockups')->distinct()->orderBy('estado')->pluck('estado')->all());
        $this->assertGreaterThan(0, DB::table('ventas.archivos_arte')->count());
        Storage::disk('local')->assertExists(DB::table('ventas.archivos_arte')->value('ruta'));
        $this->assertGreaterThan(0, DB::table('ventas.pedido_items')->whereNotNull('precio_especial_centavos')->count());
        $this->assertGreaterThan(0, DB::table('finanzas.pagos')->whereNotNull('anulado_at')->count());
    }

    public function test_no_toca_a_los_otros_talleres(): void
    {
        $otro = $this->crearTaller(['nombre' => 'Mono Branding']);
        $cliente = Cliente::query()->create(['taller_id' => $otro->id, 'nombre' => 'Colegio Belén', 'telefono' => '5548 2210']);
        $otro->forceFill(['siguiente_numero_pedido' => 1020])->save();
        $usuarios = Usuario::query()->count();
        $membresias = Membresia::query()->where('taller_id', $otro->id)->count();

        $this->sembrar();

        $this->assertSame(5, Taller::query()->count());
        $this->assertSame(1, Cliente::query()->where('taller_id', $otro->id)->count());
        $this->assertSame($cliente->id, Cliente::query()->where('taller_id', $otro->id)->value('id'));
        $this->assertSame($membresias, Membresia::query()->where('taller_id', $otro->id)->count());
        $this->assertSame(1020, (int) $otro->fresh()->siguiente_numero_pedido);
        $this->assertSame($usuarios + 22, Usuario::query()->count());
        // Ni el color ni el logo de la empresa se le pegan a otro taller.
        $this->assertNull($otro->fresh()->logo_ruta);
        $this->assertNotSame('#E3007E', $otro->fresh()->color_marca);

        foreach (['ventas.pedidos', 'catalogo.servicios', 'produccion.maquinas', 'inventario.insumos', 'finanzas.pagos', 'finanzas.gastos', 'soporte.tickets', 'comunicacion.notificaciones'] as $tabla) {
            $this->assertSame(0, DB::table($tabla)->where('taller_id', $otro->id)->count(), $tabla);
        }

        // Y sigue sin pisar a quien ya existe: una persona con el mismo correo conserva su contraseña.
        $this->assertSame(0, Usuario::query()->where('correo', 'like', '%@visiondigital.demo')->where('tipo', '!=', 'taller')->count());
    }

    public function test_no_pisa_a_una_persona_que_ya_existia(): void
    {
        $previa = Usuario::factory()->create(['correo' => 'direccion@visiondigital.demo', 'nombre' => 'Otra Persona'])->refresh();
        $contrasena = $previa->password;

        $this->sembrar();

        $previa->refresh();
        $this->assertSame('Otra Persona', $previa->nombre);
        $this->assertSame($contrasena, $previa->password);
        $this->assertSame(4, Membresia::query()->where('usuario_id', $previa->id)->count());
    }

    public function test_las_alertas_de_cada_sucursal_estan_donde_corresponden(): void
    {
        $this->sembrar();

        $hoy = CarbonImmutable::now('America/Guatemala')->toDateString();
        $atrasados = [];

        foreach (self::SUCURSALES as $clave) {
            $atrasados[$clave] = Pedido::query()->where('taller_id', $this->taller($clave)->id)->pendientesDeEntrega()->whereDate('fecha_entrega', '<', $hoy)->count();
        }

        // La planta tiene el atraso: entre 8 y 12 pedidos. Las tiendas, uno o dos.
        $this->assertBetween([8, 12], $atrasados['planta'], 'La Planta Litográfica tiene varios pedidos atrasados.');

        foreach (self::TIENDAS as $clave) {
            $this->assertBetween([1, 2], $atrasados[$clave], "{$clave}: apenas algún pedido atrasado");
        }

        // La planta está desbordada: produce más de lo que declaró, en alguna técnica sobre todo la gráfica pesada.
        $planta = DB::table('produccion.capacidades_tecnica')->where('taller_id', $this->taller('planta')->id)->get();
        $this->assertTrue($planta->contains(fn ($capacidad): bool => $capacidad->real_piezas_semana > $capacidad->declarada_piezas_semana), 'La planta rinde más de lo que declaró.');

        // Vista Hermosa usa menos de lo que declaró.
        $vistaHermosa = DB::table('produccion.capacidades_tecnica')->where('taller_id', $this->taller('vistahermosa')->id)->whereNotNull('real_piezas_semana')->get();
        $this->assertTrue($vistaHermosa->every(fn ($capacidad): bool => $capacidad->real_piezas_semana < $capacidad->declarada_piezas_semana), 'Vista Hermosa tiene holgura.');

        // Hay tickets abiertos de la planta y de Vista Hermosa, y avisos en la campana de cada gerencia.
        $this->assertEqualsCanonicalizing(
            [$this->taller('planta')->id, $this->taller('vistahermosa')->id],
            Ticket::query()->where('estado', '!=', 'resuelto')->pluck('taller_id')->all(),
        );

        foreach (self::SUCURSALES as $clave) {
            $this->assertGreaterThan(0, DB::table('comunicacion.notificaciones')->where('taller_id', $this->taller($clave)->id)->where('usuario_id', $this->persona("gerencia.{$clave}")->id)->whereNull('leida_at')->count(), $clave);
        }
    }

    public function test_la_historia_se_ve_en_la_vista_consolidada(): void
    {
        $this->sembrar();

        [$filas, $totales] = $this->consolidado();

        $variacion = fn (string $clave): int => $filas[$clave]->variacionDeVentas();
        $cifras = fn (string $clave) => $filas[$clave]->cifras;

        // Las tiendas crecen, cada una a su ritmo: Cayalá la que más, Las Majadas se afianza y Vista Hermosa se recupera.
        $this->assertBetween([24, 36], $variacion('cayala'), 'Cayalá crece fuerte.');
        $this->assertBetween([10, 20], $variacion('majadas'), 'Las Majadas crece.');
        $this->assertBetween([4, 12], $variacion('vistahermosa'), 'Vista Hermosa se recupera.');
        $this->assertGreaterThan($variacion('majadas'), $variacion('cayala'));
        $this->assertGreaterThan($variacion('vistahermosa'), $variacion('majadas'));

        // La planta es la que más vende y la única que cae.
        $this->assertBetween([-16, -9], $variacion('planta'), 'La planta cae.');

        foreach (self::TIENDAS as $clave) {
            $this->assertGreaterThan($cifras($clave)->ventasCentavos, $cifras('planta')->ventasCentavos, "{$clave} vende menos que la planta");
            $this->assertGreaterThanOrEqual($cifras($clave)->completadosAnteriores, $cifras($clave)->completados, "{$clave} completa más que antes");
        }

        $this->assertLessThan($cifras('planta')->completadosAnteriores, $cifras('planta')->completados, 'La planta completa menos pedidos que antes.');
        // El orden de la pantalla es de la que más vendió a la que menos: la planta, arriba.
        $this->assertSame('planta', array_key_first($filas));

        // Atrasos y capacidad: la planta, desbordada; las tiendas, con holgura.
        $this->assertGreaterThanOrEqual(8, $cifras('planta')->atrasados);
        $this->assertGreaterThanOrEqual(90, $cifras('planta')->capacidad, 'La planta programa casi todo lo que puede producir.');

        foreach (self::TIENDAS as $clave) {
            $this->assertLessThanOrEqual(2, $cifras($clave)->atrasados, $clave);
            $this->assertLessThan(70, $cifras($clave)->capacidad, "{$clave} tiene holgura");
            $this->assertGreaterThan(0, $cifras($clave)->capacidad, "{$clave} produce");
        }

        // Insumos por reponer: Vista Hermosa, y un par en la planta.
        $this->assertBetween([3, 4], $cifras('vistahermosa')->stockBajo);
        $this->assertSame(0, $cifras('cayala')->stockBajo);
        $this->assertSame(0, $cifras('majadas')->stockBajo);
        $this->assertLessThan($cifras('vistahermosa')->stockBajo, $cifras('planta')->stockBajo);

        // La planta es también la que tiene más por cobrar.
        foreach (self::TIENDAS as $clave) {
            $this->assertGreaterThan($cifras($clave)->porCobrarCentavos, $cifras('planta')->porCobrarCentavos, $clave);
        }

        // En conjunto el grupo se ve casi plano: lo que ganan las tiendas lo pierde la planta.
        $this->assertBetween([-6, 6], $totales->variacionDeVentas());
        $this->assertSame(4, count($filas));
    }

    public function test_cada_taller_solo_ve_sus_pedidos(): void
    {
        $this->sembrar();

        $majadas = $this->taller('majadas');
        $cayala = $this->taller('cayala');
        $pedidosMajadas = Pedido::query()->where('taller_id', $majadas->id)->count();
        $pedidoDeCayala = Pedido::query()->where('taller_id', $cayala->id)->firstOrFail();
        $pedidoDeMajadas = Pedido::query()->where('taller_id', $majadas->id)->firstOrFail();
        $gerenteDeMajadas = $this->persona('gerencia.majadas');
        $uuidDeCayala = $pedidoDeCayala->uuid;
        $uuidDeMajadas = $pedidoDeMajadas->uuid;

        // Quien trabaja en Las Majadas ve solo lo de Las Majadas, por el scope de Eloquent y por la base de datos.
        $this->trabajarEn($majadas, $gerenteDeMajadas);
        $this->assertSame($pedidosMajadas, Pedido::query()->count());
        $this->assertSame($pedidosMajadas, DB::table('ventas.pedidos')->count());
        $this->assertSame(0, Pedido::query()->withoutGlobalScopes()->where('taller_id', $cayala->id)->count());
        $this->assertSame([], DB::table('ventas.pedido_items')->where('taller_id', $cayala->id)->pluck('id')->all());
        $this->assertSame([], DB::table('finanzas.pagos')->where('taller_id', $cayala->id)->pluck('id')->all());
        $this->assertSame([$majadas->id], DB::table('catalogo.servicios')->distinct()->pluck('taller_id')->all());
        $this->assertSame([$majadas->id], DB::table('inventario.insumos')->distinct()->pluck('taller_id')->all());
        $this->assertSame([$majadas->id], DB::table('produccion.programaciones')->distinct()->pluck('taller_id')->all());

        // Y al revés: en Cayalá no se ve nada de Las Majadas, aunque la misma Dirección General dirija las dos.
        $this->trabajarEn($cayala, $this->persona('direccion'));
        $this->assertSame(Pedido::query()->count(), Pedido::query()->where('taller_id', $cayala->id)->count());
        $this->assertSame(0, Pedido::query()->withoutGlobalScopes()->where('taller_id', $majadas->id)->count());

        $this->contexto()->usarPlataforma();

        // Por la web: el pedido de otra sucursal no existe para quien trabaja en esta.
        $this->entrarComo($gerenteDeMajadas, $majadas)->get(route('taller.pedidos.detalle', $uuidDeCayala))->assertNotFound();
        $this->entrarComo($gerenteDeMajadas, $majadas)->get(route('taller.pedidos.detalle', $uuidDeMajadas))->assertOk();
    }

    public function test_el_catalogo_es_el_de_una_imprenta_y_cada_sucursal_ofrece_lo_que_produce(): void
    {
        $this->sembrar();

        $porSucursal = [];

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $tecnicas = DemoVisionDigitalSeeder::SUCURSALES[$clave]['tecnicas'];
            $tiposDeMaquina = Maquina::query()->where('taller_id', $taller->id)->pluck('tipo')->all();
            $servicios = Servicio::query()->where('taller_id', $taller->id)->with(['categoria.tecnica', 'escalas'])->get()->keyBy('nombre');

            // Ofrece los servicios de las técnicas que trabaja y que tiene con qué producir, y solo esos.
            $debenEstar = array_keys(array_filter(
                CatalogoCorporativo::SERVICIOS,
                fn (array $datos): bool => in_array(CatalogoCorporativo::CATEGORIAS[$datos['categoria']], $tecnicas, true) && in_array($datos['maquina'], $tiposDeMaquina, true),
            ));
            $this->assertEqualsCanonicalizing($debenEstar, $servicios->keys()->all(), $clave);

            foreach ($servicios as $nombre => $servicio) {
                $datos = CatalogoCorporativo::SERVICIOS[$nombre];

                $this->assertSame($datos['categoria'], $servicio->categoria->nombre);
                $this->assertSame(CatalogoCorporativo::CATEGORIAS[$datos['categoria']], $servicio->categoria->tecnica->clave);
                // Material impreso: el tipo que la plataforma trae para imprenta, sin tallas.
                $this->assertSame('impreso', $servicio->tipo_producto, $nombre);
                $this->assertSame([], $servicio->tallas, $nombre);
                $this->assertSame($datos['dias'], $servicio->dias_produccion);
                $this->assertSame($datos['minimo'], $servicio->cantidad_minima);
                $this->assertSame($datos['mockup'], (bool) $servicio->requiere_mockup);
                $this->assertSame(
                    array_map(fn (array $escala): array => [$escala[0], $escala[1], $escala[2]], $datos['escalas']),
                    $servicio->escalas->sortBy('desde')->map(fn ($escala): array => [$escala->desde, $escala->hasta, $escala->precio_centavos])->values()->all(),
                    "{$clave}: escalas de {$nombre}",
                );
                $this->assertTrue($servicio->activo);
                // Ningún servicio sale de las técnicas textiles.
                $this->assertContains($servicio->categoria->tecnica->clave, ['offset', 'digital', 'gran_formato', 'acabados']);
                $this->assertContains($servicio->categoria->tecnica->clave, $tecnicas);
            }

            $porSucursal[$clave] = $servicios;
        }

        // Los precios públicos de la empresa: 100 tarjetas por Q 75, stickers a Q 25 y photobook de 25 hojas a Q 500.
        foreach (self::SUCURSALES as $clave) {
            $tarjetas = $porSucursal[$clave]['Tarjetas de presentación'] ?? null;
            $this->assertNotNull($tarjetas, $clave);
            // Los precios de las escalas son por pieza, en centavos: 100 tarjetas a 75 centavos cada una son Q 75.
            $this->assertSame([100, 199, 75], $this->primeraEscala($tarjetas), "{$clave}: 100 tarjetas por Q 75");
        }

        $stickers = $porSucursal['planta']['Stickers cuadrados y redondos'];
        $this->assertSame([1, 9, 2500], $this->primeraEscala($stickers), 'Stickers a Q 25.');
        $photobook = $porSucursal['planta']['Photobooks'];
        $this->assertSame([1, 4, 50000], $this->primeraEscala($photobook), 'Photobook de 25 hojas a Q 500.');

        // La planta tiene las cuatro categorías; las tiendas, solo digital y acabados, y nadie ofrece offset sin prensa.
        $this->assertSame(array_keys(CatalogoCorporativo::CATEGORIAS), Categoria::query()->where('taller_id', $this->taller('planta')->id)->orderBy('orden')->pluck('nombre')->all());

        foreach (self::TIENDAS as $clave) {
            $this->assertSame(['Impresión digital', 'Corte, laminado y acabados'], Categoria::query()->where('taller_id', $this->taller($clave)->id)->orderBy('orden')->pluck('nombre')->all(), $clave);
            $this->assertFalse($porSucursal[$clave]->has('Lonas publicitarias'), "{$clave} no tiene plotter de gran formato");
        }

        // Lo que una tienda ofrece también lo ofrece la planta, al mismo precio, salvo lo que sale de la láser y la
        // fotocopiadora de mostrador, que la planta no tiene.
        $deMostrador = ['Impresora láser a color', 'Fotocopiadora de producción'];

        foreach (self::TIENDAS as $clave) {
            foreach ($porSucursal[$clave] as $nombre => $servicio) {
                if (in_array(CatalogoCorporativo::SERVICIOS[$nombre]['maquina'], $deMostrador, true)) {
                    $this->assertFalse($porSucursal['planta']->has($nombre), "{$nombre} sale de una máquina de mostrador");

                    continue;
                }

                $this->assertTrue($porSucursal['planta']->has($nombre), "{$nombre} de {$clave} también se produce en la planta");
                $this->assertSame($this->primeraEscala($servicio), $this->primeraEscala($porSucursal['planta'][$nombre]), $nombre);
            }
        }

        // Las categorías llevan las características de su técnica (papel y tintas para offset; material para gran formato).
        $caracteristicas = fn (string $clave, string $categoria): array => DB::table('catalogo.categoria_caracteristica as cc')
            ->join('catalogo.caracteristicas as c', 'c.id', '=', 'cc.caracteristica_id')
            ->join('catalogo.categorias as g', 'g.id', '=', 'cc.categoria_id')
            ->where('cc.taller_id', $this->taller($clave)->id)->where('g.nombre', $categoria)->orderBy('cc.orden')->pluck('c.clave')->all();

        $this->assertSame(['medida', 'papel', 'tintas', 'acabado'], $caracteristicas('planta', 'Litografía offset'));
        $this->assertSame(['medida', 'material', 'acabado'], $caracteristicas('planta', 'Gran formato'));
        $this->assertSame(['medida', 'papel', 'caras', 'acabado'], $caracteristicas('cayala', 'Impresión digital'));
    }

    /**
     * @return array{0: int, 1: int|null, 2: int}
     */
    private function primeraEscala(Servicio $servicio): array
    {
        $escala = $servicio->escalas->sortBy('desde')->first();

        return [$escala->desde, $escala->hasta, $escala->precio_centavos];
    }

    public function test_las_cadenas_son_clientes_con_registros_independientes_por_sucursal(): void
    {
        $this->sembrar();

        $porNombre = Cliente::query()->get()->groupBy('nombre');
        $repetidos = $porNombre->filter(fn ($registros): bool => $registros->pluck('taller_id')->unique()->count() > 1);

        $this->assertSame(10, $repetidos->count(), 'Clientes con el mismo nombre en varias sucursales.');

        foreach ($repetidos as $nombre => $registros) {
            // Un registro por taller, con su propio id y el mismo NIT de la empresa.
            $this->assertSame($registros->count(), $registros->pluck('taller_id')->unique()->count(), $nombre);
            $this->assertSame($registros->count(), $registros->pluck('id')->unique()->count(), $nombre);
            $this->assertCount(1, $registros->pluck('nit')->unique(), $nombre);
            $this->assertCount(1, $registros->pluck('forma_pago')->unique(), $nombre);
        }

        foreach ($porNombre->flatten() as $cliente) {
            $this->assertTrue($cliente->nit === 'CF' || Nit::esValido($cliente->nit), "{$cliente->nombre}: NIT {$cliente->nit}");
            $this->assertMatchesRegularExpression('/^[25]\d{3} \d{4}$/', $cliente->telefono);
        }

        // Hay empresas, colegios, equipos, instituciones y personas, y distintas formas de pago.
        $this->assertEqualsCanonicalizing(['empresa', 'colegio', 'evento', 'institucion', 'persona'], Cliente::query()->distinct()->pluck('tipo')->all());
        $this->assertGreaterThanOrEqual(4, Cliente::query()->distinct()->pluck('forma_pago')->count());

        // Los precios acordados con una cadena son los mismos en todas las sucursales.
        $precios = DB::table('ventas.precios_cliente as p')->join('ventas.clientes as c', 'c.id', '=', 'p.cliente_id')->join('catalogo.servicios as s', 's.id', '=', 'p.servicio_id')
            ->get(['c.nombre as cliente', 's.nombre as servicio', 'p.precio_centavos'])->groupBy(fn ($fila): string => $fila->cliente.'|'.$fila->servicio);
        $this->assertGreaterThan(0, $precios->count());
        $this->assertTrue($precios->every(fn ($filas): bool => $filas->pluck('precio_centavos')->unique()->count() === 1));
    }

    public function test_las_cifras_de_inicio_y_de_reportes_salen_sin_errores(): void
    {
        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $gerente = $this->persona("gerencia.{$clave}");
            $this->trabajarEn($taller, $gerente);

            $resumen = app(ResumenDelTaller::class)->para($taller, $gerente);

            $this->assertFalse($resumen->sinPedidos);
            $this->assertGreaterThan(0, $resumen->pedidosActivos);
            $this->assertNotNull($resumen->ingresos, $clave);
            $this->assertGreaterThan(0, $resumen->ingresos->mesCentavos + $resumen->ingresos->mesAnteriorCentavos, $clave);

            foreach ([RangoDeReporte::cases()[0], RangoDeReporte::cases()[2] ?? RangoDeReporte::cases()[0]] as $rango) {
                $reporte = app(ReporteDelTaller::class)->generar($taller, $rango, true);
                $this->assertNotNull($reporte, $clave);
            }
        }

        $this->contexto()->usarPlataforma();

        // Las pantallas de Inicio, Pedidos, Reportes y Finanzas abren para la Dirección General en cualquiera de sus sucursales.
        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.inicio'))->assertOk();
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.pedidos'))->assertOk();
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.reportes'))->assertOk();
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.finanzas'))->assertOk();
        }
    }

    public function test_sin_los_catalogos_de_la_plataforma_los_siembra_y_no_falla(): void
    {
        DB::table('plataforma.planes')->where('clave', 'multi')->delete();

        $this->assertFalse(DB::table('plataforma.planes')->where('clave', 'multi')->exists());

        $this->sembrar();

        $this->assertTrue(DB::table('plataforma.planes')->where('clave', 'multi')->exists());
        $this->assertSame(4, Taller::query()->count());
    }

    public function test_se_corre_con_db_seed_y_en_menos_de_noventa_segundos(): void
    {
        $inicio = hrtime(true);

        $this->artisan('db:seed', ['--class' => DemoVisionDigitalSeeder::class])->assertSuccessful();

        $segundos = (hrtime(true) - $inicio) / 1e9;

        $this->assertSame(4, Taller::query()->count());
        $this->assertLessThan(90, $segundos);

        // La segunda vez avisa que ya estaba sembrada y no cambia nada.
        $conteos = $this->conteos();
        $this->artisan('db:seed', ['--class' => DemoVisionDigitalSeeder::class])->expectsOutputToContain('ya estaba sembrada')->assertSuccessful();
        $this->assertSame($conteos, $this->conteos());
    }

    public function test_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        (new DemoVisionDigitalSeeder)->run();
    }

    public function test_la_siembra_no_manda_correos_ni_avisos_fuera_de_la_campana(): void
    {
        Notification::fake();
        Mail::fake();

        $this->sembrar();

        Notification::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('comunicacion.envios_correo')->count());
    }
}
