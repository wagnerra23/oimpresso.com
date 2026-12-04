<?php

namespace Modules\Medicina\Services;

use Modules\NucleoPaciente\Entities\Paciente;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Porta única do Medicina para o paciente comum (ADR 0461 D5). Nunca lê a tabela de outro módulo:
 *  - o NOME vem pela porta que o LinhaCuidado oferece ({@see PacientesDaLinha});
 *  - o CONTATO (para buscar a avaliação ACR 2016 assinada no DiagnosticoFibro) vem do Model do
 *    dono, `Modules\NucleoPaciente\Entities\Paciente` (ADR 0466), que já aplica o escopo de empresa.
 * Sem o NucleoPaciente instalado, não há paciente — as telas avisam em vez de quebrar.
 */
class PacienteDoPlano
{
    public function __construct(private readonly PacientesDaLinha $pacientes) {}

    public function nome(int $pacienteId): string
    {
        return $this->pacientes->nome($pacienteId) ?? 'Paciente #'.$pacienteId;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function nomes(array $ids): array
    {
        return $this->pacientes->nomes($ids);
    }

    public function contatoId(int $pacienteId): ?int
    {
        if (! class_exists(Paciente::class)) {
            return null;
        }
        $contato = Paciente::query()->whereKey($pacienteId)->value('contact_id');

        return $contato !== null ? (int) $contato : null;
    }
}
