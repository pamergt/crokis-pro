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
            ['id' => 'pedidos', 'etiqueta' => 'Pedidos', 'subtitulo' => 'Todas las órdenes del taller', 'icono' => 'pedidos', 'ruta' => 'taller.pedidos', 'permisos' => ['pedidos.ver', 'pedidos.ver_asignados']],
            ['id' => 'produccion', 'etiqueta' => 'Producción', 'subtitulo' => 'Qué se está trabajando ahora', 'icono' => 'produccion', 'ruta' => 'taller.produccion', 'permisos' => ['produccion.ver', 'produccion.avanzar_tareas']],
            ['id' => 'catalogo', 'etiqueta' => 'Catálogo', 'subtitulo' => 'Productos y precios', 'icono' => 'catalogo', 'ruta' => 'taller.catalogo', 'permisos' => ['catalogo.ver']],
            ['id' => 'maquinas', 'etiqueta' => 'Máquinas y capacidad', 'subtitulo' => 'Equipo del taller y su carga', 'icono' => 'maquinas', 'ruta' => 'taller.maquinas', 'permisos' => ['maquinas.ver']],
            ['id' => 'inventario', 'etiqueta' => 'Inventario', 'subtitulo' => 'Materiales y existencias', 'icono' => 'inventario', 'ruta' => 'taller.inventario', 'permisos' => ['inventario.ver']],
            ['id' => 'clientes', 'etiqueta' => 'Clientes', 'subtitulo' => 'Directorio y su historial', 'icono' => 'clientes', 'ruta' => 'taller.clientes', 'permisos' => ['clientes.ver']],
            ['id' => 'finanzas', 'etiqueta' => 'Finanzas', 'subtitulo' => 'Cobros, pagos y saldos', 'icono' => 'finanzas', 'ruta' => 'taller.finanzas', 'permisos' => ['finanzas.ver', 'finanzas.ver_propias']],
            ['id' => 'reportes', 'etiqueta' => 'Reportes', 'subtitulo' => 'Cómo va tu producción', 'icono' => 'reportes', 'ruta' => 'taller.reportes', 'permisos' => ['reportes.ver']],
        ],
        'pie' => [
            ['id' => 'configuracion', 'etiqueta' => 'Configuración', 'subtitulo' => 'Datos del taller y equipo', 'icono' => 'config', 'ruta' => 'taller.configuracion', 'permisos' => ['configuracion.ver']],
            ['id' => 'ayuda', 'etiqueta' => 'Ayuda', 'subtitulo' => 'Guías y soporte', 'icono' => 'ayuda', 'ruta' => 'taller.ayuda', 'permisos' => ['ayuda.ver']],
        ],
        // Barra inferior del móvil: cuatro módulos y «Más».
        'movil' => ['inicio', 'pedidos', 'produccion', 'clientes'],
    ],

    'admin' => [
        'principal' => [
            ['id' => 'inicio', 'etiqueta' => 'Inicio', 'corta' => 'Inicio', 'icono' => 'inicio', 'ruta' => 'admin.inicio', 'permisos' => ['admin.inicio.ver']],
            ['id' => 'talleres', 'etiqueta' => 'Talleres', 'corta' => 'Talleres', 'icono' => 'talleres', 'ruta' => 'admin.talleres', 'permisos' => ['admin.talleres.ver']],
            ['id' => 'soporte', 'etiqueta' => 'Soporte', 'corta' => 'Soporte', 'icono' => 'soporte', 'ruta' => 'admin.soporte', 'permisos' => ['admin.soporte.ver']],
            ['id' => 'internos', 'etiqueta' => 'Usuarios internos', 'corta' => 'Equipo', 'icono' => 'internos', 'ruta' => 'admin.internos', 'permisos' => ['admin.internos.ver']],
            ['id' => 'planes', 'etiqueta' => 'Planes', 'corta' => 'Planes', 'icono' => 'planes', 'ruta' => 'admin.planes', 'permisos' => ['admin.planes.ver']],
            ['id' => 'configuracion', 'etiqueta' => 'Configuración', 'corta' => 'Config', 'icono' => 'ajustes', 'ruta' => 'admin.configuracion', 'permisos' => ['admin.configuracion.ver']],
        ],
        'movil' => ['inicio', 'talleres', 'soporte', 'planes', 'configuracion'],
    ],

];
