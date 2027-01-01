<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

/**
 * DTO de saída do MotorTributarioService.
 *
 * `nivel_usado` (1..4) é debug-friendly conforme ADR ARQ-0006:
 *   1 = override por produto
 *   2 = regra exata (ncm + ufOrigem + ufDestino)
 *   3 = regra NCM padrão (ncm + ufOrigem, ufDestino NULL)
 *   4 = defaults business
 *
 * Alíquotas em decimal (0.18 = 18%); valores absolutos calculados sobre o
 * `valor` do ProdutoFiscalContext usando regra simples (`valor * aliquota`).
 *
 * `csosn` e `cst` são mutuamente exclusivos por regime (CRT 1 = csosn,
 * CRT 3 = cst). Engine não escolhe — quem cadastrou a regra/default escolheu.
 */
final readonly class TributoCalculado
{
    public function __construct(
        public string  $cfop,
        public ?string $csosn,
        public ?string $cst,
        public float   $aliquota_icms,
        public float   $aliquota_pis,
        public float   $aliquota_cofins,
        public float   $aliquota_ipi,
        public float   $valor_icms,
        public float   $valor_pis,
        public float   $valor_cofins,
        public float   $valor_ipi,
        public int     $nivel_usado,
        public ?int    $regra_id = null,
        public ?float  $mva = null,
        public ?float  $fcp = null,
        // Reforma Tributária IBS/CBS (NT 2025.002) — US-FISCAL-021 / ADR 0321.
        // Nullable + zero-default: Simples Nacional (fallback) e legado não destacam
        // até 2027; a serialização XML do grupo UB só ocorre quando o business está
        // em modo `full`/`hybrid_2026` (feature flag ADR ARQ-0004). Campos zerados =
        // inertes (nenhum consumidor lê hoje) → zero efeito na emissão atual.
        public ?string $c_class_trib = null,
        public ?string $cst_ibs = null,
        public ?string $cst_cbs = null,
        public float   $aliquota_ibs = 0.0,
        public float   $aliquota_cbs = 0.0,
        public float   $valor_ibs = 0.0,
        public float   $valor_cbs = 0.0,
        // ICMS-ST · FCP · DIFAL (thread 06 do playbook Fiscal — R-NFE-015/015b/016/017).
        // Zero-default: quem não informa a alíquota interna do destino (hoje, nenhum
        // caller) recebe 0 e o XML emitido não muda. Fórmulas e norma no docblock de
        // MotorTributarioService::calcularStFcpDifal.
        public float   $base_st = 0.0,
        public float   $valor_st = 0.0,
        public float   $valor_fcp = 0.0,
        public float   $valor_difal = 0.0,
        // Benefício fiscal (thread 25 — R-NFE-030). `base_icms` só é preenchida quando a regra
        // reduz a base; null = base cheia, como antes (o XML não muda). `reducao_base` em decimal.
        public float   $reducao_base = 0.0,
        public ?float  $base_icms = null,
        public ?string $c_benef = null,
        // Thread 29 · R-NFE-035: explica um corte que o motor fez (ex. DIFAL do Simples na UF não
        // marcada). Null = nada a dizer.
        public ?string $aviso = null,
        // R-NFE-025b: CST de PIS/COFINS da regra. Null = a regra não diz; o XML segue com 07.
        public ?string $cst_pis = null,
        public ?string $cst_cofins = null,
        // IPI no XML (RUNBOOK-tributacao §Naturezas, dependência 1): só a natureza da tela preenche.
        // Null = o item sai sem o grupo IPI, como sempre saiu (regra por NCM e operação padrão).
        public ?string $cst_ipi = null,
        public ?string $c_enq_ipi = null,
        // Base do PIS e da COFINS quando ela não é o valor do item (natureza da tela com "tirar o
        // ICMS da base": valor − ICMS próprio destacado). Null = a base é o valor do item, como antes.
        public ?float  $base_pis = null,
        public ?float  $base_cofins = null,
        // IBS e CBS por parte (IbsCbsDoItem): base, alíquota cheia do estado, do município e da CBS,
        // redução e valor de cada parte do IBS. `aliquota_ibs` e `aliquota_cbs` acima são as efetivas.
        // Null = item sem IBS/CBS.
        /** @var array{base:float|null,p_uf:float,p_mun:float,p_cbs:float,red:float,v_uf:float,v_mun:float}|null */
        public ?array  $ibs_cbs = null,
        // Crédito de ICMS que o cliente toma do Simples (CSOSN 101 e 201), em percentual (2.56 = 2,56%):
        // o da natureza, senão o da empresa. Null = nenhum informado.
        public ?float  $credito_simples = null,
        // R-NFE-048: o CFOP veio da Configuração padrão da empresa, que guarda um só, e não de regra ou operação;
        // ou R-NFE-054: de regra que segue o destino. Nos dois casos a venda para fora troca pelo CFOP par.
        public bool    $cfop_do_padrao = false,
    ) {}
}
