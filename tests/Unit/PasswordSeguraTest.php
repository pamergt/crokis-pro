<?php

namespace Tests\Unit;

use App\Rules\PasswordSegura;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PasswordSeguraTest extends TestCase
{
    /**
     * @return array<string, array{string, string|null}>
     */
    public static function casos(): array
    {
        return [
            'válida' => ['Crokis2026', null],
            'con tilde y eñe' => ['Ñandú2026x', null],
            'muy corta' => ['Ab1', 'al menos 8 caracteres'],
            'sin mayúscula' => ['crokis2026', 'una mayúscula'],
            'sin número' => ['CrokisPro', 'un número'],
            'demasiado larga' => [str_repeat('Aa1', 80), 'demasiado larga'],
        ];
    }

    #[DataProvider('casos')]
    public function test_aplica_las_reglas_del_diseno(string $password, ?string $mensaje): void
    {
        $error = null;

        (new PasswordSegura)->validate('password', $password, function (string $texto) use (&$error): void {
            $error = $texto;
        });

        if ($mensaje === null) {
            $this->assertNull($error);

            return;
        }

        $this->assertNotNull($error);
        $this->assertStringContainsString($mensaje, $error);
    }

    public function test_un_valor_que_no_es_texto_se_rechaza(): void
    {
        $error = null;

        (new PasswordSegura)->validate('password', ['Crokis2026'], function (string $texto) use (&$error): void {
            $error = $texto;
        });

        $this->assertNotNull($error);
    }
}
