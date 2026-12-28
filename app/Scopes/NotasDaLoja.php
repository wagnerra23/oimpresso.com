<?php

declare(strict_types=1);

namespace App\Scopes;

use Illuminate\Contracts\Database\Query\Builder as Consulta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\DB;

/**
 * Com a regra `conferir_loja`, quem é de uma loja vê nas telas e na leitura do aplicativo só as notas dela, e na gráfica só as
 * ordens dela (US-USER-004).
 *
 * Quem liga é o `LojaPermitida`, em pedido de leitura: emissão, cancelamento, numeração, fila e comando seguem vendo a empresa toda.
 * Nota sem venda e sem loja continua à vista, como nas outras listas.
 */
final class NotasDaLoja implements Scope
{
    /** Onde o pedido guarda as lojas da pessoa. */
    public const PEDIDO = 'notas_so_das_lojas';

    /** Tabela com loja própria, além da do lançamento => a coluna. */
    private const COM_LOJA = ['nfe_emissoes' => 'location_id', 'comvis_os' => 'producao_location_id'];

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
        $temLoja = isset(self::COM_LOJA[$tabela]);
        $propria = $n.'.'.(self::COM_LOJA[$tabela] ?? '');
        $q->where(function ($q) use ($n, $lojas, $temLoja, $propria): void {
            $q->where(function ($q) use ($n, $lojas, $temLoja, $propria): void {
                $q->whereNotExists(fn ($t) => $t->from('transactions as da_nota')->whereColumn('da_nota.id', "{$n}.transaction_id")->whereColumn('da_nota.business_id', "{$n}.business_id")
                    ->whereNotNull('da_nota.location_id')->whereNotIn('da_nota.location_id', $lojas)
                    // Transferência tem dois lados: quem é de um deles vê.
                    ->whereNotExists(fn ($o) => $o->from('transactions as outro_lado')->whereColumn('outro_lado.business_id', 'da_nota.business_id')->whereIn('outro_lado.location_id', $lojas)
                        ->whereIn('da_nota.type', ['sell_transfer', 'purchase_transfer'])
                        ->where(fn ($o) => $o->whereColumn('outro_lado.transfer_parent_id', 'da_nota.id')->orWhereColumn('outro_lado.id', 'da_nota.transfer_parent_id'))));
                if ($temLoja) {
                    $q->where(fn ($q) => $q->whereNotNull("{$n}.transaction_id")->orWhereNull($propria));
                }
            });
            if ($temLoja) {
                $q->orWhereIn($propria, $lojas);
            }
        });
    }

    /**
     * O que é parte de uma ordem da gráfica segue a ordem; sem ordem, continua à vista.
     *
     * @param  string  $coluna  a coluna com o número da ordem
     */
    public static function limitarPelaOs(Consulta $q, string $coluna, int $businessId): void
    {
        if (self::lojas() !== null) {
            $q->where(fn ($q) => $q->whereNull($coluna)->orWhereIn($coluna, self::ordens($businessId)->select('da_loja.id')));
        }
    }

    /** Etapa ou evento da linha de produção: `os_tipo` diz se a ordem é da gráfica ou da fábrica, e ele segue a ordem. */
    public static function limitarDaProducao(Consulta $q, int $businessId): void
    {
        if (self::lojas() !== null) {
            $q->where(fn ($q) => $q->whereNotIn('os_tipo', ['comvis_os', 'pcp_ordem'])
                ->orWhere(fn ($q) => $q->where('os_tipo', 'comvis_os')->whereIn('os_id', self::ordens($businessId)->select('da_loja.id')))
                ->orWhere(fn ($q) => $q->where('os_tipo', 'pcp_ordem')->whereIn('os_id', DB::table('pcp_ordens as da_fabrica')->where('da_fabrica.business_id', $businessId)
                    ->tap(fn ($q) => self::limitar($q, 'pcp_ordens', 'da_fabrica'))->select('da_fabrica.id'))));
        }
    }

    /** Orçamento que ainda não virou ordem é da empresa; o que virou segue a ordem. Visita sem orçamento continua à vista. */
    public static function limitarOrcamentos(Consulta $q, string $coluna, int $businessId): void
    {
        if (self::lojas() !== null) {
            $q->where(fn ($q) => $q->whereNull($coluna)->orWhereIn($coluna, self::ordens($businessId)->whereNotNull('da_loja.orcamento_id')->select('da_loja.orcamento_id'))
                ->orWhereNotIn($coluna, DB::table('comvis_os')->where('business_id', $businessId)->whereNotNull('orcamento_id')->select('orcamento_id')));
        }
    }

    private static function ordens(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('comvis_os as da_loja')->where('da_loja.business_id', $businessId)->tap(fn ($q) => self::limitar($q, 'comvis_os', 'da_loja'));
    }
}
