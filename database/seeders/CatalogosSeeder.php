<?php

namespace Database\Seeders;

use App\Models\Plataforma\Plan;
use App\Services\Plataforma\Configuracion\Ajustes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos de referencia de la plataforma: planes, transportistas, técnicas,
 * características de catálogo, feature flags, plantillas de correo y temas
 * de ayuda. Son los valores iniciales del diseño; el equipo de Crokis los
 * administra después desde el panel.
 */
class CatalogosSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->planes();
            $this->transportistas();
            $this->tecnicas();
            $this->caracteristicas();
            $this->featureFlags();
            $this->plantillasDeCorreo();
            $this->temasDeAyuda();
            $this->ajustes();
        });
    }

    private function planes(): void
    {
        $planes = [
            ['clave' => 'gratis', 'nombre' => 'Gratis', 'descripcion' => 'Para que el taller pruebe el sistema con su producción real, sin pagar.', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0, 'limite_usuarios' => 2, 'limite_pedidos_mes' => 20, 'limite_maquinas' => 3, 'limite_talleres' => 1, 'incluye_reportes' => false, 'incluye_inventario' => true, 'incluye_capacidad' => false, 'incluye_soporte_prioritario' => false, 'visible' => true, 'es_base' => true],
            ['clave' => 'pro', 'nombre' => 'Crokis Pro · Taller', 'descripcion' => 'Todo el sistema sin límites: producción, inventario, finanzas y reportes.', 'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000, 'limite_usuarios' => null, 'limite_pedidos_mes' => null, 'limite_maquinas' => null, 'limite_talleres' => 1, 'incluye_reportes' => true, 'incluye_inventario' => true, 'incluye_capacidad' => true, 'incluye_soporte_prioritario' => true, 'visible' => true, 'es_base' => false],
            ['clave' => 'multi', 'nombre' => 'Crokis Pro · Multitaller', 'descripcion' => 'Para quien maneja dos o más talleres con la misma cuenta.', 'precio_mensual_centavos' => 59_900, 'precio_anual_centavos' => 599_000, 'limite_usuarios' => null, 'limite_pedidos_mes' => null, 'limite_maquinas' => null, 'limite_talleres' => 5, 'incluye_reportes' => true, 'incluye_inventario' => true, 'incluye_capacidad' => true, 'incluye_soporte_prioritario' => true, 'visible' => false, 'es_base' => false],
        ];

        foreach ($planes as $orden => $plan) {
            // Los planes los administra el equipo desde el panel: volver a sembrar no pisa sus cambios.
            Plan::query()->firstOrCreate(['clave' => $plan['clave']], [...$plan, 'orden' => $orden]);
        }
    }

    private function transportistas(): void
    {
        $this->sembrar('plataforma.transportistas', 'clave', [
            ['clave' => 'cargo', 'nombre' => 'Cargo Expreso', 'cobertura' => 'Nacional · toda Guatemala', 'prefijo_guia' => 'CE-', 'rastreo' => 'cargoexpreso.com/rastreo', 'activo' => true, 'es_base' => true, 'es_fijo' => false],
            ['clave' => 'forza', 'nombre' => 'Forza Delivery', 'cobertura' => 'Nacional · principales cabeceras', 'prefijo_guia' => 'FZ-', 'rastreo' => 'forzadelivery.com/tracking', 'activo' => true, 'es_base' => true, 'es_fijo' => false],
            ['clave' => 'guatex', 'nombre' => 'Guatex', 'cobertura' => 'Nacional · incluye interior', 'prefijo_guia' => 'GTX-', 'rastreo' => 'guatex.gt/rastreo', 'activo' => true, 'es_base' => true, 'es_fijo' => false],
            ['clave' => 'moto', 'nombre' => 'Moto (Uber / PedidosYa)', 'cobertura' => 'Local · área metropolitana', 'prefijo_guia' => null, 'rastreo' => 'Sin rastreo propio', 'activo' => true, 'es_base' => true, 'es_fijo' => false],
            ['clave' => 'propio', 'nombre' => 'Mensajero propio del taller', 'cobertura' => 'Local · lo define cada taller', 'prefijo_guia' => null, 'rastreo' => 'Sin rastreo', 'activo' => true, 'es_base' => true, 'es_fijo' => true],
            ['clave' => 'servi', 'nombre' => 'Servientrega', 'cobertura' => 'Nacional · cobertura parcial', 'prefijo_guia' => 'SE-', 'rastreo' => 'servientrega.com.gt/rastreo', 'activo' => false, 'es_base' => false, 'es_fijo' => false],
        ], conOrden: true, sobrescribir: false);
    }

    private function tecnicas(): void
    {
        $tecnicas = [
            'serigrafia' => 'Serigrafía',
            'bordado' => 'Bordado',
            'dtf' => 'Transfer DTF',
            'sublimacion' => 'Sublimación',
            'vinil' => 'Vinil textil',
            'laser' => 'Grabado láser',
            'dtg' => 'Impresión directa a la prenda',
            'confeccion' => 'Costura y confección',
            'offset' => 'Litografía offset',
            'digital' => 'Impresión digital',
            'gran_formato' => 'Gran formato',
            'acabados' => 'Corte, laminado y acabados',
            // «Otra técnica» va siempre al final: el orden de cada fila es su posición en esta lista.
            'otra' => 'Otra técnica',
        ];

        $this->sembrar('catalogo.tecnicas', 'clave', array_map(
            static fn (string $clave, string $nombre): array => ['clave' => $clave, 'nombre' => $nombre, 'activa' => true],
            array_keys($tecnicas),
            $tecnicas,
        ), conOrden: true);
    }

    private function caracteristicas(): void
    {
        $caracteristicas = [
            'tintas' => 'Colores de tinta',
            'ubicacion' => 'Ubicación del arte',
            'hilos' => 'Colores de hilo',
            'posicion' => 'Posición del bordado',
            'puntadas' => 'Puntadas del diseño',
            'tamano' => 'Tamaño del transfer',
            'area' => 'Área de impresión',
            'ancho' => 'Ancho máximo',
            'color_base' => 'Color del sustrato',
            'vinil' => 'Color del vinil',
            'nombres' => 'Nombres o textos a cortar',
            'medida' => 'Medida de la pieza',
            'material' => 'Material',
            'profundidad' => 'Profundidad del grabado',
            'acabado' => 'Acabado',
            // Las de impresión van al final: el orden de cada fila es su posición en esta lista.
            'papel' => 'Papel y gramaje',
            'caras' => 'Impresión a una o dos caras',
        ];

        $this->sembrar('catalogo.caracteristicas', 'clave', array_map(
            static fn (string $clave, string $etiqueta): array => ['clave' => $clave, 'etiqueta' => $etiqueta],
            array_keys($caracteristicas),
            $caracteristicas,
        ), conOrden: true);
    }

    private function featureFlags(): void
    {
        $this->sembrar('plataforma.feature_flags', 'clave', [
            ['clave' => 'produccion.capacidad_auto', 'etiqueta' => 'Cálculo automático de capacidad', 'descripcion' => 'Ajusta la capacidad declarada con lo que sale de verdad del taller.', 'encendido' => true, 'alcance' => 'todos', 'alcance_descripcion' => 'Todos los talleres'],
            ['clave' => 'reportes.v2', 'etiqueta' => 'Reportes v2', 'descripcion' => 'Nueva pantalla de reportes con comparación contra el periodo anterior.', 'encendido' => true, 'alcance' => 'todos', 'alcance_descripcion' => 'Todos los talleres'],
            ['clave' => 'cuenta.multitaller', 'etiqueta' => 'Multitaller en una cuenta', 'descripcion' => 'Permite manejar varios talleres con el mismo usuario.', 'encendido' => false, 'alcance' => 'talleres', 'alcance_descripcion' => '2 talleres en prueba'],
            ['clave' => 'ventas.cotizaciones_pdf', 'etiqueta' => 'Cotizaciones en PDF', 'descripcion' => 'Exportar la cotización con el logo del taller para mandarla al cliente.', 'encendido' => false, 'alcance' => 'interno', 'alcance_descripcion' => 'Solo equipo interno'],
            ['clave' => 'avisos.whatsapp', 'etiqueta' => 'Avisos por WhatsApp', 'descripcion' => 'Manda los avisos de entrega y saldo por WhatsApp además del correo.', 'encendido' => false, 'alcance' => 'todos', 'alcance_descripcion' => 'Apagado'],
            ['clave' => 'onboarding.guiado', 'etiqueta' => 'Onboarding guiado', 'descripcion' => 'Wizard paso a paso al activar la cuenta, con catálogo de máquinas sugerido.', 'encendido' => true, 'alcance' => 'nuevos', 'alcance_descripcion' => 'Talleres nuevos'],
        ], sobrescribir: false);
    }

    private function plantillasDeCorreo(): void
    {
        $plantillas = [
            ['clave' => 'activacion', 'nombre' => 'Activación de cuenta', 'critico' => true, 'asunto' => 'Activá tu cuenta de {taller} en Crokis Pro', 'cuerpo' => 'Hola {nombre}, ya creamos el taller {taller} en Crokis Pro. Entrá al enlace para definir tu contraseña y terminar de configurar tu taller. El enlace vence en 7 días.', 'variables' => ['{nombre}', '{taller}', '{enlace}'], 'nota' => 'Es el correo del alta: sin él, el taller no puede entrar por primera vez.'],
            ['clave' => 'recuperar', 'nombre' => 'Recuperar contraseña', 'critico' => true, 'asunto' => 'Restablecé tu contraseña de Crokis Pro', 'cuerpo' => 'Hola {nombre}, recibimos una solicitud para cambiar tu contraseña. Si fuiste vos, entrá al enlace; vence en 2 horas. Si no fuiste vos, ignorá este correo.', 'variables' => ['{nombre}', '{enlace}'], 'nota' => 'No se puede apagar: es parte del acceso a la cuenta.'],
            ['clave' => 'invitacion', 'nombre' => 'Invitación a un taller', 'critico' => true, 'asunto' => '{invitador} te invitó a {taller}', 'cuerpo' => 'Hola, {invitador} te invitó a trabajar en {taller} con el rol de {rol}. Entrá al enlace para definir tu contraseña.', 'variables' => ['{invitador}', '{taller}', '{rol}', '{enlace}'], 'nota' => 'Lo usan los talleres al invitar a su propio equipo.'],
            ['clave' => 'stock', 'nombre' => 'Aviso de stock bajo', 'critico' => false, 'asunto' => 'Se está acabando {insumo} en {taller}', 'cuerpo' => 'Hola {nombre}, {insumo} llegó a su punto de reorden: quedan {existencia}. Revisá tu inventario antes de programar más pedidos.', 'variables' => ['{nombre}', '{taller}', '{insumo}', '{existencia}'], 'nota' => 'Cada usuario puede apagarlo desde su cuenta.'],
            ['clave' => 'entrega', 'nombre' => 'Pedido próximo a entregar', 'critico' => false, 'asunto' => 'En dos días entregás {pedido}', 'cuerpo' => 'Hola {nombre}, el pedido {pedido} de {cliente} se entrega el {fecha}. Revisá que esté listo.', 'variables' => ['{nombre}', '{pedido}', '{cliente}', '{fecha}'], 'nota' => 'Se envía dos días antes de la fecha de entrega.'],
            ['clave' => 'soporte', 'nombre' => 'Respuesta de soporte', 'critico' => false, 'asunto' => 'Respondimos tu consulta #{ticket}', 'cuerpo' => 'Hola {nombre}, respondimos tu consulta #{ticket}. Podés seguir la conversación desde tu panel.', 'variables' => ['{nombre}', '{ticket}', '{respuesta}'], 'nota' => 'Se dispara al contestar un ticket.'],
        ];

        $this->sembrar('comunicacion.plantillas_correo', 'clave', array_map(
            static fn (array $plantilla): array => [...$plantilla, 'variables' => json_encode($plantilla['variables']), 'activo' => true],
            $plantillas,
        ), sobrescribir: false);
    }

    private function temasDeAyuda(): void
    {
        $temas = [
            'empezar' => 'Primeros pasos',
            'pedidos' => 'Pedidos y entregas',
            'catalogo' => 'Catálogo y precios',
            'produccion' => 'Producción y capacidad',
            'inventario' => 'Inventario',
            'dinero' => 'Cobros',
            'cuenta' => 'Cuenta y equipo',
        ];

        $this->sembrar('soporte.temas_ayuda', 'clave', array_map(
            static fn (string $clave, string $nombre): array => ['clave' => $clave, 'nombre' => $nombre],
            array_keys($temas),
            $temas,
        ), conOrden: true);
    }

    private function ajustes(): void
    {
        $ajustes = [
            'nombre_plataforma' => 'Crokis',
            'telefono_soporte' => '2245 8890',
            'correo_general' => 'hola@crokis.com',
            'correo_soporte' => 'soporte@crokis.com',
            'remitente_nombre' => 'Crokis Pro',
            'remitente_correo' => 'no-responder@crokis.com',
            Ajustes::LEYENDA_DEL_COMPROBANTE => Ajustes::LEYENDA_POR_DEFECTO,
        ];

        foreach ($ajustes as $clave => $valor) {
            // No pisa lo que el equipo ya haya cambiado desde el panel.
            DB::table('plataforma.ajustes')->insertOrIgnore([
                'clave' => $clave,
                'valor' => json_encode($valor),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Siembra filas de un catálogo por su clave natural. Con `$sobrescribir` en falso solo agrega
     * las que faltan: sirve para lo que el equipo de Crokis edita desde el panel (transportistas,
     * feature flags, plantillas de correo), que un `db:seed` en producción no debe pisar.
     *
     * @param  list<array<string, mixed>>  $filas
     */
    private function sembrar(string $tabla, string $clave, array $filas, bool $conOrden = false, bool $sobrescribir = true): void
    {
        foreach ($filas as $orden => $fila) {
            $fila = [...$fila, ...($conOrden ? ['orden' => $orden] : []), 'updated_at' => now(), 'created_at' => now()];

            if ($sobrescribir) {
                DB::table($tabla)->updateOrInsert([$clave => $fila[$clave]], $fila);
            } else {
                DB::table($tabla)->insertOrIgnore($fila);
            }
        }
    }
}
