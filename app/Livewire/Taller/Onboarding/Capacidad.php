<?php

namespace App\Livewire\Taller\Onboarding;

use App\Services\Taller\Onboarding\CapacidadDelAsistente;
use App\Services\Taller\Onboarding\TecnicasDelAsistente;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

/**
 * Asistente de alta → «Capacidad»: las piezas por semana de cada técnica
 * elegida y los límites de trabajo propios de cada una. Es aproximado.
 */
class Capacidad extends Component
{
    use PasoDelAsistente;

    private const MENSAJES = [
        'capacidades.*.piezas.required' => 'Poné un número mayor que cero.',
        'capacidades.*.piezas.integer' => 'Poné un número mayor que cero.',
        'capacidades.*.piezas.min' => 'Poné un número mayor que cero.',
        'capacidades.*.piezas.max' => 'Poné un número menor a un millón.',
        'capacidades.*.limites.*.max' => 'Puede tener hasta :max caracteres.',
        'capacidades.otra.limites.0.required' => 'Contanos cuál es la técnica.',
    ];

    /** @var array<string, array{piezas: string, limites: list<string>}> clave de la técnica → lo que escribió */
    public array $capacidades = [];

    public function mount(CapacidadDelAsistente $capacidad): void
    {
        foreach ($capacidad->filas($this->taller()) as $fila) {
            $this->capacidades[$fila['clave']] = [
                'piezas' => $fila['piezas'],
                'limites' => array_column($fila['campos'], 'valor'),
            ];
        }
    }

    public function continuar(CapacidadDelAsistente $capacidad): void
    {
        $this->authorize('taller.editar');

        $claves = $this->clavesElegidas();
        $this->normalizar($claves);

        $this->validate($this->reglas($claves), self::MENSAJES);

        $capacidad->guardar($this->taller(), $this->paraGuardar($claves), $this->usuario());

        $this->avanzar();
    }

    public function render(CapacidadDelAsistente $capacidad): View
    {
        return view('livewire.taller.onboarding.capacidad', [
            'filas' => $capacidad->filas($this->taller()),
        ]);
    }

    protected function paso(): string
    {
        return 'capacidad';
    }

    /**
     * Guarda las técnicas cuyo número está bien y deja el resto como estaba.
     */
    protected function guardarAlSalir(): bool
    {
        $claves = $this->clavesElegidas();
        $this->normalizar($claves);

        $invalidas = Validator::make($this->all(), $this->reglas($claves), self::MENSAJES)->errors();
        $validas = array_values(array_filter(
            $claves,
            fn (string $clave): bool => ! $invalidas->has("capacidades.{$clave}.piezas") && ! $invalidas->has("capacidades.{$clave}.limites.*"),
        ));

        if ($validas !== []) {
            app(CapacidadDelAsistente::class)->guardar($this->taller(), $this->paraGuardar($validas), $this->usuario());
        }

        return true;
    }

    /**
     * Las técnicas que se muestran: las elegidas en el paso anterior, nunca las que mande el navegador.
     *
     * @return list<string>
     */
    private function clavesElegidas(): array
    {
        return app(TecnicasDelAsistente::class)->elegidas($this->taller());
    }

    /**
     * «1,200» y «1 200» son 1200; un texto sin números queda vacío.
     *
     * @param  list<string>  $claves
     */
    private function normalizar(array $claves): void
    {
        foreach ($claves as $clave) {
            $this->capacidades[$clave]['piezas'] = (string) preg_replace('/\D/', '', (string) ($this->capacidades[$clave]['piezas'] ?? ''));
            $this->capacidades[$clave]['limites'] = array_map(
                static fn (mixed $valor): string => trim((string) $valor),
                array_values((array) ($this->capacidades[$clave]['limites'] ?? [])),
            );
        }
    }

    /**
     * @param  list<string>  $claves
     * @return array<string, list<mixed>>
     */
    private function reglas(array $claves): array
    {
        $reglas = [];

        foreach ($claves as $clave) {
            $reglas["capacidades.{$clave}.piezas"] = ['required', 'integer', 'min:1', 'max:'.CapacidadDelAsistente::MAXIMO_DE_PIEZAS];
            $reglas["capacidades.{$clave}.limites.*"] = ['nullable', 'string', 'max:60'];
        }

        // Sin saber cuál es, «Otra técnica» no dice nada.
        if (in_array('otra', $claves, true)) {
            $reglas['capacidades.otra.limites.0'] = ['required', 'string', 'max:60'];
        }

        return $reglas;
    }

    /**
     * @param  list<string>  $claves
     * @return array<string, array{piezas: int, limites: list<string>}>
     */
    private function paraGuardar(array $claves): array
    {
        $capacidades = [];

        foreach ($claves as $clave) {
            $capacidades[$clave] = [
                'piezas' => (int) $this->capacidades[$clave]['piezas'],
                'limites' => $this->capacidades[$clave]['limites'],
            ];
        }

        return $capacidades;
    }
}
