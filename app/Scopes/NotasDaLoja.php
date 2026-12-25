<?php

declare(strict_types=1);

namespace App\Scopes;

use Illuminate\Contracts\Database\Query\Builder as Consulta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Com a regra `conferir_loja`, quem é de uma loja vê nas telas e na leitura do aplicativo só as notas dela (US-USER-004).
 *
 * Quem liga é o `LojaPermitida`, em pedido de leitura: emissão, cancelamento, numeração, fila e comando seguem vendo a empresa toda.
 * Nota sem venda e sem loja continua à vista, como nas outras listas.
 */
final class NotasDaLoja implements Scope
{
    /** Onde o pedido guarda as lojas da pessoa. */
    public const PEDIDO = 'notas_so_das_lojas';

    /** Tabelas com loja própria, além da do lançamento. */
    private const COM_LOJA = ['nfe_emissoes'];

    /** @return list<int>|null null = sem limite neste pedido */
    public static function lojas(): ?array
    {
        return request()->attributes->get(self::PEDIDO);
    }

    public function apply(Builder $builder, Model $model): void
    {
        self::limitar($builder, $model->getTable());
    }

    /** @param  string  $n  a tabela, ou o apelido dela na consulta */
    public static function limitar(Consulta $q, string $tabela, ?string $n = null): void
    {
        $lojas = self::lojas();
        if ($lojas === null) {
            return;
        }
        $n ??= $tabela;
        $temLoja = in_array($tabela, self::COM_LOJA, true);
        $q->where(function ($q) use ($n, $lojas, $temLoja): void {
            $q->where(function ($q) use ($n, $lojas, $temLoja): void {
                $q->whereNotExists(fn ($t) => $t->from('transactions as da_nota')->whereColumn('da_nota.id', "{$n}.transaction_id")->whereColumn('da_nota.business_id', "{$n}.business_id")
                    ->whereNotNull('da_nota.location_id')->whereNotIn('da_nota.location_id', $lojas)
                    // Transferência tem dois lados: quem é de um deles vê.
                    ->whereNotExists(fn ($o) => $o->from('transactions as outro_lado')->whereColumn('outro_lado.business_id', 'da_nota.business_id')->whereIn('outro_lado.location_id', $lojas)
                        ->whereIn('da_nota.type', ['sell_transfer', 'purchase_transfer'])
                        ->where(fn ($o) => $o->whereColumn('outro_lado.transfer_parent_id', 'da_nota.id')->orWhereColumn('outro_lado.id', 'da_nota.transfer_parent_id'))));
                if ($temLoja) {
                    $q->where(fn ($q) => $q->whereNotNull("{$n}.transaction_id")->orWhereNull("{$n}.location_id"));
                }
            });
            if ($temLoja) {
                $q->orWhereIn("{$n}.location_id", $lojas);
            }
        });
    }
}
