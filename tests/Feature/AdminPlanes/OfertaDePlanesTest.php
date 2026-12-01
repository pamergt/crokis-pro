<?php

namespace Tests\Feature\AdminPlanes;

use App\Models\Auditoria\RegistroAuditoria;
use App\Services\Plataforma\Planes\OfertaDePlanes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfertaDePlanesTest extends PruebaDePlanes
{
    private function oferta(): OfertaDePlanes
    {
        return app(OfertaDePlanes::class);
    }

    public function test_sin_ajuste_guardado_se_cobra(): void
    {
        $this->assertSame(OfertaDePlanes::GRATIS_Y_PRO, $this->oferta()->actual());
        $this->assertFalse($this->oferta()->soloGratis());
    }

    public function test_cambiar_la_oferta_la_guarda_en_los_ajustes_y_deja_bitacora(): void
    {
        $admin = $this->crearInterno();

        $this->oferta()->cambiar(OfertaDePlanes::SOLO_GRATIS, $admin);

        $this->assertTrue($this->oferta()->soloGratis());
        $this->assertSame('"solo_gratis"', DB::table('plataforma.ajustes')->where('clave', 'oferta')->value('valor'));

        $registro = RegistroAuditoria::query()->where('evento', 'plan.oferta_cambiada')->sole();
        $this->assertSame($admin->id, $registro->usuario_id);
        $this->assertSame(['antes' => 'gratis_y_pro', 'despues' => 'solo_gratis'], $registro->datos);

        $this->oferta()->cambiar(OfertaDePlanes::GRATIS_Y_PRO, $admin);
        $this->assertFalse($this->oferta()->soloGratis());
        $this->assertSame(1, DB::table('plataforma.ajustes')->where('clave', 'oferta')->count());
    }

    public function test_repetir_la_oferta_vigente_no_deja_rastro(): void
    {
        $this->oferta()->cambiar(OfertaDePlanes::GRATIS_Y_PRO, $this->crearInterno());

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'plan.oferta_cambiada')->count());
    }

    public function test_una_oferta_que_no_existe_se_rechaza(): void
    {
        $this->expectException(ValidationException::class);

        $this->oferta()->cambiar('regalado', $this->crearInterno());
    }

    public function test_un_ajuste_con_basura_se_lee_como_la_oferta_por_defecto(): void
    {
        DB::table('plataforma.ajustes')->insert(['clave' => 'oferta', 'valor' => json_encode(['x' => 1]), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(OfertaDePlanes::GRATIS_Y_PRO, $this->oferta()->actual());
    }
}
