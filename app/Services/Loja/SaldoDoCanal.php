<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Events\SaldoLivreMudou;
use Illuminate\Support\Facades\DB;

/**
 * Quantas peças o canal de venda pode oferecer (casos G09 e M32, UC-VLOJ-435 a 439).
 *
 * Com a chave `estoque_de_seguranca`:
 *   para o canal = saldo (do local do canal, ou de todas as lojas) − o que está reservado para clientes − as peças guardadas.
 * Nunca menos que zero. A reserva de um pedido do próprio site não desconta: aquele pedido já baixou o saldo do canal na
 * venda, e descontar de novo tiraria a mesma peça duas vezes. Desligada, o canal recebe o saldo cheio, como sempre.
 *
 * Tier 0: empresa sempre explícita.
 */
final class SaldoDoCanal
{
    public const CHAVE = 'estoque_de_seguranca';

    public const CHAVE_ML = 'saldo_no_mercado_livre';

    public const CANAIS = ['woocommerce' => 'Loja virtual (WooCommerce)', 'mercado_livre' => 'Mercado Livre'];

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::CHAVE);
    }

    /** @param  float  $saldo  o saldo do local do canal, já lido por quem chama */
    public function paraEnviar(int $biz, string $canal, int $local, int $variacao, float $saldo): float
    {
        $fora = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz); // US-ESTOQUE-020: o canal não oferece o que não vende
        if (in_array($local, $fora, true)) {
            return 0.0;
        }
        if (! $this->ligada($biz)) {
            return $saldo;
        }
        $c = $this->config($biz, $canal);
        $lojas = [$local];
        if ($c['todas_as_lojas']) {
            $lojas = DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')->whereNotIn('id', $fora)->pluck('id')->map(fn ($i) => (int) $i)->all();
            $saldo = (float) DB::table('variation_location_details')->where('variation_id', $variacao)->whereIn('location_id', $lojas)->sum('qty_available');
        }
        $reservado = (float) DB::table('stock_reservations as r')->where('r.business_id', $biz)->where('r.variation_id', $variacao)->whereIn('r.location_id', $lojas)->where('r.status', 'active')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('loja_separacao_itens as i')->join('loja_separacoes as s', 's.id', '=', 'i.separacao_id')
                ->whereColumn('i.reserva_id', 'r.id')->where('s.origem', 'site'))->sum('r.qty_reserved');

        return max(0.0, round($saldo - $reservado - $c['guardar'], 4));
    }

    /** @return array{guardar: int, todas_as_lojas: bool} */
    public function config(int $biz, string $canal): array
    {
        $c = DB::table('loja_canais')->where('business_id', $biz)->where('canal', $canal)->first();

        return ['guardar' => (int) ($c->guardar ?? 0), 'todas_as_lojas' => (bool) ($c->todas_as_lojas ?? false)];
    }

    public function salvar(int $biz, string $canal, int $guardar, bool $todas, int $userId): void
    {
        // O pedido entra como venda no local do canal. Oferecer peça que está em outra loja só funciona se esse local puder
        // vender sem ter a peça na hora; sem isso o pedido pago seria recusado na entrada.
        $pos = json_decode((string) DB::table('business')->where('id', $biz)->value('pos_settings'), true);
        if ($todas && empty($pos['allow_overselling'])) {
            throw new LojaException('Para somar todas as lojas, ligue antes "Permitir vender sem estoque" nas configurações da venda: o pedido entra no local do canal, que pode não ter a peça.');
        }
        DB::table('loja_canais')->upsert([['business_id' => $biz, 'canal' => $canal, 'guardar' => $guardar, 'todas_as_lojas' => $todas, 'updated_by' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'canal'], ['guardar', 'todas_as_lojas', 'updated_by', 'updated_at']);
    }

    /** @param  list<int>  $produtos */
    public function reservaMudou(int $biz, array $produtos): void
    {
        if ($produtos !== [] && $this->ligada($biz)) {
            event(new SaldoLivreMudou($biz, array_values(array_unique($produtos))));
        }
    }
}
