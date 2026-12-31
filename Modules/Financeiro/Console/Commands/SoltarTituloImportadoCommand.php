<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * US-FIN-092: o título do sistema antigo deixa de contar como recebimento de uma venda que não é a dele.
 *
 * Na carga de 2026-06-07 o `origem_id` do título recebeu a linha do arquivo, e não a venda. Quando o número coincide
 * com o id de uma venda da empresa, ela mostra como pago um dinheiro de anos antes dela.
 *
 *   (padrão)  simula: mostra o pago de cada venda antes e depois. Não grava nada.
 *   --apply   grava. Só depois da simulação aprovada (Regra Mestre de valor).
 *
 * Alvo: título da empresa com `legacy_id` (só o importado tem), origem `venda`, a receber, cujo `origem_id` é o id de
 * uma venda dela. O título passa a `origem = manual` sem `origem_id`, como o importador atual já grava. Valor, baixa,
 * situação e cliente não mudam, e a ligação antiga vai para `metadata.ligacao_desfeita`.
 *
 * Fica de fora, para olhar à mão, o título que pode ser mesmo da venda: mesmo cliente, ou com baixa de um pagamento
 * dela (o TituloAutoService reaproveita o título que encontra ligado à venda).
 *
 * A situação gravada na venda (`payment_status`) não é alterada: a que não combina com os pagamentos sai na lista.
 * Dois caminhos: o "depois" é previsto só com os pagamentos da venda e as baixas dos títulos que ficam nela; depois de
 * gravar, a regra das telas (`PagamentoDaVendaPeloFinanceiro::pagos`) refaz a conta, e se não bater nada é gravado.
 */
class SoltarTituloImportadoCommand extends Command
{
    protected $signature = 'financeiro:soltar-titulo-importado
        {--business= : business_id (obrigatório — Tier 0)}
        {--apply : grava (padrão: só simula)}';

    protected $description = 'US-FIN-092: título importado deixa de contar como recebimento de venda alheia (simula por padrão)';

    public function handle(PagamentoDaVendaPeloFinanceiro $regra): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('--business=N é obrigatório (Tier 0 — ADR 0093).');

            return self::FAILURE;
        }
        $aplicar = (bool) $this->option('apply');
        $this->info(sprintf('empresa %d · %s', $businessId, $aplicar ? 'APPLY' : 'SIMULAÇÃO, nada é gravado'));

        $ligados = $this->ligados($businessId);
        if ($ligados->isEmpty()) {
            $this->info('Nenhum título importado ligado a venda.');

            return self::SUCCESS;
        }
        $aConferir = $ligados->filter(fn ($t) => (bool) $t->mesmo_cliente || (bool) $t->baixa_da_venda);
        $alvo = $ligados->diffKeys($aConferir);

        $vendas = $alvo->pluck('venda_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $nucleo = $this->pagoNaVenda($vendas);
        $antes = $regra->pagos($businessId, $nucleo);
        $depois = $this->pagoPrevisto($businessId, $nucleo, $alvo->pluck('id')->all());

        $linhas = $this->linhas($alvo, $antes, $depois);
        $this->table(['venda', 'data', 'total', 'pago antes', 'pago depois', 'falta antes', 'falta depois', 'situação gravada', 'pelos pagamentos'], array_map(fn ($l) => [
            $l['numero'], $l['data'], self::reais($l['total']), self::reais($l['antes']), self::reais($l['depois']),
            self::reais($l['total'] - $l['antes']), self::reais($l['total'] - $l['depois']), $l['gravada'], $l['calculada'],
        ], $linhas));

        $this->line(sprintf('%d título(s) a soltar, em %d venda(s) · %d a conferir à mão, sem mudar', $alvo->count(), count($vendas), $aConferir->count()));
        $this->line('Pago somado — antes: '.self::reais(array_sum($antes)).' · depois: '.self::reais(array_sum($depois)));
        $this->line(sprintf('Situação gravada diferente dos pagamentos: %d venda(s). Este comando não a altera.', count(array_filter($linhas, fn ($l) => $l['gravada'] !== $l['calculada']))));
        if ($aConferir->isNotEmpty()) {
            $this->warn('A conferir (título · venda): '.$aConferir->map(fn ($t) => "{$t->id} · {$t->invoice_no}")->implode(', '));
        }
        if (! $aplicar) {
            $this->line('Para gravar: repita com --apply, depois de aprovada a simulação.');

            return self::SUCCESS;
        }

        try {
            $soltos = DB::transaction(function () use ($businessId, $alvo, $regra, $nucleo, $depois): int {
                $n = 0;
                foreach ($alvo as $t) {
                    $n += $this->soltar($businessId, $t);
                }
                if ($n !== $alvo->count() || $regra->pagos($businessId, $nucleo) !== $depois) {
                    throw new \RuntimeException('o resultado não bateu com a simulação');
                }

                return $n;
            });
        } catch (\RuntimeException $e) {
            $this->error('Nada foi gravado: '.$e->getMessage().'.');

            return self::FAILURE;
        }
        $this->info("Gravado: {$soltos} título(s). A regra das telas dá o mesmo pago da simulação.");

        return self::SUCCESS;
    }

    /** Títulos importados cujo `origem_id` coincide com uma venda da mesma empresa. */
    private function ligados(int $businessId): Collection
    {
        return DB::table('fin_titulos as t')
            ->join('transactions as v', fn ($j) => $j->on('v.id', '=', 't.origem_id')->on('v.business_id', '=', 't.business_id'))
            ->where('t.business_id', $businessId)->whereNotNull('t.legacy_id')->whereNull('t.deleted_at')
            ->where('t.origem', 'venda')->where('t.tipo', 'receber')->where('v.type', 'sell')
            ->orderBy('v.transaction_date')->orderBy('t.id')
            ->selectRaw('t.id, t.origem_id, t.metadata, v.id AS venda_id, v.invoice_no, v.transaction_date, v.final_total, v.payment_status,
                (t.cliente_id IS NOT NULL AND t.cliente_id = v.contact_id) AS mesmo_cliente,
                EXISTS (SELECT 1 FROM fin_titulo_baixas b JOIN transaction_payments tp ON tp.id = b.transaction_payment_id
                    WHERE b.titulo_id = t.id AND b.business_id = t.business_id AND tp.transaction_id = v.id) AS baixa_da_venda')
            ->get()->keyBy('id');
    }

    /**
     * @param  list<int>  $vendas
     * @return array<int, int> venda => pagamentos líquidos de troco, em centavos
     */
    private function pagoNaVenda(array $vendas): array
    {
        $soma = DB::table('transaction_payments')->whereIn('transaction_id', $vendas)->groupBy('transaction_id')
            ->selectRaw('transaction_id, SUM(IF(is_return = 1, -amount, amount)) AS pago')->pluck('pago', 'transaction_id');

        return collect($vendas)->mapWithKeys(fn (int $id) => [$id => self::centavos($soma[$id] ?? 0)])->all();
    }

    /**
     * O pago depois, sem usar a regra das telas: o maior entre os pagamentos da venda e o que entrou nos títulos que ficam nela.
     *
     * @param  array<int, int>  $nucleo
     * @param  list<int>  $soltos
     * @return array<int, int>
     */
    private function pagoPrevisto(int $businessId, array $nucleo, array $soltos): array
    {
        $noFinanceiro = DB::table('fin_titulos as t')->join('fin_titulo_baixas as b', fn ($j) => $j->on('b.titulo_id', '=', 't.id')->on('b.business_id', '=', 't.business_id'))
            ->where('t.business_id', $businessId)->where('t.origem', 'venda')->where('t.tipo', 'receber')->whereNull('t.deleted_at')
            ->whereIn('t.origem_id', array_keys($nucleo))->whereNotIn('t.id', $soltos)
            ->whereNotIn('b.meio_pagamento', ['compensacao', 'perda'])
            // Baixa de pagamento apagado na venda não é dinheiro.
            ->where(fn ($q) => $q->whereNull('b.transaction_payment_id')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('transaction_payments as tp')
                ->whereColumn('tp.id', 'b.transaction_payment_id')))
            ->groupBy('t.origem_id')->selectRaw('t.origem_id, SUM(b.valor_baixa) AS pago')->pluck('pago', 'origem_id');
        foreach ($noFinanceiro as $venda => $pago) {
            $nucleo[(int) $venda] = max($nucleo[(int) $venda], self::centavos($pago));
        }

        return $nucleo;
    }

    /**
     * @param  array<int, int>  $antes
     * @param  array<int, int>  $depois
     * @return list<array{numero: string, data: string, total: int, antes: int, depois: int, gravada: string, calculada: string}>
     */
    private function linhas(Collection $alvo, array $antes, array $depois): array
    {
        return array_values($alvo->unique('venda_id')->map(function ($t) use ($antes, $depois): array {
            $id = (int) $t->venda_id;
            $total = self::centavos($t->final_total);

            return [
                'numero' => (string) $t->invoice_no,
                'data' => substr((string) $t->transaction_date, 0, 10),
                'total' => $total,
                'antes' => $antes[$id],
                'depois' => $depois[$id],
                'gravada' => (string) $t->payment_status,
                'calculada' => $depois[$id] >= $total ? 'paid' : ($depois[$id] > 0 ? 'partial' : 'due'),
            ];
        })->all());
    }

    /** UPDATE direto, sem evento: o save() do modelo re-sincronizaria título e venda. */
    private function soltar(int $businessId, object $titulo): int
    {
        $metadata = (array) json_decode((string) ($titulo->metadata ?? '{}'), true);
        $metadata['ligacao_desfeita'] = [
            'origem' => 'venda',
            'origem_id' => (int) $titulo->origem_id,
            'em' => now()->toIso8601String(),
            'por' => 'financeiro:soltar-titulo-importado',
            'motivo' => 'US-FIN-092: o número era a linha do arquivo da carga, não a venda',
        ];

        return DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $titulo->id)
            ->where('origem', 'venda')->where('origem_id', $titulo->origem_id)->whereNotNull('legacy_id')
            ->update(['origem' => 'manual', 'origem_id' => null, 'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
    }

    private static function centavos(mixed $valor): int
    {
        return (int) round((float) $valor * 100);
    }

    private static function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '.');
    }
}
