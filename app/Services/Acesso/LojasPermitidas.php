<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lojas que a pessoa alcança quando a empresa liga a regra `conferir_loja`. Desligada, nada é limitado. */
final class LojasPermitidas
{
    /** Onde uma loja deixa movimento: tabela => [coluna da loja, a tabela é de um módulo]. A primeira quase sempre já responde. */
    private const MOVIMENTO = [
        'transactions' => ['location_id', false], 'cash_registers' => ['location_id', false], 'variation_location_details' => ['location_id', false],
        'repair_job_sheets' => ['location_id', true], 'oficina_os_fichas' => ['location_id', true], 'comvis_os' => ['producao_location_id', true],
    ];

    /**
     * As lojas que limitam a pessoa: o ponto único do limite por loja, para `conferir_loja` e para a função `por_loja` do
     * Financeiro. Quem chama já conferiu se a regra está ligada.
     *
     * Empresa de uma loja só não limita ninguém: ver `umaLojaSo`.
     *
     * @return list<int>|null null = sem limite
     */
    public static function daPessoa(User $quem, int $businessId): ?array
    {
        $lojas = $quem->permitted_locations($businessId);
        if ($lojas === 'all' || self::umaLojaSo($businessId)) {
            return null;
        }

        return array_map('intval', (array) $lojas);
    }

    /**
     * A empresa tem uma loja ativa, e nenhuma loja desativada ou apagada com movimento. Se houver uma, o limite continua: a loja
     * fechada segue só para quem a tem marcada no cadastro, e quem era só dela não passa a ver a outra.
     *
     * Movimento é qualquer linha da loja em `MOVIMENTO`. Venda, compra, despesa, transferência e ajuste de estoque são
     * lançamentos, e a conta do Financeiro tira a loja do lançamento dela. O que as três primeiras não pegam é a ordem de serviço
     * ainda sem venda. Tudo é lido do banco a cada pedido, então ao ativar ou usar outra loja o limite volta na hora. Na empresa
     * que nunca fechou loja é uma leitura só; nas outras, quase sempre a do lançamento, pelo índice da loja, já responde.
     */
    private static function umaLojaSo(int $businessId): bool
    {
        [$ativas, $fechadas] = DB::table('business_locations')->where('business_id', $businessId)->get(['id', 'is_active', 'deleted_at'])
            ->partition(fn (object $l): bool => (int) $l->is_active === 1 && $l->deleted_at === null);
        if ($ativas->count() !== 1) {
            return false;
        }
        $ids = $fechadas->pluck('id')->all();
        foreach ($ids === [] ? [] : self::MOVIMENTO as $tabela => [$coluna, $deModulo]) {
            if ((! $deModulo || Schema::hasTable($tabela)) && DB::table($tabela)->when($deModulo, fn ($q) => $q->where('business_id', $businessId))->whereIn($coluna, $ids)->exists()) {
                return false;
            }
        }

        return true;
    }

    /** @return list<int>|null null = sem limite */
    public static function de(?User $quem = null): ?array
    {
        $quem ??= auth()->user();
        if (! $quem instanceof User || ! app(RegrasDaEmpresa::class)->vale('conferir_loja', (int) $quem->business_id)) {
            return null;
        }

        return self::daPessoa($quem, (int) $quem->business_id);
    }

    /**
     * Para as somas que recebem `$permitted_locations`: null = sem limite; sem loja nenhuma, nada soma.
     *
     * @return non-empty-list<int>|null
     */
    public static function paraSomar(?User $quem = null): ?array
    {
        $lojas = self::de($quem);

        return $lojas === [] ? [0] : $lojas;
    }

    /**
     * Para `->tap(...)` numa consulta. O que não é de loja nenhuma, como saldo de abertura, continua à vista.
     *
     * @return \Closure(mixed): void
     */
    public static function limite(string $coluna = 'transactions.location_id', ?User $quem = null): \Closure
    {
        $lojas = self::de($quem);

        return function ($consulta) use ($lojas, $coluna): void {
            if ($lojas !== null) {
                $consulta->where(fn ($q) => $q->whereIn($coluna, $lojas)->orWhereNull($coluna));
            }
        };
    }
}
