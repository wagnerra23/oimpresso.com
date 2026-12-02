<?php

namespace Modules\Psicologia\Services;

use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Nome do paciente comum (ADR 0461 D2/D5): o `paciente_id` do plano do LinhaCuidado é o paciente do
 * portal do Fisio. O Psicologia NUNCA lê a tabela dele nem importa o Model do Fisio: pede o nome à
 * porta única do LinhaCuidado (`PacientesDaLinha`), que lê pelo Model do módulo dono e já aplica o
 * escopo de empresa. Sem o paciente, mostra "Paciente #id".
 *
 * Até 2026-12-02 este serviço importava `Modules\Fisio\Entities\Patient` direto (#11720), com a mesma
 * consulta; a catraca de acoplamento acusou o par novo Psicologia→Fisio. O resultado não mudou.
 */
class PacientesDoPsicologo
{
    public function __construct(private readonly PacientesDaLinha $linha) {}

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function nomes(array $ids): array
    {
        return $this->linha->nomes($ids);
    }

    public function nome(int $id): string
    {
        return $this->nomes([$id])[$id] ?? 'Paciente #'.$id;
    }
}
