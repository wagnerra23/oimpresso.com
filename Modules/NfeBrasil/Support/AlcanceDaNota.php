<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

use App\Transaction;
use App\User;
use Closure;

/**
 * De qual venda a pessoa pode ver ou emitir a nota: a mesma regra de abrir e imprimir a venda
 * ({@see Transaction::scopeQueImprimePara()}). Quem só vê as próprias vendas só alcança as notas delas, mais a que ela mesma
 * lançou no caixa e a do reparo que ela vê. Quem não é limitado nas vendas não muda.
 *
 * NÃO filtra empresa nem loja: a empresa é de quem chama (ADR 0093), e a loja, do middleware `LojaPermitida`.
 */
final class AlcanceDaNota
{
    /** Quem abre as notas da empresa inteira no painel Fiscal: a nota já emitida continua à vista. */
    private const VE_TODAS_AS_NOTAS = ['fiscal.nfe.view', 'nfebrasil.consult.view'];

    /** Para `->tap(...)` numa consulta de `Transaction`: prévia, separação e emissão. */
    public static function venda(?User $quem): Closure
    {
        return function ($consulta) use ($quem): void {
            if ($quem !== null) {
                $consulta->queImprimePara($quem);
            }
        };
    }

    /** A venda existe na empresa e a pessoa a alcança. */
    public static function alcanca(int $businessId, int $transactionId, ?User $quem): bool
    {
        return Transaction::where('business_id', $businessId)->whereKey($transactionId)->tap(self::venda($quem))->exists();
    }

    /** O mesmo, para ler as notas já emitidas da venda. */
    public static function alcancaAsNotas(int $businessId, int $transactionId, ?User $quem): bool
    {
        return $quem === null || self::veTodasAsNotas($quem) || self::alcanca($businessId, $transactionId, $quem);
    }

    /**
     * Para `->tap(...)` numa consulta de `NfeEmissao`: notas já emitidas (lista, situação, DANFE, XML e e-mail). Nota sem venda
     * só aparece para quem vê todas.
     */
    public static function notas(int $businessId, ?User $quem): Closure
    {
        return function ($consulta) use ($businessId, $quem): void {
            if ($quem === null || self::veTodasAsNotas($quem)) {
                return;
            }
            $consulta->whereIn('transaction_id', Transaction::query()->select('transactions.id')->where('transactions.business_id', $businessId)->tap(self::venda($quem)));
        };
    }

    private static function veTodasAsNotas(User $quem): bool
    {
        if (! Transaction::soVeAsPropriasVendas($quem)) {
            return true;
        }
        foreach (self::VE_TODAS_AS_NOTAS as $permissao) {
            if ($quem->can($permissao)) {
                return true;
            }
        }

        return false;
    }
}
