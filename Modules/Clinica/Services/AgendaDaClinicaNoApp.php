<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\User;
use Modules\Clinica\Entities\Consulta;
use Modules\NucleoPaciente\Contracts\FonteDeAgendaDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Consultas marcadas pela recepção da clínica, para "Minhas consultas" do app do paciente
 * (ADR 0485 D4, etapa 2). Só leitura e sem link: marcar e cancelar é com a recepção. A consulta da
 * clínica é do contato (`contact_id`), o mesmo do paciente do núcleo, na mesma empresa.
 */
class AgendaDaClinicaNoApp implements FonteDeAgendaDoPortal
{
    public function proximas(Paciente $paciente, string $token): array
    {
        $biz = (int) $paciente->business_id;
        $consultas = Consulta::withoutGlobalScopes() // SUPERADMIN: rota pública; escopo pela empresa e pelo contato do paciente.
            ->where('business_id', $biz)
            ->where('contact_id', (int) $paciente->contact_id)
            ->where('situacao', Consulta::MARCADA)
            ->where('inicio', '>', now())
            ->orderBy('inicio')
            ->limit(10)
            ->get();
        if ($consultas->isEmpty()) {
            return [];
        }
        $nomes = User::query()
            ->where('business_id', $biz)
            ->whereIn('id', $consultas->pluck('profissional_user_id')->filter()->unique()->all())
            ->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);

        return $consultas->map(fn (Consulta $c) => [
            'origem' => 'clinica',
            'inicio' => $c->inicio->toIso8601String(),
            'titulo' => 'Consulta',
            'profissional' => $c->profissional_user_id !== null ? ($nomes[(int) $c->profissional_user_id] ?? null) : null,
            'situacao' => (string) $c->situacao,
            'href' => null,
        ])->values()->all();
    }
}
