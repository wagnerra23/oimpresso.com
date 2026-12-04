<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Portal;

use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Services\ResponsavelPaciente;
use Modules\NucleoPaciente\Contracts\FonteDeAgendaDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Próximas sessões de fisioterapia para "Minhas consultas" do app do paciente (ADR 0485 D4, etapa 2).
 * Só leitura: remarcar e cancelar seguem na agenda do Fisio (`href`). Mesma empresa e mesmo id do
 * paciente do núcleo (ADR 0466 item 3).
 */
class AgendaDaFisioterapia implements FonteDeAgendaDoPortal
{
    public function __construct(private readonly ResponsavelPaciente $profissionais) {}

    public function proximas(Paciente $paciente, string $token): array
    {
        $biz = (int) $paciente->business_id;
        $consultas = Appointment::withoutGlobalScopes() // SUPERADMIN: rota pública; escopo pela empresa e pelo paciente do token.
            ->where('business_id', $biz)
            ->where('patient_id', (int) $paciente->id)
            ->whereNotIn('status', ['cancelado', 'faltou', 'realizado'])
            ->where('ends_at', '>', now())
            ->with('type:id,name')
            ->orderBy('starts_at')
            ->limit(10)
            ->get();
        if ($consultas->isEmpty()) {
            return [];
        }
        $nomes = $this->profissionais->profissionais($biz)->pluck('nome', 'id');

        return $consultas->map(fn (Appointment $a) => [
            'origem' => 'fisioterapia',
            'inicio' => $a->starts_at->toIso8601String(),
            'titulo' => (string) ($a->type?->name ?? 'Fisioterapia'),
            'profissional' => $nomes[$a->professional_id] ?? null,
            'situacao' => (string) $a->status,
            'href' => '/fisio/p/'.$token.'?tela=consultas',
        ])->values()->all();
    }
}
