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
 * Com o cliente da venda, as entradas são as da NF-e (55): UF e contribuinte do cadastro, regime do
 * local, alíquota interna do destino. Sem cliente (o simulador), é a operação sem destinatário, como
 * na NFC-e. A natureza da operação se escolhe só ao emitir e não entra aqui: o IPI que ela traz só
 * aparece na nota.
 *
 * Tier 0: o produto é buscado com o `business_id` recebido — de outra empresa devolve null.
 */
final class PreviaTributariaDoItem
{
    /**
     * @param string|null $ufDestino UF de 2 letras; null ou inválida = a UF de origem (operação interna),
     *        como a emissão faz quando o cliente não tem UF.
     * @param int|null $locationId local que vai emitir (regime e UF próprios da filial).
     * @param int|null $contactId cliente da venda; com CPF ou CNPJ, a UF dele vale no lugar de `$ufDestino`.
     * @return array<string, mixed>|null null = produto não existe nesta empresa.
     *
     * @throws \Modules\NfeBrasil\Exceptions\NcmObrigatorioException
     * @throws \Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException
     * @throws \RuntimeException
     */
    public function calcular(int $businessId, int $productId, float $quantidade, float $valorUnitario, ?string $ufDestino, ?int $locationId = null, ?int $contactId = null): ?array
    {
        $produto = DB::table('products')
            ->where('business_id', $businessId)
            ->where('id', $productId)
            ->first(['id', 'name', 'sku', 'ncm', 'origem_mercadoria']);
        if ($produto === null) {
            return null;
        }

        $business = DB::table('business')->where('id', $businessId)->first();
        $config   = NfeBusinessConfig::where('business_id', $businessId)->first();

        // Mesmas leituras de `NfeService::dadosDaTransaction`. A igualdade é travada por teste
        // (UC-NFTR-08 sem cliente, UC-V451 com cliente).
        $ncmDefault = (string) ($config?->tributacao_default['ncm_default'] ?? $business?->ncm_padrao ?? '');
        $nfe        = app(NfeService::class);
        $motor      = app(MotorTributarioService::class);
        $emitente   = $nfe->resolverEmitente($business, $locationId, '55');
        $ufOrigem   = $emitente['uf'];
        $crtDaNota  = $nfe->crtDaNota($business, $emitente['emit'] ?? []);

        $contato      = $contactId === null ? null
            : DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->first();
        $dest         = $contato === null ? null : $nfe->destinatarioDoContato($contato, $ufOrigem);
        $ufDestino    = $dest['uf'] ?? (preg_match('/^[A-Z]{2}$/', (string) $ufDestino) ? (string) $ufDestino : $ufOrigem);
        $contribuinte = $dest === null ? null : $dest['ind_ie_dest'] === '1';
        $interna      = $dest === null ? null : $nfe->internaDoSt($businessId, $ufOrigem, $ufDestino, $contribuinte);
        // A nota recusaria: a aba diz por quê em vez de mostrar DIFAL zero.
        $nfe->garantirInternaDoDifal($dest !== null, $ufOrigem, $ufDestino, $contribuinte, $interna,
            $motor->simplesSemDifal($businessId, $crtDaNota, $ufOrigem, $ufDestino, 1.0, ($emitente['crt'] ?? null) !== null));

        $r = $nfe->montarItensNfe(
            linhas: [[
                'sell_line_id'   => null,
                'product_id'     => (int) $produto->id,
                'cprod'          => (string) ($produto->sku ?: $produto->id),
                'xprod'          => (string) $produto->name,
                'ncm'            => (string) ($produto->ncm ?? ''),
                'origem'         => (int) ($produto->origem_mercadoria ?? 0),
                'unidade'        => 'UN',
                'quantidade'     => $quantidade,
                'valor_unitario' => $valorUnitario,
            ]],
            valorNota:  round($quantidade * $valorUnitario, 2),
            frete:      0.0,
            ncmDefault: $ncmDefault,
            motor:      $motor,
            businessId: $businessId,
            ufOrigem:   $ufOrigem,
            ufDestino:  $ufDestino,
            internaDestino: $interna,
            destinatarioContribuinte: $contribuinte,
            crtEmitente: $emitente['crt'] ?? null,
            crtDaNota:  $crtDaNota,
        );

        $det = $r['dets'][0];
        $total = $r['total'];
        $st = $det['icms']['st'];
        // Só aparecem quando existem: a venda comum segue com as cinco linhas de sempre.
        $extras = array_values(array_filter([
            $st === null ? null : ['tributo' => 'ICMS-ST', 'aliquota' => $st['picmsst'] / 100, 'valor' => $st['vicmsst'], 'codigo' => $det['icms']['cst_csosn']],
            $det['difal'] === null ? null : ['tributo' => 'DIFAL', 'aliquota' => max(0, $det['difal']['p_interna'] - $det['difal']['p_inter']), 'valor' => $det['difal']['v_difal'], 'codigo' => null],
            ($det['difal']['v_fcp'] ?? 0) > 0 ? ['tributo' => 'FCP', 'aliquota' => $det['difal']['p_fcp'], 'valor' => $det['difal']['v_fcp'], 'codigo' => null] : null,
        ]));

        return [
            'produto'          => ['id' => (int) $produto->id, 'nome' => (string) $produto->name],
            'ncm'              => $det['ncm'],
            'ncm_padrao_usado' => $r['metadata'] !== null,
            'cfop'             => $det['cfop'],
            'nivel'            => $det['nivel_tributacao'],
            'uf_origem'        => $ufOrigem,
            'uf_destino'       => $ufDestino,
            'base'             => round((float) $det['vprod'] - (float) $det['vdesc'] + (float) $det['vfrete'] + (float) $det['voutro'], 2),
            // Alíquota sempre em fração (0,12 = 12%): a nota guarda ICMS, PIS e COFINS em percentual.
            'tributos'         => [
                ['tributo' => 'ICMS', 'aliquota' => round($det['icms']['picms'] / 100, 6), 'valor' => $det['icms']['vicms'], 'codigo' => $det['icms']['cst_csosn']],
                ['tributo' => 'PIS', 'aliquota' => round($det['pis']['ppis'] / 100, 6), 'valor' => $det['pis']['vpis'], 'codigo' => $det['pis']['cst']],
                ['tributo' => 'COFINS', 'aliquota' => round($det['cofins']['pcofins'] / 100, 6), 'valor' => $det['cofins']['vcofins'], 'codigo' => $det['cofins']['cst']],
                ['tributo' => 'IBS', 'aliquota' => $det['ibscbs']['aliquota_ibs'], 'valor' => $det['ibscbs']['valor_ibs'], 'codigo' => $det['ibscbs']['cst']],
                ['tributo' => 'CBS', 'aliquota' => $det['ibscbs']['aliquota_cbs'], 'valor' => $det['ibscbs']['valor_cbs'], 'codigo' => $det['ibscbs']['cst_cbs']],
                ...$extras,
            ],
            'total_destacado' => round(
                $total['v_icms'] + $total['v_pis'] + $total['v_cofins'] + $total['v_ibs'] + $total['v_cbs']
                    + $total['v_st'] + $total['v_icms_uf_dest'] + $total['v_fcp_uf_dest'],
                2,
            ),
        ];
    }
}
