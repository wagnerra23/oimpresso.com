<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Portal;

use App\Utils\ModuleUtil;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\ProgramItem;
use Modules\Fisio\Services\CheckinDoPortal;
use Modules\NucleoPaciente\Contracts\FonteDeSaudeDoApp;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;

/**
 * O Fisio entrega às telas de saúde do app do paciente (US-ASSOC-040 e 043 · ADR 0488 D2) o que é dele:
 * o programa prescrito com a versão de crise, os dias do check-in e os links do "Meu histórico".
 *
 * Só para quem tem ficha viva no Fisio, na mesma empresa (a ficha tem o mesmo id do paciente do núcleo —
 * ADR 0466 item 3). Não interpreta nada (ADR 0450 · ADR 0487 item 5): devolve o que o fisioterapeuta
 * prescreveu e o que a pessoa registrou. Os itens são os mesmos campos que o portal mostra
 * (PortalController::itensDeHoje): nome, passos, dose e cuidados — nada de queixa nem marcador de condição.
 */
class SaudeDaFisioterapia implements FonteDeSaudeDoApp
{
    public const ORIGEM = 'fisioterapia';

    public function __construct(private readonly CheckinDoPortal $checkins) {}

    public function exercicios(Paciente $paciente): ?array
    {
        $ficha = $this->ficha($paciente);
        $programa = $ficha === null ? null : $this->checkins->programaAtivo($ficha);
        if ($ficha === null || $programa === null) {
            return null;
        }

        $itens = ProgramItem::withoutGlobalScopes() // SUPERADMIN: rota pública sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $programa->business_id)
            ->where('program_id', $programa->id)
            ->with(['exercise' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'name', 'steps', 'safety_notes'])]) // SUPERADMIN: exercício do item já filtrado pelo business acima.
            ->orderBy('position')
            ->get()
            ->map(fn (ProgramItem $i) => [
                'id' => (int) $i->id,
                'nome' => $i->exercise?->name,
                'passos' => array_values(array_map('strval', (array) ($i->exercise?->steps ?? []))),
                'cuidados' => array_values(array_map('strval', (array) ($i->exercise?->safety_notes ?? []))),
                'series' => $i->sets !== null ? (int) $i->sets : null,
                'repeticoes' => $i->reps !== null ? (int) $i->reps : null,
                'segurar_s' => $i->hold_s !== null ? (int) $i->hold_s : null,
                'vezes_ao_dia' => max(1, (int) $i->times_per_day),
                'observacao' => $i->notes,
            ])
            ->all();

        $hoje = $this->checkins->checkinDeHoje($ficha);
        $limiar = $programa->limiarDeDor();

        return [
            'origem' => self::ORIGEM,
            'itens' => $itens,
            'leve' => $this->checkins->versaoDeCrise($programa),
            'dia_ruim' => $hoje !== null && ((bool) $hoje->crisis || ($hoje->pain !== null && (int) $hoje->pain >= $limiar)),
            'instrucao_pare' => $programa->stop_instruction,
        ];
    }

    public function diario(Paciente $paciente, Carbon $de, Carbon $ate): array
    {
        $ficha = $this->ficha($paciente);
        if ($ficha === null) {
            return [];
        }

        return Checkin::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business e pelo paciente.
            ->where('business_id', (int) $ficha->business_id)
            ->where('patient_id', (int) $ficha->id)
            ->whereBetween('date', [$de->toDateString(), $ate->toDateString()])
            ->orderBy('date')
            ->get(['date', 'pain', 'crisis'])
            ->map(fn (Checkin $c) => [
                'data' => $c->date->toDateString(),
                'dor' => $c->pain !== null ? (int) $c->pain : null,
                'crise' => (bool) $c->crisis,
                // O check-in do Fisio não pergunta se a pessoa precisou de ajuda.
                'ajuda' => null,
            ])
            ->all();
    }

    public function historico(Paciente $paciente, string $token): ?array
    {
        if ($this->ficha($paciente) === null
            || ! app(ModuleUtil::class)->hasThePermissionInSubscription((int) $paciente->business_id, Nucleo::PACOTE, 'superadmin_package')) {
            return null;
        }

        // As rotas do portal do Fisio usam o MESMO token e a mesma sessão do app (ADR 0485 D4).
        return [
            'origem' => self::ORIGEM,
            'pdf' => route('fisio.portal.historico.pdf', ['token' => $token]),
            'fhir' => route('fisio.portal.historico.json', ['token' => $token]),
            'envio' => route('fisio.portal.envio.show', ['token' => $token]),
        ];
    }

    private function ficha(Paciente $paciente): ?Patient
    {
        return Patient::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pela empresa do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->whereKey((int) $paciente->id)
            ->whereNull('blocked_at')
            ->first();
    }
}
