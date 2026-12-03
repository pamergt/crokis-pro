<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Livewire\Taller\Sucursales;
use App\Services\Sucursales\ConsolidadoDeSucursales;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

/** TEMPORAL: vuelca el HTML de cada estado para capturarlo. Se borra al terminar. */
class VolcadoTemporalTest extends PruebaDeSucursales
{
    private const SALIDA = '/tmp/claude-0/-home-user/a076f32d-3684-5bda-88a0-988ac842c152/scratchpad/shots-sucursales/';

    private function pagina(string $cuerpo, $respuesta): string
    {
        $html = $respuesta->getContent();
        $html = preg_replace('#<main([^>]*)>.*</main>#s', '<main$1>'.str_replace('$', '\\$', $cuerpo).'</main>', $html);
        $html = preg_replace('#<head>#', '<head><base href="file:///home/user/crokis-pro/public/">', $html, 1);

        return $html;
    }

    public function test_volcar(): void
    {
        $centro = $this->sucursal('Visón Digital Centro', ['municipio_zona' => 'Zona 1']);
        $norte = $this->sucursal('Visón Digital Norte', ['municipio_zona' => 'Zona 17']);
        $sur = $this->sucursal('Visón Digital Villa Nueva', ['municipio_zona' => 'Villa Nueva']);
        $este = $this->sucursal('Visón Digital Oriente', ['municipio_zona' => 'Chiquimula'], conReportes: false);
        $pausada = $this->sucursal('Visón Digital Antigua', ['municipio_zona' => 'Antigua Guatemala']);
        $persona = $this->persona([[$centro, ClaveRol::Dueno], [$norte, ClaveRol::Gerente], [$sur, ClaveRol::Ventas], [$este, ClaveRol::Dueno], [$pausada, ClaveRol::Dueno]]);

        foreach ([[$centro, 1_850_000, 1_200_000], [$norte, 920_000, 1_000_000], [$este, 400_000, 100_000]] as [$taller, $a, $b]) {
            $this->venta($taller, '2026-09-02 10:00:00', $a);
            $this->venta($taller, '2026-08-20 10:00:00', (int) ($a / 2));
            $this->venta($taller, '2026-07-15 10:00:00', $b);
            $d = $this->activo($taller, '2026-09-10', EstadoPedido::Aprobado, 300_000);
            $this->activo($taller, '2026-09-01', EstadoPedido::EnProduccion, 200_000);
            $this->pago($d, 100_000);
            $this->insumo($taller, 'Tinta negra', 0, 5);
            $this->horario($taller);
            foreach (range(0, $taller === $norte ? 3 : 1) as $dia) {
                $this->programar($d, '2026-09-0'.(1 + $dia), $taller === $norte ? 10 : 11);
            }
        }
        $this->activo($sur, '2026-09-08', EstadoPedido::Recibido, 150_000);
        $this->activo($sur, '2026-09-09', EstadoPedido::Aprobado, 150_000);
        $pausada->forceFill(['estado' => 'suspendido'])->save();

        $skeleton = $this->entrarComo($persona, $centro)->get('/sucursales');
        file_put_contents(self::SALIDA.'skeleton.html', $this->pagina('', $skeleton) === '' ? '' : $this->pagina($this->mainDe($skeleton), $skeleton));

        // Con datos: la persona es Dueño en Centro, Gerente en Norte, Ventas en Sur, Dueño en Oriente (plan sin reportes) y Antigua está pausada.
        $this->trabajarEn($centro, $persona);
        $cuerpo = Livewire::withoutLazyLoading()->test(Sucursales::class)->html();
        file_put_contents(self::SALIDA.'datos.html', $this->pagina($cuerpo, $skeleton));

        // Una sucursal que falla.
        $norte->forceFill(['zona_horaria' => 'No/Existe'])->save();
        $this->trabajarEn($centro, $persona);
        $cuerpo = Livewire::withoutLazyLoading()->test(Sucursales::class)->html();
        file_put_contents(self::SALIDA.'falla.html', $this->pagina($cuerpo, $skeleton));

        // Error general.
        $this->mock(ConsolidadoDeSucursales::class, fn ($m) => $m->shouldReceive('para')->andThrow(new QueryException('pgsql', 'select 1', [], new \Exception('x'))));
        $this->trabajarEn($centro, $persona);
        $cuerpo = Livewire::withoutLazyLoading()->test(Sucursales::class)->html();
        file_put_contents(self::SALIDA.'error.html', $this->pagina($cuerpo, $skeleton));

        $this->assertTrue(true);
    }

    private function mainDe($respuesta): string
    {
        preg_match('#<main[^>]*>(.*)</main>#s', $respuesta->getContent(), $m);

        return $m[1];
    }
}
