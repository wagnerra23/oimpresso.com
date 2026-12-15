<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Biblioteca de leis da rede ([W] 2026-12-02).
 *
 * Uma lei é cadastrada uma vez e aparece sozinha:
 *  - no dossiê de cada associação: federais sempre; estaduais da UF da associação; municipais da
 *    cidade dela (casando pelo slug do nome da cidade);
 *  - no site, em /direitos/leis, quando `publicar_site` = 1 ({@see self::doSite()}).
 *
 * `business_id` sempre explícito (ADR 0093). Sem dado pessoal: só leis.
 */
class BibliotecaDeLeis
{
    public const NIVEIS = ['federal', 'estadual', 'municipal', 'outro'];

    public const SITUACOES = ['vigor', 'verificacao', 'proposta'];

    public const CONFIANCAS = ['alta', 'media', 'baixa'];

    /** @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        if (! Schema::hasTable('assoc_leis')) {
            return [];
        }

        return DB::table('assoc_leis')
            ->where('business_id', $businessId)
            ->orderBy('uf')->orderBy('cidade')->orderBy('numero')
            ->get()
            ->sortBy(fn ($l) => array_search($l->nivel, self::NIVEIS, true))
            ->map(fn ($l) => self::linha($l))
            ->values()
            ->all();
    }

    /**
     * Leis que valem para uma associação.
     *
     * @return array{federal: list<array<string, mixed>>, estadual: list<array<string, mixed>>, municipal: list<array<string, mixed>>}
     */
    public function daAssociacao(int $businessId, string $cidade, ?string $uf): array
    {
        $saida = ['federal' => [], 'estadual' => [], 'municipal' => []];
        $slug = Str::slug($cidade);
        $uf = strtoupper((string) ($uf ?: 'SC'));
        foreach ($this->listar($businessId) as $l) {
            if ($l['nivel'] === 'federal') {
                $saida['federal'][] = $l;
            } elseif ($l['nivel'] === 'estadual' && strtoupper((string) $l['uf']) === $uf) {
                $saida['estadual'][] = $l;
            } elseif ($l['nivel'] === 'municipal' && Str::slug((string) $l['cidade']) === $slug) {
                $saida['municipal'][] = $l;
            }
        }

        return $saida;
    }

    /**
     * Leis que valem para a cidade da associada, numa lista só e na ordem federal → estadual →
     * municipal, com o nível em cada item.
     *
     * @param  array<string, list<array<string, mixed>>>  $porNivel
     * @return list<array<string, mixed>>
     */
    public static function emOrdem(array $porNivel): array
    {
        $out = [];
        foreach (['federal', 'estadual', 'municipal'] as $nivel) {
            foreach ($porNivel[$nivel] ?? [] as $lei) {
                $out[] = ['nivel' => $nivel] + $lei;
            }
        }

        return $out;
    }

    /**
     * Empresa dona da biblioteca central ([W] 2026-12-02: cada associação é uma empresa). A biblioteca
     * é uma só, mantida pelo administrador; a associação pagante lê dela no próprio dossiê.
     */
    public static function empresaCentral(): ?int
    {
        $biz = (int) config('uniafibro.business_leis', 0);
        if ($biz > 0) {
            return $biz;
        }
        try {
            if (! Schema::hasTable('assoc_leis')) {
                return null;
            }
            $empresas = DB::table('assoc_leis')->distinct()->pluck('business_id');
        } catch (Throwable) {
            return null;
        }

        return $empresas->count() === 1 ? (int) $empresas->first() : null;
    }

    /** @param array<string, mixed> $dados */
    public function salvar(int $businessId, array $dados, ?int $id, ?int $userId): void
    {
        $campos = [
            'nivel' => $dados['nivel'],
            'uf' => $dados['nivel'] === 'federal' ? null : (isset($dados['uf']) ? strtoupper((string) $dados['uf']) : null),
            'cidade' => $dados['nivel'] === 'municipal' ? ($dados['cidade'] ?? null) : null,
            'numero' => $dados['numero'],
            'data' => $dados['data'] ?? null,
            'titulo' => $dados['titulo'],
            'resumo' => $dados['resumo'] ?? null,
            'como_usar' => $dados['como_usar'] ?? null,
            'situacao' => $dados['situacao'],
            'confianca' => $dados['confianca'] ?? null,
            'oficial' => $dados['oficial'] ?? null,
            'nota' => $dados['nota'] ?? null,
            'publicar_site' => (bool) ($dados['publicar_site'] ?? false),
            'updated_at' => now(),
        ];

        if ($id === null) {
            DB::table('assoc_leis')->insert($campos + [
                'business_id' => $businessId,
                'chave' => 'manual-'.Str::lower(Str::random(10)),
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            return;
        }

        DB::table('assoc_leis')->where('business_id', $businessId)->where('id', $id)->update($campos);
    }

    public function apagar(int $businessId, int $id): void
    {
        DB::table('assoc_leis')->where('business_id', $businessId)->where('id', $id)->delete();
    }

    /**
     * Copia para a biblioteca as leis que estão no site (resources/uniafibro/rede.php). Idempotente:
     * lei já importada (mesma chave) não é sobrescrita — o que a diretoria editou vale mais.
     */
    public function importarDoSite(int $businessId): int
    {
        $rede = require resource_path('uniafibro/rede.php');
        $novas = 0;
        foreach ($rede['leis'] as $l) {
            $cidadeSlug = (string) ($l['cidade'] ?? '');
            $chave = 'site-'.Str::slug($l['nivel'].'-'.$cidadeSlug.'-'.$l['numero']);
            if (DB::table('assoc_leis')->where('business_id', $businessId)->where('chave', $chave)->exists()) {
                continue;
            }
            DB::table('assoc_leis')->insert([
                'business_id' => $businessId,
                'chave' => Str::limit($chave, 80, ''),
                'nivel' => $l['nivel'],
                'uf' => $l['nivel'] === 'federal' ? null : 'SC',
                'cidade' => $l['nivel'] === 'municipal' ? (string) ($rede['cidades'][$cidadeSlug]['nome'] ?? Str::title(str_replace('-', ' ', $cidadeSlug))) : null,
                'numero' => $l['numero'],
                'data' => $l['data'] ?: null,
                'titulo' => $l['titulo'],
                'resumo' => $l['resumo'] ?: null,
                'situacao' => in_array($l['situacao'], self::SITUACOES, true) ? $l['situacao'] : 'verificacao',
                'confianca' => $l['situacao'] === 'vigor' ? 'alta' : 'media',
                'oficial' => $l['oficial'] ?: null,
                'guia' => $l['guia'] ?: null,
                'nota' => $l['nota'] ?: null,
                'publicar_site' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $novas++;
        }

        return $novas;
    }

    /**
     * Leis que ficam só no sistema VivaFibro, nunca no site ([W] 2026-12-15). Lê
     * Modules/Associacoes/Resources/dados-leis-vivafibro.php e grava com publicar_site = 0.
     * Idempotente pela chave: o que a diretoria já editou não é sobrescrito.
     */
    public function importarDaVivaFibro(int $businessId): int
    {
        $novas = 0;
        foreach (self::leisDaVivaFibro() as $l) {
            $chave = self::chaveVivaFibro($l);
            if (DB::table('assoc_leis')->where('business_id', $businessId)->where('chave', $chave)->exists()) {
                continue;
            }
            DB::table('assoc_leis')->insert([
                'business_id' => $businessId,
                'chave' => $chave,
                'nivel' => $l['nivel'],
                'uf' => $l['nivel'] === 'federal' ? null : $l['uf'],
                'cidade' => $l['nivel'] === 'municipal' ? $l['cidade'] : null,
                'numero' => $l['numero'],
                'data' => $l['data'] ?: null,
                'titulo' => $l['titulo'],
                'resumo' => $l['resumo'] ?: null,
                'situacao' => in_array($l['situacao'], self::SITUACOES, true) ? $l['situacao'] : 'verificacao',
                'confianca' => in_array($l['confianca'], self::CONFIANCAS, true) ? $l['confianca'] : 'baixa',
                'oficial' => $l['oficial'] ?: null,
                'nota' => $l['nota'] ?: null,
                'publicar_site' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $novas++;
        }

        return $novas;
    }

    /** @return list<array<string, mixed>> */
    public static function leisDaVivaFibro(): array
    {
        return require __DIR__.'/../Resources/dados-leis-vivafibro.php';
    }

    /** @param array<string, mixed> $l */
    public static function chaveVivaFibro(array $l): string
    {
        return Str::limit('vf-'.Str::slug($l['nivel'].'-'.($l['uf'] ?? '').'-'.($l['cidade'] ?? '').'-'.$l['numero']), 80, '');
    }

    /**
     * Leis do Gerente de Associações (export do artifact). Lei que já existe (mesmo número no mesmo
     * nível) só ganha o "como usar" e a confiança; o resto entra novo, fora do site até revisão.
     *
     * @param  list<array{id: string, data: array<string, mixed>}>  $docs
     */
    public function importarDoGerente(int $businessId, array $docs): int
    {
        $novas = 0;
        foreach ($docs as $doc) {
            $l = self::doGerente((string) $doc['id'], (array) $doc['data']);
            $chave = 'gerente-'.Str::slug((string) $doc['id']);
            if (DB::table('assoc_leis')->where('business_id', $businessId)->where('chave', $chave)->exists()) {
                continue;
            }

            $mesma = $this->mesmaLei($businessId, $l['nivel'], $l['numero']);
            if ($mesma !== null) {
                DB::table('assoc_leis')->where('id', $mesma)->update(array_filter([
                    'como_usar' => $l['como_usar'],
                    'confianca' => $l['confianca'],
                ]) + ['updated_at' => now()]);

                continue;
            }

            DB::table('assoc_leis')->insert($l + [
                'business_id' => $businessId,
                'chave' => Str::limit($chave, 80, ''),
                'publicar_site' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $novas++;
        }

        return $novas;
    }

    /**
     * Converte uma lei do Gerente (abrangencia, norma, diz, pratica, confianca, fonte).
     *
     * @param  array<string, mixed>  $g
     * @return array<string, mixed>
     */
    public static function doGerente(string $id, array $g): array
    {
        $abr = trim((string) ($g['abrangencia'] ?? ''));
        $uf = 'SC';
        if (preg_match('/\(([A-Z]{2})\)\s*$/', $abr, $m)) {
            $uf = $m[1];
            $abr = trim(preg_replace('/\([A-Z]{2}\)\s*$/', '', $abr));
        }
        $nivel = match (true) {
            Str::lower($abr) === 'brasil' => 'federal',
            Str::lower($abr) === 'santa catarina' => 'estadual',
            str_contains($abr, ',') || $abr === '' => 'outro',
            default => 'municipal',
        };
        $norma = trim((string) ($g['norma'] ?? ''));
        $situacao = match (true) {
            (bool) preg_match('/\b(PL|projeto)\b/i', $norma) && ! preg_match('/\blei\b.*\b(19|20)\d\d\b/i', $norma) => 'proposta',
            (bool) preg_match('/confirmar/i', $norma.' '.($g['pratica'] ?? '')) => 'verificacao',
            default => 'vigor',
        };
        $conf = Str::lower(Str::ascii((string) ($g['confianca'] ?? '')));

        return [
            'nivel' => $nivel,
            'uf' => $nivel === 'federal' ? null : $uf,
            'cidade' => in_array($nivel, ['municipal', 'outro'], true) ? Str::limit($abr, 120, '') : null,
            'numero' => Str::limit($norma !== '' ? $norma : $id, 191, ''),
            'data' => null,
            'titulo' => Str::limit($norma !== '' ? $norma : $id, 191, ''),
            'resumo' => ($g['diz'] ?? '') !== '' ? (string) $g['diz'] : null,
            'como_usar' => ($g['pratica'] ?? '') !== '' ? (string) $g['pratica'] : null,
            'situacao' => $situacao,
            'confianca' => in_array($conf, self::CONFIANCAS, true) ? $conf : null,
            'oficial' => ($g['fonte'] ?? '') !== '' ? Str::limit((string) $g['fonte'], 500, '') : null,
            'guia' => null,
            'nota' => 'Importada do Gerente de Associações',
        ];
    }

    /** Mesmo número de lei (só os dígitos) no mesmo nível. */
    private function mesmaLei(int $businessId, string $nivel, string $numero): ?int
    {
        if (! preg_match('/\d[\d.]{2,}/', $numero, $m)) {
            return null;
        }
        $alvo = preg_replace('/\D/', '', $m[0]);
        foreach (DB::table('assoc_leis')->where('business_id', $businessId)->where('nivel', $nivel)->get(['id', 'numero']) as $l) {
            if (preg_match('/\d[\d.]{2,}/', (string) $l->numero, $n) && preg_replace('/\D/', '', $n[0]) === $alvo) {
                return (int) $l->id;
            }
        }

        return null;
    }

    /**
     * Leis publicadas no site, no formato de resources/uniafibro/rede.php. `null` = biblioteca ainda
     * vazia (ou sem banco): o site continua lendo o arquivo.
     *
     * @return list<array<string, string>>|null
     */
    public static function doSite(): ?array
    {
        try {
            if (! Schema::hasTable('assoc_leis')) {
                return null;
            }
            $biz = (int) config('uniafibro.business_leis', 0);
            if ($biz <= 0) {
                $empresas = DB::table('assoc_leis')->where('publicar_site', true)->distinct()->pluck('business_id');
                if ($empresas->count() !== 1) {
                    return null;
                }
                $biz = (int) $empresas->first();
            }
            $linhas = DB::table('assoc_leis')
                ->where('business_id', $biz)
                ->where('publicar_site', true)
                ->whereIn('nivel', ['federal', 'estadual', 'municipal'])
                ->orderBy('id')
                ->get();
        } catch (Throwable) {
            return null;
        }

        if ($linhas->isEmpty()) {
            return null;
        }

        return $linhas->map(fn ($l) => self::paraSite((array) $l))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $l
     * @return array<string, string>
     */
    public static function paraSite(array $l): array
    {
        $saida = [
            'nivel' => (string) $l['nivel'],
            'numero' => (string) $l['numero'],
            'data' => (string) ($l['data'] ?? ''),
            'titulo' => (string) $l['titulo'],
            'resumo' => (string) ($l['resumo'] ?? ''),
            'situacao' => (string) ($l['situacao'] ?? 'verificacao'),
            'oficial' => (string) ($l['oficial'] ?? ''),
            'guia' => (string) ($l['guia'] ?? ''),
            'nota' => (string) ($l['nota'] ?? ''),
        ];
        if ($saida['nivel'] === 'municipal') {
            $saida['cidade'] = Str::slug((string) ($l['cidade'] ?? ''));
        }

        return $saida;
    }

    /** @return array<string, mixed> */
    private static function linha(object $l): array
    {
        return [
            'id' => (int) $l->id,
            'nivel' => (string) $l->nivel,
            'uf' => $l->uf,
            'cidade' => $l->cidade,
            'numero' => (string) $l->numero,
            'data' => $l->data,
            'titulo' => (string) $l->titulo,
            'resumo' => $l->resumo,
            'como_usar' => $l->como_usar,
            'situacao' => (string) $l->situacao,
            'confianca' => $l->confianca,
            'oficial' => $l->oficial,
            'nota' => $l->nota,
            'publicar_site' => (bool) $l->publicar_site,
        ];
    }
}
