<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Consultas que um módulo tem marcadas para o paciente, para a lista "Minhas consultas" do app do
 * paciente (ADR 0485 D4). Cada módulo com agenda (Fisio, Clínica) se registra em
 * `nucleopaciente.portal_agendas` pelo próprio ServiceProvider; o núcleo só junta e ordena.
 *
 * Só leitura: marcar, remarcar e cancelar continuam na tela do módulo dono da agenda (o `href`).
 * A fonte filtra pelo business do paciente (rota pública, sem sessão — ADR 0093).
 */
interface FonteDeAgendaDoPortal
{
    /**
     * Próximas consultas (futuras e não canceladas).
     *
     * @return list<array{origem: string, inicio: string, titulo: string, profissional: ?string, situacao: string, href: ?string}>
     */
    public function proximas(Paciente $paciente, string $token): array;
}
