<?php

namespace Tests\Feature\Ayuda;

use App\Enums\ClaveRol;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Database\Seeders\AyudaSeeder;

/**
 * Lo que comparten las pruebas de Ayuda: el contenido real del centro de
 * ayuda y una persona con un rol, ya trabajando en su taller.
 */
trait PruebaDeAyuda
{
    protected function sembrarAyuda(): void
    {
        $this->seed(AyudaSeeder::class);
    }

    /**
     * Persona activa con ese rol en el taller, lista para probar un componente
     * Livewire (el ámbito queda fijado en el taller).
     */
    protected function como(Taller $taller, ClaveRol $rol = ClaveRol::Dueno): Usuario
    {
        $usuario = $this->crearMiembro($taller, $rol);
        $this->trabajarEn($taller, $usuario);

        return $usuario;
    }

    /**
     * Los textos aparecen en ese orden dentro del HTML. (`assertSeeInOrder` de
     * Livewire compara contra el JSON de la respuesta, con las tildes escapadas.)
     *
     * @param  list<string>  $textos
     */
    protected function assertEnOrden(array $textos, string $html): void
    {
        $desde = 0;

        foreach ($textos as $texto) {
            $posicion = mb_strpos($html, $texto, $desde);
            $this->assertNotFalse($posicion, "No aparece «{$texto}» después de la posición {$desde}.");
            $desde = $posicion + mb_strlen($texto);
        }
    }
}
