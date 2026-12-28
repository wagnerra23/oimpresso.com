<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Frete, taxa ou imposto cobrado à parte, inclusive depois, entra no custo da compra recebida (US-ESTOQUE-012, valor).
 *
 * A despesa é repartida entre os itens pelo valor ou pela quantidade e soma no custo unitário do lote. O total e a conta a
 * pagar da compra não mudam: a despesa tem a conta dela. O custo do cadastro acompanha só quando veio desta compra, e o
 * custo médio móvel recebe a parte do que ainda está em estoque. `partes` guarda o que somou em cada linha, para desfazer
 * exatamente. Enquanto houver despesa, editar, excluir ou devolver a compra é recusado: esses caminhos usam o custo do
 * lote como preço do fornecedor.
 */
final class DespesaNoCusto
{
    public const BASES = ['valor' => 'Pelo valor de cada item', 'quantidade' => 'Pela quantidade de cada item'];

    public function lancar(int $empresa, int $compraId, string $descricao, float $valor, string $base, int $usuario): int
    {
        $compra = DB::table('transactions')->where('business_id', $empresa)->where('type', 'purchase')->where('id', $compraId)->lockForUpdate()->first(['id', 'status', 'transaction_date']);
        if ($compra === null || $compra->status !== 'received') {
            throw new DomainException('Escolha uma compra já recebida.');
        }
        app(PeriodoDoEstoque::class)->exigirAberto($empresa, $compra->transaction_date); // muda o custo da compra
        $linhas = DB::table('purchase_lines')->where('transaction_id', $compraId)->lockForUpdate()->get()
            ->map(fn ($l) => (object) ['l' => $l, 'qtd' => (float) $l->quantity - (float) $l->quantity_returned])->filter(fn ($x) => $x->qtd > 0)->values();
        $peso = fn (object $x): float => $base === 'quantidade' ? $x->qtd : $x->qtd * (float) $x->l->purchase_price;
        $soma = $linhas->sum($peso);
        if ($soma <= 0) {
            throw new DomainException('Não há item com '.($base === 'quantidade' ? 'quantidade' : 'valor').' para repartir esta despesa.');
        }
        $partes = [];
        foreach ($linhas as $x) {
            $porUnidade = round($valor * $peso($x) / $soma / $x->qtd, 4);
            if ($porUnidade > 0) {
                $partes[$x->l->id] = $porUnidade;
            }
        }
        if ($partes === []) {
            throw new DomainException('O valor é pequeno demais para repartir entre os itens.');
        }
        $this->somar($empresa, $linhas->pluck('l')->all(), $partes, 1);

        return (int) DB::table('compras_despesas')->insertGetId(['business_id' => $empresa, 'transaction_id' => $compraId, 'descricao' => $descricao, 'valor' => $valor, 'base' => $base,
            'partes' => json_encode($partes), 'created_by' => $usuario, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function desfazer(int $empresa, int $despesaId): void
    {
        $d = DB::table('compras_despesas')->where('business_id', $empresa)->where('id', $despesaId)->lockForUpdate()->first();
        if ($d === null || $d->desfeita_em !== null) {
            throw new DomainException('Esta despesa já foi desfeita.');
        }
        app(PeriodoDoEstoque::class)->exigirAberto($empresa, DB::table('transactions')->where('id', $d->transaction_id)->value('transaction_date'));
        $partes = json_decode((string) $d->partes, true);
        $this->somar($empresa, DB::table('purchase_lines')->whereIn('id', array_keys($partes))->lockForUpdate()->get()->all(), $partes, -1);
        DB::table('compras_despesas')->where('id', $d->id)->update(['desfeita_em' => now(), 'updated_at' => now()]);
    }

    /** Recusa mexer na compra que tem despesa no custo. */
    public function exigirSemDespesa(int $empresa, int $compraId): void
    {
        if (DB::table('compras_despesas')->where('business_id', $empresa)->where('transaction_id', $compraId)->whereNull('desfeita_em')->exists()) {
            throw new DomainException('Esta compra tem despesa somada no custo. Desfaça a despesa em Custos de estoque, Frete e despesas, e tente de novo.');
        }
    }

    /** @param list<\stdClass> $linhas @param array<int, float> $partes linha => por unidade */
    private function somar(int $empresa, array $linhas, array $partes, int $sinal): void
    {
        $medio = [];
        foreach ($linhas as $l) {
            $soma = $sinal * (float) ($partes[$l->id] ?? 0);
            if ($soma === 0.0) {
                continue;
            }
            $antes = round((float) $l->purchase_price, 4);
            DB::table('purchase_lines')->where('id', $l->id)->update(['purchase_price' => DB::raw("purchase_price + ({$soma})"), 'purchase_price_inc_tax' => DB::raw("purchase_price_inc_tax + ({$soma})"), 'updated_at' => now()]);
            $v = DB::table('variations')->where('id', $l->variation_id)->lockForUpdate()->first(['id', 'default_purchase_price', 'dpp_inc_tax', 'default_sell_price']);
            if ($v !== null && abs((float) $v->default_purchase_price - $antes) < 0.00005) {
                $novo = round($antes + $soma, 4);
                DB::table('variations')->where('id', $v->id)->update(['default_purchase_price' => $novo, 'dpp_inc_tax' => round((float) $v->dpp_inc_tax + $soma, 4), 'updated_at' => now(),
                    'profit_percent' => $novo > 0 ? round(((float) $v->default_sell_price - $novo) / $novo * 100, 4) : 0]);
            }
            $resta = max(0, (float) $l->quantity - (float) $l->quantity_returned - (float) $l->quantity_sold - (float) $l->quantity_adjusted - (float) $l->mfg_quantity_used);
            $medio[$l->variation_id] = ($medio[$l->variation_id] ?? 0) + $resta * $soma;
        }
        if (class_exists(\Modules\Compras\Services\CustoMedioMovel::class) && app(\Modules\Compras\Services\CustoMedioMovel::class)->ligado($empresa)) {
            foreach ($medio as $variacao => $valor) {
                app(\Modules\Compras\Services\CustoMedioMovel::class)->acrescentarValor($empresa, (int) $variacao, $valor);
            }
        }
    }
}
