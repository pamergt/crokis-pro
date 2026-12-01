<?php

namespace App\Livewire\Taller;

use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Models\Seguridad\Usuario;
use App\Services\Finanzas\CobroDelPedido;
use App\Services\Finanzas\ConsultaDeCobros;
use App\Services\Finanzas\Quetzal;
use App\Services\Finanzas\RegistradorDePagos;
use App\Services\Finanzas\VistaPreviaDelCobro;
use App\Services\Pedidos\PlazoDeEntrega;
use App\Support\Tenencia\ContextoTaller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panel «Registrar pago»: el pedido, cuánto debe, el tipo de cobro, el
 * monto, la fecha, la forma de pago y la referencia, con el saldo que
 * quedaría. Debajo, los abonos que el pedido ya tiene, donde se puede
 * anular uno (pide el motivo; el pago no se borra).
 *
 * Es el panel de `Finanzas`: existe solo mientras está abierto. Registrar y
 * anular piden `finanzas.gestionar`; el pedido se busca siempre dentro de los
 * que la persona ve y se identifica por su uuid.
 */
class FinanzasPago extends Component
{
    /** Uuid del pedido elegido. */
    public string $pedido = '';

    public string $tipo = TipoDeCobro::PREDETERMINADO->value;

    public int $montoCentavos = 0;

    /** AAAA-MM-DD */
    public string $fecha = '';

    public string $forma = MedioDePago::PREDETERMINADO->value;

    public string $referencia = '';

    /** Uuid del pago que se está por anular. */
    #[Locked]
    public ?string $anulando = null;

    public string $motivo = '';

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('finanzas.gestionar');
    }

    public function mount(ConsultaDeCobros $consulta, ?string $pedidoInicial = null): void
    {
        $this->fecha = $this->plazo()->hoy()->toDateString();

        // El pedido con el que se abrió el panel; si no, el primero que todavía debe algo.
        $uuids = array_column($consulta->opcionesParaCobrar($this->usuario(), $pedidoInicial), 'uuid');
        $this->pedido = in_array($pedidoInicial, $uuids, true) ? $pedidoInicial : ($uuids[0] ?? '');

        $this->sugerirMonto($consulta);
    }

    /**
     * Cambiar de pedido vuelve al saldo y propone ese monto.
     */
    public function updatedPedido(ConsultaDeCobros $consulta): void
    {
        $this->tipo = TipoDeCobro::PREDETERMINADO->value;
        $this->anulando = null;
        $this->reset('motivo');
        $this->resetValidation();

        $this->sugerirMonto($consulta);
    }

    /**
     * Elegir el tipo de cobro propone su monto («Abono parcial» lo deja a la persona).
     */
    public function updatedTipo(ConsultaDeCobros $consulta): void
    {
        $this->sugerirMonto($consulta);
    }

    public function cerrar(): void
    {
        $this->dispatch('cerrar-cobro');
    }

    public function guardar(ConsultaDeCobros $consulta, RegistradorDePagos $registrador): void
    {
        $this->authorize('finanzas.gestionar');

        $datos = $this->validate([
            'pedido' => ['required', 'uuid'],
            'tipo' => ['required', Rule::enum(TipoDeCobro::class)],
            'montoCentavos' => ['required', 'integer', 'min:1', 'max:9999999999'],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->plazo()->hoy()->toDateString()],
            'forma' => ['required', Rule::enum(MedioDePago::class)],
            'referencia' => ['nullable', 'string', 'max:120'],
        ], [
            'pedido.*' => 'Elegí el pedido que estás cobrando.',
            'montoCentavos.*' => 'Poné el monto que recibiste.',
            'fecha.required' => 'Poné la fecha del pago.',
            'fecha.date_format' => 'Poné una fecha válida.',
            'fecha.after_or_equal' => 'Poné una fecha válida.',
            'fecha.before_or_equal' => 'La fecha del pago no puede ser futura.',
            'forma.*' => 'Elegí cómo te pagaron.',
            'referencia.max' => 'La referencia es muy larga (máximo 120 caracteres).',
        ]);

        $registrador->registrar(
            $this->usuario(),
            $datos['pedido'],
            TipoDeCobro::from($datos['tipo']),
            $datos['montoCentavos'],
            CarbonImmutable::parse($datos['fecha']),
            MedioDePago::from($datos['forma']),
            $datos['referencia'],
        );

        $this->dispatch('cobros-actualizados');
        $this->dispatch('cerrar-cobro');
    }

    /**
     * «Anular» de un abono: abre el recuadro que pide el motivo.
     */
    public function pedirAnulacion(string $pago): void
    {
        $this->authorize('finanzas.gestionar');

        $this->anulando = Str::isUuid($pago) ? $pago : null;
        $this->reset('motivo');
        $this->resetValidation('motivo');
    }

    public function cancelarAnulacion(): void
    {
        $this->anulando = null;
        $this->reset('motivo');
        $this->resetValidation('motivo');
    }

    public function confirmarAnulacion(RegistradorDePagos $registrador): void
    {
        $this->authorize('finanzas.gestionar');

        $datos = $this->validate(
            ['motivo' => ['required', 'string', 'min:3', 'max:255']],
            ['motivo.required' => 'Contanos por qué anulás este pago.', 'motivo.min' => 'Contanos por qué anulás este pago.', 'motivo.max' => 'El motivo es muy largo (máximo 255 caracteres).'],
        );

        $registrador->anular($this->usuario(), (string) $this->anulando, $datos['motivo']);

        $this->cancelarAnulacion();
        $this->dispatch('cobros-actualizados');
    }

    public function render(ConsultaDeCobros $consulta): View
    {
        $usuario = $this->usuario();
        $plazo = $this->plazo();

        $cobro = $consulta->cobro($usuario, $this->pedido, $plazo);

        return view('livewire.taller.finanzas-pago', [
            'cobro' => $cobro,
            'opciones' => $consulta->opcionesParaCobrar($usuario, $cobro?->uuid),
            'tipos' => $cobro === null ? [] : $this->tipos($cobro),
            'medios' => MedioDePago::cases(),
            'medio' => MedioDePago::tryFrom($this->forma) ?? MedioDePago::PREDETERMINADO,
            'vistaPrevia' => $cobro === null ? null : VistaPreviaDelCobro::de($cobro->saldo, max(0, $this->montoCentavos)),
            'hoy' => $plazo->hoy()->toDateString(),
        ]);
    }

    /**
     * Las tres opciones de «Tipo de cobro» con el monto que cada una propone.
     *
     * @return list<array{valor: string, etiqueta: string, pista: string}>
     */
    private function tipos(CobroDelPedido $cobro): array
    {
        return array_map(static function (TipoDeCobro $tipo) use ($cobro): array {
            $sugerido = $tipo->sugerido($cobro->saldo->totalCentavos, $cobro->saldo->saldoCentavos());

            return [
                'valor' => $tipo->value,
                'etiqueta' => $tipo->etiqueta(),
                'pista' => $tipo === TipoDeCobro::Parcial ? 'Vos ponés el monto' : Quetzal::exacto($sugerido),
            ];
        }, TipoDeCobro::cases());
    }

    /**
     * El monto que propone el tipo elegido para el pedido elegido.
     */
    private function sugerirMonto(ConsultaDeCobros $consulta): void
    {
        $cobro = $consulta->cobro($this->usuario(), $this->pedido, $this->plazo());
        $tipo = TipoDeCobro::tryFrom($this->tipo) ?? TipoDeCobro::PREDETERMINADO;

        $this->montoCentavos = $cobro === null ? 0 : $tipo->sugerido($cobro->saldo->totalCentavos, $cobro->saldo->saldoCentavos());
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    private function plazo(): PlazoDeEntrega
    {
        $taller = app(ContextoTaller::class)->taller() ?? abort(403);

        return PlazoDeEntrega::para($taller);
    }
}
