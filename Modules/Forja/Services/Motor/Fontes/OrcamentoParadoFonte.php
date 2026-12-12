<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Vendas · lembrar o dono de um orçamento enviado que está sem resposta há 3 dias ou mais.
 *
 * Duas origens, as mesmas das telas do produto:
 *  - **orçamento da venda** (Vendas › Orçamentos): `transactions` tipo `sell` em `draft` +
 *    `sub_status = quotation`, na etapa `quote_sent` (ou cotação legada sem etapa). Enviado em =
 *    última passagem por `quote_sent` em `sale_stage_history`, senão `created_at` — a mesma
 *    regra do `QuoteFollowUpJob`. Chave/assunto `orcamento_venda:<transaction_id>` — outra tabela,
 *    outra sequência de ids.
 *  - **orçamento da gráfica** (Comunicação Visual): `comvis_orcamentos` em `enviado`, ainda sem
 *    OS e dentro da validade. Parado desde `updated_at` (gerar o link e editar mexem nele).
 *    Chave/assunto `orcamento:<id>` — o mesmo de `revisar_margem_orcamento` (MargemOrcamentoFonte),
 *    para a regra de conflito derrubar o lembrete de orçamento com margem a revisar.
 * R$ em jogo = total do orçamento. Rendeu = virou venda/OS (ou foi aprovado) em 14 dias.
 *
 * Tier 0 (ADR 0093/0141): `business_id` do ciclo em TODA consulta, inclusive em `contacts`,
 * histórico de etapas, acessos ao link e OS.
 */
final class OrcamentoParadoFonte implements FonteDeTarefas
{
    public const ACAO = 'lembrar_orcamento';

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
        return 14;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $diasMin = max(1, (int) $ctx->cfg('orcamento_dias_parado', 3));
        $orcamentos = array_merge(
            $this->daVenda($ctx->businessId, $ctx->hoje, $diasMin),
            $this->daGrafica($ctx->businessId, $ctx->hoje, $diasMin),
        );
        if ($orcamentos === []) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_column($orcamentos, 'contato_id'))));
        $nomes = $this->nomes($ctx->businessId, $ids);

        $saida = [];
        foreach ($orcamentos as $o) {
            $cliente = $o['contato_id'] !== null && isset($nomes[$o['contato_id']]) ? $nomes[$o['contato_id']] : 'cliente sem cadastro';
            $faixa = match (true) {
                $o['dias_parado'] <= 7  => '3-7',
                $o['dias_parado'] <= 14 => '8-14',
                default                 => '15+',
            };
            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.$faixa,
                chave: $o['chave'],
                titulo: sprintf('Retomar orçamento %s de %s: R$ %s parado há %d dias', $o['numero'], $cliente, number_format($o['total'], 2, ',', '.'), $o['dias_parado']),
                rsEmJogo: $o['total'],
                urgencia: match (true) {
                    $o['expira_em_dias'] !== null && $o['expira_em_dias'] <= 2 => 2.0,
                    $o['dias_parado'] <= 7  => 1.5,
                    $o['dias_parado'] <= 14 => 1.2,
                    default                 => 0.8, // orçamento frio: a pressa ajuda pouco
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 3),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.1),
                prazoCurto: $o['expira_em_dias'] !== null && $o['expira_em_dias'] <= 1,
                explicacao: [
                    'origem'         => $o['origem'],
                    'orcamento_id'   => $o['id'],
                    'numero'         => $o['numero'],
                    'cliente'        => $cliente,
                    'cliente_id'     => $o['contato_id'],
                    'total'          => $o['total'],
                    'parado_desde'   => $o['desde'],
                    'dias_parado'    => $o['dias_parado'],
                    'dias_minimo'    => $diasMin,
                    'validade'       => $o['validade'],
                    'expira_em_dias' => $o['expira_em_dias'],
                    'aberturas_link' => $o['aberturas'],
                ],
            );
            $c->assunto = $o['chave'];
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $id = (int) ($tarefa->explicacao['orcamento_id'] ?? 0);
        $total = round((float) ($tarefa->explicacao['total'] ?? $tarefa->rs_em_jogo), 2);
        if ($id <= 0) {
            return null;
        }

        return match ($tarefa->explicacao['origem'] ?? null) {
            'venda'   => $this->medirVenda($businessId, $id, $total),
            'grafica' => $this->medirGrafica($businessId, $id, $total),
            default   => null,
        };
    }

    // ── orçamento da venda (transactions) ───────────────────────────────────

    /** @return list<array{origem: string, chave: string, id: int, numero: string, contato_id: ?int, total: float, desde: string, dias_parado: int, validade: ?string, expira_em_dias: ?int, aberturas: ?int}> */
    private function daVenda(int $businessId, CarbonImmutable $hoje, int $diasMin): array
    {
        if (! Schema::hasTable('transactions') || ! Schema::hasColumn('transactions', 'sub_status')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $q = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'draft')
            ->where('sub_status', 'quotation');
        if (Schema::hasColumn('transactions', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if (Schema::hasColumn('transactions', 'cancelled_at')) {
            $q->whereNull('cancelled_at');
        }
        $temEtapa = Schema::hasColumn('transactions', 'current_stage_id') && Schema::hasTable('sale_process_stages');
        $colunas = ['id', 'contact_id', 'invoice_no', 'final_total', 'created_at'];
        if ($temEtapa) {
            $colunas[] = 'current_stage_id';
        }
        $linhas = $q->orderBy('id')->get($colunas);
        if ($linhas->isEmpty()) {
            return [];
        }

        // Etapas: a tabela é do processo (sem business_id); só lemos as etapas dos orçamentos desta empresa.
        $chaveEtapa = [];
        $quoteSent = [];
        if ($temEtapa) {
            $etapaIds = $linhas->pluck('current_stage_id')->filter()->unique()->values()->all();
            if ($etapaIds !== []) {
                $chaveEtapa = DB::table('sale_process_stages')->whereIn('id', $etapaIds)->pluck('key', 'id')->all();
            }
            if (Schema::hasTable('sale_stage_history')) {
                $quoteSent = DB::table('sale_stage_history as h')
                    ->join('sale_process_stages as s', 's.id', '=', 'h.to_stage_id')
                    ->where('h.business_id', $businessId)
                    ->whereIn('h.transaction_id', $linhas->pluck('id')->all())
                    ->where('s.key', 'quote_sent')
                    ->groupBy('h.transaction_id')
                    ->selectRaw('h.transaction_id, MAX(h.executed_at) as enviado_em')
                    ->pluck('enviado_em', 'h.transaction_id')
                    ->all();
            }
        }

        $aberturas = [];
        if (Schema::hasTable('transaction_quote_accesses')) {
            $aberturas = DB::table('transaction_quote_accesses')
                ->where('business_id', $businessId)
                ->whereIn('transaction_id', $linhas->pluck('id')->all())
                ->pluck('open_count', 'transaction_id')
                ->all();
        }

        $saida = [];
        foreach ($linhas as $l) {
            $etapa = $temEtapa && $l->current_stage_id !== null ? ($chaveEtapa[$l->current_stage_id] ?? null) : null;
            if ($etapa !== null && $etapa !== 'quote_sent') {
                continue; // ainda rascunho (quote_draft) ou já andou no funil: não está "sem resposta"
            }
            $desdeBruto = $quoteSent[$l->id] ?? $l->created_at;
            if ($desdeBruto === null) {
                continue;
            }
            $desde = CarbonImmutable::parse((string) $desdeBruto)->startOfDay();
            $dias = (int) $desde->diffInDays($hoje->startOfDay(), false);
            if ($dias < $diasMin) {
                continue;
            }
            $total = round((float) $l->final_total, 2);
            if ($total <= 0) {
                continue;
            }
            $saida[] = [
                'origem'         => 'venda',
                'chave'          => 'orcamento_venda:'.(int) $l->id,
                'id'             => (int) $l->id,
                'numero'         => (string) ($l->invoice_no ?: '#'.$l->id),
                'contato_id'     => $l->contact_id !== null ? (int) $l->contact_id : null,
                'total'          => $total,
                'desde'          => $desde->toDateString(),
                'dias_parado'    => $dias,
                'validade'       => null,
                'expira_em_dias' => null,
                'aberturas'      => isset($aberturas[$l->id]) ? (int) $aberturas[$l->id] : null,
            ];
        }

        return $saida;
    }

    /** @return array{sucesso: bool, rs_recuperado: float, dados: array<string, mixed>}|null */
    private function medirVenda(int $businessId, int $id, float $total): ?array
    {
        if (! Schema::hasTable('transactions')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $colunas = ['id', 'status', 'sub_status', 'final_total'];
        $temEtapa = Schema::hasColumn('transactions', 'current_stage_id') && Schema::hasTable('sale_process_stages');
        if ($temEtapa) {
            $colunas[] = 'current_stage_id';
        }
        $v = DB::table('transactions')->where('business_id', $businessId)->where('id', $id)->first($colunas);
        if ($v === null) {
            return ['sucesso' => false, 'rs_recuperado' => 0.0, 'dados' => ['situacao' => 'apagado']];
        }
        $etapa = $temEtapa && $v->current_stage_id !== null
            ? DB::table('sale_process_stages')->where('id', $v->current_stage_id)->value('key')
            : null;
        $virouVenda = $v->status === 'final';
        $aprovado = $virouVenda || $etapa === 'quote_approved';

        return [
            'sucesso'       => $aprovado,
            'rs_recuperado' => $aprovado ? round($virouVenda ? (float) $v->final_total : $total, 2) : 0.0,
            'dados'         => ['status' => $v->status, 'sub_status' => $v->sub_status, 'etapa' => $etapa, 'total_na_proposta' => $total],
        ];
    }

    // ── orçamento da gráfica (comvis_orcamentos) ────────────────────────────

    /** @return list<array{origem: string, chave: string, id: int, numero: string, contato_id: ?int, total: float, desde: string, dias_parado: int, validade: ?string, expira_em_dias: ?int, aberturas: ?int}> */
    private function daGrafica(int $businessId, CarbonImmutable $hoje, int $diasMin): array
    {
        if (! Schema::hasTable('comvis_orcamentos')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('comvis_orcamentos')
            ->where('business_id', $businessId)
            ->where('status', 'enviado')
            ->whereNull('deleted_at')
            ->where(function ($q) use ($hoje): void {
                $q->whereNull('data_validade')->orWhereDate('data_validade', '>=', $hoje->toDateString());
            })
            ->whereDate('updated_at', '<=', $hoje->subDays($diasMin)->toDateString())
            ->orderBy('id')
            ->get(['id', 'numero', 'contato_id', 'total', 'data_validade', 'updated_at']);
        if ($linhas->isEmpty()) {
            return [];
        }

        $comOs = [];
        if (Schema::hasTable('comvis_os') && Schema::hasColumn('comvis_os', 'orcamento_id')) {
            $comOs = array_flip(DB::table('comvis_os')
                ->where('business_id', $businessId)
                ->whereIn('orcamento_id', $linhas->pluck('id')->all())
                ->pluck('orcamento_id')
                ->map(fn ($id) => (int) $id)
                ->all());
        }

        $saida = [];
        foreach ($linhas as $l) {
            if (isset($comOs[(int) $l->id]) || (float) $l->total <= 0) {
                continue;
            }
            $desde = CarbonImmutable::parse((string) $l->updated_at)->startOfDay();
            $validade = $l->data_validade !== null ? CarbonImmutable::parse((string) $l->data_validade)->startOfDay() : null;
            $saida[] = [
                'origem'         => 'grafica',
                'chave'          => 'orcamento:'.(int) $l->id,
                'id'             => (int) $l->id,
                'numero'         => (string) $l->numero,
                'contato_id'     => $l->contato_id !== null ? (int) $l->contato_id : null,
                'total'          => round((float) $l->total, 2),
                'desde'          => $desde->toDateString(),
                'dias_parado'    => (int) $desde->diffInDays($hoje->startOfDay()),
                'validade'       => $validade?->toDateString(),
                'expira_em_dias' => $validade !== null ? (int) $hoje->startOfDay()->diffInDays($validade) : null,
                'aberturas'      => null,
            ];
        }

        return $saida;
    }

    /** @return array{sucesso: bool, rs_recuperado: float, dados: array<string, mixed>}|null */
    private function medirGrafica(int $businessId, int $id, float $total): ?array
    {
        if (! Schema::hasTable('comvis_orcamentos')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $o = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $id)->first(['id', 'status', 'total']);
        if ($o === null) {
            return ['sucesso' => false, 'rs_recuperado' => 0.0, 'dados' => ['situacao' => 'apagado']];
        }
        $temOs = Schema::hasTable('comvis_os') && Schema::hasColumn('comvis_os', 'orcamento_id')
            && DB::table('comvis_os')->where('business_id', $businessId)->where('orcamento_id', $id)->exists();
        $aprovado = $o->status === 'aprovado' || $temOs;

        return [
            'sucesso'       => $aprovado,
            'rs_recuperado' => $aprovado ? round((float) $o->total, 2) : 0.0,
            'dados'         => ['status' => $o->status, 'virou_os' => $temOs, 'total_na_proposta' => $total],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomes(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('contacts')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $saida = [];
        foreach (DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('id')->get(['id', 'name']) as $c) {
            $saida[(int) $c->id] = (string) $c->name;
        }

        return $saida;
    }
}
