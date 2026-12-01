<?php

/*
|--------------------------------------------------------------------------
| Catálogo de permisos y roles
|--------------------------------------------------------------------------
|
| Fuente de verdad de la matriz de accesos. `php artisan db:seed
| --class=RolesYPermisosSeeder` la vuelca a seguridad.permisos,
| seguridad.roles y seguridad.rol_permiso; el sistema siempre decide
| leyendo esas tablas, nunca este archivo.
|
| Clave de permiso: `modulo.accion`. Los del panel interno llevan el
| prefijo `admin.`.
|
*/

return [

    'permisos' => [

        'taller' => [
            'inicio.ver' => 'Ver el resumen del taller',

            'pedidos.ver' => 'Ver todos los pedidos',
            'pedidos.ver_asignados' => 'Ver solo los pedidos que tiene asignados',
            'pedidos.gestionar' => 'Crear, editar y cotizar pedidos',
            'pedidos.cambiar_estado' => 'Mover pedidos de estado',
            'pedidos.ver_precios' => 'Ver precios y totales de los pedidos',
            'entregas.gestionar' => 'Gestionar entregas a domicilio',

            'produccion.ver' => 'Ver calendario, máquinas y carga',
            'produccion.programar' => 'Programar pedidos en producción',
            'produccion.avanzar_tareas' => 'Avanzar sus tareas de producción',

            'catalogo.ver' => 'Ver catálogo y precios',
            'catalogo.gestionar' => 'Editar categorías, servicios y precios',

            'maquinas.ver' => 'Ver máquinas y capacidad',
            'maquinas.gestionar' => 'Editar máquinas y capacidad',

            'inventario.ver' => 'Ver inventario',
            'inventario.gestionar' => 'Registrar insumos y movimientos',

            'clientes.ver' => 'Ver clientes',
            'clientes.gestionar' => 'Crear y editar clientes',

            'finanzas.ver' => 'Ver cobros y saldos de todos los pedidos',
            'finanzas.ver_propias' => 'Ver cobros de sus propios pedidos',
            'finanzas.gestionar' => 'Registrar pagos y gastos',

            'reportes.ver' => 'Ver reportes',

            'configuracion.ver' => 'Entrar a la configuración del taller',
            'taller.editar' => 'Editar perfil y preferencias del taller',
            'usuarios.ver' => 'Ver usuarios y roles del taller',
            'usuarios.gestionar' => 'Invitar, cambiar roles y desactivar usuarios',
            'facturacion.ver' => 'Ver plan y facturación',
            'facturacion.gestionar' => 'Cambiar plan y métodos de pago',

            'ayuda.ver' => 'Ver ayuda y escribir a soporte',
        ],

        'interno' => [
            'admin.inicio.ver' => 'Ver el panel de administración',

            'admin.talleres.ver' => 'Ver talleres y su carga de producción',
            'admin.talleres.gestionar' => 'Crear, suspender y reactivar talleres',
            'admin.talleres.entrar_como' => 'Entrar como un taller para dar soporte',

            'admin.soporte.ver' => 'Ver la bandeja de soporte',
            'admin.soporte.atender' => 'Atender, asignar y cerrar tickets',

            'admin.internos.ver' => 'Ver usuarios internos',
            'admin.internos.gestionar' => 'Invitar, cambiar de rol y desactivar usuarios internos',

            'admin.planes.ver' => 'Ver planes, cupones y suscripciones',
            'admin.planes.gestionar' => 'Cambiar planes, cupones y suscripciones',

            'admin.configuracion.ver' => 'Ver la configuración global',
            'admin.configuracion.gestionar' => 'Cambiar configuración global, correos, flags y transportistas',
            'admin.auditoria.ver' => 'Ver la bitácora de auditoría',
        ],
    ],

    /*
    | Roles que define el diseño. `permisos` acepta claves exactas o `*`
    | para todos los permisos de su ámbito.
    */
    'roles' => [

        'dueno' => [
            'nombre' => 'Dueño / Admin',
            'ambito' => 'taller',
            'descripcion' => 'Acceso total: configuración, usuarios, facturación y todos los pedidos.',
            'limite' => 'Sin restricciones.',
            'permisos' => ['*'],
        ],

        'gerente' => [
            'nombre' => 'Gerente / Producción',
            'ambito' => 'taller',
            'descripcion' => 'Pedidos, producción, clientes e inventario.',
            'limite' => 'No ve facturación ni administra usuarios.',
            'permisos' => [
                'inicio.ver',
                'pedidos.ver', 'pedidos.gestionar', 'pedidos.cambiar_estado', 'pedidos.ver_precios', 'entregas.gestionar',
                'produccion.ver', 'produccion.programar', 'produccion.avanzar_tareas',
                'catalogo.ver', 'catalogo.gestionar',
                'maquinas.ver', 'maquinas.gestionar',
                'inventario.ver', 'inventario.gestionar',
                'clientes.ver', 'clientes.gestionar',
                'finanzas.ver', 'finanzas.gestionar',
                'reportes.ver',
                'configuracion.ver', 'taller.editar',
                'ayuda.ver',
            ],
        ],

        'ventas' => [
            'nombre' => 'Ventas / Recepción',
            'ambito' => 'taller',
            'descripcion' => 'Crea pedidos y cotizaciones, atiende clientes.',
            'limite' => 'No entra a producción, inventario ni finanzas.',
            'permisos' => [
                'inicio.ver',
                'pedidos.ver', 'pedidos.gestionar', 'pedidos.ver_precios',
                'catalogo.ver',
                'clientes.ver', 'clientes.gestionar',
                'finanzas.ver_propias',
                'ayuda.ver',
            ],
        ],

        'operario' => [
            'nombre' => 'Operario',
            'ambito' => 'taller',
            'descripcion' => 'Ve solo los pedidos que tiene asignados y actualiza su estado.',
            'limite' => 'No ve precios, clientes ni configuración.',
            'permisos' => [
                'inicio.ver',
                'pedidos.ver_asignados',
                'produccion.avanzar_tareas',
                'ayuda.ver',
            ],
        ],

        'super_admin' => [
            'nombre' => 'Super-admin',
            'ambito' => 'interno',
            'descripcion' => 'Acceso total al panel: crea talleres, cambia planes, administra al equipo y ve todo.',
            'limite' => null,
            'permisos' => ['*'],
        ],

        'soporte' => [
            'nombre' => 'Soporte',
            'ambito' => 'interno',
            'descripcion' => 'Atiende a los talleres: ve sus datos, entra como ellos y responde tickets.',
            'limite' => 'No cambia planes, no suspende talleres ni administra usuarios internos.',
            'permisos' => [
                'admin.inicio.ver',
                'admin.talleres.ver', 'admin.talleres.entrar_como',
                'admin.soporte.ver', 'admin.soporte.atender',
            ],
        ],
    ],

];
