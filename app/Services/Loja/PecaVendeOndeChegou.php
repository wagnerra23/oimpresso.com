<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A peça que entra numa loja passa a ser achada na venda de lá (chave `peca_vende_onde_chegou`, UC-VLOJ-750 a 752).
 *
 * A busca da venda só traz peça ligada à loja no cadastro (`product_locations`), e transferência, compra, contagem e troca
 * põem saldo sem criar essa ligação: a loja nova recebia a mercadoria e não vendia. `ProductUtil::updateProductQuantity`,
 * por onde todas elas passam, avisa aqui quando o saldo sobe. A ligação nunca é tirada por aqui: a loja que zerou continua
 * vendendo o que voltar.
 *
 * Tier 0: só peça e loja da mesma empresa.
 */
final class PecaVendeOndeChegou
{
    public const CHAVE = 'peca_vende_onde_chegou';

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function chegou(int $businessId, int $produto, int $loja): void
    {
        if (DB::table('product_locations')->where('product_id', $produto)->where('location_id', $loja)->exists() || ! $this->regras->ligada($businessId, self::CHAVE)) {
            return;
        }
        $this->ligar(DB::table('products as p')->join('business_locations as l', 'l.business_id', '=', 'p.business_id')
            ->where('p.business_id', $businessId)->where('p.id', $produto)->where('l.id', $loja)->select('p.id as produto', 'l.id as loja'));
    }

    /** Quantas peças à venda têm saldo em loja aberta e não aparecem na busca de lá (cada peça conta uma vez por loja). */
    public function paradas(int $businessId): int
    {
        return DB::query()->fromSub($this->comSaldoSemLigacao($businessId), 'x')->count();
    }

    /** Liga o que já tem saldo. Só no clique. Devolve quantas ligou. */
    public function ligarParadas(int $businessId): int
    {
        return $this->ligar($this->comSaldoSemLigacao($businessId));
    }

    private function comSaldoSemLigacao(int $businessId): Builder
    {
        return DB::table('variation_location_details as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->join('business_locations as l', fn ($j) => $j->on('l.id', '=', 'd.location_id')->on('l.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->where('l.is_active', 1)->whereNull('l.deleted_at')
            ->where('d.qty_available', '>', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('product_locations as pl')->whereColumn('pl.product_id', 'd.product_id')->whereColumn('pl.location_id', 'd.location_id'))
            ->distinct()->select('p.id as produto', 'l.id as loja');
    }

    /** Um INSERT só, que confere de novo na hora: a tabela não tem chave única, e ligação em dobro repetiria a peça nas listas. */
    private function ligar(Builder $pares): int
    {
        return DB::table('product_locations')->insertUsing(['product_id', 'location_id'], DB::query()->fromSub($pares, 'n')->select('n.produto', 'n.loja')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('product_locations as ja')->whereColumn('ja.product_id', 'n.produto')->whereColumn('ja.location_id', 'n.loja')));
    }
}
