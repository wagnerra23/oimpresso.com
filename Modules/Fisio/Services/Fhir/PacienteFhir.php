<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * `Patient` do Fisio para o núcleo (ADR 0459 D4/D5 · US-NP-002): só o mínimo para conferir a
 * pessoa — nome, nascimento e CNS se houver. Sem CPF, endereço ou telefone. O id do recurso é fixo
 * (`paciente`): o pacote leva um paciente só e nunca expõe id interno de outra empresa.
 */
final class PacienteFhir implements AdaptadorFhir
{
    public const ID = 'paciente';

    public function tipoRecurso(): string
    {
        return 'Patient';
    }

    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
    {
        // Leitura por query com business_id explícito: o portal não tem sessão (padrão PortalTokenService).
        $linha = DB::table('fisio_patients as p')
            ->join('contacts as c', 'c.id', '=', 'p.contact_id')
            ->leftJoin('fisio_patient_social as s', fn ($j) => $j->on('s.patient_id', '=', 'p.id')->on('s.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->where('c.business_id', $businessId)
            ->where('p.id', $pacienteId)->whereNull('p.blocked_at')
            ->first(['c.name as nome', 'c.dob as nascimento', 's.cns']);

        return $linha === null ? [] : [(array) $linha];
    }

    public function paraFhir(mixed $registro): array
    {
        $recurso = ['resourceType' => 'Patient', 'id' => self::ID];
        if (! empty($registro['cns'])) {
            $recurso['identifier'] = [['system' => 'http://rnds.saude.gov.br/fhir/r4/NamingSystem/cns', 'value' => (string) $registro['cns']]];
        }
        $recurso['name'] = [['text' => (string) $registro['nome']]];
        if (! empty($registro['nascimento'])) {
            $recurso['birthDate'] = substr((string) $registro['nascimento'], 0, 10);
        }

        return $recurso;
    }
}
