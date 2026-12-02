<?php

namespace Tests\Unit;

use App\Services\Taller\FormatoDeNumero;
use PHPUnit\Framework\TestCase;

class FormatoDeNumeroTest extends TestCase
{
    public function test_escribe_los_quetzales_en_cada_formato_del_taller(): void
    {
        $formato = new FormatoDeNumero;

        $this->assertSame('Q 7,000.00', $formato->quetzales(700_000, '1,234.56'));
        $this->assertSame('Q 7.000,00', $formato->quetzales(700_000, '1.234,56'));
        $this->assertSame('Q 7 000.00', $formato->quetzales(700_000, '1 234.56'));
    }

    public function test_los_centavos_y_los_bordes_salen_exactos(): void
    {
        $formato = new FormatoDeNumero;

        $this->assertSame('Q 0.00', $formato->quetzales(0, '1,234.56'));
        $this->assertSame('Q 0.05', $formato->quetzales(5, '1,234.56'));
        $this->assertSame('Q 1,234.56', $formato->quetzales(123_456, '1,234.56'));
        $this->assertSame('Q 12.345.678,90', $formato->quetzales(1_234_567_890, '1.234,56'));
        $this->assertSame('Q -1.50', $formato->quetzales(-150, '1,234.56'));
        $this->assertSame('Q 1,234.56', $formato->quetzales(123_456, 'otro'), 'un formato desconocido cae al estándar');
    }
}
