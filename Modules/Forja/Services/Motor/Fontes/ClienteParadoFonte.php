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

/**
 * Vendas · reativar cliente que comprava e parou.
 *
 * Sinal: cliente com venda finalizada (`transactions` tipo `sell`, status `final`, não cancelada)
 * cuja última compra foi há mais de 180 dias. R$ em jogo = ticket médio do cliente nos 12 meses
 * que antecederam a última compra (× 1 — uma compra de volta). Só os 20 maiores por empresa.
 * Mesma ideia da reativação do brief da Jana (`BriefDiarioService::oportunidadesUpsell`): o
 * cliente balcão (`contacts.is_default = 1`) fica de fora, senão o anônimo domina o ranking.
 * Quem está sendo cobrado cai pela regra de conflito (`cobrar_cliente` no mesmo assunto).
 * Rendeu = nova venda finalizada para o cliente em até 30 dias.
 *
 * Tier 0 (ADR 0093/0141): `business_id` do ciclo em TODA consulta, inclusive em `contacts`.
 */
final class ClienteParadoFonte implements FonteDeTarefas
{
    public const ACAO = 'reativar_cliente';

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 30;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! Schema::hasTable('transactions') || ! Schema::hasTable('contacts')) {
            return [];
        }
        $biz = $ctx->businessId;
        $diasParado = max(1, (int) $ctx->cfg('reativar_dias_sem_compra', 180));
        $topN = max(1, (int) $ctx->cfg('reativar_top_n', 20));
        $corte = $ctx->hoje->startOfDay()->subDays($diasParado);

        // 1. Última compra por cliente (só clientes cadastrados, sem o balcão).
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $balcao = $this->clientesBalcao($biz);
        $ultimas = $this->vendasFinais($biz)
            ->whereNotNull('contact_id')
            ->groupBy('contact_id')
            ->selectRaw('contact_id, MAX(transaction_date) as ultima')
            ->havingRaw('MAX(transaction_date) < ?', [$corte->toDateTimeString()])
            ->orderBy('contact_id')
            ->get();

        $parados = [];
        foreach ($ultimas as $u) {
            $id = (int) $u->contact_id;
            if (isset($balcao[$id])) {
                continue; // cliente balcão: não é reativável
            }
            $parados[$id] = CarbonImmutable::parse((string) $u->ultima);
        }
        if ($parados === []) {
            return [];
        }

        // 2. Ticket médio nos 12 meses antes da última compra (inclusive), em lotes.
        $tickets = [];
        foreach (array_chunk(array_keys($parados), 500) as $lote) {
            $vendas = $this->vendasFinais($biz)
                ->whereIn('contact_id', $lote)
                ->orderBy('contact_id')
                ->orderBy('id')
                ->get(['id', 'contact_id', 'final_total', 'transaction_date']);
            foreach ($vendas as $v) {
                $cid = (int) $v->contact_id;
                $data = CarbonImmutable::parse((string) $v->transaction_date);
                if ($data->lt($parados[$cid]->subMonths(12))) {
                    continue;
                }
                $t = $tickets[$cid] ?? ['soma' => 0.0, 'n' => 0, 'vendas' => [], 'ultima_venda_id' => 0];
                $t['soma'] += (float) $v->final_total;
                $t['n']++;
                $t['vendas'][(int) $v->id] = round((float) $v->final_total, 2);
                if ($data->equalTo($parados[$cid])) {
                    $t['ultima_venda_id'] = max($t['ultima_venda_id'], (int) $v->id);
                }
                $tickets[$cid] = $t;
            }
        }

        $ranking = [];
        foreach ($tickets as $cid => $t) {
            $ticket = round($t['soma'] / $t['n'], 2);
            if ($ticket > 0) {
                $ranking[] = ['cid' => $cid, 'ticket' => $ticket] + $t;
            }
        }
        usort($ranking, static fn (array $a, array $b): int => [$b['ticket'], $a['cid']] <=> [$a['ticket'], $b['cid']]);
        $ranking = array_slice($ranking, 0, $topN);
        if ($ranking === []) {
            return [];
        }

        $nomes = DB::table('contacts')
            ->where('business_id', $biz)
            ->whereIn('id', array_column($ranking, 'cid'))
            ->pluck('name', 'id')
            ->all();

        $saida = [];
        foreach ($ranking as $r) {
            $cid = (int) $r['cid'];
            $ultima = $parados[$cid];
            $dias = (int) $ultima->startOfDay()->diffInDays($ctx->hoje->startOfDay());
            $nome = (string) ($nomes[$cid] ?? 'Cliente #'.$cid);
            $vendas = $r['vendas'];
            krsort($vendas); // as mais recentes primeiro (id maior)
            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($dias <= 365 ? '180-365' : '365+'),
                chave: 'cliente:'.$cid,
                titulo: sprintf('Reativar %s: sem comprar há %d dias, ticket médio R$ %s', $nome, $dias, number_format($r['ticket'], 2, ',', '.')),
                rsEmJogo: $r['ticket'],
                urgencia: $dias <= 365 ? 1.2 : 0.8, // quanto mais tempo parado, menor a chance de voltar
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 5),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.15),
                explicacao: [
                    'cliente'            => $nome,
                    'cliente_id'         => $cid,
                    'ultima_compra'      => $ultima->toDateString(),
                    'ultima_venda_id'    => $r['ultima_venda_id'] ?: null,
                    'dias_sem_comprar'   => $dias,
                    'dias_minimo'        => $diasParado,
                    'ticket_medio'       => $r['ticket'],
                    'vendas_na_base'     => $r['n'],
                    'total_na_base'      => round($r['soma'], 2),
                    'base_ticket'        => '12 meses antes da última compra: '.$ultima->subMonths(12)->toDateString().' a '.$ultima->toDateString(),
                    'vendas'             => array_slice($vendas, 0, 20, true),
                    'posicao_no_ranking' => count($saida) + 1,
                    'top_n'              => $topN,
                ],
            );
            $c->assunto = 'cliente:'.$cid;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $cid = (int) ($tarefa->explicacao['cliente_id'] ?? 0);
        if ($cid <= 0 || ! Schema::hasTable('transactions')) {
            return null;
        }
        $inicio = CarbonImmutable::parse((string) $tarefa->ciclo_data)->startOfDay();
        $fim = $inicio->addDays($this->janelaDias() + 1);

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $novas = $this->vendasFinais($businessId)
            ->where('contact_id', $cid)
            ->where('transaction_date', '>=', $inicio->toDateTimeString())
            ->where('transaction_date', '<', $fim->toDateTimeString())
            ->orderBy('id')
            ->get(['id', 'final_total']);
        $soma = round((float) $novas->sum(fn ($v) => (float) $v->final_total), 2);

        return [
            'sucesso'       => $novas->isNotEmpty(),
            'rs_recuperado' => $soma,
            'dados'         => ['vendas_novas' => $novas->pluck('id')->map(fn ($id) => (int) $id)->all(), 'ticket_na_proposta' => (float) $tarefa->rs_em_jogo],
        ];
    }

    /** Vendas finalizadas e não canceladas da empresa. */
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

    /** @return array<int, true> clientes balcão (walk-in) da empresa */
    private function clientesBalcao(int $businessId): array
    {
        if (! Schema::hasColumn('contacts', 'is_default')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        return array_fill_keys(
            DB::table('contacts')->where('business_id', $businessId)->where('is_default', 1)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            true,
        );
    }
}
