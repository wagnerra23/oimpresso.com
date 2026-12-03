<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importa a planilha da pesquisa (CSV) para as entidades da plataforma (ADR 0477 D6 ·
 * `associacoes:importar-pesquisa-sc`).
 *
 * Cada linha casa por CNPJ (só dígitos) e, sem CNPJ, pelo nome (ou sigla) sem acento nem pontuação.
 * Casou: atualiza só o que a planilha traz preenchido (célula vazia nunca apaga dado; o nome do cadastro
 * fica). Não casou e
 * tem nome: cria a entidade. `planejar()` não grava nada — é o dry-run; `aplicar()` grava o plano.
 *
 * Cabeçalho livre (ordem qualquer, `;` ou `,`), reconhecido pelos apelidos de {@see self::APELIDOS};
 * os itens da pesquisa de nível usam as chaves de {@see PesquisaDeNivel::NIVEIS} (sim/não, x, 1/0) e vão
 * para `interno.pesquisa` (o mesmo lugar da tela e do Dossiê da entidade).
 */
class ImportarPesquisaSc
{
    public const APELIDOS = [
        'nome' => ['nome', 'entidade', 'associacao', 'razao_social'],
        'sigla' => ['sigla'],
        'cnpj' => ['cnpj'],
        'uf' => ['uf', 'estado'],
        'cidade' => ['cidade', 'municipio'],
        'regiao' => ['regiao'],
        'abertura' => ['abertura', 'data_abertura', 'data_de_abertura', 'fundacao', 'fundada_em'],
        'tipo' => ['tipo'],
        'status' => ['status', 'situacao', 'situacao_cnpj', 'situacao_cadastral'],
        'verificacao' => ['verificacao', 'verificado', 'fonte_verificacao'],
        'lider' => ['lider', 'lideranca', 'presidente', 'presidenta', 'responsavel', 'presidente_contato'],
        'telefone' => ['telefone', 'fone', 'whatsapp', 'celular'],
        'email' => ['email', 'e_mail'],
        'insta' => ['instagram', 'insta'],
        'homens' => ['homens', 'tem_homens', 'grupo_de_homens'],
        'contato' => ['contato', 'situacao_contato', 'situacao_do_contato'],
        'obs' => ['obs', 'observacao', 'observacoes'],
        'proxPasso' => ['proximo_passo', 'proxpasso', 'prox_passo'],
        'utilidade_publica' => ['utilidade_publica'],
        'cadastro_estadual_situacao' => ['sigef', 'situacao_cadastro_estadual'],
        'recursos' => ['recursos', 'recursos_em_andamento'],
        'quem_respondeu' => ['quem_respondeu'],
        'data_pesquisa' => ['data_pesquisa', 'data_da_pesquisa'],
    ];

    /** Colunas calculadas pelo sistema (a planilha exportada as traz): ignoradas, nunca gravadas. */
    public const IGNORADAS = ['sobe_no_mrosc_em', 'alcance_pelo_mrosc'];

    public const COLUNAS = ['nome', 'sigla', 'uf', 'cidade', 'regiao', 'cnpj', 'abertura', 'tipo', 'status', 'verificacao'];

    /** @return list<array<string, string>> linhas com as chaves já canônicas */
    public static function lerCsv(string $caminho): array
    {
        if (! is_file($caminho) || ! is_readable($caminho)) {
            throw new RuntimeException("Arquivo não encontrado: {$caminho}");
        }
        $texto = (string) file_get_contents($caminho);
        $texto = (string) preg_replace('/^\xEF\xBB\xBF/', '', $texto);
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = (string) mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }
        $linhas = preg_split('/\r\n|\n|\r/', $texto) ?: [];
        $primeira = (string) ($linhas[0] ?? '');
        $sep = substr_count($primeira, ';') >= substr_count($primeira, ',') ? ';' : ',';

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $texto);
        rewind($fh);
        $cab = fgetcsv($fh, 0, $sep, '"', '');
        if ($cab === false || $cab === [null]) {
            return [];
        }
        $mapa = [];
        $itens = PesquisaDeNivel::chaves();
        foreach ($cab as $i => $h) {
            $k = trim((string) preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii((string) $h))), '_');
            if (in_array($k, self::IGNORADAS, true)) {
                continue;
            }
            foreach (self::APELIDOS as $canon => $apelidos) {
                if (in_array($k, $apelidos, true)) {
                    $mapa[$i] = $canon;
                    continue 2;
                }
            }
            if (in_array($k, $itens, true)) {
                $mapa[$i] = 'item:'.$k;
            } elseif ($k === 'cadastro_estadual_item') {
                $mapa[$i] = 'item:cadastro_estadual';
            }
        }
        $saida = [];
        while (($l = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
            if ($l === [null] || implode('', $l) === '') {
                continue;
            }
            $r = [];
            foreach ($mapa as $i => $canon) {
                $r[$canon] = trim((string) ($l[$i] ?? ''));
            }
            $saida[] = $r;
        }
        fclose($fh);

        return $saida;
    }

    public static function sim(string $v): ?bool
    {
        $s = Str::lower(Str::ascii(trim($v)));
        if ($s === '') {
            return null;
        }

        return in_array($s, ['sim', 's', 'x', '1', 'true', 'ok', 'yes', 'y', 'tem'], true);
    }

    /** Data em AAAA-MM-DD a partir de dd/mm/aaaa, AAAA-MM-DD ou AAAA-MM. */
    public static function data(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $v, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $v) ? $v : null;
    }

    /**
     * @param  list<array<string, string>>  $linhas
     * @return list<array{linha: int, acao: string, id: ?int, entidade: string, mudancas: array<string, array{de: mixed, para: mixed}>, erro: ?string, novo: array<string, mixed>}>
     */
    public function planejar(int $biz, array $linhas, string $ufPadrao = 'SC'): array
    {
        $existentes = DB::table('assoc_mapa')->where('business_id', $biz)->get();
        $porCnpj = [];
        $porNome = [];
        foreach ($existentes as $e) {
            $d = (string) preg_replace('/\D/', '', (string) $e->cnpj);
            if (strlen($d) === 14) {
                $porCnpj[$d] = $e;
            }
            $porNome[EntidadesDaPlataforma::chaveNome((string) $e->nome)] = $e;
            if ($e->sigla) {
                $porNome['sigla:'.EntidadesDaPlataforma::chaveNome((string) $e->sigla)] ??= $e;
            }
        }

        $plano = [];
        foreach ($linhas as $i => $r) {
            $n = $i + 2; // linha 1 é o cabeçalho
            $d = (string) preg_replace('/\D/', '', $r['cnpj'] ?? '');
            $alvo = strlen($d) === 14 ? ($porCnpj[$d] ?? null) : null;
            if ($alvo === null && ($r['nome'] ?? '') !== '') {
                $alvo = $porNome[EntidadesDaPlataforma::chaveNome($r['nome'])] ?? null;
            }
            if ($alvo === null && ($r['sigla'] ?? '') !== '' && ($r['nome'] ?? '') === '') {
                $alvo = $porNome['sigla:'.EntidadesDaPlataforma::chaveNome($r['sigla'])] ?? null;
            }
            if ($alvo === null && ($r['nome'] ?? '') === '') {
                $plano[] = ['linha' => $n, 'acao' => 'erro', 'id' => null, 'entidade' => $r['sigla'] ?? $d, 'mudancas' => [], 'erro' => 'sem nome e sem CNPJ conhecido', 'novo' => []];

                continue;
            }
            if (($r['uf'] ?? '') === '' && $alvo === null) {
                $r['uf'] = $ufPadrao;
            }
            $novo = $this->estadoNovo($alvo, $r);
            $mudancas = $this->diferenca($alvo, $novo);
            $plano[] = [
                'linha' => $n,
                'acao' => $alvo === null ? 'criar' : ($mudancas === [] ? 'igual' : 'atualizar'),
                'id' => $alvo !== null ? (int) $alvo->id : null,
                'entidade' => (string) ($alvo->nome ?? $r['nome']),
                'mudancas' => $mudancas,
                'erro' => null,
                'novo' => $novo,
            ];
        }

        return $plano;
    }

    /**
     * @param  list<array<string, mixed>>  $plano
     * @return array{criadas: int, atualizadas: int}
     */
    public function aplicar(int $biz, array $plano): array
    {
        return DB::transaction(function () use ($biz, $plano) {
            $criadas = 0;
            $atualizadas = 0;
            foreach ($plano as $p) {
                $n = $p['novo'];
                $linha = array_intersect_key($n, array_flip(self::COLUNAS)) + [
                    'publico' => json_encode($n['publico'], JSON_UNESCAPED_UNICODE),
                    'interno' => json_encode($n['interno'], JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ];
                if ($p['acao'] === 'criar') {
                    $digitos = (string) preg_replace('/\D/', '', (string) ($n['cnpj'] ?? ''));
                    DB::table('assoc_mapa')->insert($linha + [
                        'business_id' => $biz,
                        'chave' => Str::limit('pesquisa-sc-'.($digitos !== '' ? $digitos : Str::slug((string) $n['nome'])), 80, ''),
                        'created_at' => now(),
                    ]);
                    $criadas++;
                } elseif ($p['acao'] === 'atualizar') {
                    DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $p['id'])->update($linha);
                    $atualizadas++;
                }
            }

            return ['criadas' => $criadas, 'atualizadas' => $atualizadas];
        });
    }

    /** @param array<string, string> $r @return array<string, mixed> */
    private function estadoNovo(?object $alvo, array $r): array
    {
        $novo = [];
        foreach (self::COLUNAS as $c) {
            $atual = $alvo?->{$c};
            // Entidade já casada mantém o nome do cadastro (a planilha pode trazer outra grafia).
            $v = $c === 'nome' && $alvo !== null ? '' : ($r[$c] ?? '');
            if ($c === 'abertura' && $v !== '') {
                $v = (string) (self::data($v) ?? '');
            }
            if ($c === 'uf' && $v !== '') {
                $v = strtoupper(substr($v, 0, 2));
            }
            $novo[$c] = $v !== '' ? Str::limit($v, ['nome' => 191, 'sigla' => 40, 'uf' => 2, 'cidade' => 120, 'regiao' => 40, 'cnpj' => 18, 'abertura' => 10, 'tipo' => 60, 'status' => 40, 'verificacao' => 191][$c], '') : $atual;
        }

        $publico = EntidadesDaPlataforma::json($alvo->publico ?? null);
        if (($r['insta'] ?? '') !== '') {
            $publico['insta'] = $r['insta'];
        }
        if (($h = self::sim($r['homens'] ?? '')) !== null) {
            $publico['homens'] = $h;
        }
        if ($alvo === null) {
            $publico['fonte'] = 'pesquisa SC';
        }
        $interno = EntidadesDaPlataforma::json($alvo->interno ?? null);
        foreach (['lider', 'telefone', 'email', 'contato', 'proxPasso'] as $c) {
            if (($r[$c] ?? '') !== '') {
                $interno[$c] = $r[$c];
            }
        }
        if (($r['obs'] ?? '') !== '') {
            $interno['obs_pesquisa'] = $r['obs'];
        }

        $pesquisaAntes = is_array($interno['pesquisa'] ?? null) ? $interno['pesquisa'] : [];
        $pesquisa = $pesquisaAntes;
        $mexeu = false;
        foreach (PesquisaDeNivel::chaves() as $k) {
            if (($v = self::sim($r['item:'.$k] ?? '')) !== null) {
                $pesquisa['itens'][$k] = $v;
                $mexeu = true;
            }
        }
        $up = Str::lower(Str::ascii($r['utilidade_publica'] ?? ''));
        if ($up !== '') {
            $pesquisa['utilidade_publica'] = match (true) {
                str_contains($up, 'ambas') || (str_contains($up, 'mun') && str_contains($up, 'est')) => 'ambas',
                str_contains($up, 'mun') => 'mun',
                str_contains($up, 'est') => 'est',
                default => 'nao',
            };
            $mexeu = true;
        }
        $ce = Str::lower(Str::ascii($r['cadastro_estadual_situacao'] ?? ''));
        if ($ce !== '') {
            $pesquisa['cadastro_estadual'] = match (true) {
                str_contains($ce, 'pre') => 'pre',
                str_contains($ce, 'em ') || str_contains($ce, 'andamento') => 'em',
                str_contains($ce, 'cadastrad') || $ce === 'sim' || $ce === 'ok' => 'ok',
                default => 'nao',
            };
            $mexeu = true;
        }
        foreach (['recursos', 'quem_respondeu'] as $c) {
            if (($r[$c] ?? '') !== '') {
                $pesquisa[$c] = $r[$c];
                $mexeu = true;
            }
        }
        $semCarimbo = fn (array $p) => array_diff_key($p, array_flip(['data', 'por', 'nivel']));
        if ($mexeu && $semCarimbo($pesquisa) == $semCarimbo($pesquisaAntes) && ($r['data_pesquisa'] ?? '') === '') {
            $mexeu = false;
            $pesquisa = $pesquisaAntes;
        }
        if ($mexeu) {
            $pesquisa['data'] = self::data($r['data_pesquisa'] ?? '') ?? ($pesquisa['data'] ?? now()->toDateString());
            $pesquisa['por'] = 'importação pesquisa SC';
            $pesquisa['nivel'] = PesquisaDeNivel::avaliar((array) ($pesquisa['itens'] ?? []))['nivel'];
        }

        if ($pesquisa !== []) {
            $interno['pesquisa'] = $pesquisa;
        }

        return $novo + ['publico' => $publico, 'interno' => $interno];
    }

    /** @param array<string, mixed> $novo @return array<string, array{de: mixed, para: mixed}> */
    private function diferenca(?object $alvo, array $novo): array
    {
        $m = [];
        foreach (self::COLUNAS as $c) {
            if ((string) ($alvo?->{$c} ?? '') !== (string) ($novo[$c] ?? '')) {
                $m[$c] = ['de' => $alvo?->{$c}, 'para' => $novo[$c]];
            }
        }
        foreach (['publico', 'interno'] as $c) {
            $antes = EntidadesDaPlataforma::json($alvo->{$c} ?? null);
            $depois = (array) ($novo[$c] ?? []);
            foreach (array_unique([...array_keys($antes), ...array_keys($depois)]) as $k) {
                if (json_encode($antes[$k] ?? null) !== json_encode($depois[$k] ?? null)) {
                    $m[$c.'.'.$k] = ['de' => $antes[$k] ?? null, 'para' => $depois[$k] ?? null];
                }
            }
        }

        return $m;
    }
}
