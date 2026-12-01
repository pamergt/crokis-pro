<?php

namespace Tests\Feature\Catalogo;

use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use Database\Seeders\DemoCatalogoSeeder;
use Tests\TestCase;

/**
 * La semilla de demostración completa el catálogo de «Mono Branding» sin
 * duplicar nada y sin pisar lo que ya tiene escalas.
 */
class DemoCatalogoSeederTest extends TestCase
{
    use PreparaCatalogo;

    public function test_completa_el_catalogo_con_los_servicios_del_diseno_y_es_idempotente(): void
    {
        $this->crearListasGlobales();
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $otro = $this->crearTaller(['nombre' => 'Otro taller']);

        // Lo mínimo que deja DemoOperacionSeeder: la categoría y el servicio, sin escalas ni características.
        $bordado = $this->crearCategoria($taller, 'Bordado', 'otra');
        $bordado->caracteristicas()->detach();
        $gorra = $this->crearServicio($bordado, 'Gorra bordada', ['dias_produccion' => 5, 'cantidad_minima' => 12], []);

        $this->seed(DemoCatalogoSeeder::class);

        $this->assertSame(['Serigrafía', 'Bordado', 'Transfer DTF', 'Sublimación', 'Vinil textil', 'Grabado láser'], Categoria::query()->where('taller_id', $taller->id)->orderBy('orden')->pluck('nombre')->all());
        $this->assertSame(15, Servicio::query()->where('taller_id', $taller->id)->count());
        $this->assertSame(0, Servicio::query()->where('taller_id', $otro->id)->count());
        $this->assertSame(['hilos', 'posicion', 'puntadas'], $bordado->caracteristicas()->pluck('clave')->all());

        $gorra->refresh();
        $this->assertSame($bordado->id, $gorra->categoria_id);
        $this->assertSame(['S/M', 'L/XL'], $gorra->tallas);
        $this->assertSame('Hasta 6 hilos', $gorra->valores_caracteristicas['hilos']);
        $this->assertSame([[1, 35, 6_500], [36, 99, 5_800], [100, null, 5_200]], $gorra->escalas->map(fn (EscalaPrecio $e): array => [$e->desde, $e->hasta, $e->precio_centavos])->all());

        $taza = Servicio::query()->where('nombre', 'Taza sublimada 11 oz')->sole();
        $this->assertFalse($taza->activo, 'la taza del diseño está pausada');

        foreach (Servicio::query()->where('taller_id', $taller->id)->with('escalas')->get() as $servicio) {
            $this->assertNotEmpty($servicio->escalas, $servicio->nombre);
            $this->assertSame(array_values(array_intersect($servicio->tipo()->tallas(), $servicio->tallas)), $servicio->tallas, "{$servicio->nombre}: tallas del tipo");
        }

        // Una segunda corrida no duplica nada y respeta lo que ya se editó.
        $gorra->escalas()->delete();
        EscalaPrecio::query()->create(['taller_id' => $taller->id, 'servicio_id' => $gorra->id, 'desde' => 1, 'hasta' => null, 'precio_centavos' => 9_900]);
        $gorra->update(['nombre' => 'Gorra bordada', 'dias_produccion' => 9]);

        $this->seed(DemoCatalogoSeeder::class);

        $this->assertSame(15, Servicio::query()->where('taller_id', $taller->id)->count());
        $this->assertSame(6, Categoria::query()->where('taller_id', $taller->id)->count());
        $this->assertSame(9, $gorra->refresh()->dias_produccion);
        $this->assertSame([9_900], $gorra->escalas->pluck('precio_centavos')->all());
    }
}
