<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prontidão de cada associação para as oportunidades da rede ([W] 2026-11-30).
 *
 * Cruza o catálogo `resources/uniafibro/oportunidades.php` (a mesma fonte da página pública
 * /oportunidades) com o que a associação já tem: CNPJ e data de fundação na ficha, e os
 * documentos na lista (removido não conta, D3; certidão só conta se válida hoje).
 *
 * Para cada oportunidade devolve:
 *  - `pode`   — tem tudo e o tempo de CNPJ;
 *  - `falta`  — lista do que falta (chaves do catálogo);
 *  - `a_partir_de` — quando cumpre o tempo mínimo (Lei 13.019/2014, art. 33, V, a), se ainda não
 *                    cumpre; `null` quando cumpre ou quando a data de fundação não foi informada
 *                    (aí 'fundada_em' entra em `falta`).
 *
 * Função pura de (empresa, alcance, hoje), com `business_id` explícito (ADR 0093). Só devolve
 * id, nome de associação e chaves do catálogo: nenhum dado pessoal (D5). Fica no painel; nunca
 * vai para o site público.
 */
class ProntidaoDaRede
{
    /** @return array<string, mixed> */
    public static function catalogo(): array
    {
        return require resource_path('uniafibro/oportunidades.php');
    }

    /**
     * Tempo de CNPJ (MROSC): conta da ABERTURA DO CNPJ. Quando a ficha está ligada a uma linha do
     * mapeamento (`assoc_mapa.associacao_id`, mesma empresa) com a abertura levantada na Receita, vale
     * ela; senão, a data da ficha (`fundada_em`). `$aberturaCnpj` (id da ficha => AAAA-MM-DD) vem de quem
     * já leu o mapa em outra empresa (Dossiê da associação com empresa própria) e prevalece.
     *
     * @param  list<int>|null  $associacaoIds  alcance do usuário; `null` = a rede inteira
     * @param  array<int, string>  $aberturaCnpj
     * @return list<array{associacao_id:int, associacao:string, tem:list<string>, oportunidades:list<array{chave:string, titulo:string, pode:bool, falta:list<string>, a_partir_de:string|null}>}>
     */
    public function calcular(int $businessId, ?array $associacaoIds, ?CarbonImmutable $hoje = null, array $aberturaCnpj = []): array
    {
        if ($associacaoIds === []) {
            return [];
        }
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $catalogo = self::catalogo();

        $associacoes = DB::table('assoc_associacoes')
            ->where('business_id', $businessId)
            ->where('situacao', '!=', 'desligada')
            ->when($associacaoIds !== null, fn ($q) => $q->whereIn('id', $associacaoIds))
            ->orderBy('nome')
            ->get(['id', 'nome', 'cnpj', 'fundada_em']);

        if ($associacoes->isEmpty()) {
            return [];
        }

        $aberturaCnpj += self::aberturasDoMapa($businessId, $associacoes->pluck('id')->map('intval')->all());

        $documentos = DB::table('assoc_documentos')
            ->where('business_id', $businessId)
            ->whereNull('removido_em')
            ->whereIn('associacao_id', $associacoes->pluck('id'))
            // US-ASSOC-007: recusado e versão substituída não contam; documento da associada não é da associação.
            ->when(Schema::hasColumn('assoc_documentos', 'situacao'), fn ($q) => $q->where('situacao', '!=', 'recusado')
                ->whereNull('substituido_em')->whereNull('associada_id'))
            ->get(['associacao_id', 'tipo', 'validade'])
            ->groupBy('associacao_id');

        $saida = [];
        foreach ($associacoes as $a) {
            $docs = $documentos->get($a->id, collect());
            $tem = [];
            if (trim((string) $a->cnpj) !== '') {
                $tem[] = 'cnpj';
            }
            foreach (array_keys($catalogo['documentos']) as $chave) {
                if ($chave === 'cnpj') {
                    continue;
                }
                $doTipo = $docs->where('tipo', $chave);
                $valido = $chave === 'certidao'
                    ? $doTipo->contains(fn ($d) => $d->validade === null || CarbonImmutable::parse($d->validade)->startOfDay()->gte($hoje))
                    : $doTipo->isNotEmpty();
                if ($valido) {
                    $tem[] = $chave;
                }
            }

            $desde = $aberturaCnpj[(int) $a->id] ?? $a->fundada_em;
            $fundada = $desde !== null ? CarbonImmutable::parse($desde)->startOfDay() : null;
            $ops = [];
            foreach ($catalogo['oportunidades'] as $chave => $op) {
                $falta = array_values(array_diff($op['requisitos'], $tem));
                $aPartirDe = null;
                $anos = (int) $op['anos'];
                if ($anos > 0) {
                    if ($fundada === null) {
                        $falta[] = 'fundada_em';
                    } elseif ($fundada->addYears($anos)->gt($hoje)) {
                        $aPartirDe = $fundada->addYears($anos)->toDateString();
                    }
                }
                $ops[] = [
                    'chave' => (string) $chave,
                    'titulo' => (string) $op['titulo'],
                    'pode' => $falta === [] && $aPartirDe === null,
                    'falta' => $falta,
                    'a_partir_de' => $aPartirDe,
                ];
            }

            $saida[] = [
                'associacao_id' => (int) $a->id,
                'associacao' => (string) $a->nome,
                'tem' => $tem,
                'oportunidades' => $ops,
            ];
        }

        return $saida;
    }

    /**
     * Abertura do CNPJ levantada no mapeamento, por ficha ligada (mesma empresa, ADR 0093). Só datas
     * que o {@see AlcanceMrosc} entende; mês ou ano soltos contam do último dia (a data mais segura).
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function aberturasDoMapa(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('assoc_mapa') || ! Schema::hasColumn('assoc_mapa', 'associacao_id')) {
            return [];
        }
        $saida = [];
        foreach (DB::table('assoc_mapa')->where('business_id', $businessId)->whereIn('associacao_id', $ids)
            ->whereNotNull('abertura')->get(['associacao_id', 'abertura']) as $m) {
            $data = AlcanceMrosc::abertura((string) $m->abertura);
            if ($data !== null) {
                $saida[(int) $m->associacao_id] = $data['data']->format('Y-m-d');
            }
        }

        return $saida;
    }
}
