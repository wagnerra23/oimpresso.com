<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fibromialgia;

use Illuminate\Validation\ValidationException;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Program;
use Modules\Fisio\Entities\ProgressionDecision;
use Modules\Fisio\Services\DiaLocal;

/**
 * Sugestão de progressão do paciente e registro da decisão do fisioterapeuta (US-FISIO-082).
 *
 * A sugestão é calculada na hora, a partir dos check-ins (`RegraProgressao`), e nunca muda o
 * programa sozinha. O fisio aprova ou recusa; a decisão grava a regra, a evidência recalculada AQUI
 * no servidor (nada vem do corpo), quem decidiu e quando. A mesma evidência não volta a sugerir
 * (`evidence_until`), e depois de um aumento aprovado a estabilidade conta de novo do zero.
 */
class ProgressaoDoPaciente
{
    /** Dias de check-in lidos: os 14 da estabilidade mais folga para a referência. */
    private const DIAS_LIDOS = 21;

    public function __construct(private readonly RegraProgressao $regra) {}

    /**
     * @return array{sugestao: array<string, mixed>|null, decisoes: list<array<string, mixed>>}
     */
    public function daFicha(Patient $paciente): array
    {
        return [
            'sugestao' => $this->sugestao($paciente),
            'decisoes' => ProgressionDecision::query()
                ->where('patient_id', $paciente->id)
                ->with('decisor:id,first_name,last_name')
                ->orderByDesc('decided_at')->orderByDesc('id')
                ->limit(5)->get()
                ->map(fn (ProgressionDecision $d) => [
                    'id' => (int) $d->id,
                    'regra' => $d->rule,
                    'decisao' => $d->decision,
                    'nota' => $d->note,
                    'evidencia_ate' => $d->evidence_until?->toDateString(),
                    'decidido_em' => $d->decided_at?->toIso8601String(),
                    'decidido_por' => trim(($d->decisor?->first_name ?? '').' '.($d->decisor?->last_name ?? '')),
                ])->values()->all(),
        ];
    }

    /** @return array{regra: string, versao: string, texto: string, evidencia: array<string, mixed>}|null */
    public function sugestao(Patient $paciente): ?array
    {
        $hoje = DiaLocal::de(now());
        $dores = Checkin::query()
            ->where('patient_id', $paciente->id)
            ->whereNotNull('pain')
            ->where('date', '>=', DiaLocal::somar($hoje, -(self::DIAS_LIDOS - 1)))
            ->where('date', '<=', $hoje)
            ->orderBy('date')
            ->get(['date', 'pain'])
            ->map(fn (Checkin $c) => ['data' => $c->date->toDateString(), 'dor' => (int) $c->pain])
            ->values()->all();

        $ultimoAumento = ProgressionDecision::query()
            ->where('patient_id', $paciente->id)
            ->where('rule', 'aumentar_duracao')->where('decision', 'aprovada')
            ->max('evidence_until');

        $sugestao = $this->regra->avaliar($dores, $hoje, $ultimoAumento !== null ? substr((string) $ultimoAumento, 0, 10) : null);
        if ($sugestao === null) {
            return null;
        }

        // Já decidido sobre esta mesma evidência (aprovada ou recusada): não pergunta de novo.
        $jaDecidido = ProgressionDecision::query()
            ->where('patient_id', $paciente->id)
            ->where('rule', $sugestao['regra'])
            ->whereDate('evidence_until', '>=', $sugestao['evidencia']['ate'])
            ->exists();

        return $jaDecidido ? null : $sugestao;
    }

    /**
     * Registra a decisão. A regra informada tem de ser a sugestão de AGORA: se a dor mudou entre
     * abrir a ficha e decidir, recusa e pede para olhar de novo.
     */
    public function decidir(Patient $paciente, string $regra, string $decisao, ?string $nota, int $userId): ProgressionDecision
    {
        $sugestao = $this->sugestao($paciente);
        if ($sugestao === null || $sugestao['regra'] !== $regra) {
            throw ValidationException::withMessages(['regra' => 'A sugestão mudou com os check-ins mais recentes. Abra a ficha de novo antes de decidir.']);
        }

        $programa = Program::query()
            ->where('patient_id', $paciente->id)
            ->where('status', Program::STATUS_ATIVO)
            ->value('id');

        return ProgressionDecision::query()->create([
            'business_id' => (int) $paciente->business_id,
            'patient_id' => (int) $paciente->id,
            'program_id' => $programa !== null ? (int) $programa : null,
            'rule' => $regra,
            'decision' => $decisao,
            'evidence' => $sugestao['evidencia'] + ['versao' => $sugestao['versao'], 'texto' => $sugestao['texto']],
            'evidence_until' => $sugestao['evidencia']['ate'],
            'note' => $nota !== null && trim($nota) !== '' ? mb_substr(trim($nota), 0, 500) : null,
            'decided_by' => $userId,
            'decided_at' => now(),
        ]);
    }
}