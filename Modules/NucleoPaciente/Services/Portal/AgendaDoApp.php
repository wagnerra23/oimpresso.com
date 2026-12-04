<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use Modules\NucleoPaciente\Contracts\FonteDeAgendaDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;
use Throwable;

/**
 * "Minhas consultas" do app do paciente (ADR 0485 D4): junta as próximas consultas de cada agenda
 * registrada em `nucleopaciente.portal_agendas` e ordena pela data. Uma fonte que falha não derruba
 * o app: é reportada e some da lista.
 */
class AgendaDoApp
{
    /** @return list<array{origem: string, inicio: string, titulo: string, profissional: ?string, situacao: string, href: ?string}> */
    public function proximas(Paciente $paciente, string $token): array
    {
        $todas = [];
        foreach (array_unique((array) config('nucleopaciente.portal_agendas', [])) as $classe) {
            if (! is_string($classe) || ! class_exists($classe)) {
                continue;
            }
            try {
                $fonte = app($classe);
                if ($fonte instanceof FonteDeAgendaDoPortal) {
                    array_push($todas, ...$fonte->proximas($paciente, $token));
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
        usort($todas, fn (array $a, array $b) => strcmp($a['inicio'], $b['inicio']));

        return array_slice($todas, 0, 10);
    }
}
