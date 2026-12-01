<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\TipoDeCupon;
use App\Models\Plataforma\Cupon;
use App\Services\Plataforma\Planes\CalculadoraDeDescuento;
use Illuminate\Support\Carbon;

class CalculadoraDeDescuentoTest extends PruebaDePlanes
{
    private function calculadora(): CalculadoraDeDescuento
    {
        return app(CalculadoraDeDescuento::class);
    }

    private function cuponDe(TipoDeCupon $tipo, int $valor, array $atributos = [], bool $paraPro = true): Cupon
    {
        return $this->cupon('DESCUENTO', ['tipo' => $tipo->value, 'valor' => $valor, ...$atributos], $paraPro ? $this->pro() : null);
    }

    public function test_un_porcentaje_descuenta_en_cada_cobro_del_ciclo(): void
    {
        $pro = $this->pro();
        $cupon = $this->cuponDe(TipoDeCupon::Porcentaje, 50);

        $this->assertSame(17_450, $this->calculadora()->aplicar($pro, $cupon, CicloDeSuscripcion::Mensual));
        $this->assertSame(174_500, $this->calculadora()->aplicar($pro, $cupon, CicloDeSuscripcion::Anual));
    }

    public function test_el_cien_por_ciento_deja_el_cobro_en_cero_y_el_redondeo_es_al_centavo(): void
    {
        $pro = $this->pro();

        $this->assertSame(0, $this->calculadora()->aplicar($pro, $this->cuponDe(TipoDeCupon::Porcentaje, 100), CicloDeSuscripcion::Mensual));
        // 34 900 × 33 % = 11 517 centavos de descuento.
        $this->assertSame(23_383, $this->calculadora()->primerCobro(34_900, TipoDeCupon::Porcentaje, 33));
    }

    public function test_un_monto_fijo_se_resta_de_cada_cobro_sin_bajar_de_cero(): void
    {
        $pro = $this->pro();
        $cupon = $this->cuponDe(TipoDeCupon::MontoFijo, 10_000);

        $this->assertSame(24_900, $this->calculadora()->aplicar($pro, $cupon, CicloDeSuscripcion::Mensual));
        $this->assertSame(339_000, $this->calculadora()->aplicar($pro, $cupon, CicloDeSuscripcion::Anual));
        $this->assertSame(0, $this->calculadora()->primerCobro(8_000, TipoDeCupon::MontoFijo, 10_000));
    }

    public function test_los_meses_gratis_no_se_cobran_los_primeros_meses_de_la_suscripcion(): void
    {
        $pro = $this->pro();
        $cupon = $this->cuponDe(TipoDeCupon::MesesGratis, 2);
        $suscripcion = $this->tallerCon('Mono Branding', $pro, suscripcion: ['inicia_el' => Carbon::parse('2026-10-15')])->suscripcionVigente()->with('plan')->firstOrFail();

        // Cobros del mes 0 y del mes 1: gratis. Desde el tercero se cobra el precio completo.
        $this->assertSame(0, $this->calculadora()->aplicar($suscripcion, $cupon, CicloDeSuscripcion::Mensual, Carbon::parse('2026-10-15')));
        $this->assertSame(0, $this->calculadora()->aplicar($suscripcion, $cupon, CicloDeSuscripcion::Mensual, Carbon::parse('2026-11-15')));
        $this->assertSame(34_900, $this->calculadora()->aplicar($suscripcion, $cupon, CicloDeSuscripcion::Mensual, Carbon::parse('2026-12-15')));
        $this->assertSame(34_900, $this->calculadora()->aplicar($suscripcion, $cupon, CicloDeSuscripcion::Mensual, Carbon::parse('2027-06-15')));
    }

    public function test_los_meses_gratis_en_el_ciclo_anual_reducen_el_primer_cobro_en_doceavos(): void
    {
        $pro = $this->pro();
        $cupon = $this->cuponDe(TipoDeCupon::MesesGratis, 2);
        $suscripcion = $this->tallerCon('Mono Branding', $pro, suscripcion: ['inicia_el' => Carbon::parse('2026-10-15'), 'ciclo' => 'anual'])->suscripcionVigente()->with('plan')->firstOrFail();

        // 349 000 − 2/12 de 349 000 (58 167).
        $this->assertSame(290_833, $this->calculadora()->aplicar($suscripcion, $cupon, CicloDeSuscripcion::Anual, Carbon::parse('2026-10-15')));
        $this->assertSame(349_000, $this->calculadora()->aplicar($suscripcion, $cupon, CicloDeSuscripcion::Anual, Carbon::parse('2027-10-15')));
        // Con un plan en vez de una suscripción: el primer cobro.
        $this->assertSame(0, $this->calculadora()->aplicar($pro, $cupon, CicloDeSuscripcion::Mensual));
        $this->assertSame(0, $this->calculadora()->primerCobro(100_000, TipoDeCupon::MesesGratis, 12, CicloDeSuscripcion::Anual));
    }

    public function test_un_cupon_que_no_esta_activo_o_no_vale_para_el_plan_no_descuenta(): void
    {
        $pro = $this->pro();
        $multi = $this->multi();
        $calculadora = $this->calculadora();

        $paraPro = $this->cuponDe(TipoDeCupon::Porcentaje, 50);
        $this->assertSame(59_900, $calculadora->aplicar($multi, $paraPro, CicloDeSuscripcion::Mensual));

        foreach ([['activo' => false], ['valido_hasta' => today()->subDay()], ['usos' => 20]] as $i => $atributos) {
            $inerte = $this->cupon("INERTE{$i}", ['tipo' => 'porcentaje', 'valor' => 50, ...$atributos], $pro);
            $this->assertSame(34_900, $calculadora->aplicar($pro, $inerte, CicloDeSuscripcion::Mensual));
        }
    }

    public function test_el_plan_gratuito_y_el_ciclo_sin_cobro_siempre_son_cero(): void
    {
        $gratis = $this->gratis();
        $pro = $this->pro();
        $todos = $this->cupon('PARATODOS');

        $this->assertSame(0, $this->calculadora()->aplicar($gratis, $todos, CicloDeSuscripcion::SinCobro));
        $this->assertSame(0, $this->calculadora()->aplicar($pro, $todos, CicloDeSuscripcion::SinCobro));
        // Un cupón de «todos los planes» vale para los de pago.
        $this->assertSame(17_450, $this->calculadora()->aplicar($pro, $todos, CicloDeSuscripcion::Mensual));
    }
}
