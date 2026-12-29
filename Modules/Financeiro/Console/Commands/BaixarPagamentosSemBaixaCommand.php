<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Tenancy\ContextoEmpresa;
use App\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * UC-FJV-06 — regulariza as vendas/compras a receber cujo pagamento ficou sem baixa no título.
 *
 * Causa (UC-FJV-04): ao gravar a venda já com uma parte paga, o pagamento entrava antes de o título
 * existir e nunca era baixado; o título ficava com o bruto em aberto. A correção vale para as vendas
 * novas e, nas antigas, só quando cada uma é re-sincronizada. Este comando faz as antigas de uma vez.
 *
 *   (padrão)  simula: lista cada transação com o aberto antes → depois. Não grava nada.
 *   --apply   baixa os pagamentos. Só depois da simulação aprovada (Regra Mestre de valor).
 *
 * A regra é a mesma do replay (TituloAutoService::baixasQueFaltam): título aberto ou parcial, só o
 * pagamento que cabe no aberto, pagamento zerado não vira baixa. Idempotente: rodar de novo não
 * duplica baixa. A entrada no caixa entra com a data do pagamento original. Valores saem só no terminal.
 */
class BaixarPagamentosSemBaixaCommand extends Command
{
    protected $signature = 'financeiro:baixar-pagamentos-sem-baixa
        {--business= : business_id (obrigatório — Tier 0)}
        {--transacao=* : restringe a estas transações (id), opcional}
        {--apply : grava as baixas (padrão: só simula)}
        {--detail : lista cada pagamento}';

    protected $description = 'UC-FJV-06: baixa no título os pagamentos de venda/compra a receber que ficaram sem baixa (simula por padrão)';

    public function handle(TituloAutoService $titulos, ContextoEmpresa $contexto): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('--business=N é obrigatório (Tier 0 — ADR 0093).');

            return self::FAILURE;
        }

        $aplicar = (bool) $this->option('apply');
        $this->info(sprintf('empresa %d · %s', $businessId, $aplicar ? 'APPLY' : 'SIMULAÇÃO, nada é gravado'));

        $restringir = array_values(array_filter(array_map('intval', (array) $this->option('transacao'))));

        // Candidatas: venda final / compra recebida, a receber ou parcial, com pagamento sem baixa vinculada.
        $ids = DB::table('transactions as t')
            ->where('t.business_id', $businessId)
            ->whereIn('t.payment_status', ['due', 'partial'])
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('t.type', 'sell')->where('t.status', 'final'))
                ->orWhere(fn ($c) => $c->where('t.type', 'purchase')->where('t.status', 'received')))
            ->when($restringir !== [], fn ($q) => $q->whereIn('t.id', $restringir))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('transaction_payments as tp')
                ->whereColumn('tp.transaction_id', 't.id')
                ->where('tp.business_id', $businessId)
                ->whereNotExists(fn ($b) => $b->select(DB::raw(1))->from('fin_titulo_baixas as b')
                    ->whereColumn('b.transaction_payment_id', 'tp.id')
                    ->where('b.business_id', $businessId)))
            ->orderBy('t.id')
            ->pluck('t.id');

        $linhas = [];
        $detalhe = [];
        $totais = ['baixar' => 0, 'nao_cabe' => 0, 'zerado' => 0];
        foreach ($ids as $id) {
            $plano = $contexto->comEmpresa($businessId, function () use ($businessId, $id, $titulos, $aplicar) {
                // SUPERADMIN: comando CLI sem sessão — a transação é buscada pela empresa do --business
                $tx = Transaction::query()->where('business_id', $businessId)->find($id);

                return $tx === null ? null : DB::transaction(fn () => $titulos->baixasQueFaltam($tx, $aplicar));
            });

            if ($plano === null || $plano['itens'] === []) {
                continue;
            }

            $conta = array_count_values(array_column($plano['itens'], 'acao'));
            foreach ($totais as $acao => $n) {
                $totais[$acao] = $n + ($conta[$acao] ?? 0);
            }
            $linhas[] = [
                $id,
                $plano['titulo_id'],
                number_format($plano['aberto_antes'], 2, ',', '.'),
                number_format($plano['aberto_depois'], 2, ',', '.'),
                $conta['baixar'] ?? 0,
                $conta['nao_cabe'] ?? 0,
                $conta['zerado'] ?? 0,
            ];
            foreach ($plano['itens'] as $item) {
                $detalhe[] = [$id, $item['tp_id'], number_format($item['valor'], 2, ',', '.'), $item['acao']];
            }
        }

        if ($linhas === []) {
            $this->info('Nenhuma transação com pagamento sem baixa que se aplique.');

            return self::SUCCESS;
        }

        $this->table(['transação', 'título', 'aberto antes', 'aberto depois', 'baixar', 'não cabe', 'zerado'], $linhas);
        if ($this->option('detail')) {
            $this->table(['transação', 'pagamento', 'valor', 'ação'], $detalhe);
        }
        $this->line(sprintf(
            '%d transação(ões) · %d pagamento(s) a baixar · %d não cabem (conferir) · %d zerado(s)',
            count($linhas), $totais['baixar'], $totais['nao_cabe'], $totais['zerado']
        ));

        if (! $aplicar) {
            $this->line('Para gravar: repita com --apply, depois de aprovada a simulação.');
        }

        return self::SUCCESS;
    }
}
