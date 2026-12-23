<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * UC-FDC-01 — abate como desconto concedido a sobra de centavos que ficou em aberto no título de uma
 * venda já paga (ex.: o desconto em % da venda deu 230,71 e o cliente pagou 230,70).
 *
 *   (padrão)  simula: lista cada venda com a sobra e o que acontece. Não grava nada.
 *   --apply   grava a baixa `desconto`. Só depois da simulação aprovada (Regra Mestre de valor).
 *
 * Só nas vendas pedidas em --transacao (obrigatório: não varre a empresa). Pula a venda cujo título
 * não está aberto/parcial, cuja sobra passa de --ate, ou que ainda tem pagamento sem baixa (aí a
 * sobra não é real: rode antes financeiro:baixar-pagamentos-sem-baixa). A baixa entra na data do
 * último pagamento da venda, quando o desconto foi dado, sem conta bancária. Idempotente pela chave
 * `desconto_sobra_{título}`. Depois acerta a situação da venda. Valores saem só no terminal.
 */
class AbaterSobraComoDescontoCommand extends Command
{
    protected $signature = 'financeiro:abater-sobra-como-desconto
        {--business= : business_id (obrigatório — Tier 0)}
        {--transacao=* : vendas (id) a abater, obrigatório}
        {--ate=0.05 : maior sobra que vira desconto, em reais}
        {--apply : grava as baixas (padrão: só simula)}';

    protected $description = 'UC-FDC-01: abate como desconto concedido a sobra de centavos no título de venda paga (simula por padrão)';

    public function handle(TituloAutoService $titulos, PagamentoDaVendaPeloFinanceiro $situacao, ContextoEmpresa $contexto): int
    {
        $businessId = (int) $this->option('business');
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('transacao'))));
        if ($businessId <= 0 || $ids === []) {
            $this->error('--business=N e ao menos um --transacao=ID são obrigatórios (Tier 0 — ADR 0093).');

            return self::FAILURE;
        }
        $limite = (int) round(((float) $this->option('ate')) * 100);
        $aplicar = (bool) $this->option('apply');
        $this->info(sprintf('empresa %d · %s', $businessId, $aplicar ? 'APPLY' : 'SIMULAÇÃO, nada é gravado'));

        $autor = (int) DB::table('business')->where('id', $businessId)->value('owner_id');
        $linhas = [];
        $abatidas = 0;
        foreach ($ids as $id) {
            [$titulo, $sobra, $data, $motivo] = $contexto->comEmpresa($businessId, fn () => $this->avaliar($businessId, $id, $limite));
            $acao = $motivo ?? ($aplicar ? 'abatido' : 'abater');

            if ($motivo === null && $aplicar) {
                $contexto->comEmpresa($businessId, fn () => DB::transaction(function () use ($businessId, $titulo, $sobra, $data, $autor, $titulos) {
                    // SUPERADMIN: comando CLI sem sessão — business_id explícito da empresa do --business
                    TituloBaixa::query()->withoutGlobalScopes()->firstOrCreate(
                        ['business_id' => $businessId, 'idempotency_key' => 'desconto_sobra_'.$titulo->id],
                        [
                            'titulo_id' => $titulo->id,
                            'conta_bancaria_id' => null,
                            'valor_baixa' => $sobra / 100,
                            'data_baixa' => $data,
                            'meio_pagamento' => TituloBaixa::MEIO_DESCONTO,
                            'observacoes' => 'Desconto concedido: sobra de centavos do desconto da venda',
                            'created_by' => $autor,
                        ]
                    );
                    $titulos->recalcularTitulo($titulo->fresh());
                }));
                $situacao->sincronizarDoTitulo($businessId, (int) $titulo->id);
                $abatidas++;
            }

            $linhas[] = [$id, $titulo?->id ?? '—', number_format($sobra / 100, 2, ',', '.'), $data ?? '—', $acao];
        }

        $this->table(['venda', 'título', 'sobra', 'data do desconto', 'ação'], $linhas);
        $this->line(sprintf('%d venda(s) · %d abatida(s)', count($linhas), $abatidas));
        if (! $aplicar) {
            $this->line('Para gravar: repita com --apply, depois de aprovada a simulação.');
        }

        return self::SUCCESS;
    }

    /** @return array{0: ?Titulo, 1: int, 2: ?string, 3: ?string} título, sobra em centavos, data, motivo de pular (null = abater) */
    private function avaliar(int $businessId, int $vendaId, int $limite): array
    {
        // SUPERADMIN: comando CLI sem sessão — título pelo business_id do --business
        $titulo = Titulo::query()->withoutGlobalScopes()
            ->where('business_id', $businessId)->where('origem', 'venda')->where('origem_id', $vendaId)
            ->where('tipo', 'receber')->whereNull('parcela_numero')->whereNull('deleted_at')->first();
        if ($titulo === null) {
            return [null, 0, null, 'sem título'];
        }
        $sobra = (int) round(((float) $titulo->valor_aberto) * 100);
        if (! in_array($titulo->status, ['aberto', 'parcial'], true) || $sobra <= 0) {
            return [$titulo, $sobra, null, 'nada em aberto'];
        }
        if ($sobra > $limite) {
            return [$titulo, $sobra, null, 'sobra acima do limite'];
        }

        $pagamentos = DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $vendaId);
        $semBaixa = (clone $pagamentos)->where('amount', '>', 0)->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as b')
            ->whereColumn('b.transaction_payment_id', 'transaction_payments.id')->where('b.business_id', $businessId))->exists();
        if ($semBaixa) {
            return [$titulo, $sobra, null, 'pagamento sem baixa'];
        }
        $data = (clone $pagamentos)->max('paid_on');

        return [$titulo, $sobra, $data ? substr((string) $data, 0, 10) : now()->toDateString(), null];
    }
}
