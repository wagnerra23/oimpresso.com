<?php

declare(strict_types=1);

namespace Modules\Ponto\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Jobs\ReapurarDiaJob;

/**
 * Quando a apuração roda sozinha (auditoria Ponto 2026-12-22, eixo 4, P1-A).
 *
 * Antes, `ApuracaoService::apurar` só rodava na aprovação de intercorrência. Um dia sem
 * intercorrência aprovada ficava sem linha em `ponto_apuracao_dia`, e Espelho, AEJ
 * (Portaria 671), exportação para a folha, Conformidade e os sinais do Motor saíam
 * incompletos. Este serviço é o único lugar que decide se um dia pode ser (re)apurado
 * sem mão humana:
 *
 *   - Desligado por padrão (`pontowr2.apuracao.automatica`, env PONTO_APURACAO_AUTOMATICA).
 *     Mexe em horas e banco de horas (regra de valor do proibicoes.md): ligar em produção
 *     é decisão [W], com o dry-run do `ponto:apurar-dia --dry-run` na mão.
 *   - Nunca reabre o que já foi decidido: competência fechada (ADR 0413) e dia AJUSTADO,
 *     CONSOLIDADO ou FECHADO ficam como estão.
 *   - Tier 0 (ADR 0093): tudo recebe `$businessId` explícito e filtra por ele; o Job
 *     recebe o business no construtor (nunca `session()`).
 *
 * A apuração em si é idempotente: `apurar()` zera os campos calculáveis e recalcula a
 * mesma linha (firstOrNew), sem gravar movimento no ledger do banco de horas.
 */
class ApuracaoAutomaticaService
{
    /** Estados que já passaram por decisão humana: a máquina não sobrescreve. */
    public const ESTADOS_INTOCAVEIS = [
        ApuracaoDia::ESTADO_AJUSTADO,
        ApuracaoDia::ESTADO_CONSOLIDADO,
        ApuracaoDia::ESTADO_FECHADO,
    ];

    public function ligada(): bool
    {
        return (bool) config('pontowr2.apuracao.automatica', false);
    }

    /** Empresas com colaborador que controla ponto (ou só a pedida). */
    public function empresas(?int $businessId = null): Collection
    {
        return DB::table('ponto_colaborador_config')
            ->where('controla_ponto', true)
            ->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))
            ->distinct()
            ->orderBy('business_id')
            ->pluck('business_id')
            ->map(fn ($id) => (int) $id);
    }

    /** Colaboradores do business que deviam ter apuração na data (admitido e não desligado). */
    public function colaboradoresDoDia(int $businessId, string $data): Collection
    {
        // SUPERADMIN: roda em cron/job, sem sessão — o where explícito é a defesa Tier 0.
        return Colaborador::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('controla_ponto', true)
            ->where(fn ($q) => $q->whereNull('admissao')->orWhereDate('admissao', '<=', $data))
            ->where(fn ($q) => $q->whereNull('desligamento')->orWhereDate('desligamento', '>=', $data))
            ->orderBy('id')
            ->get();
    }

    /**
     * Motivo para NÃO apurar o dia, ou null se pode.
     */
    public function bloqueio(int $businessId, int $colaboradorId, string $data): ?string
    {
        $mes = Carbon::parse($data)->startOfMonth()->toDateString();
        $fechada = DB::table('ponto_competencias')
            ->where('business_id', $businessId)
            ->whereDate('competencia', $mes)
            ->exists();
        if ($fechada) {
            return 'competencia_fechada';
        }

        $estado = DB::table('ponto_apuracao_dia')
            ->where('business_id', $businessId)
            ->where('colaborador_config_id', $colaboradorId)
            ->whereDate('data', $data)
            ->value('estado');

        return in_array($estado, self::ESTADOS_INTOCAVEIS, true) ? 'dia_' . strtolower((string) $estado) : null;
    }

    /**
     * Agenda a reapuração de UM dia, se a automática estiver ligada e o dia não estiver
     * bloqueado. Despacha depois do commit: com a fila `sync` roda no mesmo request, já
     * vendo a marcação gravada. Nunca lança: falhar aqui não pode desfazer a marcação.
     */
    public function agendarDia(int $businessId, int $colaboradorId, string $data): bool
    {
        if (! $this->ligada()) {
            return false;
        }

        try {
            if ($this->bloqueio($businessId, $colaboradorId, $data) !== null) {
                return false;
            }
            ReapurarDiaJob::dispatch($businessId, $colaboradorId, $data)->afterCommit();

            return true;
        } catch (\Throwable $e) {
            Log::error('ponto.apuracao.automatica.agendar_falhou', [
                'business_id' => $businessId,
                'colaborador_id' => $colaboradorId,
                'data' => $data,
                'erro' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Depois de uma marcação gravada: reapura o dia dela. Na anulação o dia afetado é o
     * da marcação ANULADA (a anulação nasce com `momento = now()`).
     */
    public function depoisDaMarcacao(Marcacao $m): void
    {
        if (! $this->ligada() || $m->origem === Marcacao::ORIGEM_AFD) {
            return; // AFD: a importação reapura em lote no fim (depoisDaImportacao)
        }

        try {
            $momento = $m->momento;
            if ($m->origem === Marcacao::ORIGEM_ANULACAO && $m->marcacao_anulada_id) {
                $momento = DB::table('ponto_marcacoes')
                    ->where('business_id', (int) $m->business_id)
                    ->where('id', $m->marcacao_anulada_id)
                    ->value('momento') ?? $momento;
            }
            if ($momento === null) {
                return;
            }

            $this->agendarDia((int) $m->business_id, (int) $m->colaborador_config_id, Carbon::parse($momento)->toDateString());
        } catch (\Throwable $e) {
            Log::error('ponto.apuracao.automatica.marcacao_falhou', [
                'business_id' => (int) $m->business_id,
                'marcacao_id' => (string) $m->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Depois de uma importação AFD: reapura cada (colaborador, dia) que ela trouxe, uma vez.
     *
     * @return int dias agendados
     */
    public function depoisDaImportacao(int $businessId, int $importacaoId): int
    {
        if (! $this->ligada()) {
            return 0;
        }

        $dias = DB::table('ponto_marcacoes')
            ->where('business_id', $businessId)
            ->where('dispositivo_id', 'afd:' . $importacaoId)
            ->selectRaw('colaborador_config_id, DATE(momento) as dia')
            ->distinct()
            ->get();

        $n = 0;
        foreach ($dias as $d) {
            $n += $this->agendarDia($businessId, (int) $d->colaborador_config_id, (string) $d->dia) ? 1 : 0;
        }

        return $n;
    }
}
