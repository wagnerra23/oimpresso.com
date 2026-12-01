<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\PacoteLancamento;
use Modules\Fisio\Entities\Questionnaire;

/**
 * Colunas "Questionário · Financeiro · Próxima" da tabela do Painel (US-FISIO-072, protótipo
 * `Main.dc.html`). Só LÊ o que já existe no Fisio e devolve pronto para a tela, que não calcula
 * nada (ADR 0437 §4).
 *
 *  - Questionário: a última resposta do paciente (sigla, escore) e a diferença para a resposta
 *    anterior do MESMO instrumento. A diferença sai sem juízo: o software não diz se melhorou
 *    (CatalogoQuestionarios — interpretar pontuação seria SaMD, ADR 0437 §5).
 *  - Financeiro: o pacote de sessões ativo (usadas/total) e se ele esgotou ou venceu. Dinheiro
 *    não passa por aqui: valor e pagamento são da venda do núcleo e do Financeiro.
 *  - Próxima: a próxima sessão marcada (agendada ou confirmada) a partir de agora.
 *  - Alta próxima: pacote ativo com até `SESSOES_ALTA_PROXIMA` sessões restantes. O Fisio não
 *    tem estado de alta no programa (MedalhasCalculator); o fim do pacote é o sinal que existe.
 *
 * Escopo: todo model usa HasBusinessScope; nenhum business_id vem do request.
 */
final class ColunasDoPainel
{
    /** Restando este número de sessões (ou menos) no pacote ativo, o paciente entra em "Alta próxima". */
    public const SESSOES_ALTA_PROXIMA = 2;

    /**
     * @param  list<int>  $ids
     * @return array<int, array{instrumento: string, escore: string, variacao: float|null, respondido_em: string}|null>
     */
    public function questionarios(array $ids): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        $respostas = Questionnaire::query()
            ->whereIn('patient_id', $ids)
            ->whereNotNull('score')
            ->orderBy('answered_at')
            ->orderBy('id')
            ->get(['id', 'patient_id', 'instrument', 'score', 'answered_at']);

        /** @var array<int, array<string, list<Questionnaire>>> $porPaciente */
        $porPaciente = [];
        $ultimo = [];
        foreach ($respostas as $r) {
            $porPaciente[(int) $r->patient_id][(string) $r->instrument][] = $r;
            $ultimo[(int) $r->patient_id] = $r;
        }
        foreach ($ultimo as $pid => $r) {
            $mesmo = $porPaciente[$pid][(string) $r->instrument];
            $anterior = count($mesmo) > 1 ? $mesmo[count($mesmo) - 2] : null;
            $out[$pid] = [
                'instrumento' => self::sigla((string) $r->instrument),
                'escore' => self::numero((string) $r->score),
                'variacao' => $anterior !== null && is_numeric($r->score) && is_numeric($anterior->score)
                    ? round((float) $r->score - (float) $anterior->score, 1)
                    : null,
                'respondido_em' => $r->answered_at->format('Y-m-d'),
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{usadas: int, total: int, restantes: int, situacao: string, valido_ate: ?string}>
     */
    public function pacotes(array $ids, ?DateTimeInterface $agora = null): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        $hoje = Carbon::instance($agora ?? now())->startOfDay();
        $pacotes = Pacote::query()
            ->whereIn('patient_id', $ids)
            ->where('status', Pacote::STATUS_ATIVO)
            ->orderBy('id')
            ->get(['id', 'patient_id', 'sessions_total', 'valid_until']);
        if ($pacotes->isEmpty()) {
            return $out;
        }

        $lancamentos = PacoteLancamento::query()
            ->whereIn('package_id', $pacotes->pluck('id')->all())
            ->orderBy('id')
            ->get(['package_id', 'kind', 'sessions', 'valid_until']);
        $saldo = [];
        $extensao = [];
        foreach ($lancamentos as $l) {
            $saldo[(int) $l->package_id] = ($saldo[(int) $l->package_id] ?? 0) + (int) $l->sessions;
            if ($l->kind === PacoteLancamento::EXTENSAO && $l->valid_until !== null) {
                $extensao[(int) $l->package_id] = $l->valid_until;
            }
        }

        // O mais recente vence quando o paciente tem dois pacotes ativos.
        foreach ($pacotes as $p) {
            $restantes = max(0, (int) ($saldo[(int) $p->id] ?? 0));
            $total = (int) $p->sessions_total;
            $validade = $extensao[(int) $p->id] ?? $p->valid_until;
            $situacao = match (true) {
                $validade !== null && Carbon::parse($validade)->endOfDay()->lt($hoje) => 'vencido',
                $restantes === 0 => 'esgotado',
                default => 'ativo',
            };
            $out[(int) $p->patient_id] = [
                'usadas' => max(0, $total - $restantes),
                'total' => $total,
                'restantes' => $restantes,
                'situacao' => $situacao,
                'valido_ate' => $validade !== null ? Carbon::parse($validade)->format('Y-m-d') : null,
            ];
        }

        return $out;
    }

    /**
     * Próxima sessão marcada de cada paciente, a partir de agora.
     *
     * @param  list<int>  $ids
     * @return array<int, string> patient_id => início ISO 8601
     */
    public function proximas(array $ids, ?DateTimeInterface $agora = null): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        $sessoes = Appointment::query()
            ->whereIn('patient_id', $ids)
            ->whereIn('status', ['agendado', 'confirmado'])
            ->where('starts_at', '>=', Carbon::instance($agora ?? now()))
            ->orderBy('starts_at')
            ->get(['patient_id', 'starts_at']);
        foreach ($sessoes as $s) {
            $out[(int) $s->patient_id] ??= $s->starts_at->toIso8601String();
        }

        return $out;
    }

    /** "rmdq" → "RMDQ"; "sentar_levantar_30s" → "SENTAR LEVANTAR 30S". */
    public static function sigla(string $codigo): string
    {
        return mb_strtoupper(str_replace('_', ' ', $codigo));
    }

    /** "58.00" → "58"; "3.50" → "3.5". */
    private static function numero(string $escore): string
    {
        return is_numeric($escore) ? rtrim(rtrim(number_format((float) $escore, 2, '.', ''), '0'), '.') : $escore;
    }
}
