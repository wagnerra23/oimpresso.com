<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\Sped\NotaNoSped;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeIcmsUf;
use Modules\NfeBrasil\Services\Concerns\ResolveUfEmitente;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use RuntimeException;

/**
 * O ICMS que a empresa deve ao próprio estado quando compra de fornecedor de outro (diferencial de alíquotas).
 *
 * Duas contas, porque dependem do que será feito com a mercadoria:
 * - uso próprio ou imobilizado: LC 87/1996, art. 13, IX, `b` e § 6º, II (redação da LC 190/2022). A base é a do estado de
 *   destino, com o imposto daqui por dentro: (valor − ICMS da origem) ÷ (1 − alíquota daqui). O que falta para a
 *   alíquota daqui é o que se paga. Há estado que cobra só a diferença de alíquota sobre o valor da nota: `unica`.
 * - revenda no Simples: LC 123/2006, art. 13, § 1º, XIII, `g`: a diferença de alíquota sobre o valor da compra, sem o
 *   IPI, só nos estados que cobram.
 *
 * Só calcula e mostra. Quem decide a finalidade e paga a guia é a pessoa; a alíquota daqui é a que o contador cadastrou.
 */
class DifalDaCompra
{
    use ResolveUfEmitente;

    /** Origem da mercadoria que leva 4% entre estados (Resolução do Senado 13/2012). */
    private const IMPORTADA = ['1', '2', '3', '8'];

    /**
     * @return array{uf_origem:string,uf_destino:string,interna:float,base:string,simples:bool,uso:float,revenda:float,
     *     itens:list<array{nome:string,valor:float,inter:float,uso:float,revenda:float,motivo:?string}>}
     */
    public function daNota(int $businessId, int $dfeId): array
    {
        $dfe = NfeDfeRecebido::where('business_id', $businessId)->whereKey($dfeId)->firstOrFail();
        $disco = Storage::disk(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
        $nota = NotaNoSped::ler($dfe->xml_path && $disco->exists($dfe->xml_path) ? (string) $disco->get($dfe->xml_path) : ArquivoFiscal::ler((string) $dfe->xml_path), true)
            ?? throw new RuntimeException('Esta nota ainda não tem o XML completo. Dê ciência e busque de novo.');
        $daqui = $this->resolverUfEmitente($businessId);
        $deLa = (string) (\NFePHP\Common\UFList::getUFByCode((int) substr($nota->chave, 0, 2)));
        if ($deLa === $daqui) {
            throw new RuntimeException('O fornecedor é do mesmo estado: não há diferença de alíquota a pagar.');
        }
        if ($nota->entrada) {
            throw new RuntimeException('Esta é uma nota de entrada do próprio fornecedor, e não uma compra sua.');
        }
        try {
            $interna = NfeIcmsUf::aliquotaInterna($businessId, $deLa, $daqui, $nota->data);
        } catch (\RuntimeException $e) {
            throw new RuntimeException("Falta a alíquota interna de {$daqui} na Tributação, para compra de {$deLa}. Quem informa é o contador.", 0, $e);
        }
        $tabela = NfeIcmsUf::aliquotaInterestadual($businessId, $deLa, $daqui, $nota->data);
        $dupla = FuncoesDoFiscal::ajustes($businessId)['difal_compra_base'] === 'dupla';
        $simples = in_array((string) DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime'), ['simples', 'mei', ''], true);

        $itens = [];
        $uso = $revenda = 0;
        foreach ($nota->itens as $i) {
            $sufixo = substr((string) $i['cst'], -2);
            $inter = $i['aliq'] > 0 ? $i['aliq'] / 100 : (in_array($i['orig'], self::IMPORTADA, true) ? 0.04 : $tabela);
            $motivo = match (true) {
                $i['st'] > 0 || $sufixo === '60' || $i['cst'] === '500' => 'o ICMS já veio pago por substituição',
                ! $i['simples'] && in_array($sufixo, ['40', '41', '50'], true) => 'isento ou não tributado na origem: veja com o contador',
                $inter === null => 'sem a alíquota entre os dois estados na Tributação',
                default => null,
            };
            $c = $motivo === null ? self::contas((int) $i['operacao'], (int) $i['ipi'], (float) $inter, $interna, $dupla) : ['uso' => 0, 'revenda' => 0];
            $c['revenda'] = $simples ? $c['revenda'] : 0; // no regime normal a revenda se acerta na venda
            $uso += $c['uso'];
            $revenda += $c['revenda'];
            $itens[] = ['nome' => (string) $i['descricao'], 'valor' => $i['operacao'] / 100, 'inter' => (float) $inter * 100, 'uso' => $c['uso'] / 100, 'revenda' => $c['revenda'] / 100, 'motivo' => $motivo];
        }

        return ['uf_origem' => $deLa, 'uf_destino' => $daqui, 'interna' => $interna * 100, 'base' => $dupla ? 'dupla' : 'unica', 'simples' => $simples, 'uso' => $uso / 100, 'revenda' => $revenda / 100, 'itens' => $itens];
    }

    /**
     * Tudo em centavos. `operacao` é o valor do item com frete, seguro, outras despesas e IPI, menos o desconto.
     *
     * @return array{uso:int,revenda:int}
     */
    public static function contas(int $operacao, int $ipi, float $inter, float $interna, bool $dupla): array
    {
        $daOrigem = (int) round($operacao * $inter);
        $uso = $dupla ? (int) round(round(($operacao - $daOrigem) / (1 - $interna)) * $interna) - $daOrigem : (int) round($operacao * ($interna - $inter));

        return ['uso' => max(0, $uso), 'revenda' => max(0, (int) round(($operacao - $ipi) * ($interna - $inter)))];
    }
}
