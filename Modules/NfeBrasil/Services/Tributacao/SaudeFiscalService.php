<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeFiscalRule;

/**
 * Saúde fiscal — o que vai virar rejeição antes da SEFAZ dizer (playbook Fiscal thread 14,
 * UC-NFTR-24 · UC-NFTR-25 · D-SUPORTE · US-NFE-010 "Filtro Suspeitas").
 *
 * SÓ LÊ. Nenhum método escreve; cada pendência traz a rota que a resolve. Toda consulta filtra
 * `business_id` explícito (roda fora de request também) — ADR 0093.
 *
 * As fontes são as mesmas que a emissão usa, para a lista não divergir do que a nota faz:
 *   - NCM padrão: `tributacao_default.ncm_default` → `business.ncm_padrao` (NfeService:125);
 *   - NCM válido: 8 dígitos e ≠ 00000000 (NfeService:465 cai no padrão fora disso);
 *   - itens que saíram com o NCM padrão: `nfe_emissoes.metadata.itens_ncm_padrao` (thread 17);
 *   - itens que saíram com CST/CFOP incoerente: `nfe_emissoes.metadata.avisos_fiscais`
 *     (`CoerenciaFiscalDoItem`, Sabor Brasil 2026-11-04 — avisa, não bloqueia).
 *
 * Bloqueante = a emissão falha ou a SEFAZ rejeita (NCM padrão inválido, certificado ausente ou
 * vencido). O resto é aviso e não muda o "pronto pra emitir".
 */
class SaudeFiscalService
{
    public const DIAS_CERTIFICADO = 30;
    public const DIAS_EMISSOES = 30;
    private const AMOSTRA = 20;

    /**
     * @return array{pronto: bool, bloqueantes: int,
     *   itens: list<array{tipo: string, bloqueante: bool, titulo: string, contagem: int, ids: list<int>, rota: string, parametros: array<string, scalar>}>}
     */
    public function avaliar(int $businessId): array
    {
        $itens = array_values(array_filter([
            $this->ncmPadrao($businessId),
            $this->certificado($businessId),
            $this->emitidosComNcmPadrao($businessId),
            $this->produtosSemNcm($businessId),
            $this->naturezaPendente($businessId),
            $this->emitidosComCstCfopIncoerente($businessId),
            $this->regrasSemIbsCbs($businessId),
            $this->nfseSemIbsCbs($businessId),
            ...$this->ncmForaDaTabela($businessId),
        ]));
        $bloqueantes = count(array_filter($itens, fn (array $i) => $i['bloqueante']));

        return ['pronto' => $bloqueantes === 0, 'bloqueantes' => $bloqueantes, 'itens' => $itens];
    }

    public static function ncmValido(?string $ncm): bool
    {
        return $ncm !== null && preg_match('/^\d{8}$/', $ncm) === 1 && $ncm !== '00000000';
    }

    private function ncmPadrao(int $biz): ?array
    {
        $default = DB::table('nfe_business_configs')->where('business_id', $biz)->value('tributacao_default');
        $ncm = json_decode((string) $default, true)['ncm_default']
            ?? DB::table('business')->where('id', $biz)->value('ncm_padrao');

        return self::ncmValido($ncm === null ? null : (string) $ncm) ? null : $this->item(
            'ncm_padrao_invalido', true, 'NCM padrão da empresa ausente ou 00000000', 1, [],
            'nfe-brasil.tributacao.config.show',
        );
    }

    private function certificado(int $biz): ?array
    {
        $validoAte = DB::table('nfe_certificados')->where('business_id', $biz)->where('ativo', true)
            ->whereNull('deleted_at')->max('valido_ate');
        $hoje = now()->startOfDay();

        if ($validoAte === null || $hoje->gt($validoAte)) {
            return $this->item('certificado_invalido', true, 'Certificado digital ausente ou vencido', 1, [],
                'nfe-brasil.certificado.status');
        }
        $dias = (int) $hoje->diffInDays($validoAte, false);

        return $dias <= self::DIAS_CERTIFICADO
            ? $this->item('certificado_vencendo', false, "Certificado vence em {$dias} dia(s)", $dias, [],
                'nfe-brasil.certificado.status')
            : null;
    }

    /** Produtos que já saíram em nota com o NCM padrão e continuam sem NCM próprio. */
    private function emitidosComNcmPadrao(int $biz): ?array
    {
        $ids = [];
        DB::table('nfe_emissoes')->where('business_id', $biz)->whereNull('deleted_at')
            ->where('created_at', '>=', now()->subDays(self::DIAS_EMISSOES))
            ->whereNotNull('metadata')->orderBy('id')->pluck('metadata')
            ->each(function ($m) use (&$ids) {
                foreach ((json_decode((string) $m, true)['itens_ncm_padrao'] ?? []) as $it) {
                    if (! empty($it['product_id'])) {
                        $ids[(int) $it['product_id']] = true;
                    }
                }
            });
        $ids = $this->semNcm($biz, array_keys($ids));

        return $ids === [] ? null : $this->item('emitido_com_ncm_padrao', false,
            'Produtos que saíram em nota com o NCM padrão', count($ids), array_slice($ids, 0, self::AMOSTRA),
            'products.index');
    }

    /** Produtos que saíram em nota com CST/CFOP incoerente nos últimos dias. Aviso, nunca bloqueia. */
    private function emitidosComCstCfopIncoerente(int $biz): ?array
    {
        $ids = [];
        DB::table('nfe_emissoes')->where('business_id', $biz)->whereNull('deleted_at')
            ->where('created_at', '>=', now()->subDays(self::DIAS_EMISSOES))
            ->whereNotNull('metadata')->orderBy('id')->pluck('metadata')
            ->each(function ($m) use (&$ids) {
                foreach ((json_decode((string) $m, true)['avisos_fiscais'] ?? []) as $it) {
                    if (! empty($it['product_id'])) {
                        $ids[(int) $it['product_id']] = true;
                    }
                }
            });
        $ids = array_keys($ids);
        sort($ids);

        return $ids === [] ? null : $this->item('emitido_com_cst_cfop_incoerente', false,
            'Produtos que saíram em nota com CST/CFOP incoerente (a nota saiu; confira com o contador)',
            count($ids), array_slice($ids, 0, self::AMOSTRA), 'nfe-brasil.tributacao.index');
    }

    private function produtosSemNcm(int $biz): ?array
    {
        $ids = $this->semNcm($biz, null);

        // UC-PIDX-42: "Revisar produtos" abre a consulta de produto já com o filtro "Falta NCM" e só os ativos,
        // o mesmo conjunto que este item conta.
        return $ids === [] ? null : $this->item('produto_sem_ncm', false, 'Produtos ativos sem NCM válido',
            count($ids), array_slice($ids, 0, self::AMOSTRA), 'products.index', ['falta_ncm' => 1, 'active_state' => 'active']);
    }

    /** Com a tabela oficial carregada (`fiscal:ncm-atualizar`): o NCM que saiu dela é recusado pela SEFAZ. @return list<array<string,mixed>> */
    private function ncmForaDaTabela(int $biz): array
    {
        ['fora' => $fora, 'saindo' => $saindo] = NcmOficial::produtosForaDaTabela($biz);

        return array_values(array_filter([
            $fora === [] ? null : $this->item('ncm_fora_da_tabela', false, 'Produtos com NCM que não vale mais na tabela oficial',
                count($fora), array_slice($fora, 0, self::AMOSTRA), 'products.index'),
            $saindo === [] ? null : $this->item('ncm_vai_sair', false, 'Produtos com NCM que sai da tabela oficial em até ' . NcmOficial::DIAS_DE_AVISO . ' dias',
                count($saindo), array_slice($saindo, 0, self::AMOSTRA), 'products.index'),
        ]));
    }

    /** Thread 29 · R-NFE-034: produtos marcados como "natureza a decidir" (ICMS × ISS). Aviso. */
    private function naturezaPendente(int $biz): ?array
    {
        if (! NaturezaFiscalService::disponivel()) {
            return null;
        }
        $ids = DB::table('nfe_naturezas_produto')->where('business_id', $biz)->where('natureza', 'pendente')
            ->orderBy('product_id')->pluck('product_id')->map(fn ($id) => (int) $id)->all();

        return $ids === [] ? null : $this->item('natureza_a_decidir', false,
            'Produtos com natureza a decidir (ICMS ou ISS) — emitem pelo padrão da UF', count($ids),
            array_slice($ids, 0, self::AMOSTRA), 'nfe-brasil.tributacao.index');
    }

    /**
     * Regra por NCM sem o código do IBS e da CBS em empresa do regime normal: a nota do item sai sem o
     * grupo, e a SEFAZ passa a recusar (NT 2025.002). Simples e MEI ficam de fora.
     */
    private function regrasSemIbsCbs(int $biz): ?array
    {
        $regime = DB::table('nfe_business_configs')->where('business_id', $biz)->value('regime');
        if (! in_array($regime, ['lucro_presumido', 'lucro_real'], true)) {
            return null;
        }
        $q = DB::table('nfe_fiscal_rules')->where('business_id', $biz)->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereNull('c_class_trib')->orWhere('c_class_trib', '')->orWhereNull('cst_ibs')->orWhere('cst_ibs', ''));
        if (NfeFiscalRule::temVersionamento()) {
            $q->where(fn ($w) => $w->whereNull('valida_ate')->orWhere('valida_ate', '>=', now()->toDateString()));
        }
        $ids = $q->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $ids === [] ? null : $this->item('regra_sem_ibs_cbs', false,
            'Regras fiscais sem o código do IBS e da CBS', count($ids), array_slice($ids, 0, self::AMOSTRA),
            'nfe-brasil.tributacao.index');
    }

    /**
     * NFS-e sem a classificação do IBS e da CBS: o regime normal já leva, e ME e EPP do Simples passam a
     * levar em 01/03/2027 (nfse.ibscbs_simples_desde). MEI fica de fora. Avisa antes da data, não trava.
     */
    private function nfseSemIbsCbs(int $biz): ?array
    {
        $regime = DB::table('nfe_business_configs')->where('business_id', $biz)->value('regime');
        $falta = $regime !== null && $regime !== 'mei' && DB::table('nfse_provider_configs')->where('business_id', $biz)->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereNull('ibscbs_cst')->orWhereNull('ibscbs_cclasstrib')->orWhereNull('ibscbs_cindop'))->exists();

        return $falta ? $this->item('nfse_sem_ibs_cbs', false,
            $regime === 'simples' ? 'NFS-e sem a classificação do IBS e da CBS, exigida do Simples a partir de março de 2027' : 'NFS-e sem a classificação do IBS e da CBS',
            1, [], 'fiscal.config.index') : null;
    }

    /** @param list<int>|null $restringir */
    private function semNcm(int $biz, ?array $restringir): array
    {
        if ($restringir === []) {
            return [];
        }
        $q = DB::table('products')->where('business_id', $biz)->where('is_inactive', 0)
            ->whereNull('deleted_at')->where(fn ($w) => $w->whereNull('type')->orWhere('type', '!=', 'modifier'))
            ->where(fn ($w) => $w->whereRaw("ncm NOT REGEXP '^[0-9]{8}$'")->orWhere('ncm', '00000000'));
        if ($restringir !== null) {
            $q->whereIn('id', $restringir);
        }

        return $q->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @param array<string, scalar> $parametros parâmetros da rota (filtros da tela de destino) */
    private function item(string $tipo, bool $bloqueante, string $titulo, int $contagem, array $ids, string $rota, array $parametros = []): array
    {
        return compact('tipo', 'bloqueante', 'titulo', 'contagem', 'ids', 'rota', 'parametros');
    }
}
