<?php

namespace Modules\Psicologia\Services;

use Modules\Fisio\Entities\Patient;

/**
 * Nome do paciente comum (ADR 0461 D5): o `paciente_id` do plano do LinhaCuidado é o paciente do
 * portal do Fisio. O Psicologia NUNCA lê a tabela dele: lê só pelo Model do módulo dono, que já
 * aplica o escopo de empresa. Sem o módulo dono, mostra "Paciente #id".
 */
class PacientesDoPsicologo
{
    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function nomes(array $ids): array
    {
        if (! class_exists(Patient::class) || $ids === []) {
            return [];
        }

        return Patient::query()->with('contact:id,name')->whereKey(array_values(array_unique($ids)))->get()
            ->mapWithKeys(static fn (Patient $p) => [(int) $p->id => (string) ($p->contact->name ?? 'Paciente #'.$p->id)])
            ->all();
    }

    public function nome(int $id): string
    {
        return $this->nomes([$id])[$id] ?? 'Paciente #'.$id;
    }
}