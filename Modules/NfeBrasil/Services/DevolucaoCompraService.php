<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Services\Devolucao\EmissaoSemRepetir;
use Modules\NfeBrasil\Services\Devolucao\LeituraDaNotaDeOrigem;
use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Modules\NfeBrasil\Support\CnpjDoEmitente;
use Modules\NfeBrasil\Support\LojaEmissora;
use RuntimeException;

/**
 * Onda 6 do roteiro Devolução V3.2 · NF-e de devolução de COMPRA: a nota de SAÍDA (tpNF 1, finNFe 4)
 * que devolve a mercadoria ao fornecedor, uma por ocorrência DC-xxxx (ADR 0465 item 11).
 *
 * Mesma regra da devolução de venda (onda 2, `DevolucaoService`): **base e alíquotas vêm da nota de
 * origem**, aqui a NF-e do FORNECEDOR, lida do XML. Cada valor do item é a fração acumulada em
 * centavos (trait `LeituraDaNotaDeOrigem`), então a soma das devoluções parciais bate com a nota.
 *
 * O que muda em relação à venda (protótipo `devolucao-v3-2.html`, `partes()`, `cfopDev()`, `calcItem()`):
 *  - as partes se invertem: emite a NOSSA empresa (o destinatário da nota original) e o destinatário
 *    é o fornecedor (o emitente da original). idDest pela UF dos dois (EX = exterior);
 *  - o CFOP sai da FINALIDADE da compra, não do espelho: comercialização 202 (411 com ST),
 *    industrialização 201 (410 com ST), uso e consumo 556 (413 com ST), ativo 553, serviço 210;
 *    5/6/7 pelo idDest; exterior 7201/7202;
 *  - o grupo ICMS depende do regime de QUEM EMITE a devolução: Simples destaca em CSOSN 900 (UC-01);
 *    nota de optante com CSOSN 101 volta limitada ao crédito (UC-02) e com 102/103/300/400 sem valor;
 *    ST retido (CST 60 / CSOSN 500) em três modos (UC-10): outras despesas + texto (padrão),
 *    destacado como ST (CST 90 / CSOSN 900) ou só nos campos de retenção;
 *  - IPI: contribuinte devolve no grupo IPI (UC-03); não contribuinte, no impostoDevol (UC-05);
 *  - PIS/COFINS com CST 49; o valor só vai no documento no Lucro Real com o estorno ligado (UC-04);
 *  - DIFAL pago na entrada (uso/ativo, interestadual) não volta pela nota: só no texto (UC-12).
 *
 * Parâmetros da ocorrência (decisão do Luiz, 2026-12-11: guardados NA OCORRÊNCIA,
 * `devolucao_ocorrencias.fiscal_parametros`): finalidade, motivo, modo do ST retido, contribuinte do
 * IPI, estorno de PIS/COFINS e acessórios. O regime vem do cadastro (CRT do emitente e o regime da
 * configuração fiscal).
 *
 * Compra sem NF-e (decisão do Luiz): não há nota de devolução; a ocorrência faz só os lançamentos.
 * Compra com NF-e e sem o XML guardado: a tela pede o XML do fornecedor (`guardarXml`).
 *
 * Flag própria, desligada: `fiscal.devolucao_compra` (+ `_business_ids`). Ligar é a decisão 8 (Wagner).
 * Tier 0: toda consulta filtra `business_id`; o XML guardado mora em `devolucao-compra/{biz}/`.
 */
class DevolucaoCompraService
{
    use EmissaoSemRepetir;
    use LeituraDaNotaDeOrigem;

    /** Finalidade da compra (como a entrada foi escriturada): define o CFOP. Protótipo `FIN`. */
    public const FINALIDADES = [
        'comercializacao'  => 'Comercialização (revenda)',
        'industrializacao' => 'Industrialização (insumo)',
        'uso'              => 'Uso e consumo',
        'ativo'            => 'Ativo imobilizado',
        'servico'          => 'Prestação de serviço sujeita ao ISS',
    ];

    /** Como o ST retido anteriormente (CST 60 / CSOSN 500) volta ao fornecedor. Varia pela UF. */
    public const ST_MODOS = [
        'outro' => 'Outras despesas + texto complementar',
        'cst90' => 'Destacar como ST (CST 90 / CSOSN 900)',
        'info'  => 'Só campos de retenção e texto',
    ];

    /** Sugestões de motivo (protótipo `MOTIVOS`); o campo aceita texto livre. */
    public const MOTIVOS = ['Mercadoria com defeito', 'Divergência com o pedido', 'Recusa no recebimento', 'Desistência do cliente', 'Material fora de especificação'];

    /** Sufixo do CFOP por finalidade: [sem ST, com ST]. */
    private const CFOP_FINALIDADE = [
        'comercializacao'  => ['202', '411'],
        'industrializacao' => ['201', '410'],
        'uso'              => ['556', '413'],
        'ativo'            => ['553', '553'],
        'servico'          => ['210', '210'],
    ];

    /** Natureza da operação pelo sufixo do CFOP (protótipo `NAT`). */
    private const NATUREZA = [
        '201' => 'Devolucao de compra para industrializacao',
        '202' => 'Devolucao de compra para comercializacao',
        '210' => 'Devolucao de compra para prestacao de servico',
        '410' => 'Devolucao de compra para industrializacao com ST',
        '411' => 'Devolucao de compra para comercializacao com ST',
        '413' => 'Devolucao de mercadoria de uso ou consumo com ST',
        '553' => 'Devolucao de compra de bem para o ativo imobilizado',
        '556' => 'Devolucao de compra de material de uso ou consumo',
    ];

    /** CST/CSOSN que indicam ST na nota original (protótipo `temST`). */
    private const CODIGOS_COM_ST = ['10', '30', '60', '70', '201', '202', '203', '500'];

    /** Tags que o grupo ICMSSN900 aceita (quando o código muda para 900). */
    private const TAGS_SN900 = ['modBC', 'vBC', 'pRedBC', 'pICMS', 'vICMS', 'modBCST', 'pMVAST', 'pRedBCST', 'vBCST', 'pICMSST', 'vICMSST',
        'vBCFCPST', 'pFCPST', 'vFCPST', 'pCredSN', 'vCredICMSSN'];

    /** Tags que o grupo ICMS90 aceita (quando o código muda para 90). */
    private const TAGS_CST90 = ['modBC', 'vBC', 'pRedBC', 'pICMS', 'vICMS', 'vBCFCP', 'pFCP', 'vFCP', 'modBCST', 'pMVAST', 'pRedBCST', 'vBCST',
        'pICMSST', 'vICMSST', 'vBCFCPST', 'pFCPST', 'vFCPST', 'vICMSDeson', 'motDesICMS', 'vICMSSTDeson', 'motDesICMSST'];

    /** Onde a devolução guarda o XML do fornecedor importado por ela (fora da pasta pública). */
    private const PASTA_XML = 'devolucao-compra';

    public function __construct(private readonly NfeService $nfeService) {}

    /** A NF-e de devolução de compra está ligada para esta empresa? Lista vazia = todas. */
    public static function ligadaPara(int $businessId): bool
    {
        if (! config('fiscal.devolucao_compra')) {
            return false;
        }
        $empresas = (array) config('fiscal.devolucao_compra_business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /** CFOP da devolução de compra (protótipo `cfopDev`, ramo compra). */
    public static function cfopDevolucao(string $finalidade, bool $comSt, int $idDest): string
    {
        $prefixo = [1 => '5', 2 => '6', 3 => '7'][$idDest] ?? '5';
        if ($idDest === 3) {
            // Exterior: só 7201/7202 existem para devolução de compra.
            return $prefixo . ($finalidade === 'industrializacao' ? '201' : '202');
        }
        $par = self::CFOP_FINALIDADE[$finalidade] ?? self::CFOP_FINALIDADE['comercializacao'];

        return $prefixo . ($comSt ? $par[1] : $par[0]);
    }

    public static function naturezaDaOperacao(string $cfop): string
    {
        return strtoupper(self::NATUREZA[substr($cfop, 1)] ?? 'Devolucao de mercadoria');
    }

    /**
     * Parâmetros da ocorrência com o padrão preenchido e os valores fora da lista recusados.
     *
     * @param  array<string,mixed>|null  $salvos
     * @return array{finalidade:string, motivo:string, st_modo:string, contribuinte_ipi:bool, estorno_pis_cofins:bool, acessorios:bool, itens_nota:array<int,int>, salvo:bool}
     */
    public static function parametros(?array $salvos): array
    {
        $s = $salvos ?? [];
        $finalidade = (string) ($s['finalidade'] ?? 'comercializacao');
        $stModo = (string) ($s['st_modo'] ?? 'outro');
        $mapa = [];
        foreach ((array) ($s['itens_nota'] ?? []) as $linha => $nItem) {
            if ((int) $linha > 0 && (int) $nItem > 0) {
                $mapa[(int) $linha] = (int) $nItem;
            }
        }

        return [
            'finalidade'         => array_key_exists($finalidade, self::FINALIDADES) ? $finalidade : 'comercializacao',
            'motivo'             => mb_substr(trim((string) ($s['motivo'] ?? '')), 0, 120),
            'st_modo'            => array_key_exists($stModo, self::ST_MODOS) ? $stModo : 'outro',
            'contribuinte_ipi'   => (bool) ($s['contribuinte_ipi'] ?? false),
            'estorno_pis_cofins' => (bool) ($s['estorno_pis_cofins'] ?? false),
            'acessorios'         => (bool) ($s['acessorios'] ?? true),
            'itens_nota'         => $mapa,
            // Já normalizado (tem `salvo`): mantém; vindo do banco: salvo é ter alguma coisa gravada.
            'salvo'              => array_key_exists('salvo', $s) ? (bool) $s['salvo'] : ($salvos !== null && $salvos !== []),
        ];
    }

    /**
     * Regime de quem emite a devolução: o CRT do emitente (filial com emissor próprio ou a empresa) e
     * o regime da configuração fiscal (Lucro Real libera o estorno de PIS/COFINS no documento).
     *
     * O grupo ICMS segue o mesmo critério do emissor (`NfeService::adicionarItem`): CRT 3 = CST; os
     * outros = CSOSN. [VAR] CRT 2 (excesso de sublimite) sai com CSOSN, como no emissor de hoje.
     *
     * @return array{crt:int, simples:bool, lucro_real:bool, mei:bool, rotulo:string}
     */
    public function regimeDaEmpresa(int $businessId, ?int $locationId): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        if ($business === null) {
            throw new RuntimeException("Empresa {$businessId} não encontrada.");
        }
        $emitente = $this->nfeService->resolverEmitente($business, $locationId, '55');
        $crt = (int) ($emitente['emit']['crt'] ?? $business->regime ?? 1);
        $config = (string) (DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime') ?? '');

        return self::regimeDe($crt, $config);
    }

    /** @return array{crt:int, simples:bool, lucro_real:bool, mei:bool, rotulo:string} */
    public static function regimeDe(int $crt, string $regimeConfig = ''): array
    {
        $lucroReal = $crt === 3 && $regimeConfig === 'lucro_real';
        $mei = $crt === 4 || $regimeConfig === 'mei';
        $rotulo = match (true) {
            $mei => 'MEI',
            $crt === 1 => 'Simples Nacional',
            $crt === 2 => 'Simples · excesso de sublimite',
            $lucroReal => 'Lucro Real',
            default => 'Lucro Presumido',
        };

        return ['crt' => $crt, 'simples' => $crt !== 3, 'lucro_real' => $lucroReal, 'mei' => $mei, 'rotulo' => $rotulo];
    }

    // ── Montagem (sem banco) ────────────────────────────────────────────────────────────────────

    /**
     * Monta a devolução de compra a partir do XML da nota do fornecedor. Sem banco.
     *
     * @param  array<int,float>  $quantidades  nItem da nota => quantidade a devolver agora (unidade da nota)
     * @param  array<int,float>  $jaDevolvido  nItem => quantidade já declarada em outra NF-e de devolução
     * @param  array<string,mixed>  $parametros  saída de `parametros()`
     * @param  array{crt:int, simples:bool, lucro_real:bool, mei:bool, rotulo:string}  $regime
     * @param  array{referencia?:string, aliquota_interna?:float|null, ocorrencia_numero?:string}  $contexto
     * @return array<string,mixed>
     */
    public function montarDevolucaoCompra(string $xml, array $quantidades, array $jaDevolvido, array $parametros, array $regime, array $contexto = []): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            throw new RuntimeException('XML da nota do fornecedor ilegível.');
        }
        $quantidades = array_filter($quantidades, fn ($q) => (float) $q > 0);
        if ($quantidades === []) {
            throw new RuntimeException('Informe ao menos um item com quantidade a devolver.');
        }
        $p = self::parametros($parametros);
        $sn = (bool) $regime['simples'];
        // R-NFE-049: acima do sublimite (CRT 2) o ICMS vai com CST, como no regime normal (rejeição 591).
        $comCsosn = ! Tributacao\CoerenciaFiscalDoItem::usaCst((int) $regime['crt']);
        $referencia = (string) ($contexto['referencia'] ?? DevolucaoService::REFERENCIA_ITEM);

        $chave = '';
        $inf = $dom->getElementsByTagName('infNFe')->item(0);
        if ($inf instanceof DOMElement) {
            $chave = (string) preg_replace('/\D/', '', $inf->getAttribute('Id'));
        }
        $origem = $this->dadosDaNotaDoFornecedor($dom, $chave);
        $idDest = $origem['uf_fornecedor'] === 'EX' ? 3 : ($origem['uf_fornecedor'] === $origem['uf_empresa'] ? 1 : 2);

        $dets = [];
        $itens = [];
        $resumo = [];
        $ucs = [];
        $notas = [];
        $achados = [];
        $tot = array_fill_keys(['v_prod', 'v_desc', 'v_frete', 'v_seg', 'v_outro', 'v_bc_icms', 'v_icms', 'v_bc_st', 'v_st', 'v_fcp',
            'v_fcp_st', 'v_icms_deson', 'v_ipi', 'v_ipi_devol', 'v_pis', 'v_cofins', 'v_ibs', 'v_cbs', 'st_ret_outras', 'st_ret_info', 'difal'], 0);
        $total = true;
        $temPisNaOrigem = false;
        $temIbsCbs = false;
        $nDets = 0;

        foreach ($dom->getElementsByTagName('det') as $det) {
            /** @var DOMElement $det */
            $nDets++;
            $nItem = (int) $det->getAttribute('nItem');
            $prod = $this->filho($det, 'prod');
            $qOrig = (float) $this->texto($prod, 'qCom');
            // Item da nota fora da devolução: a nota fica parcial (não é fallback, é a conta do total).
            $vaiNaDevolucao = isset($quantidades[$nItem]);
            $total = $total && $vaiNaDevolucao;
            if (! $vaiNaDevolucao) {
                continue;
            }
            $achados[] = $nItem;
            $qAgora = (float) $quantidades[$nItem];
            [$q, $ja, $depois] = [self::q4($qOrig), self::q4((float) ($jaDevolvido[$nItem] ?? 0)), self::q4((float) ($jaDevolvido[$nItem] ?? 0) + $qAgora)];
            if ($q <= 0) {
                throw new RuntimeException("Item {$nItem} da nota do fornecedor sem quantidade.");
            }
            if ($depois > $q) {
                throw new RuntimeException("Item {$nItem}: devolver {$qAgora} passa da quantidade da nota do fornecedor (saldo " . (($q - $ja) / 10000.0) . ').');
            }
            if ($ja > 0 || $depois < $q) {
                $total = false;
            }
            $parte = fn (string $valor): int => self::parte(self::c($valor), $ja, $depois, $q);
            $notasItem = [];

            $vProd = $parte($this->texto($prod, 'vProd'));
            $vDesc = $parte($this->texto($prod, 'vDesc'));
            $vFrete = $p['acessorios'] ? $parte($this->texto($prod, 'vFrete')) : 0;
            $vSeg = $p['acessorios'] ? $parte($this->texto($prod, 'vSeg')) : 0;
            $vOutro = $p['acessorios'] ? $parte($this->texto($prod, 'vOutro')) : 0;
            if ($vFrete || $vSeg || $vOutro || $vDesc) {
                $ucs['UC-07'] = true;
            }

            $imposto = $this->filho($det, 'imposto');

            // ── ICMS ──────────────────────────────────────────────────────────────────────────
            $grupoIcms = $this->grupo($imposto, 'ICMS');
            $o = [];
            foreach ($grupoIcms?->childNodes ?? [] as $n) {
                if ($n instanceof DOMElement) {
                    $o[$n->localName] = trim($n->textContent);
                }
            }
            $cod = (string) ($o['CST'] ?? $o['CSOSN'] ?? '');
            $origSn = isset($o['CSOSN']);
            $temSt = in_array($cod, self::CODIGOS_COM_ST, true) || self::c($o['vICMSST'] ?? '') > 0;
            $temStDestacado = self::c($o['vICMSST'] ?? '') > 0;
            $temRet = in_array($cod, ['60', '500'], true);
            $P = fn (string $tag): int => $parte((string) ($o[$tag] ?? ''));
            $fmt = fn (int $centavos): string => number_format($centavos / 100, 2, '.', '');

            // Copia o grupo tag a tag: valor (v*) pela fração; quantidade (q*) pela fração em 4 casas;
            // o resto (alíquotas, modalidades, motivos) como texto. `$permitidas` filtra quando o
            // código muda (CST → CSOSN 900 ou CSOSN → CST 90).
            $copia = function (?array $permitidas) use ($o, $parte, $ja, $depois, $q): array {
                $saida = [];
                foreach ($o as $tag => $texto) {
                    if (in_array($tag, ['orig', 'CST', 'CSOSN'], true) || ($permitidas !== null && ! in_array($tag, $permitidas, true))) {
                        continue;
                    }
                    if ($tag[0] === 'v') {
                        $saida[$tag] = number_format($parte($texto) / 100, 2, '.', '');
                    } elseif ($tag[0] === 'q') {
                        $saida[$tag] = number_format(self::parte(self::q4((float) $texto), $ja, $depois, $q) / 10000, 4, '.', '');
                    } else {
                        $saida[$tag] = $texto;
                    }
                }

                return $saida;
            };

            $stRetOutras = 0;
            if ($temRet) {
                $ucs['UC-10'] = true;
                if ($p['st_modo'] === 'cst90') {
                    $codDev = $comCsosn ? '900' : '90';
                    $dv = ['modBC' => '3', 'modBCST' => '4', 'vBCST' => $fmt($P('vBCSTRet')), 'pICMSST' => (string) ($o['pST'] ?? '0'), 'vICMSST' => $fmt($P('vICMSSTRet'))];
                    $notasItem[] = "ST retido anteriormente destacado como ST (CST/CSOSN {$codDev}), conforme parâmetro da UF.";
                } else {
                    $codDev = $comCsosn ? '500' : '60';
                    $dv = $copia(['vBCSTRet', 'pST', 'vICMSSubstituto', 'vICMSSTRet', 'vBCFCPSTRet', 'pFCPSTRet', 'vFCPSTRet']);
                    if ($p['st_modo'] === 'outro') {
                        $stRetOutras = $P('vICMSSTRet');
                        $vOutro += $stRetOutras;
                        $notasItem[] = 'ICMS-ST retido de ' . self::dinheiro($stRetOutras) . ' lançado em outras despesas (vOutro) para o ressarcimento do fornecedor.';
                    } else {
                        $tot['st_ret_info'] += $P('vICMSSTRet');
                        $notasItem[] = 'ICMS-ST retido informado só nos campos de retenção e no texto complementar.';
                    }
                }
            } elseif ($origSn && $cod === '101') {
                $codDev = $comCsosn ? '900' : '90';
                $dv = ['modBC' => '3', 'vBC' => $fmt($vProd), 'pICMS' => (string) ($o['pCredSN'] ?? '0'), 'vICMS' => $fmt($P('vCredICMSSN'))];
                $notasItem[] = 'Original com CSOSN 101: destaque limitado ao crédito permitido (' . ($o['pCredSN'] ?? '0') . '%), proporcional.';
                $ucs['UC-02'] = true;
            } elseif ($origSn && in_array($cod, ['102', '103', '300', '400'], true)) {
                $codDev = $comCsosn ? '900' : '90';
                $dv = [];
                $notasItem[] = "Original sem destaque de ICMS (CSOSN {$cod}): devolução sem base e sem valor.";
                $ucs['UC-02'] = true;
            } elseif ($comCsosn) {
                $codDev = '900';
                $dv = $copia(self::TAGS_SN900);
                if (self::c($o['vICMS'] ?? '') > 0) {
                    $ucs['UC-01'] = true;
                }
                if (self::c($o['vFCP'] ?? '') > 0) {
                    $notasItem[] = 'O FCP próprio da nota original não cabe no CSOSN 900: fica fora do destaque [VAR contador].';
                }
            } elseif ($origSn) {
                $codDev = '90';
                $dv = $copia(self::TAGS_CST90);
            } else {
                $codDev = $cod;
                $dv = $copia(null);
            }

            if (($o['pRedBC'] ?? '') !== '' || ($o['pDif'] ?? '') !== '' || in_array($cod, ['40', '41', '50', '51'], true)) {
                $ucs['UC-06'] = true;
            }
            if (self::c($o['vICMSDeson'] ?? '') > 0) {
                $ucs['UC-19'] = true;
                $ucs['UC-06'] = true;
            }
            if ($temStDestacado) {
                $ucs['UC-09'] = true;
            }
            if (self::c($o['vFCP'] ?? '') > 0 || self::c($o['vFCPST'] ?? '') > 0) {
                $ucs['UC-11'] = true;
            }

            $c = fn (string $tag): int => self::c((string) ($dv[$tag] ?? ''));
            $vBcIcms = $c('vBC');
            $vIcms = $c('vICMS');
            $vBcSt = $c('vBCST');
            $vSt = $c('vICMSST');
            $vFcp = $c('vFCP');
            $vFcpSt = $c('vFCPST');
            $vDeson = $c('vICMSDeson');

            // ── IPI ───────────────────────────────────────────────────────────────────────────
            $ipiGrupo = $this->filho($imposto, 'IPI');
            $ipiTrib = $this->grupoIpiTrib($imposto);
            $vIpiOrigem = self::c($this->texto($ipiTrib, 'vIPI'));
            $ipi = null;
            $ipiDevol = null;
            $vIpi = 0;
            $vIpiDevol = 0;
            if ($ipiGrupo !== null) {
                if ($p['contribuinte_ipi']) {
                    $cstIpi = $this->texto($ipiGrupo, 'CST');
                    $vIpi = $parte($this->texto($ipiTrib, 'vIPI'));
                    $ipi = [
                        'c_enq' => $this->texto($ipiGrupo, 'cEnq') ?: '999',
                        'cst'   => $cstIpi,
                        'vbc'   => $parte($this->texto($ipiTrib, 'vBC')) / 100.0,
                        'pipi'  => (float) $this->texto($ipiTrib, 'pIPI'),
                        'vipi'  => $vIpi / 100.0,
                    ];
                    if ($vIpiOrigem > 0) {
                        $ucs['UC-03'] = true;
                    }
                } elseif ($vIpiOrigem > 0) {
                    $vIpiDevol = $parte($this->texto($ipiTrib, 'vIPI'));
                    $ipiDevol = ['p_devol' => round(($depois - $ja) * 100 / $q, 2), 'v_ipi_devol' => $vIpiDevol / 100.0];
                    $ucs['UC-05'] = true;
                    $notasItem[] = 'A empresa não é contribuinte do IPI: o grupo IPI sai da nota e o valor vai em impostoDevol (pDevol ' . number_format($ipiDevol['p_devol'], 2, ',', '.') . '%).';
                }
            }

            // ── PIS / COFINS: CST 49; valor só no Lucro Real com o estorno ligado ────────────────
            [$pisDet, $vPis] = $this->pisCofinsDaCompra($this->grupo($imposto, 'PIS'), 'PIS', $parte, $regime['lucro_real'] && $p['estorno_pis_cofins']);
            [$cofinsDet, $vCofins] = $this->pisCofinsDaCompra($this->grupo($imposto, 'COFINS'), 'COFINS', $parte, $regime['lucro_real'] && $p['estorno_pis_cofins']);
            if ($vPis > 0 || $vCofins > 0) {
                $ucs['UC-04'] = true;
            }
            if (self::c($this->texto($this->grupo($imposto, 'PIS'), 'vPIS')) > 0) {
                $temPisNaOrigem = true;
            }

            // ── DIFAL pago na entrada (uso/ativo, interestadual): só no texto complementar ───────
            $difal = 0;
            $interna = $contexto['aliquota_interna'] ?? null;
            if (in_array($p['finalidade'], ['uso', 'ativo'], true) && $idDest === 2 && $interna !== null && $vIcms + self::c($o['vICMS'] ?? '') > 0) {
                $pInter = (float) ($o['pICMS'] ?? 0);
                if ((float) $interna > $pInter) {
                    $difalOrigem = (int) round(self::c($o['vBC'] ?? '') * ((float) $interna - $pInter) / 100);
                    $difal = self::parte($difalOrigem, $ja, $depois, $q);
                    $ucs['UC-12'] = true;
                    $notasItem[] = 'Destinatário é contribuinte: sem grupo ICMSUFDest. O DIFAL pago na entrada é recuperado na apuração, conforme a UF.'
                        . ($p['finalidade'] === 'ativo' ? ' No ativo, estornar as parcelas do CIAP.' : '');
                }
            }

            // ── IBS / CBS: proporcionais à original; optante do Simples não destaca em 2026 ───────
            $ibscbs = $this->filho($imposto, 'IBSCBS');
            $ibsDet = null;
            $vIbs = 0;
            $vCbs = 0;
            if ($ibscbs !== null && $this->texto($ibscbs, 'CST') !== '') {
                if ($sn) {
                    $notasItem[] = 'IBS/CBS: optante do Simples não destaca em 2026; o grupo sai da devolução.';
                } else {
                    $temIbsCbs = true;
                    $ibsPartes = IbsCbsDoItem::doXml($ibscbs, $parte);
                    $vIbs = (int) round(($ibsPartes['v_uf'] + $ibsPartes['v_mun']) * 100);
                    $vCbs = $parte($this->texto($ibscbs, 'vCBS'));
                    $ibsDet = [
                        'cst'          => $this->texto($ibscbs, 'CST'),
                        'c_class_trib' => $this->texto($ibscbs, 'cClassTrib') ?: null,
                        'vbc'          => $parte($this->texto($ibscbs, 'vBC')) / 100.0,
                        'aliquota_ibs' => ($ibsPartes['p_uf'] + $ibsPartes['p_mun']) * (1 - $ibsPartes['red']),
                        'aliquota_cbs' => $ibsPartes['p_cbs'] * (1 - $ibsPartes['red']),
                        'valor_ibs'    => $vIbs / 100.0,
                        'valor_cbs'    => $vCbs / 100.0,
                        'partes'       => $ibsPartes,
                    ];
                }
            }

            $cfop = self::cfopDevolucao($p['finalidade'], $temSt, $idDest);
            $vUn = (float) $this->texto($prod, 'vUnCom');
            $item = [
                'cprod'   => $this->texto($prod, 'cProd'),
                'gtin'    => $this->gtin($this->texto($prod, 'cEAN')),
                'xprod'   => $this->texto($prod, 'xProd'),
                'ncm'     => $this->texto($prod, 'NCM'),
                'cest'    => $this->texto($prod, 'CEST'),
                'cbenef'  => $this->texto($prod, 'cBenef'),
                'cfop'    => $cfop,
                'ucm'     => $this->texto($prod, 'uCom') ?: 'UN',
                'qcom'    => $qAgora,
                'vuncom'  => $vUn,
                'vprod'   => $vProd / 100.0,
                'utrib'   => $this->texto($prod, 'uTrib') ?: 'UN',
                'qtrib'   => $qAgora,
                'vuntrib' => (float) ($this->texto($prod, 'vUnTrib') ?: $vUn),
                'dec_vun' => 10,
                'vdesc'   => $vDesc / 100.0,
                'vfrete'  => $vFrete / 100.0,
                'vseg'    => $vSeg / 100.0,
                'voutro'  => $vOutro / 100.0,
                'ind_tot' => 1,
                'icms'    => [
                    'cst_csosn' => $codDev,
                    'orig'      => (int) ($o['orig'] ?? 0),
                    'modbc'     => (int) ($dv['modBC'] ?? 3),
                    'vbc'       => $vBcIcms / 100.0,
                    'picms'     => (float) ($dv['pICMS'] ?? 0),
                    'vicms'     => $vIcms / 100.0,
                    'st_total'  => $vSt / 100.0,
                    'xml'       => $dv,
                ],
                'pis'     => $pisDet,
                'cofins'  => $cofinsDet,
            ];
            if ($ipi !== null) {
                $item['ipi'] = $ipi;
            }
            if ($ipiDevol !== null) {
                $item['ipi_devol'] = $ipiDevol;
            }
            if ($ibsDet !== null) {
                $item['ibscbs'] = $ibsDet;
            }
            if ($referencia === DevolucaoService::REFERENCIA_ITEM) {
                $item['dfe_referenciado'] = ['chave' => $chave, 'n_item' => $nItem];
            }
            $dets[] = array_filter($item, fn ($v) => $v !== '');
            $itens[$nItem] = $qAgora;

            $resumo[] = [
                'n_item'        => $nItem,
                'descricao'     => $this->texto($prod, 'xProd'),
                'codigo'        => $this->texto($prod, 'cProd'),
                'cfop_origem'   => $this->texto($prod, 'CFOP'),
                'cfop'          => $cfop,
                'cst_origem'    => $cod,
                'cst'           => $codDev,
                'quantidade'    => $qAgora,
                'quantidade_nota' => $qOrig,
                'unidade'       => $this->texto($prod, 'uCom') ?: 'UN',
                'valor'         => $vProd / 100.0,
                'icms'          => $vIcms / 100.0,
                'st'            => $vSt / 100.0,
                'st_retido_outras' => $stRetOutras / 100.0,
                'ipi'           => $vIpi / 100.0,
                'ipi_devol'     => $vIpiDevol / 100.0,
                'pis'           => $vPis / 100.0,
                'cofins'        => $vCofins / 100.0,
                'difal_entrada' => $difal / 100.0,
                'notas'         => $notasItem,
            ];
            foreach ($notasItem as $n) {
                $notas[] = "Item {$nItem}: {$n}";
            }

            foreach (['v_prod' => $vProd, 'v_desc' => $vDesc, 'v_frete' => $vFrete, 'v_seg' => $vSeg, 'v_outro' => $vOutro,
                'v_bc_icms' => $vBcIcms, 'v_icms' => $vIcms, 'v_bc_st' => $vBcSt, 'v_st' => $vSt, 'v_fcp' => $vFcp, 'v_fcp_st' => $vFcpSt,
                'v_icms_deson' => $vDeson, 'v_ipi' => $vIpi, 'v_ipi_devol' => $vIpiDevol, 'v_pis' => $vPis, 'v_cofins' => $vCofins,
                'v_ibs' => $vIbs, 'v_cbs' => $vCbs, 'st_ret_outras' => $stRetOutras, 'difal' => $difal] as $k => $v) {
                $tot[$k] += $v;
            }
        }

        $faltando = array_diff(array_keys($quantidades), $achados);
        if ($faltando !== []) {
            throw new RuntimeException('Item(ns) ' . implode(', ', $faltando) . ' não existem na nota do fornecedor.');
        }
        if (count($achados) < $nDets) {
            $total = false;
        }
        if ($p['finalidade'] === 'servico') {
            $ucs['UC-08'] = true;
        }
        if ($idDest === 3) {
            $ucs['UC-14'] = true;
        }

        $totais = array_map(fn (int $c) => $c / 100.0, $tot);
        // vNF do leiaute: produtos − desconto + ST + FCP-ST + frete + seguro + outras + IPI + IPI devolvido.
        $totais['v_nf'] = ($tot['v_prod'] - $tot['v_desc'] + $tot['v_st'] + $tot['v_fcp_st'] + $tot['v_frete'] + $tot['v_seg']
            + $tot['v_outro'] + $tot['v_ipi'] + $tot['v_ipi_devol']) / 100.0;

        $alertas = $this->alertas($ucs, $totais, $p, $regime, $idDest, $temPisNaOrigem, $temIbsCbs, $origem);
        $primeiroCfop = $dets[0]['cfop'] ?? self::cfopDevolucao($p['finalidade'], false, $idDest);

        return [
            'dets'      => $dets,
            'total'     => $totais,
            'itens'     => $itens,
            'id_dest'   => $idDest,
            'ind_final' => in_array($p['finalidade'], ['uso', 'ativo'], true) ? 1 : 0,
            'nat_op'    => self::naturezaDaOperacao((string) $primeiroCfop),
            'dest'      => $this->fornecedor($dom),
            'chave'     => $chave,
            'origem'    => $origem,
            'devolucao_total' => $total,
            'ucs'       => array_keys($ucs),
            'alertas'   => $alertas,
            'notas'     => $notas,
            'resumo'    => $resumo,
            'inf_cpl'   => $this->textoComplementar($origem, $totais, $p, $regime, $total, $contexto),
        ];
    }

    /**
     * Texto complementar (protótipo `textoInfCpl`, ramo compra). Cita a nota do fornecedor com
     * número, série, data e chave, o motivo e cada tributo que volta por fora dos grupos.
     *
     * @param  array<string,mixed>  $origem
     * @param  array<string,float>  $t
     * @param  array<string,mixed>  $p
     * @param  array<string,mixed>  $regime
     * @param  array<string,mixed>  $contexto
     */
    public function textoComplementar(array $origem, array $t, array $p, array $regime, bool $total, array $contexto = []): string
    {
        $l = [];
        $l[] = 'Devolucao ' . ($total ? 'total' : 'parcial')
            . (isset($contexto['ocorrencia_numero']) ? " (ocorrencia {$contexto['ocorrencia_numero']})" : '')
            . " referente a NF-e n {$origem['numero']}, serie {$origem['serie']}"
            . ($origem['data'] !== '' ? ", emitida em {$origem['data']}" : '')
            . ", chave {$origem['chave']}.";
        if (($p['motivo'] ?? '') !== '') {
            $l[] = "Motivo: {$p['motivo']}.";
        }
        if ($regime['simples']) {
            $l[] = 'Documento emitido por ' . ($regime['mei'] ? 'MEI' : 'ME ou EPP') . ' optante pelo Simples Nacional.';
            if ($t['v_icms'] > 0) {
                $l[] = 'ICMS destacado de ' . self::dinheiro((int) round($t['v_icms'] * 100)) . ' sobre base de ' . self::dinheiro((int) round($t['v_bc_icms'] * 100))
                    . ', referente a devolucao, para estorno do debito pelo destinatario.';
            }
        }
        if ($t['v_st'] > 0) {
            $l[] = 'ICMS-ST devolvido: base ' . self::dinheiro((int) round($t['v_bc_st'] * 100)) . ', valor ' . self::dinheiro((int) round($t['v_st'] * 100)) . '.';
        }
        if ($t['st_ret_outras'] > 0) {
            $l[] = 'ICMS-ST retido anteriormente de ' . self::dinheiro((int) round($t['st_ret_outras'] * 100)) . ' lancado em outras despesas para ressarcimento do destinatario.';
        }
        if ($t['st_ret_info'] > 0) {
            $l[] = 'ICMS-ST retido anteriormente proporcional aos itens devolvidos: ' . self::dinheiro((int) round($t['st_ret_info'] * 100)) . '.';
        }
        if ($t['v_fcp_st'] > 0) {
            $l[] = 'FCP-ST devolvido: ' . self::dinheiro((int) round($t['v_fcp_st'] * 100)) . '.';
        }
        if ($t['v_ipi_devol'] > 0) {
            $l[] = 'IPI devolvido (vIPIDevol): ' . self::dinheiro((int) round($t['v_ipi_devol'] * 100)) . '.';
        }
        if ($t['difal'] > 0) {
            $l[] = 'DIFAL recolhido na entrada, proporcional aos itens devolvidos: ' . self::dinheiro((int) round($t['difal'] * 100)) . '.';
        }
        if ($t['v_pis'] > 0 || $t['v_cofins'] > 0) {
            $l[] = 'Estorno de credito: PIS ' . self::dinheiro((int) round($t['v_pis'] * 100)) . ' e COFINS ' . self::dinheiro((int) round($t['v_cofins'] * 100)) . '.';
        }

        return self::semAcento(implode(' ', $l));
    }

    // ── A ocorrência (banco) ────────────────────────────────────────────────────────────────────

    /**
     * Plano da NF-e de devolução de UMA ocorrência de compra: o XML do fornecedor, o item da nota de
     * cada linha devolvida e a quantidade na unidade da nota.
     *
     * Recusa (RuntimeException, com a frase que a tela mostra) quando a ocorrência não é desta
     * empresa ou não é de compra, está cancelada ou em rascunho, já tem NF-e valendo; a compra não
     * tem NF-e (só lançamentos) ou falta o XML; o XML não é desta empresa; a devolução é ao exterior;
     * uma linha não tem item da nota; ou a nota declararia mais do que voltou na linha.
     *
     * @return array<string,mixed>
     */
    public function planoDaOcorrencia(int $businessId, int $ocorrenciaId): array
    {
        $ocorrencia = $this->ocorrencia($businessId, $ocorrenciaId);
        if ($ocorrencia->estado === 'cancelada') {
            throw new RuntimeException("A devolução {$ocorrencia->numero} está cancelada: não cabe NF-e de devolução.");
        }
        if ($ocorrencia->efetivada_em === null) {
            throw new RuntimeException("A devolução {$ocorrencia->numero} ainda é rascunho: a NF-e sai depois de concluir.");
        }
        $existente = $this->nfeDaOcorrencia($businessId, $ocorrenciaId);
        if ($existente !== null) {
            throw new RuntimeException("A devolução {$ocorrencia->numero} já tem a NF-e de devolução {$existente->numero} ({$existente->status}).");
        }

        $compraId = (int) $ocorrencia->origem_transaction_id;
        $compra = $this->compra($businessId, $compraId);
        $nota = $this->xmlDaCompra($businessId, $compraId);
        $xml = $nota['xml'];

        $parametros = self::parametros($this->decodificar($ocorrencia->fiscal_parametros ?? null));
        $dets = $this->itensDoXml($xml);
        $linhas = $this->linhasDaCompra($businessId, $compraId);
        $mapa = $this->itemDeCadaLinha($businessId, (string) $nota['chave'], $dets, $linhas, $parametros['itens_nota']);

        $itensOcorrencia = DB::table('devolucao_ocorrencia_itens')
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->whereNotNull('purchase_line_id')
            ->get(['purchase_line_id', 'quantidade']);
        if ($itensOcorrencia->isEmpty()) {
            throw new RuntimeException("A devolução {$ocorrencia->numero} não tem item a devolver.");
        }

        [$jaPorLinha, $jaPorItem] = $this->jaDeclarado($businessId, $compraId);

        $itens = [];
        $porLinha = [];
        foreach ($itensOcorrencia as $i) {
            $linhaId = (int) $i->purchase_line_id;
            $linha = $linhas[$linhaId] ?? null;
            if ($linha === null) {
                throw new RuntimeException("Uma linha da devolução {$ocorrencia->numero} não está mais na compra.");
            }
            $nItem = $mapa['mapa'][$linhaId] ?? null;
            if ($nItem === null) {
                throw new RuntimeException("O produto {$linha['produto']} não tem item ligado na nota do fornecedor: escolha o item da nota em \"Regime e parâmetros\".");
            }
            $agora = (float) $i->quantidade;
            $jaLinha = (float) ($jaPorLinha[$linhaId] ?? 0);
            // Trava contra declarar duas vezes: o declarado nas NF-e de devolução mais o desta não passa
            // do que voltou na linha (purchase_lines.quantity_returned, C2 da onda 5).
            if (self::q4($jaLinha) + self::q4($agora) > self::q4((float) $linha['devolvido'])) {
                throw new RuntimeException("O produto {$linha['produto']}: com esta nota a NF-e de devolução declararia mais do que voltou na compra. Confira as devoluções anteriores.");
            }
            // Unidade da compra (base) → unidade da nota, pela quantidade ACUMULADA da linha.
            $qCom = self::q4((float) ($dets[$nItem]['quantidade'] ?? 0));
            $qLinha = self::q4((float) $linha['quantidade']);
            if ($qLinha <= 0 || $qCom <= 0) {
                throw new RuntimeException("O produto {$linha['produto']} está sem quantidade na compra ou na nota.");
            }
            $q4Agora = (int) round($qCom * self::q4($jaLinha + $agora) / $qLinha) - (int) round($qCom * self::q4($jaLinha) / $qLinha);
            $itens[$nItem] = ($itens[$nItem] ?? 0.0) + $q4Agora / 10000.0;
            $porLinha[$linhaId] = ($porLinha[$linhaId] ?? 0.0) + $agora;
        }

        return [
            'ocorrencia' => $ocorrencia,
            'compra'     => $compra,
            'chave'      => (string) $nota['chave'],
            'xml'        => $xml,
            'itens'      => $itens,
            'linhas'     => $porLinha,
            'ja'         => $jaPorItem,
            'parametros' => $parametros,
            'mapa'       => $mapa,
        ];
    }

    /**
     * O `dadosNfe` da NF-e de devolução da ocorrência (sem gravar nada: a prévia usa o mesmo).
     *
     * @param  array<string,mixed>|null  $plano
     * @return array<string,mixed>
     */
    public function dadosDaOcorrencia(int $businessId, int $ocorrenciaId, ?array $plano = null): array
    {
        $plano ??= $this->planoDaOcorrencia($businessId, $ocorrenciaId);
        $compra = $plano['compra'];
        $locationId = $compra->location_id !== null ? (int) $compra->location_id : null;
        $regime = $this->regimeDaEmpresa($businessId, $locationId);

        $montado = $this->montarDevolucaoCompra(
            xml: $plano['xml'],
            quantidades: $plano['itens'],
            jaDevolvido: $plano['ja'],
            parametros: $plano['parametros'],
            regime: $regime,
            contexto: $this->aliquotaInterna($businessId, $plano['xml'], $plano['parametros']) + [
                'referencia'        => self::modoReferencia(),
                'ocorrencia_numero' => (string) $plano['ocorrencia']->numero,
            ],
        );
        if ($montado['id_dest'] === 3) {
            throw new RuntimeException('Devolução ao exterior (UC-14) exige confirmação manual do despacho (DU-E) fora do ERP: emita com o contador.');
        }
        if (empty($montado['dest']['cnpj']) && empty($montado['dest']['cpf'])) {
            throw new RuntimeException('A nota do fornecedor não traz o CNPJ/CPF do emitente: não dá para devolver a ele.');
        }

        $emitente = $this->emitente($businessId, $locationId, (string) $montado['origem']['cnpj_empresa']);

        $dados = [
            'modelo'      => '55',
            'nat_op'      => $montado['nat_op'],
            'fin_nfe'     => 4,
            'tp_nf'       => 1,
            'id_dest'     => $montado['id_dest'],
            'dest'        => $montado['dest'],
            'dets'        => $montado['dets'],
            'total'       => $montado['total'],
            'pag'         => [['tpag' => '90', 'vpag' => 0]],
            'valor_total' => $montado['total']['v_nf'],
            'metadata'    => ['devolucao' => [
                'area'          => 'compra',
                'ocorrencia_id' => (int) $plano['ocorrencia']->id,
                'compra_id'     => (int) $compra->id,
                'chave_origem'  => $plano['chave'],
                'itens'         => $montado['itens'],
                'linhas'        => $plano['linhas'],
                'parametros'    => array_diff_key($plano['parametros'], ['salvo' => 1]),
                'regime'        => $regime['rotulo'],
            ]],
            'inf_cpl'     => $montado['inf_cpl'],
        ] + $emitente;
        if ($montado['ind_final'] === 1) {
            $dados['ind_final'] = 1;
        }
        if (self::modoReferencia() === DevolucaoService::REFERENCIA_CABECALHO) {
            $dados['ref_nfe'] = $plano['chave'];
        }

        return $dados;
    }

    /** Emite a NF-e de devolução de uma ocorrência de compra (ver `planoDaOcorrencia`). */
    public function emitirDaOcorrencia(int $businessId, int $ocorrenciaId): NfeEmissao
    {
        return $this->emitirSemRepetir($businessId, "compra-{$ocorrenciaId}",
            NfeEmissao::where('business_id', $businessId)->where('metadata->devolucao->ocorrencia_id', $ocorrenciaId)->where('metadata->devolucao->area', 'compra'),
            fn () => $this->nfeService->emitir($businessId, $this->dadosDaOcorrencia($businessId, $ocorrenciaId)));
    }

    /**
     * Prévia: itens, totais, texto complementar, alertas e o XML (sem número reservado, sem
     * assinatura, sem SEFAZ). Só leitura.
     *
     * @return array<string,mixed>
     */
    public function previaDaOcorrencia(int $businessId, int $ocorrenciaId): array
    {
        $plano = $this->planoDaOcorrencia($businessId, $ocorrenciaId);
        $dados = $this->dadosDaOcorrencia($businessId, $ocorrenciaId, $plano);
        $compra = $plano['compra'];
        $regime = $this->regimeDaEmpresa($businessId, $compra->location_id !== null ? (int) $compra->location_id : null);
        $montado = $this->montarDevolucaoCompra($plano['xml'], $plano['itens'], $plano['ja'], $plano['parametros'], $regime, [
            'referencia' => self::modoReferencia(),
            'ocorrencia_numero' => (string) $plano['ocorrencia']->numero,
        ] + $this->aliquotaInterna($businessId, $plano['xml'], $plano['parametros']));

        try {
            $xml = $this->nfeService->previaXml($businessId, $dados);
            $erroXml = null;
        } catch (\Throwable $e) {
            $xml = null;
            $erroXml = $e->getMessage();
        }
        $avisos = [];
        if ($plano['mapa']['pela_ordem']) {
            $avisos[] = 'Os itens da compra foram ligados aos da nota do fornecedor pela ordem: confira a descrição de cada item.';
        }

        return [
            'origem' => [
                'numero' => (string) $montado['origem']['numero'],
                'serie'  => (string) $montado['origem']['serie'],
                'data'   => (string) $montado['origem']['data'],
                'chave'  => $plano['chave'],
            ],
            'referencia'   => self::modoReferencia(),
            'regime'       => $regime,
            'parametros'   => $plano['parametros'],
            'natureza'     => $dados['nat_op'],
            'id_dest'      => $dados['id_dest'],
            'ind_final'    => (int) ($dados['ind_final'] ?? 0),
            'destinatario' => [
                'nome'      => (string) ($dados['dest']['nome'] ?? ''),
                'documento' => (string) ($dados['dest']['cnpj'] ?? $dados['dest']['cpf'] ?? ''),
                'uf'        => (string) ($dados['dest']['uf'] ?? ''),
            ],
            'itens'   => $montado['resumo'],
            'totais'  => [
                'produtos'       => $montado['total']['v_prod'],
                'desconto'       => $montado['total']['v_desc'],
                'frete'          => $montado['total']['v_frete'],
                'seguro'         => $montado['total']['v_seg'],
                'outras'         => $montado['total']['v_outro'],
                'base_icms'      => $montado['total']['v_bc_icms'],
                'icms'           => $montado['total']['v_icms'],
                'base_st'        => $montado['total']['v_bc_st'],
                'st'             => $montado['total']['v_st'],
                'st_retido_outras' => $montado['total']['st_ret_outras'],
                'fcp_st'         => $montado['total']['v_fcp_st'],
                'ipi'            => $montado['total']['v_ipi'],
                'ipi_devol'      => $montado['total']['v_ipi_devol'],
                'pis'            => $montado['total']['v_pis'],
                'cofins'         => $montado['total']['v_cofins'],
                'difal_entrada'  => $montado['total']['difal'],
                'nota'           => $montado['total']['v_nf'],
            ],
            'ucs'     => $montado['ucs'],
            'alertas' => $montado['alertas'],
            'notas'   => $montado['notas'],
            'inf_cpl' => (string) $dados['inf_cpl'],
            'avisos'  => $avisos,
            'xml'     => $xml,
            'erro_xml' => $erroXml,
        ];
    }

    /** A NF-e de devolução que vale para a ocorrência (autorizada ou a caminho), se houver. */
    public function nfeDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->devolucao->ocorrencia_id', $ocorrenciaId)
            ->where('metadata->devolucao->area', 'compra')
            ->whereIn('status', DevolucaoService::STATUS_QUE_CONSOMEM_SALDO)
            ->orderByDesc('id')
            ->first();
    }

    /** A última tentativa que NÃO vale (rejeitada, erro de envio, cancelada): a tela mostra o motivo. */
    public function ultimaRecusaDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->devolucao->ocorrencia_id', $ocorrenciaId)
            ->where('metadata->devolucao->area', 'compra')
            ->whereNotIn('status', DevolucaoService::STATUS_QUE_CONSOMEM_SALDO)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Cancela na SEFAZ a NF-e de devolução autorizada da ocorrência (evento 110111). A justificativa
     * tem de 15 a 255 caracteres (regra da SEFAZ); o prazo é a SEFAZ quem confere. Cancelada, a
     * nota deixa de consumir o saldo e a ocorrência pode emitir outra.
     */
    public function cancelarNfe(int $businessId, int $ocorrenciaId, string $justificativa): NfeEvento
    {
        $this->ocorrencia($businessId, $ocorrenciaId);
        $nota = $this->nfeDaOcorrencia($businessId, $ocorrenciaId);
        if ($nota === null || $nota->status !== 'autorizada') {
            throw new RuntimeException('Só a NF-e de devolução autorizada pode ser cancelada.');
        }

        return $this->nfeService->cancelar($businessId, (int) $nota->id, trim($justificativa));
    }

    /**
     * Situação da NF-e para a compra, antes de concluir (tela de registro): com nota, sem nota ou
     * faltando o XML; itens da nota e a ligação sugerida com as linhas; regime e padrões.
     *
     * @return array<string,mixed>
     */
    public function situacaoDaCompra(int $businessId, int $compraId): array
    {
        $compra = $this->compra($businessId, $compraId);
        $regime = $this->regimeDaEmpresa($businessId, $compra->location_id !== null ? (int) $compra->location_id : null);
        $base = [
            'regime'      => $regime,
            'finalidades' => self::FINALIDADES,
            'st_modos'    => self::ST_MODOS,
            'motivos'     => self::MOTIVOS,
            'padrao'      => array_diff_key(self::parametros(null), ['salvo' => 1]),
            'itens_nota'  => [],
            'linhas'      => [],
            'sugestao'    => [],
            'pela_ordem'  => false,
            'tem_st_retido' => false,
            'tem_acessorios' => false,
            'tem_pis'     => false,
        ];

        $chave = $this->chaveDaCompra($businessId, $compraId);
        if ($chave === null) {
            return $base + ['situacao' => 'sem_nota', 'chave' => null, 'motivo' => 'Compra sem NF-e do fornecedor: a devolução faz só os lançamentos (o estoque sai), sem nota de devolução.'];
        }
        $xml = $this->lerXmlGuardado($businessId, $chave);
        if ($xml === null) {
            return $base + ['situacao' => 'sem_xml', 'chave' => $chave, 'motivo' => 'A compra tem a NF-e ' . (int) substr($chave, 25, 9) . ' do fornecedor, mas o XML não está guardado: importe o XML para emitir a devolução.'];
        }

        $dets = $this->itensDoXml($xml);
        $linhas = $this->linhasDaCompra($businessId, $compraId);
        $mapa = $this->itemDeCadaLinha($businessId, $chave, $dets, $linhas, []);

        return array_merge($base, [
            'situacao'   => 'com_xml',
            'chave'      => $chave,
            'motivo'     => null,
            'itens_nota' => array_values($dets),
            'linhas'     => array_values(array_map(fn (array $l) => ['purchase_line_id' => (int) $l['id'], 'produto' => (string) $l['produto']], $linhas)),
            'sugestao'   => $mapa['mapa'],
            'pela_ordem' => $mapa['pela_ordem'],
            'tem_st_retido' => collect($dets)->contains(fn ($d) => in_array($d['cst'], ['60', '500'], true)),
            'tem_acessorios' => collect($dets)->contains(fn ($d) => $d['acessorios']),
            'tem_pis'    => collect($dets)->contains(fn ($d) => $d['tem_pis']),
        ]);
    }

    // ── O XML do fornecedor ──────────────────────────────────────────────────────────────────────

    /**
     * Guarda o XML da NF-e do fornecedor para a devolução (decisão do Luiz: a compra com NF-e importa
     * o XML). Confere a chave (44 dígitos e a mesma da compra), o destinatário (esta empresa) e, se o
     * XML traz o protocolo, que a nota foi autorizada. Grava em `devolucao-compra/{biz}/{chave}.xml`.
     *
     * @return array{chave:string, numero:string}
     */
    public function guardarXml(int $businessId, int $compraId, string $xml): array
    {
        $this->compra($businessId, $compraId);
        $chaveCompra = $this->chaveDaCompra($businessId, $compraId);
        if ($chaveCompra === null) {
            throw new RuntimeException('Ligue a NF-e do fornecedor à compra antes de importar o XML.');
        }
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            throw new RuntimeException('O arquivo não é um XML de NF-e legível.');
        }
        $inf = $dom->getElementsByTagName('infNFe')->item(0);
        $chave = $inf instanceof DOMElement ? (string) preg_replace('/\D/', '', $inf->getAttribute('Id')) : '';
        if (strlen($chave) !== 44) {
            throw new RuntimeException('O XML não traz a chave de acesso da NF-e.');
        }
        if ($chave !== $chaveCompra) {
            throw new RuntimeException('Este XML é da NF-e ' . (int) substr($chave, 25, 9) . ', e a compra está ligada à NF-e ' . (int) substr($chaveCompra, 25, 9) . '.');
        }
        $cnpjEmpresa = CnpjDoEmitente::resolver($businessId);
        $destino = $dom->getElementsByTagName('dest')->item(0);
        $cnpjDest = $destino instanceof DOMElement ? (string) preg_replace('/\D/', '', $this->texto($destino, 'CNPJ')) : '';
        if ($cnpjEmpresa !== null && ! LojaEmissora::ehNosso($businessId, $cnpjDest)) {
            throw new RuntimeException('Esta nota foi emitida para outro CNPJ, não para esta empresa.');
        }
        $prot = $dom->getElementsByTagName('infProt')->item(0);
        if ($prot instanceof DOMElement && ! in_array($this->texto($prot, 'cStat'), ['100', '150'], true)) {
            throw new RuntimeException('O XML traz uma nota que não foi autorizada pela SEFAZ.');
        }
        if (! ArquivoFiscal::gravar(self::caminhoXml($businessId, $chave), $xml)) {
            throw new RuntimeException('Não foi possível guardar o XML agora. Tente de novo.');
        }

        return ['chave' => $chave, 'numero' => (string) (int) substr($chave, 25, 9)];
    }

    /**
     * O XML da nota do fornecedor da compra. Procura, nesta ordem: a nota recebida (DF-e/importação,
     * `nfe_dfe_recebidos.xml_path`), a pasta antiga da entrada por XML (`public/xml_entrada/{cnpj}`) e
     * o XML guardado pela devolução.
     *
     * @return array{chave:string, xml:string}
     */
    public function xmlDaCompra(int $businessId, int $compraId): array
    {
        $chave = $this->chaveDaCompra($businessId, $compraId);
        if ($chave === null) {
            throw new RuntimeException('Compra sem NF-e do fornecedor: a devolução faz só os lançamentos, sem nota de devolução.');
        }
        $xml = $this->lerXmlGuardado($businessId, $chave);
        if ($xml === null) {
            throw new RuntimeException('Importe o XML da NF-e ' . (int) substr($chave, 25, 9) . ' do fornecedor para emitir a devolução.');
        }

        return ['chave' => $chave, 'xml' => $xml];
    }

    public static function caminhoXml(int $businessId, string $chave): string
    {
        return sprintf('%s/%d/%s.xml', self::PASTA_XML, $businessId, preg_replace('/\D/', '', $chave));
    }

    // ── Peças internas ──────────────────────────────────────────────────────────────────────────

    private static function modoReferencia(): string
    {
        return config('fiscal.devolucao_referencia') === DevolucaoService::REFERENCIA_CABECALHO
            ? DevolucaoService::REFERENCIA_CABECALHO
            : DevolucaoService::REFERENCIA_ITEM;
    }

    private static function dinheiro(int $centavos): string
    {
        return 'R$ ' . number_format($centavos / 100, 2, ',', '.');
    }

    /** @return array<string,mixed>|null */
    private function decodificar(mixed $valor): ?array
    {
        if (is_array($valor)) {
            return $valor;
        }
        if (is_string($valor) && $valor !== '') {
            $d = json_decode($valor, true);

            return is_array($d) ? $d : null;
        }

        return null;
    }

    private function ocorrencia(int $businessId, int $ocorrenciaId): object
    {
        // Tier 0: a ocorrência só é achada dentro da empresa, e só a de compra.
        $o = DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('id', $ocorrenciaId)
            ->where('area', 'compra')
            ->first();
        if ($o === null) {
            throw new RuntimeException("Devolução {$ocorrenciaId} não encontrada nesta empresa.");
        }

        return $o;
    }

    private function compra(int $businessId, int $compraId): object
    {
        $c = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('id', $compraId)
            ->where('type', 'purchase')
            ->first(['id', 'location_id', 'chave_entrada', 'contact_id']);
        if ($c === null) {
            throw new RuntimeException("Compra {$compraId} não encontrada nesta empresa.");
        }

        return $c;
    }

    /** A chave da NF-e do fornecedor ligada à compra (a mesma regra do `NotaDoFornecedor::daCompra`). */
    public function chaveDaCompra(int $businessId, int $compraId): ?string
    {
        $compra = $this->compra($businessId, $compraId);
        foreach ([(string) ($compra->chave_entrada ?? ''), (string) (DB::table('nfe_dfe_recebidos')
            ->where('business_id', $businessId)->where('transaction_id', $compraId)->value('chave_44') ?? '')] as $candidata) {
            $digitos = (string) preg_replace('/\D/', '', $candidata);
            if (strlen($digitos) === 44) {
                return $digitos;
            }
        }

        return null;
    }

    private function lerXmlGuardado(int $businessId, string $chave): ?string
    {
        $caminho = DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('chave_44', $chave)->value('xml_path');
        if (is_string($caminho) && $caminho !== '') {
            $disco = (string) config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO);
            try {
                if (Storage::disk($disco)->exists($caminho)) {
                    $xml = Storage::disk($disco)->get($caminho);
                    if (is_string($xml) && $xml !== '') {
                        return $xml;
                    }
                }
            } catch (\Throwable) {
                // disco indisponível: tenta os outros lugares
            }
            $xml = ArquivoFiscal::ler($caminho);
            if ($xml !== null && $xml !== '') {
                return $xml;
            }
        }

        $cnpj = (string) preg_replace('/\D/', '', (string) (DB::table('business')->where('id', $businessId)->value('cnpj') ?? ''));
        if ($cnpj !== '') {
            $antigo = public_path("xml_entrada/{$cnpj}/{$chave}.xml");
            if (is_file($antigo)) {
                $xml = (string) file_get_contents($antigo);
                if ($xml !== '') {
                    return $xml;
                }
            }
        }

        $xml = ArquivoFiscal::ler(self::caminhoXml($businessId, $chave));

        return $xml !== null && $xml !== '' ? $xml : null;
    }

    /**
     * Itens da nota do fornecedor, para a tela e a ligação com as linhas.
     *
     * @return array<int, array{n_item:int, codigo:string, descricao:string, quantidade:float, unidade:string, valor:float, cst:string, acessorios:bool, tem_pis:bool}>
     */
    private function itensDoXml(string $xml): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            throw new RuntimeException('XML da nota do fornecedor ilegível.');
        }
        $saida = [];
        foreach ($dom->getElementsByTagName('det') as $det) {
            /** @var DOMElement $det */
            $nItem = (int) $det->getAttribute('nItem');
            $prod = $this->filho($det, 'prod');
            $imposto = $this->filho($det, 'imposto');
            $icms = $this->grupo($imposto, 'ICMS');
            $saida[$nItem] = [
                'n_item'     => $nItem,
                'codigo'     => $this->texto($prod, 'cProd'),
                'descricao'  => $this->texto($prod, 'xProd'),
                'quantidade' => (float) $this->texto($prod, 'qCom'),
                'unidade'    => $this->texto($prod, 'uCom') ?: 'UN',
                'valor'      => (float) $this->texto($prod, 'vProd'),
                'cst'        => $this->texto($icms, 'CST') ?: $this->texto($icms, 'CSOSN'),
                'acessorios' => self::c($this->texto($prod, 'vFrete')) + self::c($this->texto($prod, 'vSeg'))
                    + self::c($this->texto($prod, 'vOutro')) + self::c($this->texto($prod, 'vDesc')) > 0,
                'tem_pis'    => self::c($this->texto($this->grupo($imposto, 'PIS'), 'vPIS')) > 0,
            ];
        }
        ksort($saida);

        return $saida;
    }

    /**
     * Linhas da compra (Tier 0 pela compra da empresa): quantidade comprada e devolvida, na unidade BASE.
     *
     * @return array<int, array{id:int, variation_id:int, quantidade:float, devolvido:float, produto:string}>
     */
    private function linhasDaCompra(int $businessId, int $compraId): array
    {
        $saida = [];
        DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->leftJoin('products as p', 'p.id', '=', 'pl.product_id')
            ->where('t.business_id', $businessId)
            ->where('t.id', $compraId)
            ->orderBy('pl.id')
            ->get(['pl.id', 'pl.variation_id', 'pl.quantity', 'pl.quantity_returned', 'p.name'])
            ->each(function ($l) use (&$saida) {
                $saida[(int) $l->id] = [
                    'id'           => (int) $l->id,
                    'variation_id' => (int) $l->variation_id,
                    'quantidade'   => (float) $l->quantity,
                    'devolvido'    => (float) $l->quantity_returned,
                    'produto'      => (string) ($l->name ?? "linha {$l->id}"),
                ];
            });

        return $saida;
    }

    /**
     * O item da nota do fornecedor de cada linha da compra. Nesta ordem:
     *  1. a escolha da pessoa, guardada nos parâmetros da ocorrência (`itens_nota`);
     *  2. a nota recebida pela entrada por XML (`nfe_dfe_itens`, gravados na ordem da nota, com a
     *     variação casada): variação que aparece uma vez só na nota liga direto;
     *  3. pela ordem, quando a compra tem o mesmo número de linhas que a nota tem de itens
     *     (`pela_ordem = true`: a prévia pede para conferir).
     *
     * @param  array<int, array<string,mixed>>  $dets
     * @param  array<int, array<string,mixed>>  $linhas
     * @param  array<int,int>  $escolha
     * @return array{mapa: array<int,int>, pela_ordem: bool}
     */
    private function itemDeCadaLinha(int $businessId, string $chave, array $dets, array $linhas, array $escolha): array
    {
        $mapa = [];
        foreach ($escolha as $linha => $nItem) {
            if (isset($linhas[$linha]) && isset($dets[$nItem])) {
                $mapa[$linha] = $nItem;
            }
        }

        $dfeId = DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('chave_44', $chave)->value('id');
        if ($dfeId !== null) {
            $variacoes = DB::table('nfe_dfe_itens')
                ->where('business_id', $businessId)
                ->where('dfe_recebido_id', $dfeId)
                ->orderBy('id')
                ->pluck('variation_id')
                ->values()
                ->all();
            if (count($variacoes) === count($dets)) {
                $contagem = array_count_values(array_map('intval', array_filter($variacoes)));
                foreach ($variacoes as $i => $variacao) {
                    if ($variacao === null || ($contagem[(int) $variacao] ?? 0) !== 1) {
                        continue;
                    }
                    foreach ($linhas as $id => $l) {
                        if (! isset($mapa[$id]) && $l['variation_id'] === (int) $variacao && ! in_array($i + 1, $mapa, true)) {
                            $mapa[$id] = $i + 1;
                        }
                    }
                }
            }
        }

        $pelaOrdem = false;
        if (count($mapa) < count($linhas) && count($linhas) === count($dets)) {
            $nItens = array_keys($dets);
            foreach (array_keys($linhas) as $i => $id) {
                if (! isset($mapa[$id]) && ! in_array($nItens[$i], $mapa, true)) {
                    $mapa[$id] = $nItens[$i];
                    $pelaOrdem = true;
                }
            }
        }

        return ['mapa' => $mapa, 'pela_ordem' => $pelaOrdem];
    }

    /**
     * O que as NF-e de devolução valendo desta compra já declararam: por linha (unidade base) e por
     * item da nota (unidade da nota).
     *
     * @return array{0: array<int,float>, 1: array<int,float>}
     */
    private function jaDeclarado(int $businessId, int $compraId): array
    {
        $porLinha = [];
        $porItem = [];
        NfeEmissao::where('business_id', $businessId)
            ->where('metadata->devolucao->area', 'compra')
            ->where('metadata->devolucao->compra_id', $compraId)
            ->whereIn('status', DevolucaoService::STATUS_QUE_CONSOMEM_SALDO)
            ->get(['id', 'metadata'])
            ->each(function (NfeEmissao $e) use (&$porLinha, &$porItem) {
                $dev = (array) (((array) ($e->metadata ?? []))['devolucao'] ?? []);
                foreach ((array) ($dev['linhas'] ?? []) as $linha => $q) {
                    $porLinha[(int) $linha] = ($porLinha[(int) $linha] ?? 0.0) + (float) $q;
                }
                foreach ((array) ($dev['itens'] ?? []) as $nItem => $q) {
                    $porItem[(int) $nItem] = ($porItem[(int) $nItem] ?? 0.0) + (float) $q;
                }
            });

        return [$porLinha, $porItem];
    }

    /**
     * Alíquota interna da UF da empresa para o DIFAL de uso/ativo (só informativo, no texto).
     *
     * @param  array<string,mixed>  $parametros
     * @return array{aliquota_interna?: float|null}
     */
    private function aliquotaInterna(int $businessId, string $xml, array $parametros): array
    {
        if (! in_array($parametros['finalidade'] ?? '', ['uso', 'ativo'], true)) {
            return [];
        }
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            return [];
        }
        $ufForn = $this->texto($this->primeiro($dom, 'enderEmit'), 'UF');
        $ufNossa = $this->texto($this->primeiro($dom, 'enderDest'), 'UF');
        if ($ufForn === '' || $ufNossa === '' || $ufForn === $ufNossa || $ufForn === 'EX') {
            return [];
        }

        return ['aliquota_interna' => $this->nfeService->internaDoDestino($businessId, $ufForn, $ufNossa)];
    }

    /**
     * Quem emite: o estabelecimento da compra (filial com emissor próprio sai pela filial). Recusa
     * quando o CNPJ que emitiria não é o destinatário da nota do fornecedor.
     *
     * @return array<string,mixed>
     */
    private function emitente(int $businessId, ?int $locationId, string $cnpjDestinatario): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        if ($business === null) {
            throw new RuntimeException("Empresa {$businessId} não encontrada.");
        }
        $emitente = $this->nfeService->resolverEmitente($business, $locationId, '55');
        $cnpjAgora = (string) preg_replace('/\D/', '', (string) ($emitente['emit']['cnpj'] ?? $business->cnpj ?? ''));
        if (trim($cnpjAgora, '0') === '') {
            $cnpjAgora = '';
        }
        if ($cnpjAgora !== '' && $cnpjDestinatario !== '' && $cnpjAgora !== $cnpjDestinatario) {
            throw new RuntimeException("A nota do fornecedor foi emitida para o CNPJ {$cnpjDestinatario} e a devolução sairia pelo {$cnpjAgora}: devolve o mesmo estabelecimento que comprou.");
        }

        $dados = [];
        if ($emitente['emit'] !== []) {
            $dados['emit'] = $emitente['emit'];
        }
        if ($emitente['serie'] !== null) {
            $dados['serie'] = $emitente['serie'];
        }
        if ($emitente['location_id'] !== null) {
            $dados['location_id'] = $emitente['location_id'];
        }

        return $dados;
    }

    /**
     * PIS ou COFINS da devolução de compra: CST 49 (outras operações de saída). Com o estorno no
     * documento (Lucro Real), a fração do crédito da entrada; sem ele, zerado (ajuste na EFD).
     *
     * @param  callable(string):int  $parte
     * @return array{0:array<string,mixed>, 1:int}
     */
    private function pisCofinsDaCompra(?DOMElement $grupo, string $tributo, callable $parte, bool $estorno): array
    {
        $chaveP = $tributo === 'PIS' ? 'ppis' : 'pcofins';
        $chaveV = $tributo === 'PIS' ? 'vpis' : 'vcofins';
        $valor = $parte($this->texto($grupo, 'v' . $tributo));
        if ($estorno && $valor > 0) {
            return [[
                'cst'   => '49',
                'vbc'   => $parte($this->texto($grupo, 'vBC')) / 100.0,
                $chaveP => (float) $this->texto($grupo, 'p' . $tributo),
                $chaveV => $valor / 100.0,
            ], $valor];
        }

        return [['cst' => '49', 'vbc' => 0.0, $chaveP => 0.0, $chaveV => 0.0], 0];
    }

    /**
     * Alertas da devolução (protótipo `alertas`, ramo compra).
     *
     * @param  array<string,bool>  $ucs
     * @param  array<string,float>  $t
     * @param  array<string,mixed>  $p
     * @param  array<string,mixed>  $regime
     * @param  array<string,mixed>  $origem
     * @return list<array{tipo:string, titulo:string, texto:string, uc:?string}>
     */
    private function alertas(array $ucs, array $t, array $p, array $regime, int $idDest, bool $temPisNaOrigem, bool $temIbsCbs, array $origem): array
    {
        $a = [];
        if ($regime['simples'] && $t['v_icms'] > 0) {
            $a[] = ['tipo' => 'info', 'titulo' => 'Destaque de ICMS por optante do Simples.', 'texto' => 'O ICMS de ' . self::dinheiro((int) round($t['v_icms'] * 100)) . ' em ' . ((int) $regime['crt'] === 2 ? 'CST' : 'CSOSN 900') . ' serve para o fornecedor estornar o débito. O texto complementar já traz a declaração.', 'uc' => 'UC-01'];
        }
        if (isset($ucs['UC-10'])) {
            $a[] = ['tipo' => 'aviso', 'titulo' => 'ST retido anteriormente: tratamento depende da UF.', 'texto' => 'Escolha em "Regime e parâmetros" como o ST retido volta ao fornecedor. O padrão é outras despesas com texto complementar.', 'uc' => 'UC-10'];
        }
        if (isset($ucs['UC-12'])) {
            $a[] = ['tipo' => 'aviso', 'titulo' => 'DIFAL pago na entrada não volta pela nota.', 'texto' => 'A recuperação de ' . self::dinheiro((int) round($t['difal'] * 100)) . ' é feita na apuração ou por restituição, conforme o RICMS de ' . $origem['uf_empresa'] . '.', 'uc' => 'UC-12'];
        }
        if ($regime['lucro_real'] && ! $p['estorno_pis_cofins'] && $temPisNaOrigem) {
            $a[] = ['tipo' => 'info', 'titulo' => 'Estorno de PIS/COFINS fora do documento.', 'texto' => 'Com a opção desligada, a nota sai com CST 49 sem valor e o ajuste do crédito fica na EFD-Contribuições.', 'uc' => 'UC-04'];
        }
        if ($temIbsCbs) {
            $a[] = ['tipo' => 'info', 'titulo' => 'IBS/CBS proporcionais à nota original.', 'texto' => 'Em homologação é exigido para o Regime Normal desde 01/07/2026; em produção a regra está como implementação futura (NT 2025.002 v1.51).', 'uc' => null];
        }
        if (isset($ucs['UC-19'])) {
            $a[] = ['tipo' => 'aviso', 'titulo' => 'ICMS desonerado na nota original.', 'texto' => 'O valor desonerado volta proporcional, sem deduzir do total. Confira o motivo da desoneração com o contador [VAR].', 'uc' => 'UC-19'];
        }
        if ($idDest === 3) {
            $a[] = ['tipo' => 'aviso', 'titulo' => 'Devolução ao exterior exige confirmação manual.', 'texto' => 'Depende de despacho (DU-E) fora do ERP.', 'uc' => 'UC-14'];
        }
        if (! $p['salvo']) {
            $a[] = ['tipo' => 'info', 'titulo' => 'Confira a finalidade da compra.', 'texto' => 'O CFOP de devolução vem de como a entrada foi escriturada. Sem escolha, vale "Comercialização (revenda)".', 'uc' => null];
        }

        return $a;
    }

    /**
     * Nota do fornecedor para o texto e as travas: número, série, data, valor, chave, CNPJ e UF dos
     * dois lados (o fornecedor emitiu, a empresa recebeu).
     *
     * @return array{numero:string, serie:string, data:string, valor:float, chave:string, cnpj_fornecedor:string, cnpj_empresa:string, uf_fornecedor:string, uf_empresa:string}
     */
    private function dadosDaNotaDoFornecedor(DOMDocument $dom, string $chave): array
    {
        $ide = $this->primeiro($dom, 'ide');
        $emit = $this->primeiro($dom, 'emit');
        $dest = $this->primeiro($dom, 'dest');
        $dhEmi = $this->texto($ide, 'dhEmi');
        $data = '';
        if ($dhEmi !== '') {
            try {
                $data = Carbon::parse($dhEmi)->format('d/m/Y');
            } catch (\Throwable) {
                $data = '';
            }
        }

        return [
            'numero'          => $this->texto($ide, 'nNF'),
            'serie'           => $this->texto($ide, 'serie'),
            'data'            => $data,
            'valor'           => (float) $this->texto($this->primeiro($dom, 'ICMSTot'), 'vNF'),
            'chave'           => $chave,
            'cnpj_fornecedor' => (string) preg_replace('/\D/', '', $this->texto($emit, 'CNPJ')),
            'cnpj_empresa'    => (string) preg_replace('/\D/', '', $this->texto($dest, 'CNPJ')),
            'uf_fornecedor'   => strtoupper($this->texto($this->primeiro($dom, 'enderEmit'), 'UF')),
            'uf_empresa'      => strtoupper($this->texto($this->primeiro($dom, 'enderDest'), 'UF')),
        ];
    }

    /**
     * O fornecedor (emitente da nota original) no formato do `dadosNfe['dest']`.
     *
     * @return array<string,string>
     */
    private function fornecedor(DOMDocument $dom): array
    {
        $emit = $this->primeiro($dom, 'emit');
        $end = $this->filho($emit, 'enderEmit');
        $ie = strtoupper($this->texto($emit, 'IE'));
        $out = [
            'cnpj'          => $this->texto($emit, 'CNPJ'),
            'cpf'           => $this->texto($emit, 'CPF'),
            'nome'          => $this->texto($emit, 'xNome'),
            // Fornecedor com IE é contribuinte (1); ISENTO (2); sem IE, não contribuinte (9).
            'ind_ie_dest'   => $ie === '' ? '9' : ($ie === 'ISENTO' ? '2' : '1'),
            'ie'            => $ie === 'ISENTO' ? '' : $ie,
            'logradouro'    => $this->texto($end, 'xLgr'),
            'numero'        => $this->texto($end, 'nro'),
            'bairro'        => $this->texto($end, 'xBairro'),
            'cod_municipio' => $this->texto($end, 'cMun'),
            'municipio'     => $this->texto($end, 'xMun'),
            'uf'            => $this->texto($end, 'UF'),
            'cep'           => $this->texto($end, 'CEP'),
        ];

        return array_filter($out, fn ($v) => $v !== '');
    }

    private function primeiro(DOMDocument $dom, string $tag): ?DOMElement
    {
        $el = $dom->getElementsByTagName($tag)->item(0);

        return $el instanceof DOMElement ? $el : null;
    }
}
