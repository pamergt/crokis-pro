<?php

namespace App\Support\BaseDatos;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Convenciones de PostgreSQL que comparten las migraciones: esquemas por
 * dominio, restricciones CHECK, seguridad por fila y tablas de solo inserción.
 */
final class Esquema
{
    /**
     * Esquemas de dominio. `public` queda para la infraestructura del
     * framework (migraciones, caché, colas y sesiones HTTP).
     *
     * @var list<string>
     */
    public const ESQUEMAS = [
        'seguridad',
        'plataforma',
        'comunicacion',
        'auditoria',
        'catalogo',
        'ventas',
        'produccion',
        'logistica',
        'inventario',
        'finanzas',
        'soporte',
    ];

    /**
     * Tablas cuyos datos pertenecen a un solo taller y quedan protegidas
     * con Row-Level Security además del scope global de Eloquent.
     *
     * @var list<string>
     */
    public const TABLAS_POR_TALLER = [
        'plataforma.taller_horarios',
        'plataforma.suscripciones',
        'plataforma.facturas',
        'plataforma.metodos_pago',
        'comunicacion.plantillas_mensaje',
        'catalogo.categorias',
        'catalogo.categoria_caracteristica',
        'catalogo.servicios',
        'catalogo.escalas_precio',
        'ventas.clientes',
        'ventas.notas_cliente',
        'ventas.precios_cliente',
        'ventas.pedidos',
        'ventas.pedido_items',
        'ventas.archivos_arte',
        'ventas.mockups',
        'ventas.pedido_historial',
        'produccion.maquinas',
        'produccion.capacidades_tecnica',
        'produccion.programaciones',
        'logistica.envios',
        'logistica.envio_historial',
        'inventario.insumos',
        'inventario.movimientos',
        'finanzas.pagos',
        'finanzas.gastos',
        'soporte.tickets',
        'soporte.mensajes',
    ];

    public static function crearEsquemas(): void
    {
        foreach (self::ESQUEMAS as $esquema) {
            DB::statement('CREATE SCHEMA IF NOT EXISTS '.self::identificador($esquema));
        }
    }

    public static function eliminarEsquemas(): void
    {
        foreach (array_reverse(self::ESQUEMAS) as $esquema) {
            DB::statement('DROP SCHEMA IF EXISTS '.self::identificador($esquema).' CASCADE');
        }
    }

    /**
     * Agrega una restricción CHECK con nombre estable.
     */
    public static function restriccion(string $tabla, string $nombre, string $expresion): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            self::tabla($tabla),
            self::identificador($nombre),
            $expresion,
        ));
    }

    /**
     * Limita una columna de texto a una lista cerrada de valores.
     *
     * @param  list<string>  $valores
     */
    public static function valoresPermitidos(string $tabla, string $columna, array $valores): void
    {
        $lista = implode(', ', array_map(
            static fn (string $valor): string => "'".str_replace("'", "''", $valor)."'",
            $valores,
        ));

        self::restriccion(
            $tabla,
            self::nombreCorto($tabla).'_'.$columna.'_valores',
            sprintf('%s IN (%s)', self::identificador($columna), $lista),
        );
    }

    /**
     * Activa Row-Level Security sobre una tabla con columna `taller_id`.
     *
     * La política deja pasar las filas del taller de la sesión de base de
     * datos (`app.taller_id`) o todas cuando el ámbito es `plataforma`
     * (panel admin, consola y colas). Sin ámbito no se ve ninguna fila.
     */
    public static function protegerPorTaller(string $tabla): void
    {
        $nombre = self::tabla($tabla);
        $politica = self::identificador(self::nombreCorto($tabla).'_aislamiento_taller');
        $condicion = <<<'SQL'
            current_setting('app.ambito', true) = 'plataforma'
            OR taller_id = nullif(current_setting('app.taller_id', true), '')::bigint
            SQL;

        DB::statement("ALTER TABLE {$nombre} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$nombre} FORCE ROW LEVEL SECURITY");
        DB::statement("DROP POLICY IF EXISTS {$politica} ON {$nombre}");
        DB::statement("CREATE POLICY {$politica} ON {$nombre} USING ({$condicion}) WITH CHECK ({$condicion})");
    }

    public static function desprotegerPorTaller(string $tabla): void
    {
        $nombre = self::tabla($tabla);
        $politica = self::identificador(self::nombreCorto($tabla).'_aislamiento_taller');

        DB::statement("DROP POLICY IF EXISTS {$politica} ON {$nombre}");
        DB::statement("ALTER TABLE {$nombre} NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$nombre} DISABLE ROW LEVEL SECURITY");
    }

    /**
     * La función que rechaza cualquier UPDATE o DELETE de las tablas de solo inserción.
     *
     * Una sola excepción, cuidada en tres capas: se puede borrar de `auditoria.registros` cuando la
     * conexión lo declara (`app.depurando_bitacora = si`, solo lo hace `crokis:depurar-bitacora`) y la
     * fila tiene más de 12 meses. Aun si la aplicación pidiera otra cosa, la base no suelta lo reciente.
     */
    public static function funcionDeSoloInsercion(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION auditoria.impedir_modificacion() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE'
                   AND TG_TABLE_SCHEMA = 'auditoria' AND TG_TABLE_NAME = 'registros'
                   AND current_setting('app.depurando_bitacora', true) = 'si'
                   AND OLD.created_at < now() - interval '12 months' THEN
                    RETURN OLD;
                END IF;

                RAISE EXCEPTION 'La tabla %.% es de solo inserción', TG_TABLE_SCHEMA, TG_TABLE_NAME
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$
            SQL);
    }

    /**
     * Convierte la tabla en un registro de solo inserción: cualquier UPDATE
     * o DELETE falla en la base de datos, venga de donde venga.
     */
    public static function soloInsercion(string $tabla): void
    {
        $nombre = self::tabla($tabla);
        $disparador = self::identificador(self::nombreCorto($tabla).'_solo_insercion');

        self::funcionDeSoloInsercion();

        DB::statement("DROP TRIGGER IF EXISTS {$disparador} ON {$nombre}");
        DB::statement(
            "CREATE TRIGGER {$disparador} BEFORE UPDATE OR DELETE ON {$nombre} "
            .'FOR EACH ROW EXECUTE FUNCTION auditoria.impedir_modificacion()'
        );
    }

    /**
     * `esquema.tabla` → `"esquema"."tabla"`.
     */
    public static function tabla(string $tabla): string
    {
        return implode('.', array_map(self::identificador(...), explode('.', $tabla)));
    }

    private static function identificador(string $nombre): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $nombre) !== 1) {
            throw new InvalidArgumentException("Identificador de base de datos no válido: {$nombre}");
        }

        return '"'.$nombre.'"';
    }

    private static function nombreCorto(string $tabla): string
    {
        return str_replace('.', '_', $tabla);
    }
}
