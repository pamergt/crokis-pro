<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Plataforma\Taller;
use Illuminate\Support\Str;

/**
 * Lo que dice la pantalla «¡Tu taller está listo!»: un renglón por cada cosa
 * que quedó configurada y, aparte, lo que el taller dejó para después.
 */
final class ResumenDeAlta
{
    public function __construct(
        private readonly TecnicasDelAsistente $tecnicas,
        private readonly CapacidadDelAsistente $capacidad,
        private readonly MaquinasDelAsistente $maquinas,
        private readonly EquipoDelAsistente $equipo,
        private readonly VerificacionDelAsistente $verificacion,
    ) {}

    /**
     * @return array{
     *     configurado: list<array{etiqueta: string, valor: string}>,
     *     pendiente: list<array{texto: string, accion: string, paso: string}>,
     * }
     */
    public function de(Taller $taller): array
    {
        $configurado = [
            ['etiqueta' => 'Datos del taller', 'valor' => $this->datos($taller)],
            ['etiqueta' => 'Técnicas', 'valor' => TecnicasDelAsistente::enLista($this->tecnicas->elegidas($taller))],
            ['etiqueta' => 'Capacidad', 'valor' => number_format($this->capacidad->totalDeclarado($taller)).' piezas por semana'],
        ];
        $pendiente = [];

        $documento = $this->verificacion->documento($taller);
        $maquinas = count($this->maquinas->lista());
        $invitadas = $this->equipo->invitadas($taller);

        if ($maquinas > 0) {
            $configurado[] = ['etiqueta' => 'Máquinas', 'valor' => $maquinas === 1 ? '1 máquina' : "{$maquinas} máquinas"];
        }

        if ($invitadas > 0) {
            $configurado[] = ['etiqueta' => 'Equipo', 'valor' => $invitadas === 1 ? '1 invitación enviada' : "{$invitadas} invitaciones enviadas"];
        }

        if ($documento !== null) {
            $configurado[] = ['etiqueta' => 'Verificación', 'valor' => 'Documento enviado · '.$documento['estado']];
        }

        if ($documento === null) {
            $pendiente[] = ['texto' => 'Te falta verificar tu taller para mostrar el distintivo.', 'accion' => 'Verificar', 'paso' => 'verificacion'];
        }

        if ($maquinas === 0) {
            $pendiente[] = ['texto' => 'Todavía no agregaste tus máquinas.', 'accion' => 'Agregar', 'paso' => 'maquinas'];
        }

        if ($invitadas === 0) {
            $pendiente[] = ['texto' => 'Todavía no sumaste a tu equipo.', 'accion' => 'Invitar', 'paso' => 'equipo'];
        }

        return ['configurado' => $configurado, 'pendiente' => $pendiente];
    }

    /**
     * «Mono Branding · zona 12»: el nombre y, si se alcanza a ver, la zona de la dirección.
     */
    private function datos(Taller $taller): string
    {
        $zona = preg_match('/zona\s*\d{1,2}/iu', (string) $taller->direccion, $coincidencia) === 1
            ? Str::lower((string) preg_replace('/\s+/', ' ', $coincidencia[0]))
            : null;

        return implode(' · ', array_filter([$taller->nombre, $zona]));
    }
}
