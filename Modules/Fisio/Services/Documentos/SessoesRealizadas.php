<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\Patient;

/**
 * Sessões em que o paciente esteve na clínica, para a declaração de comparecimento (US-FISIO-085).
 *
 * Conta o atendimento da agenda com status `chegou`, `em_atendimento` ou `realizado` — o paciente
 * estava lá. `faltou`, `cancelado` e o que ainda não aconteceu ficam de fora. Entrada = hora do
 * "Cheguei"/recepção (`arrived_at`) ou, sem ela, o horário marcado; saída = fim do horário marcado.
 *
 * Datas como gravadas pela agenda, sem conversão (mesma regra do ProntuarioExportacao). Só lê
 * data, hora e o tipo de atendimento — nada clínico, porque a recepção também usa (UC-FDC-03).
 * Escopo por empresa: filtro explícito por `business_id` do paciente (ADR 0093).
 */
class SessoesRealizadas
{
    public const STATUS = ['chegou', 'em_atendimento', 'realizado'];

    public const MAX_PERIODO_DIAS = 366;

    /** @return list<array{id: int, data: string, dia: string, entrada: string, saida: string}> */
    public function doPaciente(Patient $paciente, ?CarbonInterface $de = null, ?CarbonInterface $ate = null, int $limite = 200): array
    {
        $q = Appointment::query()->withoutGlobalScopes() // SUPERADMIN: a recepção não tem a sessão clínica; filtra pela empresa do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->whereIn('status', self::STATUS)
            ->where('starts_at', '<=', now());
        if ($de !== null) {
            $q->where('starts_at', '>=', Carbon::parse($de)->startOfDay());
        }
        if ($ate !== null) {
            $q->where('starts_at', '<=', Carbon::parse($ate)->endOfDay());
        }

        return $q->orderByDesc('starts_at')->limit($limite)->get()
            ->map(fn (Appointment $a) => $this->linha($a))
            ->values()->all();
    }

    /** @return array{id: int, data: string, dia: string, entrada: string, saida: string}|null */
    public function uma(Patient $paciente, int $atendimentoId): ?array
    {
        $a = Appointment::query()->withoutGlobalScopes() // SUPERADMIN: idem acima — empresa e paciente explícitos.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->whereIn('status', self::STATUS)
            ->where('starts_at', '<=', now())
            ->find($atendimentoId);

        return $a instanceof Appointment ? $this->linha($a) : null;
    }

    /** Quantas sessões realizadas o paciente tem (para o `{sessoes}` dos documentos clínicos). */
    public function contar(Patient $paciente): int
    {
        return Appointment::query()->withoutGlobalScopes() // SUPERADMIN: idem acima.
            ->where('business_id', (int) $paciente->business_id)
            ->where('patient_id', (int) $paciente->id)
            ->whereIn('status', self::STATUS)
            ->where('starts_at', '<=', now())
            ->count();
    }

    /** @return array{id: int, data: string, dia: string, entrada: string, saida: string} */
    private function linha(Appointment $a): array
    {
        $entrada = $a->arrived_at ?? $a->starts_at;

        return [
            'id' => (int) $a->id,
            'data' => $a->starts_at->format('Y-m-d'),
            'dia' => $a->starts_at->format('d/m/Y'),
            'entrada' => $entrada->format('H:i'),
            'saida' => $a->ends_at->format('H:i'),
        ];
    }
}
