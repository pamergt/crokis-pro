<?php

namespace App\Services\Plataforma\Configuracion;

use App\Enums\TipoDeAuditoria;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Exportar registro»: baja la bitácora (con el filtro y la búsqueda de la
 * pantalla) como CSV en UTF-8 con BOM, para abrirla en una hoja de cálculo.
 *
 * Quien llama ya comprobó `admin.auditoria.ver`. Se lee con cursor, para no
 * cargar la tabla entera en memoria; las celdas que una hoja de cálculo leería
 * como fórmula (`=`, `+`, `-`, `@`) salen como texto; cada persona puede
 * exportar pocas veces por minuto y cada exportación queda en la bitácora.
 */
final class ExportadorDeAuditoria
{
    /** Exportaciones por minuto de cada persona. */
    private const EXPORTACIONES_POR_MINUTO = 3;

    /** Registros que entran en un archivo (los más recientes). */
    public const LIMITE_DE_REGISTROS = 50_000;

    private const ENCABEZADOS = ['Fecha', 'Tipo', 'Evento', 'Descripción', 'Detalle', 'Autor', 'Taller'];

    public function __construct(
        private readonly ConsultaDeAuditoria $consulta,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @throws ValidationException si ya exportó demasiadas veces en el último minuto
     */
    public function descargar(string $filtro, string $texto, Usuario $actor): StreamedResponse
    {
        if (! RateLimiter::attempt("exportar-auditoria:{$actor->getKey()}", self::EXPORTACIONES_POR_MINUTO, static fn (): bool => true, 60)) {
            throw ValidationException::withMessages(['exportar' => 'Exportaste varias veces seguidas. Esperá un minuto y volvé a intentar.']);
        }

        $registros = $this->consulta->consulta($filtro, $texto)->limit(self::LIMITE_DE_REGISTROS);
        $total = min($this->consulta->consulta($filtro, $texto)->count(), self::LIMITE_DE_REGISTROS);

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_INTERNO,
            'configuracion.exportacion',
            'Exportó el registro de auditoría',
            "Filtro: {$filtro}".($texto !== '' ? ", búsqueda «{$texto}»" : '').". {$total} registros.",
            datos: ['filtro' => $filtro, 'busqueda' => $texto, 'registros' => $total],
            actor: $actor,
        );

        $talleres = Taller::query()->withTrashed()->pluck('nombre', 'id');

        return response()->streamDownload(function () use ($registros, $talleres): void {
            $salida = fopen('php://output', 'w');

            // BOM: sin él, Excel abre el archivo con los acentos rotos.
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, self::ENCABEZADOS);

            /** @var RegistroAuditoria $registro */
            foreach ($registros->cursor() as $registro) {
                fputcsv($salida, array_map(self::sinFormula(...), [
                    $registro->created_at->format('Y-m-d H:i:s'),
                    TipoDeAuditoria::desde($registro->evento)->etiqueta(),
                    $registro->evento,
                    $registro->descripcion,
                    $registro->detalle ?? '',
                    $registro->actor_nombre ?? 'Sistema',
                    $talleres[$registro->taller_id] ?? '',
                ]));
            }

            fclose($salida);
        }, 'auditoria-crokis-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Una celda que empieza con `=`, `+`, `-`, `@`, tabulación o retorno se
     * antepone con una comilla, para que la hoja de cálculo no la ejecute.
     */
    public static function sinFormula(string $celda): string
    {
        return preg_match('/^[=+\-@\t\r]/', $celda) === 1 ? "'{$celda}" : $celda;
    }
}
