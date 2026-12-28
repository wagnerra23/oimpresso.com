<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Um ano de movimento inventado numa empresa de teste, para medir relatório com muito dado, e a limpeza dele.
 * Tudo nasce com a pessoa da medida em `created_by`: é por ela, e pela empresa, que se apaga.
 */
final class AnoDeVendas
{
    public function __construct(private readonly int $empresa, private readonly int $pessoa) {}

    public function criar(int $vendas, int $ano, bool $medir = true): void
    {
        $loja = (int) DB::table('business_locations')->where('business_id', $this->empresa)->min('id');
        if ($loja === 0) {
            throw new \RuntimeException('A empresa de teste não tem loja.');
        }
        $base = ['business_id' => $this->empresa, 'created_by' => $this->pessoa, 'created_at' => now(), 'updated_at' => now()];
        $clientes = $this->varios('contacts', array_map(fn (int $i): array => $base + ['type' => 'both', 'name' => "Medida {$i}", 'mobile' => '0'], range(1, 200)));
        $produtos = $this->varios('products', array_map(fn (int $i): array => $base + ['name' => "Medida {$i}", 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => uniqid("M{$i}")], range(1, 200)));
        $grupos = $this->varios('product_variations', array_map(fn (int $p): array => ['product_id' => $p, 'name' => 'DUMMY', 'is_dummy' => 1], $produtos));
        $variacoes = $this->varios('variations', array_map(fn (int $p, int $g): array => ['name' => 'DUMMY', 'product_id' => $p, 'product_variation_id' => $g, 'sub_sku' => uniqid("M{$p}"),
            'default_purchase_price' => 5, 'dpp_inc_tax' => 5, 'default_sell_price' => 10, 'sell_price_inc_tax' => 10], $produtos, $grupos));

        $comeco = (int) strtotime("{$ano}-01-01");
        foreach (['sell' => $vendas, 'purchase' => intdiv($vendas, 10), 'expense' => intdiv($vendas, 10)] as $tipo => $total) {
            for ($feitas = 0; $feitas < $total; $feitas += 1000) {
                $linhas = [];
                for ($i = $feitas; $i < min($total, $feitas + 1000); $i++) {
                    $linhas[] = ['location_id' => $loja, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'paid', 'contact_id' => $clientes[$i % 200],
                        'invoice_no' => "M{$tipo}{$i}", 'ref_no' => "M{$tipo}{$i}", 'transaction_date' => date('Y-m-d H:i:s', $comeco + (int) ($i / $total * 31_000_000)), 'total_before_tax' => 20, 'final_total' => 20] + $base;
                }
                $this->comItens($this->varios('transactions', $linhas), $tipo, $produtos, $variacoes, $ano);
            }
        }
        // Sem isto o banco escolhe o caminho errado para dado recém-criado e a medida mente.
        foreach ($medir ? ['transactions', 'transaction_payments', 'transaction_sell_lines', 'contacts', 'products', 'variations'] : [] as $t) {
            DB::select("ANALYZE TABLE {$t}");
        }
    }

    public function apagar(): void
    {
        $minhas = DB::table('transactions')->where('business_id', $this->empresa)->where('created_by', $this->pessoa)->pluck('id');
        foreach ($minhas->chunk(1000) as $ids) {
            DB::table('transaction_sell_lines')->whereIn('transaction_id', $ids)->delete();
            DB::table('transaction_payments')->whereIn('transaction_id', $ids)->delete();
            DB::table('transactions')->where('business_id', $this->empresa)->whereIn('id', $ids)->delete();
        }
        $produtos = DB::table('products')->where('business_id', $this->empresa)->where('created_by', $this->pessoa)->pluck('id');
        DB::table('variations')->whereIn('product_id', $produtos)->delete();
        DB::table('product_variations')->whereIn('product_id', $produtos)->delete();
        DB::table('products')->where('business_id', $this->empresa)->whereIn('id', $produtos)->delete();
        DB::table('contacts')->where('business_id', $this->empresa)->where('created_by', $this->pessoa)->delete();
    }

    /**
     * @param  list<int>  $transacoes
     * @param  list<int>  $produtos
     * @param  list<int>  $variacoes
     */
    private function comItens(array $transacoes, string $tipo, array $produtos, array $variacoes, int $ano): void
    {
        if ($tipo !== 'sell') {
            return;
        }
        $itens = $pagos = [];
        foreach ($transacoes as $n => $t) {
            foreach ([0, 7] as $salto) {
                $k = ($n + $salto) % 200;
                $itens[] = ['transaction_id' => $t, 'product_id' => $produtos[$k], 'variation_id' => $variacoes[$k], 'quantity' => 1, 'unit_price_before_discount' => 10, 'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0];
            }
            $pagos[] = ['transaction_id' => $t, 'business_id' => $this->empresa, 'amount' => 20, 'method' => 'cash', 'paid_on' => "{$ano}-06-15 10:00:00", 'created_by' => $this->pessoa];
        }
        DB::table('transaction_sell_lines')->insert($itens);
        DB::table('transaction_payments')->insert($pagos);
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @return list<int>
     */
    private function varios(string $tabela, array $linhas): array
    {
        $antes = (int) DB::table($tabela)->max('id');
        DB::table($tabela)->insert($linhas);

        return DB::table($tabela)->where('id', '>', $antes)->orderBy('id')->limit(count($linhas))->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
