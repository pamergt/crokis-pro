<?php

namespace Tests\Feature\Ayuda;

use App\Models\Soporte\PreguntaFrecuente;
use App\Models\Soporte\TemaAyuda;
use App\Services\Soporte\CentroDeAyuda;
use Tests\TestCase;

/**
 * El centro de ayuda como servicio: temas con conteo, grupos y búsqueda sin
 * distinguir mayúsculas ni tildes, sobre el contenido real.
 */
class CentroDeAyudaTest extends TestCase
{
    use PruebaDeAyuda;

    private CentroDeAyuda $centro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sembrarAyuda();
        $this->centro = app(CentroDeAyuda::class);
    }

    public function test_los_temas_vienen_en_orden_con_el_conteo_de_sus_preguntas(): void
    {
        $this->assertSame(
            ['empezar' => 2, 'pedidos' => 4, 'catalogo' => 4, 'produccion' => 3, 'inventario' => 2, 'dinero' => 3, 'cuenta' => 3],
            $this->centro->temas()->pluck('preguntas_count', 'clave')->all(),
        );
        $this->assertSame(21, $this->centro->total());
    }

    public function test_sin_filtro_agrupa_las_21_preguntas_por_tema_en_el_orden_del_diseno(): void
    {
        $grupos = $this->centro->grupos();

        $this->assertSame(['empezar', 'pedidos', 'catalogo', 'produccion', 'inventario', 'dinero', 'cuenta'], $grupos->pluck('clave')->all());
        $this->assertSame(21, $grupos->sum(fn (TemaAyuda $grupo): int => $grupo->preguntas->count()));
        $this->assertSame(
            ['¿Por dónde empiezo si acabo de entrar?', '¿Puedo usar el sistema sin llenar todo de una vez?'],
            $grupos->first()->preguntas->pluck('pregunta')->all(),
        );
        $this->assertSame('por-donde-empiezo', $this->centro->primeraClave());
    }

    public function test_un_tema_solo_trae_sus_preguntas(): void
    {
        $grupos = $this->centro->grupos('dinero');

        $this->assertSame(['dinero'], $grupos->pluck('clave')->all());
        $this->assertSame(3, $grupos->first()->preguntas->count());
        $this->assertSame([], $this->centro->grupos('no-existe')->all());
    }

    public function test_busca_en_la_pregunta_la_respuesta_y_los_pasos(): void
    {
        $claves = fn (string $texto): array => $this->centro->grupos(CentroDeAyuda::TODOS, $texto)
            ->flatMap(fn (TemaAyuda $grupo) => $grupo->preguntas->pluck('clave'))->all();

        $this->assertSame(['punto-de-reorden'], $claves('punto de reorden'), 'en la pregunta');
        $this->assertSame(['rastreo-con-el-transportista'], $claves('número de guía'), 'en la respuesta');
        $this->assertSame(['por-donde-empiezo'], $claves('rendimiento aproximado'), 'en un paso');
    }

    public function test_la_busqueda_no_distingue_mayusculas_ni_tildes(): void
    {
        $claves = fn (string $texto): array => $this->centro->grupos(CentroDeAyuda::TODOS, $texto)
            ->flatMap(fn (TemaAyuda $grupo) => $grupo->preguntas->pluck('clave'))->all();

        $this->assertSame(['invitar-a-alguien-del-equipo', 'cambiar-mi-contrasena'], $claves('CONTRASENA'), 'la eñe sin tilde');
        $this->assertSame($claves('contrasena'), $claves('contraseña'));
        $this->assertContains('que-puede-ver-cada-rol', $claves('PRODUCCIÓN'), 'tilde y mayúsculas en el texto buscado');
        $this->assertContains('que-puede-ver-cada-rol', $claves('produccion'));
        $this->assertSame($claves('Catalogo'), $claves('catálogo'));
        $this->assertNotEmpty($claves('catalogo'));
    }

    public function test_los_comodines_de_like_se_buscan_como_texto(): void
    {
        // «%» no es un comodín: solo aparece en el «50%» de la pregunta del anticipo.
        $this->assertSame(['dinero'], $this->centro->grupos(CentroDeAyuda::TODOS, '%')->pluck('clave')->all());
        $this->assertSame([], $this->centro->grupos(CentroDeAyuda::TODOS, '_')->all());
        $this->assertSame([], $this->centro->grupos(CentroDeAyuda::TODOS, 'pedido%reorden')->all());
    }

    public function test_la_busqueda_y_el_tema_se_combinan(): void
    {
        $this->assertSame([], $this->centro->grupos('inventario', 'anticipo')->all());
        $this->assertSame(['dinero'], $this->centro->grupos('dinero', 'anticipo')->pluck('clave')->all());
    }

    public function test_una_busqueda_muy_larga_se_recorta(): void
    {
        $this->assertSame(CentroDeAyuda::LARGO_MAXIMO_DE_BUSQUEDA, mb_strlen(CentroDeAyuda::normalizar(str_repeat('á', 500))));
        $this->assertSame('ano nuevo', CentroDeAyuda::normalizar('  AÑO Nuevo '));
    }

    public function test_lo_inactivo_no_se_muestra_ni_se_cuenta(): void
    {
        PreguntaFrecuente::query()->where('clave', 'punto-de-reorden')->update(['activa' => false]);
        PreguntaFrecuente::query()->where('clave', 'inventario-se-descuenta-solo')->update(['activa' => false]);

        $this->assertSame(19, $this->centro->total());
        $this->assertNotContains('inventario', $this->centro->temas()->pluck('clave')->all(), 'un tema sin preguntas activas no se ofrece');
        $this->assertNotContains('inventario', $this->centro->grupos()->pluck('clave')->all());
        $this->assertSame([], $this->centro->grupos(CentroDeAyuda::TODOS, 'punto de reorden')->all());
        $this->assertTrue($this->centro->existeElTema('inventario'), 'el tema existe aunque esté vacío');
    }

    public function test_el_contenido_es_global_y_no_depende_del_taller(): void
    {
        $uno = $this->crearTaller();
        $otro = $this->crearTaller();

        $this->contexto()->usarTaller($uno);
        $deUno = $this->centro->grupos()->flatMap(fn (TemaAyuda $grupo) => $grupo->preguntas->pluck('clave'))->all();
        $this->contexto()->usarTaller($otro);
        $deOtro = $this->centro->grupos()->flatMap(fn (TemaAyuda $grupo) => $grupo->preguntas->pluck('clave'))->all();

        $this->assertCount(21, $deUno);
        $this->assertSame($deUno, $deOtro);
    }
}
