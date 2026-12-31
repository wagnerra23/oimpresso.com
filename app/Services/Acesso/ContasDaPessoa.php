<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * As contas do Financeiro vistas pelas telas dos outros módulos (US-FIN-102), pela mesma regra da lista do Financeiro:
 * quem só vê a própria loja, com `por_loja` ligada, ou só os centros marcados em Segurança. Sem Financeiro, sem pessoa
 * na sessão (rotina, portal) ou com acesso a tudo, nada muda.
 *
 * O que dá para separar por conta passa por `limitar`. O que só faz sentido somando a empresa não se mostra: a rota leva
 * o middleware `SoComTodasAsContas`, e o pedaço de uma tela pergunta `limitada`.
 *
 * Receber não é ver: a cobrança que a pessoa já abriu na tela de trabalho (a consulta, a mensalidade do associado, a venda)
 * segue a permissão dessa tela. Fecham as listas de devedores, os totais e as planilhas.
 */
final class ContasDaPessoa
{
    /** @param  object|null  $pessoa  a da conversa ou da fila, quando não é a da sessão */
    public static function limitada(int $businessId, ?object $pessoa = null): bool
    {
        [$titulos, $quem] = self::quem($pessoa);

        return $titulos !== null && $titulos->limitada($businessId, $quem);
    }

    /** Vê a empresa inteira: todas as contas e, com a regra `conferir_loja` ligada, todas as lojas. */
    public static function veAEmpresaInteira(User $quem): bool
    {
        return ! self::limitada((int) $quem->business_id, $quem) && LojasPermitidas::de($quem) === null;
    }

    /**
     * Só para leitura que alguém vai ver. Regra do sistema (repasse, bloqueio, "já existe esta conta?") lê sem limite.
     *
     * @template T of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  T  $q
     * @param  string  $apelido  o de `fin_titulos` na consulta
     * @return T
     */
    public static function limitar(\Illuminate\Contracts\Database\Query\Builder $q, int $businessId, string $apelido = 'fin_titulos'): \Illuminate\Contracts\Database\Query\Builder
    {
        [$titulos, $quem] = self::quem();
        $so = $titulos?->restricao($businessId, $quem, $apelido);
        if ($so !== null) {
            $q->whereRaw("({$so})");
        }

        return $q;
    }

    /**
     * Das parcelas, as que a pessoa vê no Financeiro.
     *
     * @template T of array<string, mixed>
     *
     * @param  list<T>  $parcelas  cada uma com `titulo_id`
     * @return list<T>
     */
    public static function soAsDela(int $businessId, array $parcelas): array
    {
        if ($parcelas === [] || ! self::limitada($businessId)) {
            return $parcelas;
        }
        $dela = self::limitar(DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', array_column($parcelas, 'titulo_id')), $businessId)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter($parcelas, fn (array $p) => in_array((int) $p['titulo_id'], $dela, true)));
    }

    /** @return array{0: TitulosDaPessoa|null, 1: User|null} */
    private static function quem(?object $pessoa = null): array
    {
        $quem = $pessoa ?? auth()->user();

        return $quem instanceof User && app()->bound(TitulosDaPessoa::class) ? [app(TitulosDaPessoa::class), $quem] : [null, null];
    }
}
