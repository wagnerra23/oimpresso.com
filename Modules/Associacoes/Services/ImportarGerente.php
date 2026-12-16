<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Traz para o sistema o export do artifact "Gerente de Associações" ([W] 2026-12-02: migrar
 * tudo, copiando antes; o Gerente fica arquivado, sem apagar).
 *
 * Formato do arquivo: {"assoc": [{id, data}], "priv": [{id, data}], "leis": [{id, data}],
 * "tarefas": [{id, data}]}. Idempotente: roda de novo e só atualiza (mesma `chave`).
 *
 * Os dados pessoais de dirigentes e contatos ficam em `assoc_mapa.interno`, que só a diretoria
 * vê (D5); nada disto vai para o site. O arquivo nunca entra no git.
 */
class ImportarGerente
{
    public function __construct(private readonly BibliotecaDeLeis $leis) {}

    /**
     * @param  array<string, mixed>  $export
     * @return array{entidades: int, leis: int, tarefas: int, fichas: int}
     */
    public function importar(int $businessId, array $export): array
    {
        return DB::transaction(function () use ($businessId, $export) {
            $priv = [];
            foreach ((array) ($export['priv'] ?? []) as $p) {
                $priv[(string) $p['id']] = (array) ($p['data'] ?? []);
            }

            $entidades = 0;
            foreach ((array) ($export['assoc'] ?? []) as $doc) {
                $id = (string) $doc['id'];
                $d = (array) ($doc['data'] ?? []);
                $interno = $priv[$id] ?? [];
                $linha = self::entidade($id, $d, $interno);
                $linha['interno'] = self::preservarPlataforma($businessId, $linha['chave'], $linha['interno']);
                DB::table('assoc_mapa')->updateOrInsert(
                    ['business_id' => $businessId, 'chave' => $linha['chave']],
                    $linha + ['updated_at' => now(), 'created_at' => now()],
                );
                $entidades++;
            }

            $tarefas = 0;
            foreach ((array) ($export['tarefas'] ?? []) as $doc) {
                $d = (array) ($doc['data'] ?? []);
                DB::table('assoc_tarefas')->updateOrInsert(
                    ['business_id' => $businessId, 'chave' => Str::limit((string) $doc['id'], 80, '')],
                    [
                        'destino' => Str::limit((string) ($d['destino'] ?? ''), 40, '') ?: null,
                        'titulo' => Str::limit((string) ($d['titulo'] ?? $doc['id']), 255, ''),
                        'detalhe' => ($d['detalhe'] ?? '') !== '' ? (string) $d['detalhe'] : null,
                        'feito' => (bool) ($d['feito'] ?? false),
                        'ordem' => (int) ($d['ordem'] ?? 0),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
                $tarefas++;
            }

            $leis = $this->leis->importarDoSite($businessId)
                + $this->leis->importarDaVivaFibro($businessId)
                + $this->leis->importarDoGerente($businessId, array_values((array) ($export['leis'] ?? [])));

            return [
                'entidades' => $entidades,
                'leis' => $leis,
                'tarefas' => $tarefas,
                'fichas' => $this->completarFichas($businessId),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>  $interno
     * @return array<string, mixed>
     */
    public static function entidade(string $id, array $d, array $interno): array
    {
        $abertura = (string) ($interno['abertura'] ?? '');
        if ($abertura === '' && preg_match('/(\d{4}-\d{2}(-\d{2})?)/', (string) ($d['receita'] ?? ''), $m)) {
            $abertura = $m[1];
        }
        $publico = $d;
        unset($publico['nome']);

        return [
            'chave' => Str::limit($id, 80, ''),
            'nome' => Str::limit((string) ($d['nome'] ?? $id), 191, ''),
            'sigla' => ($d['sigla'] ?? '') !== '' ? Str::limit((string) $d['sigla'], 40, '') : null,
            'uf' => ($d['uf'] ?? '') !== '' ? strtoupper(substr((string) $d['uf'], 0, 2)) : null,
            'cidade' => ($d['cidade'] ?? '') !== '' ? Str::limit((string) $d['cidade'], 120, '') : null,
            'regiao' => ($d['regiao'] ?? '') !== '' ? Str::limit((string) $d['regiao'], 40, '') : null,
            'cnpj' => ($d['cnpj'] ?? '') !== '' ? Str::limit((string) $d['cnpj'], 18, '') : null,
            'abertura' => $abertura !== '' ? substr($abertura, 0, 10) : null,
            'status' => ($d['status'] ?? '') !== '' ? Str::limit((string) $d['status'], 40, '') : null,
            'tipo' => ($d['tipo'] ?? '') !== '' ? Str::limit((string) $d['tipo'], 60, '') : null,
            'verificacao' => ($d['verif'] ?? '') !== '' ? Str::limit((string) $d['verif'], 191, '') : null,
            'publico' => json_encode($publico, JSON_UNESCAPED_UNICODE),
            'interno' => $interno === [] ? null : json_encode($interno, JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * O que a plataforma escreveu no `interno` (contatos, pesquisa, documentos… — ADR 0477) não vem no
     * export do Gerente: um novo import mantém essas chaves em vez de apagá-las.
     */
    private static function preservarPlataforma(int $businessId, string $chave, ?string $interno): ?string
    {
        $atual = DB::table('assoc_mapa')->where('business_id', $businessId)->where('chave', $chave)->value('interno');
        $antes = json_decode((string) ($atual ?? ''), true);
        if (! is_array($antes)) {
            return $interno;
        }
        $manter = array_intersect_key($antes, array_flip(EntidadesDaPlataforma::CHAVES_DA_PLATAFORMA));
        if ($manter === []) {
            return $interno;
        }
        $novo = json_decode((string) ($interno ?? ''), true);

        return json_encode(array_merge(is_array($novo) ? $novo : [], $manter), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Associações da rede achadas no mapa pelo CNPJ ganham UF e, se faltar, a data de fundação
     * (só quando o mapa tem o dia exato), para o cálculo do MROSC. Nunca sobrescreve.
     */
    private function completarFichas(int $businessId): int
    {
        $mapa = DB::table('assoc_mapa')->where('business_id', $businessId)->whereNotNull('cnpj')
            ->get(['cnpj', 'uf', 'abertura'])
            ->keyBy(fn ($m) => preg_replace('/\D/', '', (string) $m->cnpj));

        $n = 0;
        foreach (DB::table('assoc_associacoes')->where('business_id', $businessId)->whereNotNull('cnpj')->get(['id', 'cnpj', 'uf', 'fundada_em']) as $a) {
            $m = $mapa->get(preg_replace('/\D/', '', (string) $a->cnpj));
            if ($m === null) {
                continue;
            }
            $campos = [];
            if ($a->uf === null && $m->uf !== null) {
                $campos['uf'] = $m->uf;
            }
            if ($a->fundada_em === null && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $m->abertura)) {
                $campos['fundada_em'] = $m->abertura;
            }
            if ($campos !== []) {
                DB::table('assoc_associacoes')->where('id', $a->id)->update($campos + ['updated_at' => now()]);
                $n++;
            }
        }

        return $n;
    }
}
