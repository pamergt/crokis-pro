<?php

/*
|--------------------------------------------------------------------------
| Navegación de los dos shells
|--------------------------------------------------------------------------
|
| Cada ítem se muestra solo si la persona tiene alguno de sus `permisos`.
| Ocultar el menú es comodidad: la ruta valida el permiso de nuevo en el
| servidor. `ruta` nulo = módulo que todavía no tiene pantalla.
|
*/

return [

    'taller' => [
        'principal' => [
            ['id' => 'inicio', 'etiqueta' => 'Inicio', 'subtitulo' => 'Resumen de tu taller hoy', 'icono' => 'inicio', 'ruta' => 'taller.inicio', 'permisos' => ['inicio.ver']],
            ['id' => 'pedidos', 'etiqueta' => 'Pedidos', 'subtitulo' => 'Todas las órdenes del taller', 'icono' => 'pedidos', 'ruta' => null, 'permisos' => ['pedidos.ver', 'pedidos.ver_asignados']],
            ['id' => 'produccion', 'etiqueta' => 'Producción', 'subtitulo' => 'Qué se está trabajando ahora', 'icono' => 'produccion', 'ruta' => null, 'permisos' => ['produccion.ver', 'produccion.avanzar_tareas']],
            ['id' => 'catalogo', 'etiqueta' => 'Catálogo', 'subtitulo' => 'Productos y precios', 'icono' => 'catalogo', 'ruta' => null, 'permisos' => ['catalogo.ver']],
            ['id' => 'maquinas', 'etiqueta' => 'Máquinas y capacidad', 'subtitulo' => 'Equipo del taller y su carga', 'icono' => 'maquinas', 'ruta' => null, 'permisos' => ['maquinas.ver']],
            ['id' => 'inventario', 'etiqueta' => 'Inventario', 'subtitulo' => 'Materiales y existencias', 'icono' => 'inventario', 'ruta' => null, 'permisos' => ['inventario.ver']],
            ['id' => 'clientes', 'etiqueta' => 'Clientes', 'subtitulo' => 'Directorio y su historial', 'icono' => 'clientes', 'ruta' => null, 'permisos' => ['clientes.ver']],
            ['id' => 'finanzas', 'etiqueta' => 'Finanzas', 'subtitulo' => 'Cobros, pagos y saldos', 'icono' => 'finanzas', 'ruta' => null, 'permisos' => ['finanzas.ver', 'finanzas.ver_propias']],
            ['id' => 'reportes', 'etiqueta' => 'Reportes', 'subtitulo' => 'Cómo va tu producción', 'icono' => 'reportes', 'ruta' => null, 'permisos' => ['reportes.ver']],
        ],
        'pie' => [
            ['id' => 'configuracion', 'etiqueta' => 'Configuración', 'subtitulo' => 'Datos del taller y equipo', 'icono' => 'config', 'ruta' => 'taller.configuracion', 'permisos' => ['configuracion.ver']],
            ['id' => 'ayuda', 'etiqueta' => 'Ayuda', 'subtitulo' => 'Guías y soporte', 'icono' => 'ayuda', 'ruta' => null, 'permisos' => ['ayuda.ver']],
        ],
        // Barra inferior del móvil: cuatro módulos y «Más».
        'movil' => ['inicio', 'pedidos', 'produccion', 'clientes'],
    ],

    'admin' => [
        'principal' => [
            ['id' => 'inicio', 'etiqueta' => 'Inicio', 'corta' => 'Inicio', 'icono' => 'inicio', 'ruta' => 'admin.inicio', 'permisos' => ['admin.inicio.ver']],
            ['id' => 'talleres', 'etiqueta' => 'Talleres', 'corta' => 'Talleres', 'icono' => 'talleres', 'ruta' => null, 'permisos' => ['admin.talleres.ver']],
            ['id' => 'soporte', 'etiqueta' => 'Soporte', 'corta' => 'Soporte', 'icono' => 'soporte', 'ruta' => null, 'permisos' => ['admin.soporte.ver']],
            ['id' => 'internos', 'etiqueta' => 'Usuarios internos', 'corta' => 'Equipo', 'icono' => 'internos', 'ruta' => 'admin.internos', 'permisos' => ['admin.internos.ver']],
            ['id' => 'planes', 'etiqueta' => 'Planes', 'corta' => 'Planes', 'icono' => 'planes', 'ruta' => null, 'permisos' => ['admin.planes.ver']],
            ['id' => 'configuracion', 'etiqueta' => 'Configuración', 'corta' => 'Config', 'icono' => 'ajustes', 'ruta' => null, 'permisos' => ['admin.configuracion.ver']],
        ],
        'movil' => ['inicio', 'talleres', 'soporte', 'planes', 'configuracion'],
    ],

];
