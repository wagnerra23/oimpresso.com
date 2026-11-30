<?php

declare(strict_types=1);
// @covers-us US-NP-001

use Modules\NucleoPaciente\Contracts\AdaptadorFhir;
use Modules\NucleoPaciente\Support\ConferenciaRecurso;

/** US-NP-001 (ADR 0459 D4): contrato do adaptador. Puro — sem banco, roda em qualquer lane. */
function npAdaptador(string $tipo, callable $fhir): AdaptadorFhir
{
    return new class($tipo, $fhir) implements AdaptadorFhir
    {
        /** @var callable */
        private $fhir;

        public function __construct(private string $tipo, callable $fhir)
        {
            $this->fhir = $fhir;
        }

        public function tipoRecurso(): string
        {
            return $this->tipo;
        }

        public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
        {
            return [['dor' => 7]];
        }

        public function paraFhir(mixed $registro): array
        {
            return ($this->fhir)($registro);
        }
    };
}

it('US-NP-001 · recurso válido passa na conferência', function () {
    $a = npAdaptador('Observation', fn (array $r) => ['resourceType' => 'Observation', 'id' => 'obs-1', 'valueInteger' => $r['dor']]);
    $recurso = $a->paraFhir([...$a->registros(98, 1, null, null)][0]);

    ConferenciaRecurso::conferir($a, $recurso);
    expect($recurso)->toMatchArray(['resourceType' => 'Observation', 'valueInteger' => 7]);
});

it('US-NP-001 · resourceType trocado, tipo fora da D4, sem id ou com chave interna são recusados', function () {
    $obs = npAdaptador('Observation', fn () => []);
    expect(fn () => ConferenciaRecurso::conferir($obs, ['resourceType' => 'Encounter', 'id' => 'x']))->toThrow(InvalidArgumentException::class, 'outro resourceType');
    expect(fn () => ConferenciaRecurso::conferir($obs, ['resourceType' => 'Observation']))->toThrow(InvalidArgumentException::class, 'sem id');
    expect(fn () => ConferenciaRecurso::conferir($obs, ['resourceType' => 'Observation', 'id' => 'x', 'business_id' => 98]))->toThrow(InvalidArgumentException::class, 'chave interna');

    $med = npAdaptador('MedicationStatement', fn () => []);
    expect(fn () => ConferenciaRecurso::conferir($med, ['resourceType' => 'MedicationStatement', 'id' => 'x']))->toThrow(InvalidArgumentException::class, 'fora da ADR 0459');
});
