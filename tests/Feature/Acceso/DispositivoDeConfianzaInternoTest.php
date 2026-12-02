<?php

namespace Tests\Feature\Acceso;

use App\Enums\ClaveRol;
use App\Models\Seguridad\DispositivoConfianza;
use App\Services\Acceso\GestorDispositivos;
use Illuminate\Http\Request;
use Tests\TestCase;

class DispositivoDeConfianzaInternoTest extends TestCase
{
    public function test_el_dispositivo_del_equipo_interno_dura_menos_que_el_de_un_taller(): void
    {
        $gestor = $this->app->make(GestorDispositivos::class);
        $duenio = $this->duenoDe($this->crearTaller());
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $delTaller = $gestor->confiar($duenio, Request::create('/'));
        $interno = $gestor->confiar($soporte, Request::create('/'));

        $this->assertEqualsWithDelta(30, now()->diffInDays(DispositivoConfianza::query()->findOrFail($delTaller->getKey())->expira_at, false), 1);
        $this->assertEqualsWithDelta(7, now()->diffInDays(DispositivoConfianza::query()->findOrFail($interno->getKey())->expira_at, false), 1);
    }
}
