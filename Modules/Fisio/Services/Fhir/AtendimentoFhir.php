<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * `Encounter` do Fisio (ADR 0459 D4 · US-NP-003): um por atendimento fechado (`signed_at`) em `fisio_records`
 * (avaliação, evolução, telemonitoramento, inclusive o do check-in do portal). Rascunho ainda não é registro do
 * prontuário, e `adendo` corrige outro atendimento, não é um novo. Só o fato do atendimento:
 * tipo, presencial ou remoto e a data — sem o corpo clínico, sem quem atendeu, sem id interno. O id é a data e
 * hora da assinatura (`atendimento-AAAAMMDDTHHMMSS`), com sufixo se duas caírem no mesmo segundo.
 */
final class AtendimentoFhir implements AdaptadorFhir
{
    private const TIPOS_REGISTRO = ['avaliacao' => 'Avaliação', 'evolucao' => 'Evolução', 'telemonitoramento' => 'Telemonitoramento'];

    public function tipoRecurso(): string
    {
        return 'Encounter';
    }

    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
    {
        $vistos = [];

        return DB::table('fisio_records')
            ->where('business_id', $businessId)->where('patient_id', $pacienteId)
            ->whereIn('kind', array_keys(self::TIPOS_REGISTRO))->whereNotNull('signed_at')
            ->when($de, fn ($q) => $q->where('signed_at', '>=', $de->format('Y-m-d 00:00:00')))
            ->when($ate, fn ($q) => $q->where('signed_at', '<=', $ate->format('Y-m-d 23:59:59')))
            ->orderBy('signed_at')->orderBy('id')->get(['id', 'kind', 'modality', 'signed_at'])
            ->map(function ($l) use (&$vistos) {
                $quando = str_replace(' ', 'T', substr((string) $l->signed_at, 0, 19));
                $base = 'atendimento-'.str_replace(['-', ':'], '', $quando);
                $vistos[$base] = ($vistos[$base] ?? 0) + 1;

                return ['id' => $vistos[$base] === 1 ? $base : $base.'-'.$vistos[$base], 'tipo' => (string) $l->kind,
                    'remoto' => $l->kind === 'telemonitoramento' || ! empty($l->modality), 'quando' => $quando,
                    // E1-09: só para a autoria (AutoriaFhir); paraFhir() não usa e nada interno vai ao recurso.
                    'record_id' => (int) $l->id];
            })->all();
    }

    public function paraFhir(mixed $registro): array
    {
        $remoto = (bool) $registro['remoto'];

        return [
            'resourceType' => 'Encounter',
            'id' => $registro['id'],
            'status' => 'finished',
            'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => $remoto ? 'VR' : 'AMB', 'display' => $remoto ? 'virtual' : 'ambulatory'],
            'type' => [['text' => self::TIPOS_REGISTRO[$registro['tipo']] ?? $registro['tipo']]],
            'subject' => ['reference' => 'Patient/'.PacienteFhir::ID],
            // Só a data: dateTime com hora exige fuso no FHIR R4, e a data basta para o paciente.
            'period' => ['start' => substr((string) $registro['quando'], 0, 10)],
        ];
    }
}
