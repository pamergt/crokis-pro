<?php

namespace Database\Seeders\VisionDigital;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Los clientes de cada sucursal. Cada taller tiene sus propios registros, pero
 * las cadenas (restaurantes, clínicas, farmacias, un colegio con varias sedes…) aparecen
 * con el mismo nombre y el mismo NIT en varias sucursales, con un contacto
 * distinto en cada una. Las cadenas tienen precios especiales acordados con la
 * empresa, iguales en todas las sucursales donde se vende ese servicio.
 *
 * Nombres, contactos, teléfonos, correos y NIT son inventados.
 */
final class Clientes
{
    /**
     * Cadena → tipo, forma de pago, sucursales donde compra y precio especial
     * por servicio (centavos por pieza).
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>, 3: array<string, int>}>
     */
    public const CADENAS = [
        'Restaurantes Fogón del Roble' => ['empresa', 'anticipo_50', ['cayala', 'majadas', 'vistahermosa', 'planta'], ['Menús' => 980, 'Volantes' => 52, 'Portavasos' => 88, 'Cajas para alimentos' => 640]],
        'Clínicas Bienestar Integral' => ['empresa', 'credito_30', ['cayala', 'majadas', 'planta'], ['Hojas membretadas' => 85, 'Tarjetas de presentación' => 55, 'Trifoliares' => 160]],
        'Colegios Aprender y Crecer' => ['colegio', 'anticipo_70', ['majadas', 'vistahermosa', 'planta'], ['Agendas' => 5400, 'Tarjetas PVC' => 1100, 'Calendarios de pared' => 1050, 'Bifoliares' => 135]],
        'Bufete Cifuentes y Asociados' => ['empresa', 'credito_30', ['cayala', 'majadas', 'planta'], ['Hojas membretadas' => 80, 'Tarjetas de presentación' => 52, 'Currículums' => 280]],
        'Inmobiliaria Techo Firme' => ['empresa', 'anticipo_50', ['cayala', 'majadas', 'vistahermosa', 'planta'], ['Lonas publicitarias' => 22500, 'Afiches' => 1000, 'Volantes' => 50, 'Trifoliares' => 150]],
        'Café Tostadero El Cerro' => ['empresa', 'contado', ['cayala', 'majadas', 'vistahermosa'], ['Stickers cuadrados y redondos' => 2300, 'Etiquetas' => 80, 'Menús' => 1000]],
        'Cooperativa de Ahorro Futuro' => ['institucion', 'credito_60', ['cayala', 'majadas', 'planta'], ['Calendarios de pared' => 1100, 'Block de notas' => 1600, 'Agendas' => 5600]],
        'Constructora Cimiento Verde' => ['empresa', 'credito_60', ['majadas', 'planta'], ['Lonas publicitarias' => 21500, 'Planos' => 700, 'Hojas membretadas en offset' => 44]],
        'Agencia de Publicidad Prisma Creativa' => ['empresa', 'credito_30', ['cayala', 'planta'], ['Volantes en offset' => 33, 'Afiches en offset' => 160, 'Impresión con foil' => 240, 'Tarjetas troqueladas' => 120]],
        'Farmacias Vital Plus' => ['empresa', 'credito_30', ['cayala', 'majadas', 'vistahermosa', 'planta'], ['Etiquetas' => 78, 'Bifoliares en offset' => 80, 'Volantes en offset' => 34]],
    ];

    /**
     * Clientes propios de cada sucursal: nombre → tipo.
     *
     * @var array<string, array<string, string>>
     */
    private const LOCALES = [
        'planta' => [
            'Agencia de Publicidad Rayo Creativo' => 'empresa', 'Distribuidora Alimenticia Los Cedros' => 'empresa', 'Industrias Plásticas del Centro' => 'empresa',
            'Constructora Roca Firme' => 'empresa', 'Laboratorios Fármacos del Sur' => 'empresa', 'Embotelladora Aguas del Valle' => 'empresa',
            'Panificadora La Masa de Oro' => 'empresa', 'Empacadora Frutas del Trópico' => 'empresa', 'Importadora Ferretera El Buen Precio' => 'empresa',
            'Hotel Boutique Casa Jacaranda' => 'empresa', 'Restaurante La Parrilla del Abuelo' => 'empresa', 'Bufete Mejía y Asociados' => 'empresa',
            'Inmobiliaria Horizonte Verde' => 'empresa', 'Transportes y Logística Ruta 14' => 'empresa', 'Academia de Idiomas Babel' => 'empresa',
            'Colegio Bilingüe Los Pinos' => 'colegio', 'Liceo Cristiano Esperanza' => 'colegio', 'Instituto Mixto Nueva Generación' => 'colegio',
            'Colegio Santa Teresita del Valle' => 'colegio', 'Maratón Ciudad Capital 10K' => 'evento', 'Festival Gastronómico Sabores del País' => 'evento',
            'Feria Empresarial del Sur' => 'evento', 'Torneo Intercolegial de Fútbol' => 'evento', 'Asociación Pro Niñez Guatemalteca' => 'institucion',
            'Fundación Manos Unidas' => 'institucion', 'Parroquia Nuestra Señora de la Paz' => 'institucion',
        ],
        'majadas' => [
            'Despacho Contable Ríos y Asociados' => 'empresa', 'Hotel Boutique Los Cerezos' => 'empresa', 'Panadería La Espiga' => 'empresa',
            'Clínica Dental Sonrisas' => 'empresa', 'Estudio Fotográfico Lente Mágico' => 'empresa', 'Constructora Piedra Viva' => 'empresa',
            'Gimnasio Fuerza Total' => 'empresa', 'Barbería El Corte Fino' => 'empresa', 'Agencia de Viajes Rumbo Sur' => 'empresa',
            'Librería El Saber' => 'empresa', 'Consultores Asociados del Pacífico' => 'empresa', 'Restaurante Sabor de Antaño' => 'empresa',
            'Colegio Bilingüe Horizontes' => 'colegio', 'Colegio Santa Lucía' => 'colegio', 'Instituto Experimental Los Álamos' => 'colegio',
            'Liga Juvenil de Baloncesto' => 'evento', 'Club Deportivo Los Halcones' => 'evento', 'Torneo Corporativo de Fútbol 7' => 'evento',
            'Carrera 10K Ciudad Viva' => 'evento', 'Asociación Pro Niños del Valle' => 'institucion', 'Parroquia San José Obrero' => 'institucion',
            'Mónica Alvarado' => 'persona', 'Pablo Reyes' => 'persona', 'Lucía Fuentes' => 'persona',
        ],
        'cayala' => [
            'Café Sal y Luna' => 'empresa', 'Boutique Flor de Lis' => 'empresa', 'Estudio de Yoga Respira' => 'empresa', 'Joyería Brillo Eterno' => 'empresa',
            'Floristería Pétalo Fino' => 'empresa', 'Despacho de Arquitectos Linde' => 'empresa', 'Clínica de Estética Aura' => 'empresa',
            'Agencia de Viajes Brújula' => 'empresa', 'Panadería Artesanal Miga Dorada' => 'empresa', 'Galería de Arte Trazo' => 'empresa',
            'Planeadora de Bodas Nupcias Doradas' => 'empresa', 'Colegio Bilingüe Pequeños Pasos' => 'colegio', 'Academia de Danza Compás' => 'colegio',
            'Club de Corredores Cayalá Run' => 'evento', 'Asociación de Padres del Colegio Alameda' => 'institucion',
            'Gustavo Barrera' => 'persona', 'Andrea Solís' => 'persona', 'Javier Estrada' => 'persona', 'Carolina Paz' => 'persona',
        ],
        'vistahermosa' => [
            'Tienda de Mascotas Patitas' => 'empresa', 'Salón de Belleza Glamour' => 'empresa', 'Veterinaria Mundo Animal' => 'empresa',
            'Lavandería Burbujas' => 'empresa', 'Papelería El Estudiante' => 'empresa', 'Pastelería Dulce Tentación' => 'empresa',
            'Taller Automotriz Los Hermanos' => 'empresa', 'Colegio Cristiano Emanuel' => 'colegio', 'Escuela Nuevo Amanecer' => 'colegio',
            'Club de Ciclismo Montaña Viva' => 'evento', 'Academia de Karate Kyoto' => 'evento', 'Asociación de Vecinos Villa Hermosa' => 'institucion',
            'Verónica Samayoa' => 'persona', 'Rodrigo Ajanel' => 'persona', 'Gladys Morán' => 'persona',
        ],
    ];

    /** Zonas y ciudad con que se inventan las direcciones de los clientes de cada sucursal. */
    private const LUGARES = [
        'planta' => [['zona 4', 'zona 9', 'zona 10', 'zona 11', 'zona 12', 'zona 13', 'zona 21'], 'Ciudad de Guatemala'],
        'majadas' => [['zona 7', 'zona 11', 'zona 12', 'zona 13', 'zona 14'], 'Ciudad de Guatemala'],
        'cayala' => [['zona 10', 'zona 13', 'zona 14', 'zona 15', 'zona 16'], 'Ciudad de Guatemala'],
        'vistahermosa' => [['zona 10', 'zona 14', 'zona 15', 'zona 16'], 'Ciudad de Guatemala'],
    ];

    private const NOMBRES = ['Marvin', 'Sonia', 'Edwin', 'Claudia', 'Néstor', 'Ingrid', 'Walter', 'Dora', 'Estuardo', 'Mirna', 'Otto', 'Karina', 'Gerson', 'Lidia', 'Rubén', 'Yesenia', 'Álvaro', 'Patricia', 'Cristian', 'Beatriz', 'Josué', 'Fabiola', 'Henry', 'Carmen', 'Selvin', 'Maribel', 'Elmer', 'Rosario'];

    private const APELLIDOS = ['López', 'García', 'Hernández', 'Pérez', 'Morales', 'Ramírez', 'Méndez', 'Castillo', 'Girón', 'Rodas', 'Ajú', 'Tzul', 'Chávez', 'Gómez', 'Alvarado', 'Díaz', 'Salazar', 'Ixcol', 'Mazariegos', 'Recinos', 'Samayoa', 'Orantes', 'Xicará', 'Coc', 'Pop'];

    private const PUESTOS = [
        'empresa' => ['Compras', 'Administración', 'Gerencia', 'Mercadeo', 'Recursos Humanos', 'Propietario'],
        'colegio' => ['Dirección', 'Administración', 'Coordinación de deportes', 'Secretaría'],
        'evento' => ['Organizador', 'Presidencia del club', 'Logística del evento', 'Tesorería'],
        'institucion' => ['Administración', 'Presidencia', 'Tesorería'],
    ];

    /**
     * Siembra los clientes y los precios especiales de la sucursal y deja los
     * clientes en `$plaza->clientes`.
     */
    public function sembrar(Plaza $plaza): void
    {
        $tallerId = $plaza->taller->getKey();
        $clave = $plaza->sucursal->clave;
        $azar = $plaza->azar;

        $nuevos = [];

        foreach (self::CADENAS as $nombre => [$tipo, $formaDePago, $sucursales]) {
            if (in_array($clave, $sucursales, true)) {
                $nuevos[] = [$nombre, $tipo, $formaDePago, true];
            }
        }

        foreach (self::LOCALES[$clave] as $nombre => $tipo) {
            $nuevos[] = [$nombre, $tipo, $this->formaDePago($tipo, $azar), false];
        }

        $ahora = now();
        $filas = [];
        $datos = [];

        foreach ($nuevos as [$nombre, $tipo, $formaDePago, $esDeCadena]) {
            $contacto = $tipo === 'persona' ? $nombre : $azar->uno(self::NOMBRES).' '.$azar->uno(self::APELLIDOS);
            $direccion = $this->direccion($clave, $azar);
            $creado = $plaza->hoy()->subDays($azar->entre(125, 420))->setTime($azar->entre(8, 17), $azar->entre(0, 59));

            $filas[] = [
                'taller_id' => $tallerId,
                'nombre' => $nombre,
                'tipo' => $tipo,
                'contacto' => $contacto,
                'puesto' => $tipo === 'persona' ? null : $azar->uno(self::PUESTOS[$tipo]),
                'telefono' => $azar->telefono(celular: $tipo === 'persona' || $azar->chance(0.4)),
                'correo' => $this->correo($nombre, $contacto, $tipo),
                'nit' => $this->nit($nombre, $tipo),
                'direccion' => $direccion,
                'forma_pago' => $formaDePago,
                'created_at' => $creado->toIso8601String(),
                'updated_at' => $creado->toIso8601String(),
            ];
            $datos[$nombre] = [$tipo, $contacto, $direccion, $formaDePago, $esDeCadena];
        }

        DB::table('ventas.clientes')->insert($filas);

        $ids = DB::table('ventas.clientes')->where('taller_id', $tallerId)->pluck('id', 'nombre');
        $pesos = $this->pesos(array_keys($datos), $azar);
        $especiales = [];

        foreach ($datos as $nombre => [$tipo, $contacto, $direccion, $formaDePago, $esDeCadena]) {
            $precios = array_intersect_key(self::CADENAS[$nombre][3] ?? [], $plaza->servicios);

            foreach ($precios as $servicio => $centavos) {
                $especiales[] = [
                    'taller_id' => $tallerId,
                    'cliente_id' => $ids[$nombre],
                    'servicio_id' => $plaza->servicios[$servicio]->id,
                    'precio_centavos' => $centavos,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }

            $plaza->clientes[] = new ClienteSembrado(
                id: $ids[$nombre],
                nombre: $nombre,
                tipo: $tipo,
                contacto: $contacto,
                direccion: $direccion,
                formaPago: $formaDePago,
                peso: $pesos[$nombre] * ($esDeCadena ? 1.8 : 1),
                esDeCadena: $esDeCadena,
                preciosEspeciales: $precios,
            );
        }

        if ($especiales !== []) {
            DB::table('ventas.precios_cliente')->insert($especiales);
        }
    }

    /**
     * Cuánto pesa cada cliente en las ventas: unos pocos compran mucho y la
     * mayoría de vez en cuando.
     *
     * @param  list<string>  $nombres
     * @return array<string, float>
     */
    private function pesos(array $nombres, Azar $azar): array
    {
        $pesos = [];

        foreach ($azar->mezclar($nombres) as $posicion => $nombre) {
            $pesos[$nombre] = 1 / (($posicion + 1) ** 0.65);
        }

        return $pesos;
    }

    private function formaDePago(string $tipo, Azar $azar): string
    {
        return match ($tipo) {
            'persona' => 'contado',
            'colegio' => $azar->uno(['anticipo_50', 'anticipo_70', 'anticipo_70']),
            'evento' => $azar->uno(['anticipo_70', 'anticipo_50']),
            'institucion' => $azar->uno(['credito_30', 'anticipo_50']),
            default => (string) $azar->ponderado(['contado' => 35, 'anticipo_50' => 45, 'anticipo_70' => 8, 'credito_30' => 12]),
        };
    }

    private function direccion(string $clave, Azar $azar): string
    {
        [$zonas, $ciudad] = self::LUGARES[$clave];
        $via = $azar->uno(['avenida', 'calle']);

        return $azar->entre(1, 20).'a '.$via.' '.$azar->entre(1, 25).'-'.$azar->entre(10, 99).', '.$azar->uno($zonas).', '.$ciudad;
    }

    private function correo(string $nombre, string $contacto, string $tipo): string
    {
        $dominio = Str::slug(Str::limit($nombre, 30, ''), '');

        return $tipo === 'persona'
            ? Str::slug($contacto, '.').'@correo.demo'
            : 'compras@'.$dominio.'.demo';
    }

    /** El NIT de una cadena es el mismo en todas sus sucursales: sale de su nombre. */
    private function nit(string $nombre, string $tipo): string
    {
        $azar = new Azar('nit|'.$nombre);

        return $tipo === 'persona' && $azar->chance(0.5) ? 'CF' : Nit::nuevo($azar);
    }
}
