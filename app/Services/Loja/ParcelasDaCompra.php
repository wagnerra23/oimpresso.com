<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Services\Sells\PlanoDeParcelasInvalido;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compra em parcelas (chave `parcelas_na_compra`): 30/60/90 ou datas e valores viram uma conta a pagar por parcela.
 *
 * ⚠️ TIER 0 — VALOR. A soma das parcelas é o total da compra, em centavos, conferida pelo `PlanoDeParcelasDaVenda`
 * (a mesma conta da venda); se não fecha, a compra inteira volta. Na edição:
 *  - nada pago: o plano novo substitui o velho; se só o total mudou, as mesmas datas recebem os valores refeitos;
 *  - alguma parcela paga: nem o plano nem o total mudam. O dinheiro já saiu por aquelas parcelas; quem precisa mudar
 *    estorna o pagamento antes.
 *
 * Desligada, o pedido é ignorado e a compra segue com uma conta a pagar só.
 */
final class ParcelasDaCompra
{
    public const REGRA = 'parcelas_na_compra';

    public function __construct(private readonly RegrasDaLoja $regras, private readonly PlanoDeParcelasDaVenda $plano) {}

    public function naCriacao(Transaction $compra, mixed $parcelas): void
    {
        if (is_array($parcelas) && $parcelas !== [] && $this->regras->ligada((int) $compra->business_id, self::REGRA)) {
            $this->plano->gravarDaCompra($compra, $parcelas);
        }
    }

    /** `$veio`: a tela mandou o campo. Mandar vazio é tirar as parcelas; não mandar é "não mexi nelas". */
    public function naEdicao(Transaction $compra, bool $veio, mixed $parcelas): void
    {
        $empresa = (int) $compra->business_id;
        if ($compra->type !== 'purchase' || ! $this->regras->ligada($empresa, self::REGRA)) {
            return;
        }
        $atual = PlanoDeParcelasDaVenda::daVenda($empresa, (int) $compra->id);
        $novo = $veio && is_array($parcelas) ? array_values($parcelas) : [];
        if ($atual === []) {
            if ($novo !== []) {
                $this->plano->gravarDaCompra($compra, $novo);
            }

            return;
        }

        $total = PlanoDeParcelasDaVenda::centavos($compra->final_total);
        $mudouTotal = $total !== $atual[0]['total'];
        $mudouPlano = $veio && self::resumo($novo) !== self::resumo($atual);
        if (! $mudouTotal && ! $mudouPlano) {
            return;
        }
        if ($this->temParcelaPaga($empresa, (int) $compra->id, $atual)) {
            throw new PlanoDeParcelasInvalido('Esta compra já tem parcela paga: o valor e as parcelas não mudam mais. Estorne o pagamento no Financeiro antes.');
        }
        if ($veio && $novo === []) {
            $this->plano->apagarDaCompra($compra);

            return;
        }
        $this->plano->gravarDaCompra($compra, $mudouPlano ? $novo : $this->mesmasDatas($atual, $total));
    }

    /**
     * Prop da tela. Nula com a chave desligada.
     *
     * @return array{plano: list<array{vencimento: string, valor: float, forma_pagamento: string}>, tem_paga: bool, pago: float}|null
     */
    public function props(int $businessId, ?int $compraId = null): ?array
    {
        if (! $this->regras->ligada($businessId, self::REGRA)) {
            return null;
        }
        $atual = $compraId === null ? [] : PlanoDeParcelasDaVenda::daVenda($businessId, $compraId);

        return [
            'plano' => array_map(fn (array $p) => ['vencimento' => $p['vencimento'], 'valor' => $p['centavos'] / 100, 'forma_pagamento' => $p['forma']], $atual),
            'tem_paga' => $atual !== [] && $this->temParcelaPaga($businessId, (int) $compraId, $atual),
            // Pago ao gravar a compra: as parcelas dividem o que falta.
            'pago' => $compraId === null ? 0.0 : $this->pagoNaCompra($businessId, $compraId) / 100,
        ];
    }

    /**
     * Pago depois da compra: o que baixou nas contas a pagar dela passa do que foi pago ao gravar (total − plano).
     *
     * @param  list<array{centavos: int, total: int}>  $plano
     */
    private function temParcelaPaga(int $businessId, int $compraId, array $plano): bool
    {
        $naCompra = $plano[0]['total'] - array_sum(array_column($plano, 'centavos'));
        if ($this->pagoNaCompra($businessId, $compraId) > $naCompra) {
            return true;
        }
        if (! Schema::hasTable('fin_titulos')) {
            return false;
        }
        $ids = $fronteira = DB::table('fin_titulos')->where('business_id', $businessId)->where('origem', 'compra')->where('origem_id', $compraId)
            ->whereNull('deleted_at')->pluck('id')->all();
        // A baixa em partes separa o que foi pago em outro lançamento, filho deste.
        for ($nivel = 0; $nivel < 12 && $fronteira !== []; $nivel++) {
            $fronteira = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('titulo_pai_id', $fronteira)
                ->whereNotIn('id', $ids)->whereNull('deleted_at')->pluck('id')->all();
            $ids = array_merge($ids, $fronteira);
        }

        // Agrupar com a devolução ao fornecedor também quita a parcela: conta como paga.
        return PlanoDeParcelasDaVenda::centavos(DB::table('fin_titulo_baixas')->where('business_id', $businessId)
            ->whereIn('titulo_id', $ids)->sum('valor_baixa')) > $naCompra;
    }

    private function pagoNaCompra(int $businessId, int $compraId): int
    {
        return PlanoDeParcelasDaVenda::centavos(DB::table('transaction_payments')->where('business_id', $businessId)
            ->where('transaction_id', $compraId)->selectRaw('COALESCE(SUM(IF(is_return = 1, -amount, amount)), 0) AS pago')->value('pago'));
    }

    /**
     * As mesmas datas com o total novo: partes iguais, e a última fecha o centavo.
     *
     * @param  list<array{centavos: int, vencimento: string, forma: string, conta: int|null, total: int}>  $atual
     * @return list<array<string, mixed>>
     */
    private function mesmasDatas(array $atual, int $total): array
    {
        $n = count($atual);
        $aPagar = $total - ($atual[0]['total'] - array_sum(array_column($atual, 'centavos')));
        $base = intdiv(max(0, $aPagar), $n);

        return array_map(fn (array $p, int $i) => [
            'valor' => PlanoDeParcelasDaVenda::reais($i === $n - 1 ? $aPagar - $base * ($n - 1) : $base),
            'vencimento' => $p['vencimento'], 'forma_pagamento' => $p['forma'], 'conta_bancaria_id' => $p['conta'],
        ], $atual, array_keys($atual));
    }

    /**
     * Vencimento, valor e forma de cada parcela, para saber se o plano mudou.
     *
     * @param  array<int, mixed>  $plano
     * @return list<array{string, int, string}>
     */
    private static function resumo(array $plano): array
    {
        return array_map(fn ($p) => is_array($p) ? [
            (string) ($p['vencimento'] ?? ''),
            isset($p['centavos']) ? (int) $p['centavos'] : PlanoDeParcelasDaVenda::centavos($p['valor'] ?? 0),
            (string) ($p['forma_pagamento'] ?? $p['forma'] ?? ''),
        ] : ['', 0, ''], array_values($plano));
    }
}
