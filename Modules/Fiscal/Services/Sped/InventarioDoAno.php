<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services\Sped;

use App\Contracts\Compras\CustoMedio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O estoque da empresa no fim de um dia, item por item, para o Bloco H do SPED (inventário de 31/12, na EFD de fevereiro).
 *
 * Quantidade: o saldo de hoje menos o que andou depois do dia. Parte do saldo que a empresa conta e vê na tela, e não da
 * soma de tudo desde o começo, que carregaria erro antigo já acertado por contagem.
 * Custo: o custo médio, se a instalação usa; senão as últimas entradas até o dia (PEPS); o que elas não cobrem vai pelo
 * preço de compra do cadastro e volta marcado. Só lê, e sempre da empresa pedida (ADR 0093).
 */
class InventarioDoAno
{
    private const ENTRADAS = ['purchase' => 'received', 'opening_stock' => null, 'purchase_transfer' => 'received', 'production_purchase' => 'received'];

    private const SAIDAS = ['sell' => 'final', 'sell_transfer' => 'final', 'production_sell' => 'final'];

    /** @return array{itens:list<array{codigo:string,nome:string,ncm:string,unidade:string,quantidade:float,centavos:int}>,avisos:list<string>} */
    public function em(int $businessId, CarbonImmutable $dia): array
    {
        $fim = $dia->endOfDay();
        $depois = $this->andouDepois($businessId, $fim);
        $itens = $avisos = [];
        $linhas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('variation_location_details as d', 'd.variation_id', '=', 'v.id')
            ->where('p.business_id', $businessId)->where('p.enable_stock', 1)->where('p.type', '!=', 'combo')->whereNull('v.deleted_at')
            ->groupBy('v.id', 'v.sub_sku', 'v.name', 'v.default_purchase_price', 'p.sku', 'p.name', 'p.ncm', 'p.type', 'u.short_name')->orderBy('v.sub_sku')->orderBy('v.id')
            ->get(['v.id', 'v.sub_sku', 'v.name as variacao', 'v.default_purchase_price', 'p.sku', 'p.name', 'p.ncm', 'p.type', 'u.short_name', DB::raw('COALESCE(SUM(d.qty_available), 0) as saldo')]);
        foreach ($linhas as $l) {
            $quantidade = round((float) $l->saldo - ($depois[$l->id] ?? 0.0), 3);
            if ($quantidade === 0.0) {
                continue;
            }
            $nome = $l->name . ($l->type === 'variable' ? ' ' . $l->variacao : '');
            if ($quantidade < 0) {
                $avisos[] = "Inventário: \"{$nome}\" estava com saldo negativo em {$dia->format('d/m/Y')} e ficou fora. Acerte o estoque.";
                continue;
            }
            [$centavos, $semEntrada] = $this->custo($businessId, (int) $l->id, $quantidade, $fim, (float) $l->default_purchase_price);
            if ($semEntrada) {
                $avisos[] = "Inventário: \"{$nome}\" foi, no todo ou em parte, pelo preço de compra do cadastro, porque as compras registradas não cobrem o saldo.";
            }
            $itens[] = ['codigo' => substr((string) ($l->sub_sku ?: $l->sku), 0, 60), 'nome' => $nome, 'ncm' => (string) $l->ncm, 'unidade' => mb_strtoupper(substr((string) $l->short_name, 0, 6)) ?: 'UN',
                'quantidade' => $quantidade, 'centavos' => $centavos];
        }

        return ['itens' => $itens, 'avisos' => $avisos];
    }

    /** Entradas menos saídas por variação, do dia seguinte até agora. As mesmas situações do histórico do produto. @return array<int,float> */
    private function andouDepois(int $businessId, CarbonImmutable $fim): array
    {
        $soma = [];
        $junta = function (string $linhas, string $coluna, array $tipos, int $sinal, string $elo = 't.id') use ($businessId, $fim, &$soma): void {
            foreach ($tipos as $tipo => $status) {
                $q = DB::table('transactions as t')->join("{$linhas} as l", 'l.transaction_id', '=', $elo)->where('t.business_id', $businessId)->where('t.type', $tipo)->where('t.transaction_date', '>', $fim)
                    ->when($status !== null, fn ($q) => $q->where('t.status', $status))->groupBy('l.variation_id')->select('l.variation_id', DB::raw("SUM(l.{$coluna}) as qtd"));
                foreach ($q->get() as $r) {
                    $soma[(int) $r->variation_id] = ($soma[(int) $r->variation_id] ?? 0.0) + $sinal * (float) $r->qtd;
                }
            }
        };
        $junta('purchase_lines', 'quantity', self::ENTRADAS, 1);
        $junta('transaction_sell_lines', 'quantity', self::SAIDAS, -1);
        $junta('stock_adjustment_lines', 'quantity', ['stock_adjustment' => null], -1);
        // A devolução guarda a quantidade na linha da venda ou da compra original.
        $junta('transaction_sell_lines', 'quantity_returned', ['sell_return' => null], 1, 't.return_parent_id');
        $junta('purchase_lines', 'quantity_returned', ['purchase_return' => null], -1, 't.return_parent_id');
        $junta('purchase_lines', 'quantity_returned', ['purchase_return' => null], -1);

        return $soma;
    }

    /** @return array{0:int,1:bool} o valor em centavos e se faltou entrada para cobrir o saldo */
    private function custo(int $businessId, int $variacao, float $quantidade, CarbonImmutable $fim, float $doCadastro): array
    {
        if (app()->bound(CustoMedio::class) && app(CustoMedio::class)->ligado()) {
            $medio = app(CustoMedio::class)->noMomento($businessId, $variacao, $fim->toDateTimeString());
            if ($medio !== null) {
                return [(int) round($quantidade * $medio * 100), false];
            }
        }
        $falta = $quantidade;
        $valor = 0.0;
        // Transferência entre filiais não é entrada da empresa.
        $entradas = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $businessId)->where('l.variation_id', $variacao)
            ->where('t.transaction_date', '<=', $fim)->where(fn ($q) => $q->where('t.type', 'opening_stock')->orWhere(fn ($q) => $q->whereIn('t.type', ['purchase', 'production_purchase'])->where('t.status', 'received')))
            ->orderByDesc('t.transaction_date')->orderByDesc('l.id')->cursor();
        foreach ($entradas as $e) {
            $usa = min($falta, max(0.0, (float) $e->quantity - (float) $e->quantity_returned));
            $valor += $usa * (float) $e->purchase_price;
            $falta = round($falta - $usa, 4);
            if ($falta <= 0) {
                break;
            }
        }

        return [(int) round(($valor + max(0.0, $falta) * $doCadastro) * 100), $falta > 0];
    }
}
