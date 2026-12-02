<?php

namespace Tests\Feature\Seguridad;

use App\Models\Auditoria\RegistroAuditoria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * La bitácora es de solo inserción; su única salida es la depuración por retención, y la base
 * misma la limita a registros de más de 12 meses.
 */
class DepuracionDeBitacoraTest extends TestCase
{
    private function registro(string $evento, string $hace): int
    {
        return DB::table('auditoria.registros')->insertGetId([
            'categoria' => 'taller',
            'evento' => $evento,
            'descripcion' => 'Prueba',
            'created_at' => now()->sub($hace),
        ]);
    }

    private function existe(int $id): bool
    {
        return DB::table('auditoria.registros')->where('id', $id)->exists();
    }

    public function test_depura_lo_que_pasa_la_retencion_y_deja_constancia(): void
    {
        $viejo = $this->registro('prueba.viejo', '25 months');
        $limite = $this->registro('prueba.casi', '23 months');
        $reciente = $this->registro('prueba.reciente', '2 days');

        $this->artisan('crokis:depurar-bitacora')->assertSuccessful();

        $this->assertFalse($this->existe($viejo));
        $this->assertTrue($this->existe($limite));
        $this->assertTrue($this->existe($reciente));

        $constancia = RegistroAuditoria::query()->where('evento', 'bitacora.depurada')->sole();
        $this->assertSame(1, $constancia->datos['registros']);
        $this->assertSame(24, $constancia->datos['meses']);
    }

    public function test_nunca_depura_menos_de_doce_meses_aunque_se_lo_pidan(): void
    {
        $de11 = $this->registro('prueba.once', '11 months');
        $de13 = $this->registro('prueba.trece', '13 months');

        $this->artisan('crokis:depurar-bitacora', ['--meses' => 1])->assertSuccessful();

        $this->assertTrue($this->existe($de11));
        $this->assertFalse($this->existe($de13));
    }

    public function test_sin_nada_que_depurar_no_deja_constancia(): void
    {
        $this->registro('prueba.reciente', '1 day');

        $this->artisan('crokis:depurar-bitacora')->assertSuccessful();

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'bitacora.depurada')->count());
    }

    public function test_fuera_de_la_depuracion_la_base_sigue_rechazando_borrar_incluso_lo_viejo(): void
    {
        $viejo = $this->registro('prueba.viejo', '30 months');

        try {
            DB::transaction(fn () => DB::table('auditoria.registros')->where('id', $viejo)->delete());
            $this->fail('La base debía rechazar el borrado sin la depuración declarada.');
        } catch (QueryException $excepcion) {
            $this->assertStringContainsString('solo inserción', $excepcion->getMessage());
        }

        $this->assertTrue($this->existe($viejo));
    }

    public function test_aun_declarando_la_depuracion_la_base_protege_lo_reciente_y_las_modificaciones(): void
    {
        $reciente = $this->registro('prueba.reciente', '3 months');

        try {
            DB::transaction(function () use ($reciente): void {
                DB::select("select set_config('app.depurando_bitacora', 'si', true)");
                DB::table('auditoria.registros')->where('id', $reciente)->delete();
            });
            $this->fail('La base no debe soltar un registro de menos de 12 meses.');
        } catch (QueryException) {
            // esperado
        }

        try {
            DB::transaction(function () use ($reciente): void {
                DB::select("select set_config('app.depurando_bitacora', 'si', true)");
                DB::table('auditoria.registros')->where('id', $reciente)->update(['descripcion' => 'Cambiada']);
            });
            $this->fail('Una modificación nunca se permite, ni en la depuración.');
        } catch (QueryException) {
            // esperado
        }

        $this->assertTrue($this->existe($reciente));
        $this->assertSame('Prueba', DB::table('auditoria.registros')->where('id', $reciente)->value('descripcion'));
    }

    public function test_el_comando_esta_programado_una_vez_al_mes(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('crokis:depurar-bitacora')->assertSuccessful();
    }
}
