<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Regras;

/**
 * Vendas · revisar o faturamento do mês quando ele está abaixo do esperado.
 *
 * Realizado = vendas finalizadas e não canceladas do início do período até ONTEM (o ciclo roda
 * de madrugada; o dia corrente ainda não aconteceu). Duas réguas:
 *  - **com meta**: meta da Jana em R$ da empresa (`jana_metas` cujo slug/nome fala de
 *    faturamento ou vendas, ou o slug de `vendas_meta_slug`) com período vigente em
 *    `jana_meta_periodos`. Esperado até ontem = alvo × dias decorridos ÷ dias do período (linha
 *    reta, a mesma do `ApuracaoService::projecao`); farol pela régua da Jana (`Regras::farol`).
 *    Propõe com farol amarelo ou vermelho. O realizado vem das vendas, não da última apuração
 *    (que só roda quando alguém cria a meta — ADR 0496, contexto).
 *  - **sem meta**: média dos mesmos dias do mês nos 3 meses anteriores. Propõe quando o mês
 *    está mais de 15% abaixo dessa média.
 * Uma candidata por empresa (chave `empresa`); R$ em jogo = quanto falta para o esperado.
 * Rendeu = o período fechou com ao menos 95% do alvo. Só dá para medir depois do fim do
 * período: até lá `medir` devolve null e o ciclo tenta de novo no dia seguinte.
 *
 * Tier 0 (ADR 0093/0141): `business_id` do ciclo em TODA consulta; os períodos da meta só são
 * lidos para metas desta empresa.
 */
final class VendasAbaixoDaMetaFonte implements FonteDeTarefas
{
    public const ACAO = 'revisar_vendas_mes';

    /** Abaixo disto (sem meta) o mês é sinal: 15% sob a média dos 3 meses anteriores. */
    private const DESVIO_SEM_META = -0.15;

    /** Rendeu = fechou com ao menos 95% do alvo do período. */
    private const SUCESSO_PERCENT = 0.95;

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    /**
     * Medido no fim do período (mês da meta ou mês corrente). A janela é 1 dia porque o fim varia
     * por tarefa: `medir` devolve null até o período fechar, e o ciclo tenta de novo a cada dia.
     */
    public function janelaDias(): int
    {
        return 1;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! Schema::hasTable('transactions')) {
            return [];
        }
        $hoje = $ctx->hoje->startOfDay();
        $r = $this->comMeta($ctx, $hoje) ?? $this->semMeta($ctx->businessId, $hoje);
        if ($r === null) {
            return [];
        }

        $ctx->registrarSinal('vendas', 'vendas_mes', 'empresa', $r['realizado'], [
            'regua'     => $r['regua'],
            'esperado'  => $r['esperado'],
            'desvio'    => $r['desvio'],
            'farol'     => $r['farol'],
            'meta_id'   => $r['meta_id'],
        ]);

        $propor = $r['regua'] === 'meta'
            ? in_array($r['farol'], ['amarelo', 'vermelho'], true)
            : $r['desvio'] < self::DESVIO_SEM_META;
        $falta = round(max(0.0, $r['esperado'] - $r['realizado']), 2);
        if (! $propor || $falta <= 0) {
            return [];
        }

        $pct = number_format(abs($r['desvio']) * 100, 1, ',', '.');
        $titulo = $r['regua'] === 'meta'
            ? sprintf('Vendas abaixo da meta: R$ %s de R$ %s esperados até ontem (−%s%%)', number_format($r['realizado'], 2, ',', '.'), number_format($r['esperado'], 2, ',', '.'), $pct)
            : sprintf('Vendas do mês abaixo da média: R$ %s contra R$ %s nos mesmos dias dos últimos 3 meses (−%s%%)', number_format($r['realizado'], 2, ',', '.'), number_format($r['esperado'], 2, ',', '.'), $pct);

        $c = new Candidata(
            objetivo: 'vendas',
            acaoTipo: self::ACAO,
            acaoChave: self::ACAO.':'.$r['regua'].':'.$r['farol'],
            chave: 'empresa',
            titulo: $titulo,
            rsEmJogo: $falta,
            urgencia: $r['farol'] === 'vermelho' ? 1.5 : 1.0,
            minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 10),
            risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
            explicacao: $r + ['falta' => $falta, 'sucesso_se' => 'fechar o período com ao menos 95% de R$ '.number_format($r['alvo_periodo'], 2, ',', '.')],
        );
        $c->assunto = 'empresa:vendas';

        return [$c];
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $e = (array) $tarefa->explicacao;
        $alvo = round((float) ($e['alvo_periodo'] ?? 0), 2);
        if ($alvo <= 0 || empty($e['periodo_ini']) || empty($e['periodo_fim']) || ! Schema::hasTable('transactions')) {
            return null;
        }
        $ini = CarbonImmutable::parse((string) $e['periodo_ini'])->startOfDay();
        $fim = CarbonImmutable::parse((string) $e['periodo_fim'])->startOfDay();
        if ($hoje->startOfDay()->lte($fim)) {
            return null; // período ainda aberto
        }

        $final = $this->somaVendas($businessId, $ini, $fim->addDay());
        $falta = (float) $tarefa->rs_em_jogo;
        $recuperado = round(min($falta, max(0.0, $falta - max(0.0, $alvo - $final))), 2);

        return [
            'sucesso'       => $final >= self::SUCESSO_PERCENT * $alvo,
            'rs_recuperado' => $recuperado,
            'dados'         => ['alvo_periodo' => $alvo, 'realizado_final' => $final, 'percentual' => round($final / $alvo, 4), 'realizado_na_proposta' => (float) ($e['realizado'] ?? 0)],
        ];
    }

    /**
     * Régua com meta: meta R$ de faturamento/vendas da empresa com período vigente.
     *
     * @return array<string, mixed>|null
     */
    private function comMeta(ContextoDoCiclo $ctx, CarbonImmutable $hoje): ?array
    {
        if (! Schema::hasTable('jana_metas') || ! Schema::hasTable('jana_meta_periodos')) {
            return null;
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $q = DB::table('jana_metas')
            ->where('business_id', $ctx->businessId)
            ->where('unidade', 'R$');
        if (Schema::hasColumn('jana_metas', 'ativo')) {
            $q->where('ativo', 1);
        }
        if (Schema::hasColumn('jana_metas', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $slug = $ctx->cfg('vendas_meta_slug');
        if (is_string($slug) && $slug !== '') {
            $q->where('slug', $slug);
        } else {
            $q->where(function ($w): void {
                foreach (['fatur', 'venda'] as $termo) {
                    $w->orWhereRaw('LOWER(slug) LIKE ?', ['%'.$termo.'%'])
                        ->orWhereRaw('LOWER(nome) LIKE ?', ['%'.$termo.'%']);
                }
            });
        }
        $metas = $q->orderBy('id')->get(['id', 'slug', 'nome']);
        if ($metas->isEmpty()) {
            return null;
        }

        // Períodos não têm business_id: só os das metas desta empresa (ids acima).
        $periodos = DB::table('jana_meta_periodos')
            ->whereIn('meta_id', $metas->pluck('id')->all())
            ->whereDate('data_ini', '<=', $hoje->toDateString())
            ->whereDate('data_fim', '>=', $hoje->toDateString())
            ->where('valor_alvo', '>', 0)
            ->orderBy('meta_id')
            ->orderByDesc('data_ini')
            ->orderBy('id')
            ->get(['id', 'meta_id', 'tipo_periodo', 'data_ini', 'data_fim', 'valor_alvo']);
        if ($periodos->isEmpty()) {
            return null;
        }
        $p = $periodos->firstWhere('tipo_periodo', 'mes') ?? $periodos->first();
        $meta = $metas->firstWhere('id', $p->meta_id);

        $ini = CarbonImmutable::parse((string) $p->data_ini)->startOfDay();
        $fim = CarbonImmutable::parse((string) $p->data_fim)->startOfDay();
        $diasPeriodo = (int) $ini->diffInDays($fim) + 1;
        $decorridos = (int) $ini->diffInDays($hoje); // dias completos, até ontem
        if ($decorridos <= 0 || $diasPeriodo <= 0) {
            return null; // primeiro dia do período: ainda não há base
        }
        $progresso = min(1.0, $decorridos / $diasPeriodo);
        $alvo = round((float) $p->valor_alvo, 2);
        $esperado = round($alvo * $progresso, 2);
        if ($esperado <= 0) {
            return null;
        }
        $realizado = $this->somaVendas($ctx->businessId, $ini, $hoje);

        return [
            'regua'        => 'meta',
            'meta_id'      => (int) $meta->id,
            'meta'         => (string) $meta->nome,
            'periodo_id'   => (int) $p->id,
            'periodo_ini'  => $ini->toDateString(),
            'periodo_fim'  => $fim->toDateString(),
            'alvo_periodo' => $alvo,
            'dias_periodo' => $diasPeriodo,
            'dias_decorridos' => $decorridos,
            'progresso'    => round($progresso, 4),
            'esperado'     => $esperado,
            'realizado'    => $realizado,
            'desvio'       => round(($realizado - $esperado) / $esperado, 4),
            'farol'        => Regras::farol($realizado, $esperado),
            'base_meses'   => null,
        ];
    }

    /**
     * Régua sem meta: mesmos dias do mês nos 3 meses anteriores.
     *
     * @return array<string, mixed>|null
     */
    private function semMeta(int $businessId, CarbonImmutable $hoje): ?array
    {
        $dias = $hoje->day - 1; // dias completos do mês, até ontem
        if ($dias <= 0) {
            return null;
        }
        $inicioMes = $hoje->startOfMonth();
        $realizado = $this->somaVendas($businessId, $inicioMes, $hoje);

        $base = [];
        foreach ([1, 2, 3] as $m) {
            $ini = $inicioMes->subMonthsNoOverflow($m);
            $dd = min($dias, $ini->daysInMonth);
            $base[$ini->format('Y-m')] = [
                'mesmos_dias' => $this->somaVendas($businessId, $ini, $ini->addDays($dd)),
                'mes_inteiro' => $this->somaVendas($businessId, $ini, $ini->addMonthNoOverflow()),
            ];
        }
        ksort($base);
        $esperado = round(array_sum(array_column($base, 'mesmos_dias')) / 3, 2);
        $alvoMes = round(array_sum(array_column($base, 'mes_inteiro')) / 3, 2);
        if ($esperado <= 0 || $alvoMes <= 0) {
            return null; // sem histórico: não há base para dizer que está abaixo
        }

        return [
            'regua'        => 'media_3_meses',
            'meta_id'      => null,
            'meta'         => null,
            'periodo_id'   => null,
            'periodo_ini'  => $inicioMes->toDateString(),
            'periodo_fim'  => $hoje->endOfMonth()->toDateString(),
            'alvo_periodo' => $alvoMes,
            'dias_periodo' => $hoje->daysInMonth,
            'dias_decorridos' => $dias,
            'progresso'    => round($dias / $hoje->daysInMonth, 4),
            'esperado'     => $esperado,
            'realizado'    => $realizado,
            'desvio'       => round(($realizado - $esperado) / $esperado, 4),
            'farol'        => Regras::farol($realizado, $esperado),
            'base_meses'   => $base,
        ];
    }

    /** Soma das vendas finalizadas e não canceladas em [de, ate). */
    private function somaVendas(int $businessId, CarbonImmutable $de, CarbonImmutable $ate): float
    {
        return round((float) $this->vendasFinais($businessId)
            ->where('transaction_date', '>=', $de->startOfDay()->toDateTimeString())
            ->where('transaction_date', '<', $ate->startOfDay()->toDateTimeString())
            ->sum('final_total'), 2);
    }

    private function vendasFinais(int $businessId): Builder
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'final');
        if (Schema::hasColumn('transactions', 'cancelled_at')) {
            $q->whereNull('cancelled_at');
        }

        return $q;
    }
}
