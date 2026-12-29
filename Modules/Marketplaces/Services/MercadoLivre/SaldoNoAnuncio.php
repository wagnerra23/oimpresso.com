<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services\MercadoLivre;

use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SaldoDoCanal;
use App\Variation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Services\ComposicaoDoKit;
use Modules\Marketplaces\Services\ContasVendedor;
use Modules\Marketplaces\Services\MarketplacesAcesso;
use RuntimeException;

/**
 * Leva o saldo da loja para o anúncio do Mercado Livre (caso M32, UC-VLOJ-437 a 439). Só com a chave
 * `saldo_no_mercado_livre`, o pacote do módulo, a conta ativa e o local de venda escolhido.
 *
 * Só LÊ o estoque do ERP e só muda `available_quantity`. O anúncio é lido antes, para:
 *  - confirmar que é do vendedor desta conta;
 *  - não mexer no que está no Full, onde quem conta a peça é o Mercado Livre;
 *  - casar cada variação pelo SKU (atributo SELLER_SKU). O PUT leva o id de TODAS as variações: a que ficasse de fora
 *    seria apagada do anúncio, com o histórico de vendas.
 *
 * Tier 0: job sem sessão; a empresa vai explícita em toda consulta.
 */
class SaldoNoAnuncio
{
    public function __construct(private ContasVendedor $contas, private SaldoDoCanal $saldo, private RegrasDaLoja $regras, private MarketplacesAcesso $acesso, private ComposicaoDoKit $composicao) {}

    public function ligado(int $businessId): bool
    {
        return $this->regras->ligada($businessId, SaldoDoCanal::CHAVE_ML) && $this->acesso->pacoteAtivo($businessId);
    }

    /**
     * Quanto iria agora, por SKU. A tela mostra antes de ligar.
     *
     * @return array<string, int>
     */
    public function quantidades(Anuncio $anuncio, int $local): array
    {
        $biz = (int) $anuncio->business_id;
        // UC-VLOJ-820: o kit não tem saldo próprio (Util::temSaldoProprio); a conta dele é a dos componentes.
        $doKit = Variation::query()->where('product_id', $anuncio->product_id)
            ->whereHas('product', fn ($q) => $q->where('business_id', $biz)->where('type', 'combo'))->first();
        if ($doKit !== null) {
            $kits = $this->kitsPossiveis($biz, $doKit, $local);

            return $kits === null ? [] : [(string) $doKit->sub_sku => $kits];
        }
        $variacoes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('p.id', $anuncio->product_id)
            ->where('p.enable_stock', 1)->whereNull('v.deleted_at')->when($anuncio->variation_id, fn ($q) => $q->where('v.id', $anuncio->variation_id))->pluck('v.sub_sku', 'v.id');
        $saida = [];
        foreach ($variacoes as $id => $sku) {
            $fisico = (float) DB::table('variation_location_details')->where('variation_id', $id)->where('location_id', $local)->sum('qty_available');
            // O Mercado Livre só vende peça inteira.
            $saida[(string) $sku] = (int) floor(max(0.0, $this->saldo->paraEnviar($biz, 'mercado_livre', $local, (int) $id, $fisico)));
        }

        return $saida;
    }

    /**
     * Quantos kits dá para montar: o componente mais escasso manda. A margem de segurança e as reservas saem de cada
     * componente, antes da divisão. Nulo quando nenhum componente controla estoque. Kit que o pedido recusaria
     * (sem composição) vai com zero, para o Mercado Livre não vender o que não entra.
     */
    private function kitsPossiveis(int $biz, Variation $kit, int $local): ?int
    {
        $componentes = $this->composicao->porUnidade($biz, $kit);
        if (is_string($componentes)) {
            return 0;
        }
        $menor = null;
        // O mesmo componente em duas linhas da composição sai do mesmo saldo.
        foreach (collect($componentes)->where('enable_stock', true)->groupBy('variation_id') as $id => $linhas) {
            $fisico = (float) DB::table('variation_location_details')->where('variation_id', $id)->where('location_id', $local)->sum('qty_available');
            $livre = max(0.0, $this->saldo->paraEnviar($biz, 'mercado_livre', $local, (int) $id, $fisico));
            // round antes do piso: 0,3 ÷ 0,1 dá 2,9999… em ponto flutuante.
            $kits = (int) floor(round($livre / (float) $linhas->sum('quantity'), 6));
            $menor = $menor === null ? $kits : min($menor, $kits);
        }

        return $menor;
    }

    /** Envia. Devolve o que houve de errado, ou nulo. Exceção = falha que vale tentar de novo. */
    public function enviar(Anuncio $anuncio): ?string
    {
        $biz = (int) $anuncio->business_id;
        // SUPERADMIN: job sem sessão; a empresa vai explícita na consulta.
        $conta = ContaVendedor::withoutGlobalScopes()->where('business_id', $biz)->where('id', $anuncio->account_id)->first();
        if ($conta === null || $conta->status !== ContaVendedor::STATUS_ATIVA || ! $conta->location_id) {
            return $this->anotar($anuncio, 'Conta do Mercado Livre desconectada ou sem local de venda escolhido.');
        }
        $quantidades = $this->quantidades($anuncio, (int) $conta->location_id);
        if ($quantidades === []) {
            return $this->anotar($anuncio, 'O produto não controla estoque.');
        }
        $base = (string) Marketplace::query()->where('id', $conta->marketplace_id)->value('api_base_url');
        $http = Http::withToken($this->contas->tokenValido($conta))->acceptJson()->timeout(15);
        $endereco = $base.'/items/'.rawurlencode((string) $anuncio->item_id_external);

        $item = $this->pedir($http, 'get', $endereco, ['include_attributes' => 'all'], $conta);
        if (is_string($item)) {
            return $this->anotar($anuncio, $item);
        }
        if ((string) ($item['seller_id'] ?? '') !== (string) $conta->seller_id_external) {
            return $this->anotar($anuncio, 'Este anúncio não é da conta conectada.');
        }
        if (($item['shipping']['logistic_type'] ?? null) === 'fulfillment') {
            return $this->anotar($anuncio, 'O estoque deste anúncio está no Full: quem controla é o Mercado Livre.');
        }
        $corpo = $this->corpo((array) ($item['variations'] ?? []), $quantidades);
        if (is_string($corpo)) {
            return $this->anotar($anuncio, $corpo);
        }
        $resposta = $this->pedir($http, 'put', $endereco, $corpo, $conta);
        if (is_string($resposta)) {
            return $this->anotar($anuncio, $resposta);
        }
        $anuncio->forceFill(['stock_marketplace' => array_sum($quantidades), 'last_sync_at' => now(), 'sync_error' => null])->save();

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $variacoes  as do anúncio
     * @param  array<string, int>  $quantidades  SKU => peças
     * @return array<string, mixed>|string
     */
    private function corpo(array $variacoes, array $quantidades): array|string
    {
        if ($variacoes === []) {
            return count($quantidades) === 1 ? ['available_quantity' => reset($quantidades)]
                : 'O anúncio não tem variações e o produto tem mais de um tamanho ou cor: ligue o anúncio a um tamanho só.';
        }
        $casadas = 0;
        $linhas = [];
        foreach ($variacoes as $v) {
            $sku = collect((array) ($v['attributes'] ?? []))->firstWhere('id', 'SELLER_SKU')['value_name'] ?? null;
            $linha = ['id' => $v['id']]; // sem casar, vai só o id: fica como está, e não é apagada
            if ($sku !== null && isset($quantidades[(string) $sku])) {
                $linha['available_quantity'] = $quantidades[(string) $sku];
                $casadas++;
            }
            $linhas[] = $linha;
        }

        return $casadas > 0 ? ['variations' => $linhas] : 'Nenhuma variação do anúncio tem o SKU de um tamanho do produto. Preencha o SKU no anúncio.';
    }

    /** @return array<string, mixed>|string a resposta, ou a recusa em português */
    private function pedir(PendingRequest $http, string $verbo, string $endereco, array $dados, ContaVendedor $conta): array|string
    {
        $r = $http->{$verbo}($endereco, $dados);
        if ($r->status() === 401) {
            $conta->forceFill(['status' => ContaVendedor::STATUS_TOKEN_EXPIRADO])->save();

            return 'O Mercado Livre recusou o acesso da conta: conecte de novo.';
        }
        if ($r->status() === 429 || $r->serverError()) {
            throw new RuntimeException('Mercado Livre devolveu HTTP '.$r->status().' ao enviar o saldo.');
        }
        if (! $r->successful()) {
            return 'O Mercado Livre recusou o saldo (HTTP '.$r->status().').';
        }

        return (array) $r->json();
    }

    private function anotar(Anuncio $anuncio, string $erro): string
    {
        $anuncio->forceFill(['sync_error' => $erro])->save();

        return $erro;
    }
}
