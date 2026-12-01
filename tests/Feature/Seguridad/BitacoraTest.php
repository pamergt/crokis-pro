<?php

namespace Tests\Feature\Seguridad;

use App\Models\Auditoria\RegistroAuditoria;
use App\Services\Auditoria\Bitacora;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class BitacoraTest extends TestCase
{
    public function test_registra_quien_hizo_que_y_en_que_taller(): void
    {
        $taller = $this->crearTaller();
        $duenio = $this->duenoDe($taller);

        $this->trabajarEn($taller, $duenio);

        $registro = app(Bitacora::class)->registrar(Bitacora::CATEGORIA_USUARIO, 'usuario.rol_cambiado', 'Cambió un rol', sujeto: $duenio);

        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($duenio->id, $registro->usuario_id);
        $this->assertSame($duenio->nombre, $registro->actor_nombre);
        $this->assertSame($duenio->getMorphClass(), $registro->sujeto_tipo);
    }

    public function test_el_modelo_no_permite_editar_ni_borrar(): void
    {
        $registro = app(Bitacora::class)->registrar(Bitacora::CATEGORIA_ACCESO, 'prueba', 'Entrada de prueba');

        $this->expectException(LogicException::class);

        $registro->update(['descripcion' => 'alterada']);
    }

    public function test_la_base_rechaza_modificaciones_aunque_no_pasen_por_el_modelo(): void
    {
        $registro = app(Bitacora::class)->registrar(Bitacora::CATEGORIA_ACCESO, 'prueba', 'Entrada de prueba');

        try {
            DB::transaction(fn () => DB::table('auditoria.registros')->where('id', $registro->id)->update(['descripcion' => 'alterada']));
            $this->fail('La base aceptó un UPDATE sobre la bitácora.');
        } catch (QueryException $excepcion) {
            $this->assertStringContainsString('solo inserción', $excepcion->getMessage());
        }

        try {
            DB::transaction(fn () => DB::table('auditoria.registros')->where('id', $registro->id)->delete());
            $this->fail('La base aceptó un DELETE sobre la bitácora.');
        } catch (QueryException $excepcion) {
            $this->assertStringContainsString('solo inserción', $excepcion->getMessage());
        }

        $this->assertSame('Entrada de prueba', RegistroAuditoria::query()->findOrFail($registro->id)->descripcion);
    }
}
