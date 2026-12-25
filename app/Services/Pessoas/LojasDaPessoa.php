<?php

declare(strict_types=1);

namespace App\Services\Pessoas;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Loja\RegrasDaLoja;
use App\User;

/**
 * Dívida de cliente e fornecedor só da própria loja (US-FIN-107, função `por_loja` do Financeiro). Condição SQL sobre
 * `transactions`: quem só tem acesso a algumas lojas vê e recebe só as vendas e compras delas. O saldo de abertura do cadastro
 * é da empresa e continua à vista. A regra `conferir_loja` (Segurança) limita do mesmo jeito. Com as duas desligadas, ou com
 * acesso a todas as lojas, a condição não limita nada.
 *
 * Com o crediário da loja ligado o cliente paga em qualquer loja: aí a dívida inteira aparece e pode ser recebida.
 */
final class LojasDaPessoa
{
    public static function sql(string $apelido = 'transactions'): string
    {
        $lojas = self::lojas();

        return $lojas === null ? '1 = 1' : "({$apelido}.location_id IN (".implode(',', $lojas).") OR {$apelido}.type = 'opening_balance')";
    }

    /** A venda, compra ou despesa é de uma loja que a pessoa não alcança? */
    public static function deOutra(object $transacao): bool
    {
        $loja = (int) ($transacao->location_id ?? 0);
        if ($loja <= 0 || ($transacao->type ?? null) === 'opening_balance') {
            return false; // sem ler o banco: dentro de uma transação, a primeira leitura fixa a foto antes da fila (UC-VLOJ-623)
        }
        $lojas = self::lojas();

        return $lojas !== null && ! in_array($loja, $lojas, true);
    }

    /** A pessoa só alcança algumas lojas. O que não tem loja, como a parcela de um acordo, não é dela. */
    public static function limitada(): bool
    {
        return self::lojas() !== null;
    }

    /** @return list<int>|null null = todas */
    private static function lojas(): ?array
    {
        $quem = auth()->user();

        if (! $quem instanceof User) {
            return null;
        }
        $daFuncao = app()->bound(TitulosDaPessoa::class) ? app(TitulosDaPessoa::class)->lojasDaDivida((int) $quem->business_id, $quem) : null;
        $daRegra = $daFuncao === null && ! app(RegrasDaLoja::class)->ligada((int) $quem->business_id, 'crediario') ? LojasPermitidas::de($quem) : null;

        return $daFuncao ?? ($daRegra === null ? null : [0, ...$daRegra]);
    }
}
