<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * `Observation` da dor 0–10 relatada no "como foi hoje" (`fisio_checkins.pain`; ADR 0459 D4 ·
 * US-NP-002). Só o número que o paciente informou, sem faixa, alerta ou escore (D8). Um check-in
 * por paciente e dia (UNIQUE no banco), então o id `dor-AAAA-MM-DD` é estável e não expõe id interno.
 * LOINC 72514-3 conferido em 2026-11-28 (ativo; "Pain severity - 0-10 verbal numeric rating").
 */
final class DorFhir implements AdaptadorFhir
{
    public function tipoRecurso(): string
    {
        return 'Observation';
    }

    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
    {
        return DB::table('fisio_checkins')
            ->where('business_id', $businessId)->where('patient_id', $pacienteId)->whereNotNull('pain')
            ->when($de, fn ($q) => $q->where('date', '>=', $de->format('Y-m-d')))
            ->when($ate, fn ($q) => $q->where('date', '<=', $ate->format('Y-m-d')))
            ->orderBy('date')->get(['date', 'pain'])
            ->map(static fn ($l) => ['data' => substr((string) $l->date, 0, 10), 'dor' => (int) $l->pain])->all();
    }

    public function paraFhir(mixed $registro): array
    {
        return [
            'resourceType' => 'Observation',
            'id' => 'dor-'.$registro['data'],
            'status' => 'final',
            'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'survey']]]],
            'code' => [
                'coding' => [['system' => 'http://loinc.org', 'code' => '72514-3', 'display' => 'Pain severity - 0-10 verbal numeric rating [Score] - Reported']],
                'text' => 'Dor de 0 a 10 informada pelo paciente',
            ],
            'subject' => ['reference' => 'Patient/'.PacienteFhir::ID],
            'effectiveDateTime' => $registro['data'],
            'valueInteger' => $registro['dor'],
        ];
    }
}
