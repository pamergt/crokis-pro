<?php

namespace Tests\Feature\Seguridad;

use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Support\BaseDatos\Esquema;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * El aislamiento entre talleres tiene dos capas y las dos se prueban:
 * el scope global de Eloquent y Row-Level Security dentro de PostgreSQL.
 */
class AislamientoEntreTalleresTest extends TestCase
{
    private Taller $uno;

    private Taller $otro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uno = $this->crearTaller();
        $this->otro = $this->crearTaller();

        foreach ([$this->uno, $this->otro] as $taller) {
            TallerHorario::query()->create([
                'taller_id' => $taller->id, 'dia_semana' => 1, 'abierto' => true, 'desde' => '08:00', 'hasta' => '17:00',
            ]);
        }
    }

    public function test_eloquent_solo_devuelve_filas_del_taller_del_contexto(): void
    {
        $this->contexto()->usarTaller($this->uno);

        $this->assertSame([$this->uno->id], TallerHorario::query()->pluck('taller_id')->all());
        $this->assertNull(TallerHorario::query()->where('taller_id', $this->otro->id)->first());
    }

    public function test_sin_contexto_no_se_ve_ninguna_fila(): void
    {
        $this->contexto()->limpiar();

        $this->assertSame(0, TallerHorario::query()->count());
    }

    public function test_el_ambito_de_plataforma_ve_todos_los_talleres(): void
    {
        $this->contexto()->usarPlataforma();

        $this->assertSame(2, TallerHorario::query()->count());
    }

    public function test_un_modelo_nuevo_toma_el_taller_del_contexto(): void
    {
        $this->contexto()->usarTaller($this->uno);

        $horario = TallerHorario::query()->create(['dia_semana' => 2, 'abierto' => false]);

        $this->assertSame($this->uno->id, $horario->taller_id);
    }

    public function test_no_se_puede_crear_un_modelo_de_taller_sin_saber_de_que_taller_es(): void
    {
        $this->contexto()->usarPlataforma();

        $this->expectException(LogicException::class);

        TallerHorario::query()->create(['dia_semana' => 3, 'abierto' => false]);
    }

    public function test_postgres_oculta_las_filas_de_otro_taller_aunque_la_consulta_olvide_el_scope(): void
    {
        $this->exigirRolSinPrivilegios();
        $this->contexto()->usarTaller($this->uno);

        // Consulta cruda, sin Eloquent ni filtro por taller: la frena Row-Level Security.
        $talleres = DB::table('plataforma.taller_horarios')->pluck('taller_id')->all();

        $this->assertSame([$this->uno->id], $talleres);
        $this->assertSame(0, DB::table('plataforma.taller_horarios')->where('taller_id', $this->otro->id)->count());
    }

    public function test_postgres_no_deja_ver_nada_sin_ambito(): void
    {
        $this->exigirRolSinPrivilegios();
        $this->contexto()->limpiar();

        $this->assertSame(0, DB::table('plataforma.taller_horarios')->count());
    }

    public function test_postgres_rechaza_escribir_en_otro_taller(): void
    {
        $this->exigirRolSinPrivilegios();
        $this->contexto()->usarTaller($this->uno);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/row-level security/i');

        DB::table('plataforma.taller_horarios')->insert([
            'taller_id' => $this->otro->id, 'dia_semana' => 4, 'abierto' => false,
        ]);
    }

    public function test_postgres_no_deja_modificar_filas_de_otro_taller(): void
    {
        $this->exigirRolSinPrivilegios();
        $this->contexto()->usarTaller($this->uno);

        $afectadas = DB::table('plataforma.taller_horarios')
            ->where('taller_id', $this->otro->id)
            ->update(['abierto' => false]);

        $this->assertSame(0, $afectadas);

        $this->contexto()->usarPlataforma();
        $this->assertTrue((bool) DB::table('plataforma.taller_horarios')->where('taller_id', $this->otro->id)->value('abierto'));
    }

    public function test_el_ambito_temporal_se_restaura_aunque_la_tarea_falle(): void
    {
        $this->contexto()->usarTaller($this->uno);

        try {
            $this->contexto()->comoPlataforma(function (): never {
                throw new LogicException('falla a propósito');
            });
        } catch (LogicException) {
            // Se esperaba.
        }

        $this->assertSame($this->uno->id, $this->contexto()->tallerId());
        $this->assertSame([$this->uno->id], TallerHorario::query()->pluck('taller_id')->all());
    }

    public function test_toda_tabla_con_taller_obligatorio_tiene_su_politica_forzada(): void
    {
        $protegidas = DB::table('pg_class as c')
            ->join('pg_namespace as n', 'n.oid', '=', 'c.relnamespace')
            ->where('c.relrowsecurity', true)
            ->where('c.relforcerowsecurity', true)
            ->selectRaw("n.nspname || '.' || c.relname as tabla")
            ->pluck('tabla')
            ->all();

        // El invariante sale de la base, no de una lista a mano: así una tabla
        // nueva con `taller_id` obligatorio no puede quedar sin protección.
        $conTaller = DB::table('information_schema.columns')
            ->where('column_name', 'taller_id')
            ->where('is_nullable', 'NO')
            ->whereNotIn('table_schema', ['public'])
            ->selectRaw("table_schema || '.' || table_name as tabla")
            ->pluck('tabla')
            ->all();

        // Las que el login o el panel necesitan leer antes de saber el taller.
        $excepciones = ['seguridad.membresias', 'plataforma.feature_flag_taller'];

        $this->assertEqualsCanonicalizing(array_values(array_diff($conTaller, $excepciones)), $protegidas);

        // Y las que ya existían al activar la seguridad por fila siguen todas protegidas.
        $this->assertEmpty(array_diff(Esquema::TABLAS_POR_TALLER, $protegidas));
    }

    /**
     * Los superusuarios y los roles con BYPASSRLS se saltan las políticas:
     * con uno de esos la prueba no diría nada.
     */
    private function exigirRolSinPrivilegios(): void
    {
        $rol = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

        if ($rol->rolsuper || $rol->rolbypassrls) {
            $this->markTestSkipped('El rol de base de datos es superusuario o tiene BYPASSRLS: Row-Level Security no aplica.');
        }
    }
}
