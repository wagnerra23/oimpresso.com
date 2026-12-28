<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quanto a cliente deve hoje, venda a venda (UC-VLOJ-04..12). Só lê; tudo em centavos.
 *
 * Fonte única para o limite de crédito, o bloqueio por atraso e o "receber a dívida": os três olhavam só
 * `transaction_payments`, e o que entra pelo Financeiro (baixa no título) não passa por lá.
 *
 *  - Falta de cada venda = `PagamentoDaVendaPeloFinanceiro::saldos`: total menos o MAIOR entre o pago na
 *    venda e o recebido no Financeiro. O pagamento da venda já é espelhado como baixa; somar contaria em dobro.
 *  - Venda agrupada no Financeiro fica com falta zero; a dívida dela está na parcela do grupo.
 *  - Devolução: conta o que a loja AINDA deve à cliente. A que voltou em dinheiro não reduz a dívida da
 *    venda, e a que virou vale está no saldo dela.
 *  - Bonificação não é cobrada e fica fora.
 *
 * Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class DividaDoCliente
{
    public function __construct(private readonly PagamentoDaVendaPeloFinanceiro $financeiro) {}

    /** Dívida total, em reais: vendas em aberto + parcelas agrupadas − o que a loja deve por devolução. */
    public function total(int $businessId, int $contactId, ?int $exceto = null): float
    {
        $centavos = array_sum(array_column($this->vendasEmAberto($businessId, $contactId, $exceto), 'falta'))
            + $this->agrupado($businessId, $contactId) - $this->devidoPelaLoja($businessId, $contactId);

        return round($centavos / 100, 2);
    }

    /**
     * Vendas finais ainda não pagas e o que falta receber de cada uma.
     *
     * @return array<int, array{venda: Transaction, falta: int}> por id da venda
     */
    public function vendasEmAberto(int $businessId, int $contactId, ?int $exceto = null): array
    {
        $vendas = Transaction::query()
            ->where('business_id', $businessId)->where('contact_id', $contactId)
            ->where('type', 'sell')->where('status', 'final')
            ->where(fn ($q) => $q->whereNull('sub_type')->orWhere('sub_type', '!=', 'bonificacao'))
            ->where(fn ($q) => $q->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid'))
            ->when($exceto, fn ($q) => $q->where('id', '!=', $exceto))
            ->orderBy('transaction_date')->orderBy('id')->get()->keyBy('id');
        if ($vendas->isEmpty()) {
            return [];
        }
        $pago = DB::table('transaction_payments')->whereIn('transaction_id', $vendas->keys())
            ->groupBy('transaction_id')->selectRaw('transaction_id, SUM(IF(is_return = 1, -amount, amount)) AS pago')->pluck('pago', 'transaction_id');
        $totais = $vendas->map(fn (Transaction $v) => self::centavos($v->final_total))->all();
        $nucleo = [];
        foreach ($totais as $id => $total) {
            $nucleo[$id] = $total - self::centavos($pago[$id] ?? 0);
        }

        $saida = [];
        foreach ($this->financeiro->saldos($businessId, $nucleo, $totais) as $id => $falta) {
            $saida[$id] = ['venda' => $vendas[$id], 'falta' => max(0, $falta)];
        }

        return $saida;
    }

    /**
     * As vendas em aberto na ordem de receber: parcela que vence antes primeiro. A venda parcelada entra uma
     * vez por parcela em aberto; sem título (Financeiro desligado), vale o vencimento da venda. `titulo` e `pago_ate`
     * (até que dia a multa e os juros já foram recebidos) servem à cobrança do atraso.
     *
     * @return list<array{venda: Transaction, valor: int, vencimento: string, titulo: int|null, pago_ate: string|null}>
     */
    public function parcelas(int $businessId, int $contactId): array
    {
        $vendas = $this->vendasEmAberto($businessId, $contactId);
        $titulos = $vendas === [] ? collect() : $this->aReceber($businessId, $contactId)->groupBy('venda');
        $saida = [];
        foreach ($vendas as $id => ['venda' => $venda, 'falta' => $falta]) {
            if ($falta === 0) {
                continue;
            }
            $daVenda = $titulos->get($id) ?? collect();
            // Os títulos só mandam na divisão quando fecham com o que falta; senão a venda entra inteira.
            if ($daVenda->sum('aberto') === $falta) {
                foreach ($daVenda as $t) {
                    $saida[] = ['venda' => $venda, 'valor' => $t['aberto'], 'vencimento' => $t['vencimento'],
                        'titulo' => $t['id'], 'pago_ate' => $t['pago_ate']];
                }

                continue;
            }
            $saida[] = ['venda' => $venda, 'valor' => $falta,
                'vencimento' => $daVenda->min('vencimento') ?? $venda->getDueDateAttribute()->toDateString(), 'titulo' => null, 'pago_ate' => null];
        }
        usort($saida, fn ($a, $b) => [$a['vencimento'], $a['venda']->id] <=> [$b['vencimento'], $b['venda']->id]);

        return $saida;
    }

    /**
     * As parcelas de acordo em aberto (renegociação ou agrupamento). A dívida das vendas trocadas está nelas, e não nas
     * vendas: por isso não têm `venda`, e quem recebe dá a baixa no título (UC-VLOJ-631).
     *
     * @return list<array{venda: null, valor: int, vencimento: string, titulo: int, pago_ate: string|null, acordo: string}>
     */
    public function acordos(int $businessId, int $contactId): array
    {
        if (! $this->temFinanceiro()) {
            return [];
        }

        return array_values($this->titulosDaCliente($businessId, $contactId, 'receber')->where('origem_chave', 'like', 'agrupamento:%')
            ->orderBy('vencimento')->orderBy('id')->get(['id', 'numero', 'valor_aberto', 'vencimento', 'metadata'])
            ->map(fn (object $t) => ['venda' => null, 'valor' => self::centavos($t->valor_aberto), 'vencimento' => substr((string) $t->vencimento, 0, 10), 'titulo' => (int) $t->id,
                'pago_ate' => self::pagoAte($t->metadata), 'acordo' => (string) (((array) json_decode((string) $t->metadata, true))['descricao'] ?? "Parcela {$t->numero}")])
            ->filter(fn (array $p) => $p['valor'] > 0)->all());
    }

    /**
     * O que está vencido antes de `$limite`: parcelas das vendas e qualquer outra conta a receber da cliente.
     *
     * @return array{valor: int, desde: string}|null
     */
    public function vencido(int $businessId, int $contactId, string $limite): ?array
    {
        $vencidas = collect($this->parcelas($businessId, $contactId))
            ->map(fn (array $p) => ['aberto' => $p['valor'], 'vencimento' => $p['vencimento']]);
        $vencidas = $vencidas->concat($this->aReceber($businessId, $contactId)->where('venda', 0))
            ->filter(fn (array $p) => $p['vencimento'] < $limite && $p['aberto'] > 0);
        // A loja deve à cliente tanto quanto ou mais do que está vencido: não há atraso a cobrar.
        if ($vencidas->isEmpty() || $vencidas->sum('aberto') <= $this->devidoPelaLoja($businessId, $contactId)) {
            return null;
        }

        return ['valor' => (int) $vencidas->sum('aberto'), 'desde' => (string) $vencidas->min('vencimento')];
    }

    /** Saldo das parcelas que nasceram de agrupamento (negativo quando a loja é quem deve). */
    private function agrupado(int $businessId, int $contactId): int
    {
        if (! $this->temFinanceiro()) {
            return 0;
        }
        $soma = fn (string $tipo) => self::centavos($this->titulosDaCliente($businessId, $contactId, $tipo)
            ->where('origem_chave', 'like', 'agrupamento:%')->sum('valor_aberto'));

        return $soma('receber') - $soma('pagar');
    }

    /** O que a loja ainda deve à cliente por peça devolvida. */
    private function devidoPelaLoja(int $businessId, int $contactId): int
    {
        // Parcela a pagar da devolução ("abater", "parcela" e a devolução sem escolha).
        $aPagar = $this->temFinanceiro() ? self::centavos($this->titulosDaCliente($businessId, $contactId, 'pagar')
            ->where('origem_chave', 'like', 'devolucao\_venda%')->sum('valor_aberto')) : 0;

        // Devolução que não virou parcela a pagar: a antiga, já abatida do título em parte, ou loja sem Financeiro.
        $devolucoes = DB::table('transactions')->where('business_id', $businessId)->where('contact_id', $contactId)
            ->where('type', 'sell_return')->where('status', 'final')->where('payment_status', '!=', 'paid')->pluck('final_total', 'id');
        foreach ($devolucoes as $id => $total) {
            $resto = self::centavos($total)
                - self::centavos(DB::table('transaction_payments')->where('transaction_id', $id)->sum('amount'))
                - $this->tratadoNoFinanceiro($businessId, (int) $id);
            $aPagar += max(0, $resto);
        }

        return $aPagar;
    }

    /** Desta devolução, o que o Financeiro já lançou a pagar ou já abateu do título da venda. */
    private function tratadoNoFinanceiro(int $businessId, int $devolucaoId): int
    {
        if (! $this->temFinanceiro()) {
            return 0;
        }
        $lancado = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', '!=', 'cancelado')
            ->where(fn ($q) => $q->where('origem_chave', "devolucao_venda_sr:{$devolucaoId}")
                ->orWhere('origem_chave', 'like', "devolucao\_venda\_sr:{$devolucaoId}\_v%"))->sum('valor_total');
        $abatido = DB::table('fin_titulo_baixas as b')->leftJoin('fin_titulo_baixas as o', 'o.id', '=', 'b.estorno_de_id')
            ->where('b.business_id', $businessId)->where('b.meio_pagamento', 'compensacao')
            ->where(fn ($q) => $q->whereRaw('COALESCE(o.idempotency_key, b.idempotency_key) = ?', ["dv_{$devolucaoId}"])
                ->orWhereRaw('COALESCE(o.idempotency_key, b.idempotency_key) LIKE ?', ["dv\_{$devolucaoId}\_v%"]))->sum('b.valor_baixa');

        return self::centavos($lancado) + self::centavos($abatido);
    }

    /**
     * Contas a receber em aberto da cliente, com a venda de onde vieram (0 = não é de venda). O restante de
     * uma baixa em partes é lançamento `manual`; a venda dele é a do título de origem (`titulo_pai_id`).
     *
     * @return Collection<int, covariant array{id: int, venda: int, aberto: int, vencimento: string, pago_ate: string|null}>
     */
    private function aReceber(int $businessId, int $contactId): Collection
    {
        if (! $this->temFinanceiro()) {
            return collect();
        }
        $vendaDe = function (object $t) use ($businessId): int {
            for ($nivel = 0; $nivel < 12 && $t->origem !== 'venda' && $t->titulo_pai_id; $nivel++) {
                $pai = DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $t->titulo_pai_id)
                    ->first(['origem', 'origem_id', 'titulo_pai_id']);
                if ($pai === null) {
                    return 0;
                }
                $t = $pai;
            }

            return $t->origem === 'venda' ? (int) $t->origem_id : 0;
        };

        return $this->titulosDaCliente($businessId, $contactId, 'receber')
            ->get(['id', 'origem', 'origem_id', 'titulo_pai_id', 'valor_aberto', 'vencimento', 'metadata'])
            ->map(fn (object $t) => ['id' => (int) $t->id, 'venda' => $vendaDe($t), 'aberto' => self::centavos($t->valor_aberto),
                'vencimento' => substr((string) $t->vencimento, 0, 10),
                'pago_ate' => self::pagoAte($t->metadata)]);
    }

    private static function pagoAte(mixed $metadata): ?string
    {
        $ate = ((array) json_decode((string) $metadata, true))[AcrescimoPorAtraso::PAGO_ATE] ?? null;

        return is_string($ate) ? $ate : null;
    }

    private function titulosDaCliente(int $businessId, int $contactId, string $tipo): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulos')->where('business_id', $businessId)->where('cliente_id', $contactId)->where('tipo', $tipo)
            ->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at');
    }

    private function temFinanceiro(): bool
    {
        return Schema::hasTable('fin_titulos') && Schema::hasTable('fin_titulo_baixas');
    }

    private static function centavos(mixed $valor): int
    {
        return (int) round(((float) $valor) * 100);
    }
}
