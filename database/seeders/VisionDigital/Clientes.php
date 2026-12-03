<?php

namespace Database\Seeders\VisonDigital;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Los clientes de cada sucursal. Cada taller tiene sus propios registros, pero
 * las cadenas (supermercados, farmacias, un colegio con varias sedes…) aparecen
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
        'Supermercados La Canasta' => ['empresa', 'credito_30', ['zona10', 'mixco', 'villanueva', 'xela'], ['Camiseta serigrafía 1 tinta' => 4000, 'Gorra bordada' => 6200, 'Polo bordado en pecho' => 9800]],
        'Farmacias Salud Total' => ['empresa', 'credito_30', ['zona10', 'mixco', 'villanueva'], ['Polo bordado en pecho' => 9600, 'Camisa de uniforme bordada' => 14500]],
        'Cooperativa Ahorro Chapín' => ['institucion', 'credito_60', ['zona10', 'mixco', 'xela'], ['Polo bordado en pecho' => 9700, 'Taza sublimada 11 oz' => 3600]],
        'Restaurantes El Fogón Chapín' => ['empresa', 'anticipo_50', ['zona10', 'mixco', 'villanueva'], ['Delantal bordado' => 9200, 'Camiseta full color DTF' => 7600]],
        'Colegio Liceo San Gabriel' => ['colegio', 'anticipo_70', ['zona10', 'villanueva', 'xela'], ['Camiseta serigrafía 3 tintas' => 6600, 'Sudadero con transfer DTF' => 15000]],
        'Construmás Ferreterías' => ['empresa', 'contado', ['zona10', 'mixco', 'villanueva', 'xela'], ['Uniforme con vinil de corte' => 15800, 'Chaleco con vinil reflectivo' => 6000]],
        'Clínicas Vida Plena' => ['empresa', 'anticipo_50', ['zona10', 'mixco', 'xela'], ['Camisa de uniforme bordada' => 14200, 'Polo bordado en pecho' => 9900]],
        'Café Grano de Oro' => ['empresa', 'contado', ['zona10', 'mixco', 'villanueva', 'xela'], ['Taza sublimada 11 oz' => 3700, 'Delantal bordado' => 9300, 'Termo sublimado 20 oz' => 10300]],
        'Combustibles Ruta Norte' => ['empresa', 'credito_60', ['zona10', 'villanueva', 'xela'], ['Uniforme con vinil de corte' => 15500, 'Gorra bordada' => 6300]],
        'Transportes Guate Rápido' => ['empresa', 'anticipo_50', ['zona10', 'mixco', 'villanueva'], ['Chaleco con vinil reflectivo' => 6100, 'Camiseta serigrafía 1 tinta' => 4100]],
    ];

    /**
     * Clientes propios de cada sucursal: nombre → tipo.
     *
     * @var array<string, array<string, string>>
     */
    private const LOCALES = [
        'zona10' => [
            'Agencia Creativa Pixel' => 'empresa', 'Despacho Contable Ríos & Asociados' => 'empresa', 'Inmobiliaria Casa Segura' => 'empresa',
            'Hotel Boutique Los Cerezos' => 'empresa', 'Panadería La Espiga' => 'empresa', 'Clínica Dental Sonrisas' => 'empresa',
            'Estudio Fotográfico Lente Mágico' => 'empresa', 'Constructora Piedra Viva' => 'empresa', 'Gimnasio Fuerza Total' => 'empresa',
            'Barbería El Corte Fino' => 'empresa', 'Agencia de Viajes Rumbo Sur' => 'empresa', 'Librería El Saber' => 'empresa',
            'Colegio Bilingüe Horizontes' => 'colegio', 'Colegio Santa Lucía' => 'colegio', 'Instituto Experimental Los Álamos' => 'colegio',
            'Liga Juvenil de Baloncesto' => 'evento', 'Club Deportivo Los Halcones' => 'evento', 'Torneo Corporativo de Fútbol 7' => 'evento',
            'Carrera 10K Ciudad Viva' => 'evento', 'Asociación Pro Niños del Valle' => 'institucion', 'Parroquia San José Obrero' => 'institucion',
            'Mónica Alvarado' => 'persona', 'Pablo Reyes' => 'persona', 'Lucía Fuentes' => 'persona', 'Gustavo Barrera' => 'persona',
        ],
        'mixco' => [
            'Distribuidora Los Pinos' => 'empresa', 'Pastelería Dulce Tentación' => 'empresa', 'Taller Automotriz Los Hermanos' => 'empresa',
            'Veterinaria Mundo Animal' => 'empresa', 'Salón de Belleza Glamour' => 'empresa', 'Tienda Don Chepe' => 'empresa',
            'Papelería El Estudiante' => 'empresa', 'Lavandería Burbujas' => 'empresa',
            'Colegio Mixqueño del Valle' => 'colegio', 'Escuela Nuevo Amanecer' => 'colegio', 'Colegio Cristiano Emanuel' => 'colegio',
            'Club de Ciclismo Montaña Viva' => 'evento', 'Academia de Karate Kyoto' => 'evento', 'Fiestas Patronales Bosques de San Nicolás' => 'evento',
            'Asociación de Vecinos Villa Hermosa' => 'institucion',
            'Verónica Samayoa' => 'persona', 'Rodrigo Ajanel' => 'persona', 'Gladys Morán' => 'persona',
        ],
        'villanueva' => [
            'Maquilas Textiles del Sur' => 'empresa', 'Distribuidora de Bebidas El Manantial' => 'empresa', 'Ferretería El Tornillo Feliz' => 'empresa',
            'Industrias Plásticas Vinueva' => 'empresa', 'Comedor Doña Mary' => 'empresa', 'Mecánica Rápida VN' => 'empresa',
            'Panificadora El Trigal' => 'empresa', 'Tortillería La Abuela' => 'empresa',
            'Colegio Luz del Saber' => 'colegio', 'Liceo Cristiano Betania' => 'colegio',
            'Liga de Fútbol Amateur VN' => 'evento', 'Club de Atletismo Los Pumas' => 'evento', 'Feria de Emprendedores del Sur' => 'evento',
            'Iglesia Evangélica Camino Nuevo' => 'institucion',
            'Hilda Orozco' => 'persona', 'Marvin Tepaz' => 'persona',
        ],
        'xela' => [
            'Textiles Altiplano' => 'empresa', 'Hotel Posada Altense' => 'empresa', 'Comercial Los Altos' => 'empresa',
            'Cafetería Café Altense' => 'empresa', 'Farmacia El Cerro' => 'empresa',
            'Colegio Bilingüe Quetzal' => 'colegio', 'Instituto Cristiano Sión' => 'colegio',
            'Maratón Ciudad de los Altos' => 'evento', 'Club de Fútbol Quetzal FC' => 'evento', 'Peña Ciclista Altense' => 'evento',
            'Asociación Cultural Tradiciones del Altiplano' => 'institucion',
            'Rigoberto Tzoc' => 'persona', 'Delia Pérez' => 'persona',
        ],
    ];

    /** Zonas y ciudad con que se inventan las direcciones de los clientes de cada sucursal. */
    private const LUGARES = [
        'zona10' => [['zona 4', 'zona 9', 'zona 10', 'zona 13', 'zona 14', 'zona 15'], 'Ciudad de Guatemala'],
        'mixco' => [['zona 1', 'zona 2', 'zona 3', 'zona 4', 'zona 5'], 'Mixco'],
        'villanueva' => [['zona 1', 'zona 2', 'zona 3', 'zona 4', 'zona 6', 'zona 12'], 'Villa Nueva'],
        'xela' => [['zona 1', 'zona 2', 'zona 3', 'zona 5', 'zona 7'], 'Quetzaltenango'],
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
