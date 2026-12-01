<?php

namespace Tests\Feature\Onboarding;

use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;

/**
 * Datos de prueba del asistente de alta: las nueve técnicas del catálogo y un
 * taller en el punto del asistente que cada prueba necesita.
 */
trait PreparaAsistente
{
    private const TECNICAS = [
        'serigrafia' => 'Serigrafía', 'bordado' => 'Bordado', 'dtf' => 'Transfer DTF',
        'sublimacion' => 'Sublimación', 'vinil' => 'Vinil textil', 'laser' => 'Grabado láser',
        'dtg' => 'Impresión directa a la prenda', 'confeccion' => 'Costura y confección', 'otra' => 'Otra técnica',
    ];

    private function crearTecnicas(): void
    {
        $orden = 0;

        foreach (self::TECNICAS as $clave => $nombre) {
            Tecnica::query()->firstOrCreate(['clave' => $clave], ['nombre' => $nombre, 'orden' => $orden++, 'activa' => true]);
        }
    }

    /**
     * Un taller recién activado: dueño, plan sin límites y el asistente sin empezar.
     *
     * @param  array<string, mixed>  $atributos
     */
    private function tallerNuevo(array $atributos = []): Taller
    {
        $this->crearTecnicas();

        return $this->crearTaller(['nombre' => 'Textiles Mixco', 'telefono' => null, 'onboarding_completado_at' => null, ...$atributos]);
    }

    /**
     * Con «Datos del taller» ya completos.
     */
    private function conDatos(Taller $taller): Taller
    {
        $taller->forceFill([
            'direccion' => '4a calle 8-32, zona 1, Mixco',
            'radio_entrega' => '15',
            'telefono' => '5512 8890',
        ])->save();

        return $taller;
    }

    /**
     * Con «Técnicas» elegidas.
     *
     * @param  list<string>  $claves
     */
    private function conTecnicas(Taller $taller, array $claves = ['serigrafia', 'dtf', 'bordado']): Taller
    {
        $taller->mergeCasts(['onboarding_tecnicas' => 'array']);
        $taller->forceFill(['onboarding_tecnicas' => $claves])->save();

        return $taller;
    }

    /**
     * Con «Capacidad» de cada técnica elegida ya declarada.
     */
    private function conCapacidad(Taller $taller): Taller
    {
        $taller->mergeCasts(['onboarding_tecnicas' => 'array']);

        foreach ($taller->onboarding_tecnicas as $clave) {
            CapacidadTecnica::query()->firstOrCreate(
                ['taller_id' => $taller->getKey(), 'tecnica_id' => Tecnica::query()->where('clave', $clave)->value('id')],
                ['declarada_piezas_semana' => 500],
            );
        }

        return $taller;
    }

    /**
     * El taller con los tres pasos obligatorios hechos: ya puede entrar a «Máquinas».
     */
    private function tallerHastaCapacidad(): Taller
    {
        return $this->conCapacidad($this->conTecnicas($this->conDatos($this->tallerNuevo())));
    }
}
