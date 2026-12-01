<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoTaller;

/**
 * Todo lo que la ficha de un taller muestra, ya resuelto.
 */
final readonly class FichaDelTaller
{
    /**
     * @param  list<MiembroDelTaller>  $equipo
     * @param  list<array{etiqueta: string, valor: int}>  $uso
     * @param  list<EventoDeActividad>  $actividad
     * @param  int|null  $diasDesdeEnlace  días desde el último envío del enlace al dueño, si todavía no lo usó
     */
    public function __construct(
        public string $uuid,
        public string $nombre,
        public string $iniciales,
        public EstadoTaller $estado,
        public string $ubicacion,
        public string $nit,
        public string $alta,
        public string $ultimaActividad,
        public ?int $diasSinIngresar,
        public ?string $motivoSuspension,
        public ?string $dueno,
        public ?string $correoDelDueno,
        public bool $duenoPendiente,
        public ?int $diasDesdeEnlace,
        public array $equipo,
        public ?PlanDelTaller $plan,
        public array $uso,
        public array $actividad,
    ) {}

    /**
     * La línea bajo el nombre: «Guatemala · zona 9 · alta el 12 mar 2023 · 5 usuarios».
     */
    public function linea(): string
    {
        return $this->ubicacion.' · alta el '.$this->alta.' · '.FormatoDeTaller::contar(count($this->equipo), 'usuario', 'usuarios');
    }

    /**
     * El aviso de arriba, si el taller necesita atención: suspendido, sin
     * activar o sin ingresar hace semanas.
     *
     * @param  bool  $reenviado  el enlace de activación se reenvió en esta visita
     * @return array{tono: 'peligro'|'aviso'|'exito', texto: string}|null
     */
    public function aviso(bool $reenviado): ?array
    {
        return match (true) {
            $this->estado === EstadoTaller::Suspendido => [
                'tono' => 'peligro',
                'texto' => 'Taller suspendido: su equipo no puede entrar hasta que lo reactivés.'
                    .($this->motivoSuspension !== null ? " Motivo: {$this->motivoSuspension}" : ''),
            ],
            $this->duenoPendiente && $reenviado => [
                'tono' => 'exito',
                'texto' => "Enlace reenviado a {$this->correoDelDueno}. Vence en ".config('crokis.acceso.invitacion.dias_vigencia').' días.',
            ],
            $this->duenoPendiente => [
                'tono' => 'aviso',
                'texto' => 'Este taller todavía no activa su cuenta. Le enviamos el enlace '.match (true) {
                    $this->diasDesdeEnlace === null => 'hace un tiempo.',
                    $this->diasDesdeEnlace === 0 => 'hoy.',
                    default => 'hace '.FormatoDeTaller::contar($this->diasDesdeEnlace, 'día', 'días').'.',
                },
            ],
            $this->estado === EstadoTaller::Activo && $this->diasSinIngresar !== null && $this->diasSinIngresar >= FormatoDeTaller::DIAS_EN_RIESGO => [
                'tono' => 'aviso',
                'texto' => "Sin ingresar desde hace {$this->diasSinIngresar} días. Puede que necesite acompañamiento.",
            ],
            default => null,
        };
    }
}
