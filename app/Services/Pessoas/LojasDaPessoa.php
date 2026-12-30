<?php

declare(strict_types=1);

namespace App\Services\Pessoas;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Loja\RegrasDaLoja;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Dívida de cliente e fornecedor só da própria loja (US-FIN-107, função `por_loja` do Financeiro). Condição SQL sobre
 * `transactions`: quem só tem acesso a algumas lojas vê e recebe só as vendas e compras delas. O saldo de abertura do cadastro
 * é da empresa e continua à vista. A regra `conferir_loja` (Segurança) limita do mesmo jeito. Com as duas desligadas, ou com
 * acesso a todas as lojas, a condição não limita nada.
 *
 * Quem tem centro de custo marcado em Segurança vê na dívida do cliente só as vendas e compras cujas contas ela vê no Financeiro.
 * Receber ou pagar uma conta que ela já abriu segue a tela dessa conta: por isso `deOutra` só olha a loja.
 *
 * Com o crediário da loja ligado o cliente paga em qualquer loja: aí a dívida inteira aparece e pode ser recebida.
 */
final class LojasDaPessoa
{
    public static function sql(string $apelido = 'transactions'): string
    {
        $lojas = self::lojas();
        $partes = array_filter([$lojas === null ? null : "{$apelido}.location_id IN (".implode(',', $lojas).')', self::centro($apelido)]);

        return $partes === [] ? '1 = 1' : '(('.implode(') AND (', $partes).") OR {$apelido}.type = 'opening_balance')";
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

    /** A venda ou compra fica fora da dívida que a pessoa vê: é de outra loja ou de um centro que não é dela. */
    public static function foraDaDivida(object $transacao): bool
    {
        if (self::deOutra($transacao)) {
            return true;
        }
        $id = (int) ($transacao->id ?? 0);
        $centro = $id > 0 && ($transacao->type ?? null) !== 'opening_balance' ? self::centro('transactions') : null;

        return $centro !== null && ! DB::table('transactions')->where('id', $id)->whereRaw("({$centro})")->exists();
    }

    /** A pessoa só alcança algumas lojas ou centros. O que não tem loja, como a parcela de um acordo, não é dela. */
    public static function limitada(): bool
    {
        return self::lojas() !== null || self::centro('transactions') !== null;
    }

    private static function centro(string $apelido): ?string
    {
        $quem = auth()->user();
        if (! $quem instanceof User || ! app()->bound(TitulosDaPessoa::class)) {
            return null;
        }
        $so = app(TitulosDaPessoa::class)->vendasDoCentro((int) $quem->business_id, $quem, $apelido);

        return $so === null || app(RegrasDaLoja::class)->ligada((int) $quem->business_id, 'crediario') ? null : $so;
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
