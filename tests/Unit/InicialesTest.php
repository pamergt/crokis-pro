<?php

namespace Tests\Unit;

use App\Models\Seguridad\Usuario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InicialesTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function nombres(): array
    {
        return [
            'nombre y apellido' => ['Paolo López', 'PL'],
            'ignora las palabras cortas' => ['Ana de la Cruz', 'AC'],
            'toma solo dos' => ['María José Pérez Gómez', 'MJ'],
            'con espacios de más' => ['  Luis   Pérez ', 'LP'],
            'una sola palabra corta' => ['Al', 'AL'],
            'razón social' => ['Mono Branding', 'MB'],
            'minúsculas' => ['sofía morales', 'SM'],
        ];
    }

    #[DataProvider('nombres')]
    public function test_dos_letras_para_el_avatar(string $nombre, string $esperado): void
    {
        $this->assertSame($esperado, Usuario::inicialesDe($nombre));
    }
}
