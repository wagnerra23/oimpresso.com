<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan compras:custo-mil-vezes-maior`: conta, por empresa, as linhas de compra cujo custo com desconto ficou
 * mil vezes maior que o custo cheio menos o desconto (US-ESTOQUE-006, UC-EST-49).
 *
 * Até o conserto, a tela de compra mandava 21.375 com ponto e o servidor lia 21375. A assinatura que fica no banco:
 * custo gravado = custo cheio × (1 − desconto) × 1000. Conta também os produtos que ainda carregam esse erro no cadastro:
 * custo ou preço de venda de hoje pelo menos 50 vezes o custo certo daquela compra (pega também o custo médio, que dilui
 * o erro). Só lê: corrigir valor gravado é outra decisão. Percorre todas
 * as empresas de propósito e mostra só código, quantidade e datas.
 */
final class CustoMilVezesMaiorCommand extends Command
{
    protected $signature = 'compras:custo-mil-vezes-maior {--business= : confere uma empresa só}';

    protected $description = 'Conta linhas de compra com custo gravado mil vezes maior que o digitado (só leitura)';

    /** O custo certo da linha: o cheio menos o desconto. */
    private const CERTO = '(l.pp_without_discount * (1 - l.discount_percent / 100))';

    /** Quantas vezes acima do custo certo um valor do cadastro só pode ter vindo deste erro. */
    private const VEZES = 50;

    public function handle(): int
    {
        $empresa = $this->option('business') === null ? null : (int) $this->option('business');
        $linhas = $this->erradas($empresa)
            ->groupBy('t.business_id', 't.type')->orderBy('t.business_id')
            ->selectRaw('t.business_id, t.type, COUNT(DISTINCT t.id) as documentos, COUNT(*) as itens, MIN(DATE(t.created_at)) as primeira, MAX(DATE(t.created_at)) as ultima')
            ->get();
        if ($linhas->isEmpty()) {
            $this->info('Nenhuma compra com custo mil vezes maior.');

            return self::SUCCESS;
        }
        $this->table(['Empresa', 'Tipo', 'Documentos', 'Itens', 'Primeira', 'Última'], $linhas->map(fn ($l) => (array) $l)->all());
        $acima = fn (string $coluna) => "COUNT(DISTINCT IF(v.{$coluna} >= ".self::CERTO.' * '.self::VEZES.', v.product_id, NULL))';
        $produtos = $this->erradas($empresa)->join('variations as v', 'v.id', '=', 'l.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereColumn('p.business_id', 't.business_id')->whereNull('v.deleted_at')->groupBy('t.business_id')->orderBy('t.business_id')
            ->selectRaw("t.business_id, {$acima('default_purchase_price')} as custo, {$acima('default_sell_price')} as preco")->get();
        $this->line('Produtos com o valor errado ainda no cadastro:');
        $this->table(['Empresa', 'No custo', 'No preço de venda'], $produtos->map(fn ($l) => (array) $l)->all());
        $this->warn('Nada foi alterado.');

        return self::FAILURE;
    }

    /** As linhas com a assinatura do erro. */
    private function erradas(?int $empresa): Builder
    {
        $certo = self::CERTO;

        return DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->whereIn('t.type', ['purchase', 'purchase_order'])->where('l.discount_percent', '>', 0)->where('l.discount_percent', '<', 100)->where('l.pp_without_discount', '>', 0)
            ->whereRaw("ABS(l.purchase_price - {$certo} * 1000) <= {$certo} * 0.05 + 0.5")
            ->when($empresa !== null, fn ($q) => $q->where('t.business_id', $empresa));
    }
}
