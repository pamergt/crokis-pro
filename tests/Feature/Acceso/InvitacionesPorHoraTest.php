<?php

namespace Tests\Feature\Acceso;

use App\Enums\ClaveRol;
use App\Models\Seguridad\Rol;
use App\Services\Acceso\GestorInvitaciones;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvitacionesPorHoraTest extends TestCase
{
    public function test_un_taller_no_manda_invitaciones_sin_fin(): void
    {
        Notification::fake();
        config(['crokis.acceso.invitacion.por_taller_por_hora' => 2]);

        $taller = $this->crearTaller();
        $otro = $this->crearTaller();
        $dueno = $this->duenoDe($taller);
        $this->trabajarEn($taller, $dueno);
        $gestor = $this->app->make(GestorInvitaciones::class);
        $rol = Rol::porClave(ClaveRol::Gerente);

        $gestor->invitarATaller($taller, 'uno@monobranding.gt', $rol, $dueno);
        $gestor->invitarATaller($taller, 'dos@monobranding.gt', $rol, $dueno);

        try {
            $gestor->invitarATaller($taller, 'tres@monobranding.gt', $rol, $dueno);
            $this->fail('La tercera invitación de la hora debía frenarse.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('correo', $excepcion->errors());
        }

        $this->assertSame(0, $taller->membresias()->whereHas('usuario', fn ($q) => $q->where('correo', 'tres@monobranding.gt'))->count());

        // Otro taller tiene su propio cupo de la hora.
        $this->trabajarEn($otro, $this->duenoDe($otro));
        $gestor->invitarATaller($otro, 'uno@otro.gt', $rol, $this->duenoDe($otro));
        $this->assertSame(1, $otro->membresias()->whereHas('usuario', fn ($q) => $q->where('correo', 'uno@otro.gt'))->count());
    }
}
