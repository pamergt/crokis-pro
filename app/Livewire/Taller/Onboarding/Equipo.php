<?php

namespace App\Livewire\Taller\Onboarding;

use App\Services\Taller\Onboarding\EquipoDelAsistente;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Asistente de alta → «Equipo» (opcional): correos con un rol. Las
 * invitaciones se arman en una lista y salen todas juntas al continuar; el
 * cupo de usuarios del plan y los correos repetidos los resuelve
 * `GestorInvitaciones`, y sus mensajes se muestran tal cual.
 */
class Equipo extends Component
{
    use PasoDelAsistente;

    private const CORREO_INVALIDO = 'Ese correo no parece válido. Revisalo, por ejemplo nombre@taller.com';

    /** Un correo con dominio completo: «marta@monobranding» no alcanza. */
    private const REGLAS_DE_CORREO = ['required', 'string', 'max:190', 'email:rfc', 'regex:/@[^@\s]+\.[^@\s]{2,}$/'];

    private const MENSAJES = [
        'correo.required' => self::CORREO_INVALIDO,
        'correo.email' => self::CORREO_INVALIDO,
        'correo.max' => self::CORREO_INVALIDO,
        'correo.regex' => self::CORREO_INVALIDO,
        'rol.in' => 'Elegí un rol de la lista.',
    ];

    /** Cuántas invitaciones caben en una sola tanda del asistente. */
    public const MAXIMO_DE_INVITACIONES = 10;

    public string $correo = '';

    public string $rol = 'gerente';

    /** @var list<array{correo: string, rol: string}> invitaciones por enviar */
    public array $invitaciones = [];

    /** @var array<string, string> por qué no salió cada invitación (por correo) */
    public array $rechazadas = [];

    public function agregar(): void
    {
        $this->authorize('usuarios.gestionar');

        $this->resetErrorBag();
        $this->correo = mb_strtolower(trim($this->correo));

        if (count($this->invitaciones) >= self::MAXIMO_DE_INVITACIONES) {
            $this->addError('correo', 'Podés invitar a '.self::MAXIMO_DE_INVITACIONES.' personas por vez. El resto las invitás después desde Configuración.');

            return;
        }

        $this->validate([
            'correo' => [...self::REGLAS_DE_CORREO, Rule::notIn(array_column($this->invitaciones, 'correo'))],
            'rol' => ['required', Rule::in(array_keys(EquipoDelAsistente::ROLES))],
        ], [...self::MENSAJES, 'correo.not_in' => 'Ese correo ya está en la lista.']);

        $this->invitaciones[] = ['correo' => $this->correo, 'rol' => $this->rol];
        $this->correo = '';
    }

    public function quitar(int $posicion): void
    {
        $this->authorize('usuarios.gestionar');

        unset($this->invitaciones[$posicion]);

        $this->invitaciones = array_values($this->invitaciones);
        $this->rechazadas = [];
    }

    public function continuar(EquipoDelAsistente $equipo): void
    {
        if ($this->enviarLasInvitaciones($equipo)) {
            $this->avanzar();
        }
    }

    public function render(): View
    {
        return view('livewire.taller.onboarding.equipo', [
            'roles' => EquipoDelAsistente::ROLES,
        ]);
    }

    protected function paso(): string
    {
        return 'equipo';
    }

    /**
     * Las invitaciones por enviar salen también al guardar y salir.
     */
    protected function guardarAlSalir(): bool
    {
        return $this->enviarLasInvitaciones(app(EquipoDelAsistente::class));
    }

    /**
     * Manda la lista (y el correo escrito que no se llegó a agregar). Las que
     * salen se quitan de la lista; las que no, quedan con su motivo.
     *
     * @return bool verdadero si no quedó ninguna sin enviar
     */
    private function enviarLasInvitaciones(EquipoDelAsistente $equipo): bool
    {
        $this->authorize('usuarios.gestionar');

        if (trim($this->correo) !== '') {
            $this->agregar();
        }

        $this->rechazadas = [];
        $validas = [];

        foreach ($this->invitaciones as $invitacion) {
            $valida = Validator::make($invitacion, [
                'correo' => self::REGLAS_DE_CORREO,
                'rol' => ['required', Rule::in(array_keys(EquipoDelAsistente::ROLES))],
            ])->passes();

            if ($valida) {
                $validas[] = $invitacion;
            } else {
                $this->rechazadas[(string) ($invitacion['correo'] ?? '')] = self::CORREO_INVALIDO;
            }
        }

        $resultado = $equipo->enviar($this->taller(), $validas, $this->usuario());

        $this->rechazadas += $resultado['errores'];
        $this->invitaciones = array_values(array_filter(
            $this->invitaciones,
            static fn (array $invitacion): bool => ! in_array($invitacion['correo'], $resultado['enviadas'], true),
        ));

        return $this->rechazadas === [];
    }
}
