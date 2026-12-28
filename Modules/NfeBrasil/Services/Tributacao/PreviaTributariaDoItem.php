<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;

/**
 * Prévia read-only da tributação de UM item: o que a NF-e destacaria para este produto, nesta
 * quantidade e valor, para esta UF de destino.
 *
 * NÃO calcula nada próprio: monta a mesma linha que a emissão monta e chama
 * `NfeService::montarItensNfe`, a função que a NF-e/NFC-e usa. Nada é gravado.
 *
 * Dono único da prévia, com dois consumidores e duas permissões:
 *  - o simulador da tela de Tributação (`TributacaoController::simular`, quem configura as regras);
 *  - a aba Tributação do detalhe do item na nova venda (`SellsV3Controller::impostosDoItem`, quem
 *    vende) — só leitura, porque quem vende não troca a natureza do item (decisão [W] 2026-11-19, #11191).
 *
 * Só os insumos que a emissão de hoje usa: produto (o NCM vem do cadastro), quantidade, valor e UF
 * de destino. Operação, destinatário e regime não entram — a emissão ainda não os passa ao motor, e
 * mostrá-los aqui faria a prévia divergir da nota.
 *
 * Tier 0: o produto é buscado com o `business_id` recebido — de outra empresa devolve null.
 */
final class PreviaTributariaDoItem
{
    /**
     * @param string|null $ufDestino UF de 2 letras; null ou inválida = a UF de origem (operação interna),
     *        como a emissão faz quando o cliente não tem UF.
     * @return array<string, mixed>|null null = produto não existe nesta empresa.
     *
     * @throws \Modules\NfeBrasil\Exceptions\NcmObrigatorioException
     * @throws \Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException
     * @throws \RuntimeException
     */
    public function calcular(int $businessId, int $productId, float $quantidade, float $valorUnitario, ?string $ufDestino): ?array
    {
        $produto = DB::table('products')
            ->where('business_id', $businessId)
            ->where('id', $productId)
            ->first(['id', 'name', 'sku', 'ncm']);
        if ($produto === null) {
            return null;
        }

        $business = DB::table('business')->where('id', $businessId)->first(['id', 'ncm_padrao']);
        $config   = NfeBusinessConfig::where('business_id', $businessId)->first();

        // Mesmas duas leituras de `NfeService::emitirParaTransaction` (NCM padrão) e
        // `NfeService::resolverUF` (privado). A igualdade é travada por teste (UC-NFTR-08).
        $ncmDefault = (string) ($config?->tributacao_default['ncm_default'] ?? $business?->ncm_padrao ?? '');
        $estado     = DB::table('business_locations')->where('business_id', $businessId)->orderBy('id')->value('state') ?? '';
        $ufOrigem   = preg_match('/^[A-Z]{2}$/', (string) $estado) ? (string) $estado : 'SP';
        $ufDestino  = preg_match('/^[A-Z]{2}$/', (string) $ufDestino) ? (string) $ufDestino : $ufOrigem;

        $r = app(NfeService::class)->montarItensNfe(
            linhas: [[
                'sell_line_id'   => null,
                'product_id'     => (int) $produto->id,
                'cprod'          => (string) ($produto->sku ?: $produto->id),
                'xprod'          => (string) $produto->name,
                'ncm'            => (string) ($produto->ncm ?? ''),
                'unidade'        => 'UN',
                'quantidade'     => $quantidade,
                'valor_unitario' => $valorUnitario,
            ]],
            valorNota:  round($quantidade * $valorUnitario, 2),
            frete:      0.0,
            ncmDefault: $ncmDefault,
            motor:      app(MotorTributarioService::class),
            businessId: $businessId,
            ufOrigem:   $ufOrigem,
            ufDestino:  $ufDestino,
        );

        $det = $r['dets'][0];

        return [
            'produto'          => ['id' => (int) $produto->id, 'nome' => (string) $produto->name],
            'ncm'              => $det['ncm'],
            'ncm_padrao_usado' => $r['metadata'] !== null,
            'cfop'             => $det['cfop'],
            'nivel'            => $det['nivel_tributacao'],
            'uf_origem'        => $ufOrigem,
            'uf_destino'       => $ufDestino,
            'base'             => round((float) $det['vprod'] - (float) $det['vdesc'] + (float) $det['vfrete'] + (float) $det['voutro'], 2),
            'tributos'         => [
                ['tributo' => 'ICMS', 'aliquota' => $det['icms']['picms'], 'valor' => $det['icms']['vicms'], 'codigo' => $det['icms']['cst_csosn']],
                ['tributo' => 'PIS', 'aliquota' => $det['pis']['ppis'], 'valor' => $det['pis']['vpis'], 'codigo' => $det['pis']['cst']],
                ['tributo' => 'COFINS', 'aliquota' => $det['cofins']['pcofins'], 'valor' => $det['cofins']['vcofins'], 'codigo' => $det['cofins']['cst']],
                ['tributo' => 'IBS', 'aliquota' => $det['ibscbs']['aliquota_ibs'], 'valor' => $det['ibscbs']['valor_ibs'], 'codigo' => $det['ibscbs']['cst']],
                ['tributo' => 'CBS', 'aliquota' => $det['ibscbs']['aliquota_cbs'], 'valor' => $det['ibscbs']['valor_cbs'], 'codigo' => $det['ibscbs']['cst_cbs']],
            ],
            'total_destacado' => round(
                $r['total']['v_icms'] + $r['total']['v_pis'] + $r['total']['v_cofins'] + $r['total']['v_ibs'] + $r['total']['v_cbs'],
                2,
            ),
        ];
    }
}
