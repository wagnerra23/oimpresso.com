<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Events\PlanoDeParcelasGravado;

/**
 * Plano de parcelas A RECEBER da Venda V3 (UC-V436).
 *
 * A V3 manda `parcelas_plano[]` com número, valor, vencimento, forma e conta de destino de cada
 * parcela ainda não recebida. A parcela já RECEBIDA vai como pagamento comum em `payment[]`, que é
 * dinheiro que entrou, e não entra aqui.
 *
 * ⚠️ TIER 0 — VALOR. A regra que protege o dinheiro é uma só e é conferida aqui, no servidor, em
 * centavos inteiros: pago na venda + soma do plano = total da venda. Se não fechar, a venda inteira
 * volta (exceção dentro da transação do store) — nada fica pela metade e nada é dividido por conta
 * própria. O `TituloAutoService` refaz os títulos a cada sincronização: pagamento que chega depois
 * abate as parcelas; se o TOTAL da venda mudar (`total_da_venda`), volta ao título único.
 *
 * Só o ramo `origem_tela` do `SellPosController@store` chama `gravar`. Venda sem `parcelas_plano`
 * segue byte a byte como antes.
 *
 * Tier 0 (ADR 0093): `business_id` em toda escrita e em toda consulta; conta de outra empresa recusa.
 */
class PlanoDeParcelasDaVenda
{
    public const TABELA = 'sell_parcelas';

    public const MAX_PARCELAS = 48;

    /**
     * Formas que o título a receber aceita. Espelho de `Titulo::FORMAS_PAGAMENTO` do Financeiro,
     * copiado aqui porque o núcleo não importa módulo; o contrato UC-V436 reprova se divergirem.
     */
    public const FORMAS_ACEITAS = [
        'dinheiro',
        'pix',
        'boleto',
        'cartao_credito',
        'cartao_debito',
        'transferencia',
        'cheque',
        'compensacao',
        'outro',
    ];

    /**
     * Grava o plano desta venda e sincroniza o Financeiro. `$plano` ausente ou vazio = no-op.
     *
     * @throws PlanoDeParcelasInvalido plano inválido ou que não fecha no total
     */
    public function gravar(Transaction $venda, mixed $plano): void
    {
        if (! is_array($plano) || $plano === []) {
            return;
        }
        if ($venda->type !== 'sell' || $venda->status !== 'final') {
            throw new PlanoDeParcelasInvalido('Plano de parcelas só vale para venda final.');
        }
        $this->persistir($venda, $plano, 'venda');
    }

    /**
     * Plano A PAGAR da compra (chave `parcelas_na_compra`): mesma tabela, mesma conta, títulos a pagar. Quem decide
     * quando pode mudar é o `ParcelasDaCompra`.
     *
     * @param  array<int, mixed>  $plano
     */
    public function gravarDaCompra(Transaction $compra, array $plano): void
    {
        if ($compra->type !== 'purchase' || $plano === []) {
            throw new PlanoDeParcelasInvalido('Plano de parcelas inválido para esta compra.');
        }
        $this->persistir($compra, $plano, 'compra');
    }

    /** A compra deixa de ter parcelas: o Financeiro volta a uma conta a pagar só. */
    public function apagarDaCompra(Transaction $compra): void
    {
        DB::table(self::TABELA)->where('business_id', (int) $compra->business_id)->where('transaction_id', $compra->id)->delete();
        event(new PlanoDeParcelasGravado($compra));
    }

    /** @param array<int, mixed> $plano */
    private function persistir(Transaction $venda, array $plano, string $nome): void
    {
        if (count($plano) > self::MAX_PARCELAS) {
            throw new PlanoDeParcelasInvalido('Plano com mais de ' . self::MAX_PARCELAS . ' parcelas.');
        }

        $businessId = (int) $venda->business_id;
        $linhas = [];
        $soma = 0;
        foreach (array_values($plano) as $i => $p) {
            $linhas[] = $l = $this->linha($businessId, (int) $venda->id, $i + 1, $p);
            $soma += $l['centavos'];
        }

        // Pago líquido: entradas menos o troco (`is_return`), como o updatePaymentStatus do core.
        $pagamentos = fn (int $troco) => self::centavos(DB::table('transaction_payments')
            ->where('business_id', $businessId)->where('transaction_id', $venda->id)
            ->where('is_return', $troco)->sum('amount'));
        $pago = $pagamentos(0) - $pagamentos(1);
        $total = self::centavos($venda->final_total);
        if ($pago + $soma !== $total) {
            throw new PlanoDeParcelasInvalido(sprintf(
                'O plano de parcelas não fecha no total%s: pago %s + parcelas %s ≠ total %s.',
                $nome === 'compra' ? ' da compra' : '', self::reais($pago), self::reais($soma), self::reais($total)
            ));
        }

        DB::table(self::TABELA)->where('business_id', $businessId)->where('transaction_id', $venda->id)->delete();
        $agora = now();
        DB::table(self::TABELA)->insert(array_map(fn (array $l) => [
            'business_id' => $businessId,
            'transaction_id' => (int) $venda->id,
            'numero' => $l['numero'],
            'total_da_venda' => self::reais($total),
            'valor' => self::reais($l['centavos']),
            'vencimento' => $l['vencimento'],
            'forma_pagamento' => $l['forma'],
            'conta_bancaria_id' => $l['conta'],
            'created_at' => $agora,
            'updated_at' => $agora,
        ], $linhas));

        // O Financeiro escuta e refaz os títulos da venda (um por parcela). O núcleo não importa o módulo.
        event(new PlanoDeParcelasGravado($venda));
    }

    /**
     * O plano gravado desta venda, em ordem. Vazio quando não há plano (ou a tabela não existe).
     *
     * @return list<array{numero: int, centavos: int, vencimento: string, forma: string, conta: int|null, total: int}>
     */
    public static function daVenda(int $businessId, int $transactionId): array
    {
        if (! Schema::hasTable(self::TABELA)) {
            return [];
        }

        return DB::table(self::TABELA)->where('business_id', $businessId)->where('transaction_id', $transactionId)
            ->orderBy('numero')->get()
            ->map(fn ($r) => [
                'numero' => (int) $r->numero,
                'centavos' => self::centavos($r->valor),
                'vencimento' => substr((string) $r->vencimento, 0, 10),
                'forma' => (string) $r->forma_pagamento,
                'conta' => $r->conta_bancaria_id === null ? null : (int) $r->conta_bancaria_id,
                'total' => self::centavos($r->total_da_venda),
            ])->values()->all();
    }

    /** Valor em reais (string ou número com ponto decimal) → centavos inteiros. */
    public static function centavos(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    public static function reais(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $c = abs($centavos);

        return sprintf('%s%d.%02d', $sinal, intdiv($c, 100), $c % 100);
    }

    /**
     * @return array{numero: int, centavos: int, vencimento: string, forma: string, conta: int|null}
     */
    private function linha(int $businessId, int $vendaId, int $numero, mixed $p): array
    {
        if (! is_array($p)) {
            throw new PlanoDeParcelasInvalido("Parcela {$numero} inválida.");
        }
        // Valor com ponto decimal e 2 casas, como o front manda (`submitSafe`). Nada de num_uf:
        // "1.000" seria lido como milhar (incidente de 2026-06-05).
        $valor = (string) ($p['valor'] ?? '');
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $valor) || self::centavos($valor) < 1) {
            throw new PlanoDeParcelasInvalido("Parcela {$numero}: valor inválido.");
        }
        $venc = (string) ($p['vencimento'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc) || ! checkdate((int) substr($venc, 5, 2), (int) substr($venc, 8, 2), (int) substr($venc, 0, 4))) {
            throw new PlanoDeParcelasInvalido("Parcela {$numero}: vencimento inválido.");
        }
        $forma = (string) ($p['forma_pagamento'] ?? '');
        if (! in_array($forma, self::FORMAS_ACEITAS, true)) {
            throw new PlanoDeParcelasInvalido("Parcela {$numero}: forma de pagamento não aceita.");
        }
        $conta = isset($p['conta_bancaria_id']) && $p['conta_bancaria_id'] !== '' ? (int) $p['conta_bancaria_id'] : null;
        if ($conta !== null && ! DB::table('fin_contas_bancarias')->where('business_id', $businessId)
            ->where('id', $conta)->whereNull('deleted_at')->exists()) {
            throw new PlanoDeParcelasInvalido("Parcela {$numero}: conta de destino não encontrada.");
        }

        return ['numero' => $numero, 'centavos' => self::centavos($valor), 'vencimento' => $venc, 'forma' => $forma, 'conta' => $conta];
    }
}
