<?php

namespace App\Services\Logistica;

use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use App\Services\Finanzas\SaldoDePedidos;
use App\Services\Taller\ConfiguracionDelTaller;
use App\Services\Taller\FormatoDeNumero;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * El aviso por WhatsApp que se le manda al cliente cuando su pedido sale.
 * No es una integración: se arma el texto y un enlace `wa.me` que abre
 * WhatsApp con el mensaje listo para enviar.
 *
 * El texto parte de la plantilla «Listo para entrega» del taller, con sus
 * variables, y le suma una línea con el transportista, la guía y la fecha.
 */
final class MensajeDeEnvio
{
    /** Clave de la plantilla de mensaje que se usa. */
    private const PLANTILLA = 'listo';

    /** Prefijo de Guatemala, para los teléfonos escritos sin él (8 dígitos). */
    private const PREFIJO_PAIS = '502';

    public function __construct(
        private readonly ConfiguracionDelTaller $configuracion,
        private readonly FechasDeEnvio $fechas,
        private readonly SaldoDePedidos $saldos,
        private readonly FormatoDeNumero $numeros,
    ) {}

    /**
     * El mensaje con los datos del envío tal como están en el formulario.
     *
     * @param  string  $producto  lo que ve el cliente: «Gorras con logo bordado»
     */
    public function componer(
        Taller $taller,
        Pedido $pedido,
        string $producto,
        string $transportista,
        ?string $guia,
        ?CarbonInterface $llega,
    ): string {
        $fecha = $llega !== null ? $this->fechas->enFormato($llega, $taller->formato_fecha) : null;

        $texto = strtr($this->configuracion->plantillasDe($taller)[self::PLANTILLA]['texto'], [
            '{cliente}' => $pedido->cliente->nombre,
            '{pedido}' => 'PD-'.$pedido->numero,
            '{producto}' => $producto,
            '{fecha}' => $fecha ?? $this->fechas->enFormato($pedido->fecha_entrega, $taller->formato_fecha),
            '{taller}' => $taller->nombre,
            '{saldo}' => $this->saldoDelPedido($taller, $pedido),
        ]);

        $envio = 'Salió del taller por '.$transportista;
        $envio .= filled($guia) ? '. Tu número de guía es '.trim((string) $guia) : '';
        $envio .= $fecha !== null ? ' y la entrega está prevista para el '.$fecha.'.' : '.';

        return $texto."\n\n".$envio;
    }

    /**
     * El saldo del pedido en el formato de número del taller. Solo sale para quien puede ver ese
     * dinero (todos los cobros, o los de sus propios pedidos); para los demás va vacío, que es
     * como si la plantilla no lo pidiera, y la llave suelta nunca llega al cliente.
     */
    private function saldoDelPedido(Taller $taller, Pedido $pedido): string
    {
        $puede = Gate::allows('finanzas.ver')
            || (Gate::allows('finanzas.ver_propias') && $pedido->creado_por_id === Auth::id());

        if (! $puede) {
            return '';
        }

        return $this->numeros->quetzales($this->saldos->deUnPedido($pedido)->saldoCentavos(), $taller->formato_numero);
    }

    /**
     * Enlace que abre WhatsApp con el mensaje; nulo si el cliente no tiene un teléfono usable.
     */
    public function enlace(?string $telefono, string $texto): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $telefono) ?? '';

        if (strlen($digitos) === 8) {
            $digitos = self::PREFIJO_PAIS.$digitos;
        }

        if (strlen($digitos) < 8) {
            return null;
        }

        return 'https://wa.me/'.$digitos.'?text='.rawurlencode($texto);
    }
}
