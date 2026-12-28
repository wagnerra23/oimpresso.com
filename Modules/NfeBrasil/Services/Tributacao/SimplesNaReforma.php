<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Carbon\CarbonImmutable;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/**
 * IBS e CBS na nota de quem é do Simples (CRT 1), pela NT 2026.005 v1.01. Dois caminhos, os dois desligados:
 *
 *  - `simples_2027`: o imposto vai dentro do DAS. A nota diz quanto do DAS é IBS e CBS (`gTribSN`), sem `gIBSCBS`.
 *    Percentual = alíquota efetiva do Anexo × a parte do IBS e da CBS (LC 123/2006 com a LC 214/2025, art. 517).
 *    É o crédito que o comprador do regime regular toma, por isso o valor não muda o preço nem o total.
 *  - `simples_por_fora`: a empresa optou pelo regime regular do IBS e da CBS. A nota sai com `tpRegimeIBSCBS` 1 e o
 *    `gIBSCBS` cheio, como a do regime normal, e o DAS não leva mais os dois.
 *
 * Só entra a venda: remessa, transferência e as outras operações seguem como estão (o código delas é do contador). O
 * excesso de sublimite (CRT 2) também fica de fora: a parte do IBS sai do DAS e muda a conta.
 */
final class SimplesNaReforma
{
    public const DENTRO = 'simples_2027';

    public const FORA = 'simples_por_fora';

    /** `cAtivSN`: revenda e venda do que a empresa industrializa (Anexo I) e operação não tributável. */
    private const ATIVIDADE_VENDA = '01';

    private const ATIVIDADE_SEM_TRIBUTO = '90';

    /** CFOP de venda: 5.1xx e 6.1xx menos as transferências, venda com ST e venda de combustível. */
    private const CFOP_DE_VENDA = '/^[56](10[1-9]|11\d|12[0-79]|40[1-5]|65[1-6])$/';

    /**
     * Os itens da nota com o que o Simples declara, ou nulo quando nada muda.
     *
     * @param array<string,mixed> $dadosNfe
     * @return array{regime:?string,dets:list<array<string,mixed>>}|null
     */
    public static function naNota(int $businessId, int $crt, array $dadosNfe, CarbonImmutable $dia): ?array
    {
        if ($crt !== 1 || (int) ($dadosNfe['fin_nfe'] ?? 1) !== 1) {
            return null;
        }
        $ligadas = FuncoesDoFiscal::ligadas($businessId);
        $data = $dia->format('Y-m-d');
        if (in_array(self::FORA, $ligadas, true) && $data >= (string) config('nfebrasil.simples_na_reforma.por_fora_desde', '')) {
            $doAno = IbsCbsDoItem::doAno($dia->year, fn (string $m) => new \RuntimeException($m));
            $dets = array_map(fn (array $det): array => self::porFora($det, $doAno), array_values((array) $dadosNfe['dets']));

            return ['regime' => '1', 'dets' => $dets];
        }
        if (! in_array(self::DENTRO, $ligadas, true) || $data < (string) config('nfebrasil.simples_na_reforma.dentro_desde', '')) {
            return null;
        }
        $aliquotas = self::aliquotas($businessId, $dia);
        if ($aliquotas === null) {
            return null; // sem receita ou acima do sublimite: a venda avisa o motivo, e a nota sai como antes
        }

        return ['regime' => null, 'dets' => array_map(fn (array $det): array => self::porDentro($det, $aliquotas), array_values((array) $dadosNfe['dets']))];
    }

    /**
     * Percentuais do mês, em pontos com 4 casas, como o leiaute pede. A receita é a informada pelo contador ou, sem
     * ela, a soma das vendas do sistema.
     *
     * @return array{ibs:float,cbs:float,anexo:string,rbt12:float}|null
     */
    public static function aliquotas(int $businessId, CarbonImmutable $dia): ?array
    {
        $ajustes = FuncoesDoFiscal::ajustes($businessId);
        $anexo = (string) $ajustes['simples_anexo'];
        $das = new ApuracaoDasService();
        $r = (float) $ajustes['simples_rbt12'] > 0
            ? $das->calcular($anexo, (float) $ajustes['simples_rbt12'], 0.0, $dia->year)
            : $das->apurar($businessId, $dia, $anexo);
        $parte = $r['faixa'] === null ? null : ApuracaoDasService::reparticaoIbsCbs($anexo, (int) $r['faixa'], $dia->year);
        if ($parte === null || $r['acima_sublimite']) {
            return null;
        }

        return [
            'ibs' => round((float) $r['aliquota_efetiva'] * $parte['ibs'], 4),
            'cbs' => round((float) $r['aliquota_efetiva'] * $parte['cbs'], 4),
            'anexo' => $anexo, 'rbt12' => (float) $r['rbt12'],
        ];
    }

    /** Por que a nota do Simples vai sair sem os campos novos, para o aviso antes de emitir. */
    public static function aviso(int $businessId, CarbonImmutable $dia): ?string
    {
        if (! FuncoesDoFiscal::ligada($businessId, self::DENTRO) || $dia->format('Y-m-d') < (string) config('nfebrasil.simples_na_reforma.dentro_desde', '')
            || FuncoesDoFiscal::ligada($businessId, self::FORA) || self::aliquotas($businessId, $dia) !== null) {
            return null;
        }

        return 'A nota vai sair sem a parte do IBS e da CBS do Simples: falta a receita dos últimos 12 meses, ou ela passou do sublimite. Peça ao contador o valor e informe na Configuração do Fiscal.';
    }

    /**
     * @param array<string,mixed> $det
     * @param array{ibs:float,cbs:float,anexo:string,rbt12:float} $a
     * @return array<string,mixed>
     */
    private static function porDentro(array $det, array $a): array
    {
        if (preg_match(self::CFOP_DE_VENDA, (string) ($det['cfop'] ?? '')) !== 1) {
            return $det;
        }
        $cst = (string) ($det['ibscbs']['cst'] ?? '') ?: '000';
        $det['ibscbs'] = ['cst' => $cst, 'c_class_trib' => (string) ($det['ibscbs']['c_class_trib'] ?? '') ?: '000001', 'partes' => ['base' => null]];
        if (in_array($cst, IbsCbsDoItem::CST_SEM_VALOR, true)) {
            return $det + ['ativ_sn' => self::ATIVIDADE_SEM_TRIBUTO];
        }
        $receita = self::receitaDoItem($det);

        return $det + ['ativ_sn' => self::ATIVIDADE_VENDA, 'trib_sn' => [
            'p_ibs' => $a['ibs'], 'v_ibs' => round($receita * $a['ibs'] / 100, 2),
            'p_cbs' => $a['cbs'], 'v_cbs' => round($receita * $a['cbs'] / 100, 2),
        ]];
    }

    /**
     * @param array<string,mixed> $det
     * @param array{uf:float,mun:float,cbs:float} $doAno
     * @return array<string,mixed>
     */
    private static function porFora(array $det, array $doAno): array
    {
        if (preg_match(self::CFOP_DE_VENDA, (string) ($det['cfop'] ?? '')) !== 1) {
            return $det;
        }
        // Produto sem classificação própria sai como operação comum, tributada por inteiro (CST 000, cClassTrib 000001).
        $det['ibscbs'] = ($det['ibscbs']['cst'] ?? '') !== '' ? $det['ibscbs'] : self::tributadaPorInteiro(self::receitaDoItem($det), $doAno);

        return $det + ['ativ_sn' => in_array((string) $det['ibscbs']['cst'], IbsCbsDoItem::CST_SEM_VALOR, true) ? self::ATIVIDADE_SEM_TRIBUTO : self::ATIVIDADE_VENDA];
    }

    /** @param array{uf:float,mun:float,cbs:float} $doAno @return array<string,mixed> */
    private static function tributadaPorInteiro(float $base, array $doAno): array
    {
        $c = IbsCbsDoItem::campos('000', $base, $doAno);

        return ['cst' => '000', 'c_class_trib' => '000001', 'vbc' => $base, 'valor_ibs' => $c['valor_ibs'], 'valor_cbs' => $c['valor_cbs'],
            'aliquota_ibs' => $c['aliquota_ibs'], 'aliquota_cbs' => $c['aliquota_cbs'], 'partes' => $c['ibs_cbs']];
    }

    /** @param array<string,mixed> $det */
    private static function receitaDoItem(array $det): float
    {
        return round((float) ($det['vprod'] ?? 0) - (float) ($det['vdesc'] ?? 0) + (float) ($det['vfrete'] ?? 0)
            + (float) ($det['vseg'] ?? 0) + (float) ($det['voutro'] ?? 0), 2);
    }
}
