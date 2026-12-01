<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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
     * @param  list<int>|null  $associacaoIds  alcance do usuário; `null` = a rede inteira
     * @return list<array{associacao_id:int, associacao:string, tem:list<string>, oportunidades:list<array{chave:string, titulo:string, pode:bool, falta:list<string>, a_partir_de:string|null}>}>
     */
    public function calcular(int $businessId, ?array $associacaoIds, ?CarbonImmutable $hoje = null): array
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

        $documentos = DB::table('assoc_documentos')
            ->where('business_id', $businessId)
            ->whereNull('removido_em')
            ->whereIn('associacao_id', $associacoes->pluck('id'))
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

            $fundada = $a->fundada_em !== null ? CarbonImmutable::parse($a->fundada_em)->startOfDay() : null;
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
}
