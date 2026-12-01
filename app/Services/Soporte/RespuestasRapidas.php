<?php

namespace App\Services\Soporte;

/**
 * Las frases hechas que el equipo inserta en la respuesta con un clic. Son
 * fijas: cada una termina con un espacio para seguir escribiendo.
 */
final class RespuestasRapidas
{
    private const FRASES = [
        ['Saludo', 'Buen día, gracias por escribirnos. '],
        ['Lo estamos viendo', 'Ya lo estamos revisando de nuestro lado y le confirmamos hoy mismo. '],
        ['Pedir más datos', '¿Nos puede mandar una captura de la pantalla donde le sale el error y el nombre del pedido? Con eso lo ubicamos más rápido. '],
        ['Resuelto', 'Ya quedó corregido. ¿Puede probar de nuevo y confirmarnos que le funciona? '],
    ];

    /**
     * @return list<array{etiqueta: string, texto: string}>
     */
    public static function todas(): array
    {
        return array_map(
            static fn (array $frase): array => ['etiqueta' => $frase[0], 'texto' => $frase[1]],
            self::FRASES,
        );
    }
}
