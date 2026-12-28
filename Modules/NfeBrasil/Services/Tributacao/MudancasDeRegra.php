<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * As mudanças de regra oficial que chegam nos próximos dias e quais produtos da empresa cada uma pega. As datas são as
 * mesmas que a emissão obedece (`nfebrasil.*`): mudar a data lá muda o aviso junto. O NCM vem da tabela do Siscomex. Só lê.
 */
final class MudancasDeRegra
{
    public const DIAS_DE_AVISO = 60;

    /** @return list<array{chave:string,dia:string,titulo:string,fonte:string,quantos:int,produtos:list<int>}> do mais próximo ao mais distante */
    public static function daEmpresa(int $businessId): array
    {
        $regime = (string) DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime');
        $normal = in_array($regime, ['lucro_presumido', 'lucro_real'], true);
        $ativos = fn () => DB::table('products as p')->where('p.business_id', $businessId)->where('p.is_inactive', 0)->whereNull('p.deleted_at');
        // O produto segue a regra do NCM dele, se a empresa cadastrou uma.
        $comRegra = fn (\Closure $filtro) => $ativos()->whereIn('p.ncm', fn ($q) => $filtro($q->select('r.ncm')->from('nfe_fiscal_rules as r')->where('r.business_id', $businessId)->whereNull('r.deleted_at')));

        $saida = [];
        $junta = function (string $chave, string $dia, string $titulo, string $fonte, \Closure $produtos) use (&$saida): void {
            $hoje = CarbonImmutable::now()->startOfDay();
            $quando = CarbonImmutable::parse($dia);
            if ($quando->lt($hoje) || $quando->gt($hoje->addDays(self::DIAS_DE_AVISO))) {
                return;
            }
            $ids = $produtos()->orderBy('p.id')->pluck('p.id')->map(fn ($i): int => (int) $i)->all();
            if ($ids !== []) {
                $saida[] = ['chave' => $chave, 'dia' => $dia, 'titulo' => $titulo, 'fonte' => $fonte, 'quantos' => count($ids), 'produtos' => array_slice($ids, 0, 50)];
            }
        };

        if ($normal) {
            $junta('cbs_sem_codigo', '2027-01-01', 'A CBS passa a ser calculada na nota, e estes produtos têm regra sem o código dela', 'LC 214/2025, art. 347',
                fn () => $comRegra(fn ($q) => $q->where(fn ($w) => $w->whereNull('r.cst_ibs')->orWhere('r.cst_ibs', '')->orWhereNull('r.c_class_trib')->orWhere('r.c_class_trib', ''))));
            $junta('fim_pis_cofins', CarbonImmutable::parse((string) config('nfebrasil.pis_cofins_ate'))->addDay()->toDateString(), 'PIS e Cofins saem da nota, e a CBS passa a ser cobrada', 'Comunicado conjunto da Receita e do Comitê Gestor de 23/12/2026',
                fn () => $comRegra(fn ($q) => $q->whereIn('r.cst_pis', ['01', '02'])));
            $junta('total_com_cbs', (string) config('nfebrasil.vnftot_desde.producao'), 'O total da nota passa a somar a CBS e o IBS: confira o preço', 'NT 2025.002, regra W60-05', $ativos);
        } elseif ($regime === 'simples') {
            $junta('simples_reforma', (string) config('nfebrasil.simples_na_reforma.dentro_desde'), 'A nota do Simples passa a mostrar o IBS e a CBS de dentro do DAS', 'Ato Conjunto RFB/CGIBS 7/2026', $ativos);
        }
        if (NcmOficial::carregada()) {
            foreach ($ativos()->join('nfe_ncm_oficial as o', 'o.codigo', '=', 'p.ncm')->whereNotNull('o.fim')->distinct()->pluck('o.fim') as $fim) {
                $sai = CarbonImmutable::parse((string) $fim)->addDay()->toDateString();
                $junta("ncm_{$sai}", $sai, 'O NCM destes produtos sai da tabela oficial, e a SEFAZ passa a recusar', 'Tabela NCM do Siscomex',
                    fn () => $ativos()->join('nfe_ncm_oficial as o', 'o.codigo', '=', 'p.ncm')->whereDate('o.fim', $fim));
            }
        }
        usort($saida, fn (array $a, array $b): int => $a['dia'] <=> $b['dia']);

        return $saida;
    }
}
