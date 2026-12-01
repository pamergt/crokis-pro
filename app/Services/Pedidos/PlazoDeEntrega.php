<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Pedido;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Qué dice y cómo se ve la fecha de entrega de un pedido: «Hoy, 4:00 PM»,
 * «Mañana», «Viernes 11», «Venció el 8 sep». «Hoy», la semana (de lunes a
 * domingo) y el mes se cuentan en la zona horaria del taller.
 */
final class PlazoDeEntrega
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

    public function __construct(private readonly CarbonImmutable $ahora) {}

    public static function para(Taller $taller): self
    {
        return new self(CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone')));
    }

    public function hoy(): CarbonImmutable
    {
        return $this->ahora->startOfDay();
    }

    /**
     * Pasó su fecha y sigue sin entregarse. Los borradores y rechazados no cuentan.
     */
    public function estaVencido(Pedido $pedido): bool
    {
        return in_array($pedido->estado, EstadoPedido::enCurso(), true)
            && $pedido->entregado_at === null
            && $this->dia($pedido->fecha_entrega) < $this->hoy();
    }

    /**
     * El texto de la fecha para listas, tarjetas y encabezados.
     */
    public function texto(Pedido $pedido): string
    {
        if ($pedido->estaCerrado()) {
            return 'Entregado '.$this->fechaCorta($pedido->entregado_at ?? $pedido->fecha_entrega);
        }

        $dia = $this->dia($pedido->fecha_entrega);
        $dias = (int) $this->hoy()->diffInDays($dia, false);
        $hora = $pedido->hora_entrega !== null ? ', '.CarbonImmutable::createFromFormat('H:i:s', $pedido->hora_entrega)->format('g:i A') : '';

        return match (true) {
            $dias === 0 => 'Hoy'.$hora,
            $dias === 1 => 'Mañana'.$hora,
            $dias < 0 && $this->estaVencido($pedido) => 'Venció el '.$this->fechaCorta($dia),
            $dias > 1 && $dias < 7 => self::DIAS[$dia->dayOfWeek].' '.$dia->day,
            default => $this->fechaCorta($dia),
        };
    }

    /**
     * «8 sep»; con el año si no es el actual.
     */
    public function fechaCorta(CarbonInterface $fecha): string
    {
        $fecha = $fecha->copy()->setTimezone($this->ahora->getTimezone());

        return $fecha->day.' '.self::MESES[$fecha->month - 1].($fecha->year !== $this->ahora->year ? ' '.$fecha->year : '');
    }

    /**
     * «2 de septiembre» para los encabezados largos del detalle.
     */
    public function fechaLarga(CarbonInterface $fecha): string
    {
        return $fecha->copy()->setTimezone($this->ahora->getTimezone())->locale('es')->translatedFormat('j \d\e F');
    }

    /**
     * «2 sep · 9:14 AM»: un momento del historial.
     */
    public function momento(CarbonInterface $instante): string
    {
        $local = $instante->copy()->setTimezone($this->ahora->getTimezone());

        return $this->fechaCorta($local).' · '.$local->format('g:i A');
    }

    /**
     * Los límites de «esta semana» y «este mes» para el filtro de fechas.
     *
     * @return array{hoy: string, semana: array{string, string}, mes: array{string, string}}
     */
    public function limites(): array
    {
        $hoy = $this->hoy();

        return [
            'hoy' => $hoy->toDateString(),
            'semana' => [$hoy->startOfWeek(CarbonInterface::MONDAY)->toDateString(), $hoy->endOfWeek(CarbonInterface::SUNDAY)->toDateString()],
            'mes' => [$hoy->startOfMonth()->toDateString(), $hoy->endOfMonth()->toDateString()],
        ];
    }

    /**
     * La fecha (sin hora) en la zona del taller, para compararla con «hoy».
     */
    private function dia(CarbonInterface $fecha): CarbonImmutable
    {
        return CarbonImmutable::parse($fecha->toDateString(), $this->ahora->getTimezone())->startOfDay();
    }
}
