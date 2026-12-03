<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Entidades mapeadas na área da plataforma (ADR 0477 · US-ASSOC-030): as 221 entidades do
 * levantamento (`assoc_mapa`, empresa da plataforma) com a prioridade de contato, a ficha editável,
 * o histórico de contatos, os documentos (links) e a pesquisa de nível.
 *
 * Só o superadmin chega aqui (o controller confere). Toda consulta filtra `business_id` explícito
 * (ADR 0093): a empresa é a da sessão do superadmin, nunca vem do corpo do request.
 *
 * Onde mora cada dado:
 *  - colunas de `assoc_mapa` — nome, sigla, UF, cidade, CNPJ, abertura, tipo, situação, verificação;
 *  - `interno` (JSON, só a plataforma vê) — o formato que o Dossiê da entidade também lê:
 *      lider, telefone, email, contato (texto do levantamento), proxPasso,
 *      oportunidades: [{id, titulo, detalhe, situacao}],
 *      contatos:      [{data, canal, texto, resultado, por, em}],
 *      documentos:    [{id, tipo, nome, em, validade, url, por}],
 *      pesquisa:      {data, nivel, itens: {chave: bool}, utilidade_publica, cadastro_estadual, recursos, quem_respondeu, por}
 *                     (chaves dos itens em {@see PesquisaDeNivel::NIVEIS}),
 *      cliente:       {empresa, compartilhar_diagnostico, por, em}.
 *    {@see self::CHAVES_DA_PLATAFORMA}: o import do Gerente preserva estas chaves (não apaga o trabalho feito aqui);
 *  - `decisao` — descartada | nao_contatar (tira da fila); `associacao_id`/`ativada_em` — virou cliente.
 */
class EntidadesDaPlataforma
{
    public const CANAIS = ['whatsapp' => 'WhatsApp', 'telefone' => 'Telefone', 'email' => 'E-mail', 'instagram' => 'Instagram', 'reuniao' => 'Reunião', 'outro' => 'Outro'];

    public const RESULTADOS = ['enviada' => 'mensagem enviada', 'respondeu' => 'respondeu', 'sem_resposta' => 'sem resposta'];

    public const SITUACOES_OPORTUNIDADE = ['a_avaliar' => 'a avaliar', 'em_andamento' => 'em andamento', 'conseguida' => 'conseguida', 'perdida' => 'perdida'];

    /** Chaves de `interno` escritas pela plataforma — o import do Gerente não as apaga. */
    public const CHAVES_DA_PLATAFORMA = ['proxPasso', 'oportunidades', 'contatos', 'documentos', 'pesquisa', 'cliente'];

    /** @return list<array<string, mixed>> */
    public function listar(int $biz, DateTimeImmutable $hoje): array
    {
        if (! Schema::hasTable('assoc_mapa')) {
            return [];
        }
        $naRede = $this->naRede($biz);
        $linhas = DB::table('assoc_mapa')->where('business_id', $biz)->get()
            ->map(fn ($m) => $this->resumo($m, $naRede, $hoje))->values()->all();

        return PrioridadeDaEntidade::ordenar($linhas);
    }

    /** @return array<string, mixed>|null */
    public function ficha(int $biz, int $id, DateTimeImmutable $hoje): ?array
    {
        $m = $this->linha($biz, $id);
        if ($m === null) {
            return null;
        }
        $todas = $this->listar($biz, $hoje);
        $posicao = collect($todas)->firstWhere('id', $id)['posicao'] ?? null;
        $candidatas = collect($todas)->where('prioridade.na_fila', true)->count();
        $resumo = $this->resumo($m, $this->naRede($biz), $hoje);
        $int = self::json($m->interno ?? null);
        $pesquisa = (array) ($int['pesquisa'] ?? []);
        $pub = self::json($m->publico ?? null);

        return $resumo + [
            'posicao' => $posicao,
            'candidatas' => $candidatas,
            'regiao' => $m->regiao,
            'fonte' => $pub['fonte'] ?? null,
            'telefone' => $int['telefone'] ?? ($int['fone'] ?? null),
            'email' => $int['email'] ?? null,
            'obs' => trim(implode(' ', array_filter([(string) ($int['obs'] ?? ''), (string) ($int['obsContato'] ?? '')]))),
            'contato_levantamento' => $int['contato'] ?? null,
            'proximo_passo' => is_string($int['proxPasso'] ?? null) ? $int['proxPasso'] : null,
            'oportunidades' => self::lista($int['oportunidades'] ?? [], 'titulo'),
            'historico' => array_reverse(self::lista($int['contatos'] ?? [], 'texto')),
            'documentos' => self::lista($int['documentos'] ?? [], 'nome'),
            'pesquisa' => [
                'marcados' => (array) ($pesquisa['itens'] ?? []),
                'utilidade_publica' => $pesquisa['utilidade_publica'] ?? 'nao',
                'cadastro_estadual' => $pesquisa['cadastro_estadual'] ?? 'nao',
                'recursos' => $pesquisa['recursos'] ?? null,
                'quem_respondeu' => $pesquisa['quem_respondeu'] ?? null,
                'data' => $pesquisa['data'] ?? null,
                'resultado' => PesquisaDeNivel::avaliar((array) ($pesquisa['itens'] ?? [])),
            ],
            'ativacao' => [
                'associacao_id' => $m->associacao_id !== null ? (int) $m->associacao_id : null,
                'ativada_em' => $m->ativada_em,
                'empresa' => $int['cliente']['empresa'] ?? null,
                'compartilhar_diagnostico' => (bool) ($int['cliente']['compartilhar_diagnostico'] ?? false),
            ],
        ];
    }

    /** @param array<string, mixed> $dados */
    public function criar(int $biz, array $dados): int
    {
        return (int) DB::table('assoc_mapa')->insertGetId(self::colunas($dados) + [
            'business_id' => $biz,
            'chave' => 'manual-'.Str::lower(Str::random(12)),
            'publico' => json_encode(['fonte' => 'cadastro manual'], JSON_UNESCAPED_UNICODE),
            'interno' => json_encode(array_filter(['lider' => $dados['lider'] ?? null]), JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Dados da ficha (colunas + liderança, contatos e marca de homens). @param array<string, mixed> $dados */
    public function salvarDados(int $biz, int $id, array $dados): void
    {
        $m = $this->exigir($biz, $id);
        $int = self::json($m->interno ?? null);
        foreach (['lider', 'telefone', 'email'] as $c) {
            if (array_key_exists($c, $dados)) {
                $int[$c] = $dados[$c];
            }
        }
        $pub = self::json($m->publico ?? null);
        if (array_key_exists('homens', $dados)) {
            $pub['homens'] = (bool) $dados['homens'];
        }
        DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->update(self::colunas($dados) + [
            'interno' => json_encode($int, JSON_UNESCAPED_UNICODE),
            'publico' => json_encode($pub, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    public function salvarProximoPasso(int $biz, int $id, ?string $proximo): void
    {
        $this->mudarInterno($biz, $id, function (array $i) use ($proximo) {
            $i['proxPasso'] = ($proximo ?? '') !== '' ? $proximo : null;

            return $i;
        });
    }

    /** @param array{titulo: string, detalhe?: ?string, situacao: string} $dados */
    public function adicionarOportunidade(int $biz, int $id, array $dados): void
    {
        $this->mudarInterno($biz, $id, function (array $i) use ($dados) {
            $i['oportunidades'] = self::lista($i['oportunidades'] ?? [], 'titulo');
            $i['oportunidades'][] = [
                'id' => Str::lower(Str::random(10)),
                'titulo' => $dados['titulo'],
                'detalhe' => ($dados['detalhe'] ?? '') !== '' ? $dados['detalhe'] : null,
                'situacao' => $dados['situacao'],
            ];

            return $i;
        });
    }

    public function tirarOportunidade(int $biz, int $id, string $op): void
    {
        $this->mudarInterno($biz, $id, function (array $i) use ($op) {
            $i['oportunidades'] = array_values(array_filter(self::lista($i['oportunidades'] ?? [], 'titulo'), fn ($o) => ($o['id'] ?? null) !== $op));

            return $i;
        });
    }

    /** @param array{data: string, canal: string, resultado: string, texto?: ?string, proximo_passo?: ?string} $dados */
    public function registrarContato(int $biz, int $id, array $dados, string $autor): void
    {
        $this->mudarInterno($biz, $id, function (array $i) use ($dados, $autor) {
            $i['contatos'] = self::lista($i['contatos'] ?? [], 'texto');
            $i['contatos'][] = [
                'data' => $dados['data'],
                'canal' => $dados['canal'],
                'texto' => ($dados['texto'] ?? '') !== '' ? (string) $dados['texto'] : null,
                'resultado' => $dados['resultado'],
                'por' => $autor,
                'em' => now()->toIso8601String(),
            ];
            if (($dados['proximo_passo'] ?? '') !== '') {
                $i['proxPasso'] = (string) $dados['proximo_passo'];
            }

            return $i;
        });
    }

    /**
     * Situação do contato: o melhor resultado registrado na plataforma (quem respondeu uma vez segue
     * "respondeu"); sem registro, o texto do levantamento.
     *
     * @param  array<string, mixed>  $int
     */
    public static function situacao(array $int): ?string
    {
        $resultados = array_column(self::lista($int['contatos'] ?? [], 'texto'), 'resultado');
        if (in_array('respondeu', $resultados, true)) {
            return 'respondeu';
        }
        if ($resultados !== []) {
            return 'enviada';
        }

        return PrioridadeDaEntidade::situacaoDoContato(is_string($int['contato'] ?? null) ? $int['contato'] : null);
    }

    /** @param array{nome: string, url: string, tipo?: ?string, validade?: ?string} $dados */
    public function adicionarDocumento(int $biz, int $id, array $dados, string $autor): void
    {
        $this->mudarInterno($biz, $id, function (array $i) use ($dados, $autor) {
            $i['documentos'] = self::lista($i['documentos'] ?? [], 'nome');
            $i['documentos'][] = [
                'id' => Str::lower(Str::random(10)),
                'tipo' => ($dados['tipo'] ?? '') !== '' ? $dados['tipo'] : null,
                'nome' => $dados['nome'],
                'em' => now()->toDateString(),
                'validade' => ($dados['validade'] ?? '') !== '' ? $dados['validade'] : null,
                'url' => $dados['url'],
                'por' => $autor,
            ];

            return $i;
        });
    }

    public function tirarDocumento(int $biz, int $id, string $doc): void
    {
        $this->mudarInterno($biz, $id, function (array $i) use ($doc) {
            $i['documentos'] = array_values(array_filter(self::lista($i['documentos'] ?? [], 'nome'), fn ($d) => ($d['id'] ?? null) !== $doc));

            return $i;
        });
    }

    /** @param array<string, mixed> $dados itens (chave => bool), utilidade_publica, cadastro_estadual, recursos, quem_respondeu, data */
    public function salvarPesquisa(int $biz, int $id, array $dados, string $autor): void
    {
        $itens = [];
        foreach (PesquisaDeNivel::chaves() as $c) {
            $itens[$c] = (bool) (($dados['itens'] ?? [])[$c] ?? false);
        }
        $pesquisa = [
            'itens' => $itens,
            'utilidade_publica' => $dados['utilidade_publica'] ?? 'nao',
            'cadastro_estadual' => $dados['cadastro_estadual'] ?? 'nao',
            'recursos' => ($dados['recursos'] ?? '') !== '' ? (string) $dados['recursos'] : null,
            'quem_respondeu' => ($dados['quem_respondeu'] ?? '') !== '' ? (string) $dados['quem_respondeu'] : null,
            'data' => $dados['data'] ?? now()->toDateString(),
            'por' => $autor,
            'nivel' => PesquisaDeNivel::avaliar($itens)['nivel'],
        ];
        $this->mudarInterno($biz, $id, function (array $i) use ($pesquisa) {
            $i['pesquisa'] = $pesquisa;

            return $i;
        });
    }

    /** descartada | nao_contatar | null (volta para a fila). */
    public function decidir(int $biz, int $id, ?string $decisao): void
    {
        $this->exigir($biz, $id);
        DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->update(['decisao' => $decisao, 'updated_at' => now()]);
    }

    /** "Criar tarefa" da ficha: entra nas tarefas da plataforma, com o nome da entidade como destino. */
    public function criarTarefa(int $biz, int $id, string $titulo, ?string $detalhe): void
    {
        $m = $this->exigir($biz, $id);
        DB::table('assoc_tarefas')->insert([
            'business_id' => $biz,
            'chave' => Str::limit('ent-'.$id.'-'.Str::lower(Str::random(8)), 80, ''),
            'destino' => Str::limit((string) ($m->sigla ?: $m->nome), 40, ''),
            'titulo' => Str::limit($titulo, 255, ''),
            'detalhe' => $detalhe !== null && $detalhe !== '' ? $detalhe : null,
            'feito' => false,
            'ordem' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function linha(int $biz, int $id): ?object
    {
        return Schema::hasTable('assoc_mapa') ? DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->first() : null;
    }

    public function exigir(int $biz, int $id): object
    {
        return $this->linha($biz, $id) ?? throw new RuntimeException('Entidade não encontrada.');
    }

    /** Lê-muda-grava o `interno` com trava de linha. @param callable(array<string, mixed>): array<string, mixed> $mudar */
    public function mudarInterno(int $biz, int $id, callable $mudar): void
    {
        DB::transaction(function () use ($biz, $id, $mudar) {
            $m = DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first()
                ?? throw new RuntimeException('Entidade não encontrada.');
            $int = $mudar(self::json($m->interno ?? null));
            DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)
                ->update(['interno' => json_encode($int, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
    }

    /**
     * Lista de objetos a partir do que estiver gravado (o levantamento antigo pode ter texto solto):
     * texto vira `{<campo>: texto}`; o que não é lista vira lista vazia.
     *
     * @return list<array<string, mixed>>
     */
    public static function lista(mixed $v, string $campoTexto): array
    {
        if (is_string($v) && trim($v) !== '') {
            return [[$campoTexto => trim($v)]];
        }
        if (! is_array($v) || ! array_is_list($v)) {
            return [];
        }

        return array_values(array_map(fn ($x) => is_array($x) ? $x : [$campoTexto => (string) $x], array_filter($v, fn ($x) => is_array($x) || (is_string($x) && trim($x) !== ''))));
    }

    /**
     * Fichas de associação já na plataforma (assoc_associacoes da mesma empresa): CNPJ e nome.
     *
     * @return array{cnpj: array<string, true>, nome: array<string, true>}
     */
    public function naRede(int $biz): array
    {
        $cnpj = [];
        $nome = [];
        if (Schema::hasTable('assoc_associacoes')) {
            foreach (DB::table('assoc_associacoes')->where('business_id', $biz)->where('situacao', '!=', 'desligada')->get(['nome', 'sigla', 'cnpj']) as $a) {
                $d = preg_replace('/\D/', '', (string) $a->cnpj);
                if (strlen((string) $d) === 14) {
                    $cnpj[$d] = true;
                }
                $nome[self::chaveNome((string) $a->nome)] = true;
            }
        }

        return ['cnpj' => $cnpj, 'nome' => $nome];
    }

    public static function chaveNome(string $nome): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($nome)));
    }

    /** @return array<string, mixed> */
    public static function json(mixed $v): array
    {
        if (is_array($v)) {
            return $v;
        }
        $d = json_decode((string) ($v ?? ''), true);

        return is_array($d) ? $d : [];
    }

    /**
     * @param  array{cnpj: array<string, true>, nome: array<string, true>}  $naRede
     * @return array<string, mixed>
     */
    private function resumo(object $m, array $naRede, DateTimeImmutable $hoje): array
    {
        $pub = self::json($m->publico ?? null);
        $int = self::json($m->interno ?? null);
        $pesquisa = is_array($int['pesquisa'] ?? null) ? $int['pesquisa'] : [];
        $digitos = (string) preg_replace('/\D/', '', (string) $m->cnpj);
        $contato = $int['contato'] ?? null;
        $situacao = self::situacao($int);
        $historico = self::lista($int['contatos'] ?? [], 'texto');
        $ultimo = $historico === [] ? null : end($historico);
        $entrada = [
            'uf' => $m->uf, 'cnpj' => $m->cnpj, 'abertura' => $m->abertura, 'lider' => $int['lider'] ?? null,
            'contato' => $situacao, 'homens' => (bool) ($pub['homens'] ?? false),
            'verificacao' => $m->verificacao, 'tipo' => $m->tipo, 'status' => $m->status, 'decisao' => $m->decisao ?? null,
            'na_rede' => ($digitos !== '' && isset($naRede['cnpj'][$digitos])) || isset($naRede['nome'][self::chaveNome((string) $m->nome)]),
            'cliente' => ! empty($m->ativada_em),
        ];
        $mrosc = AlcanceMrosc::calcular($m->abertura, $m->uf, $hoje);

        return [
            'id' => (int) $m->id,
            'nome' => (string) $m->nome,
            'sigla' => $m->sigla,
            'uf' => $m->uf,
            'cidade' => $m->cidade,
            'cnpj' => $m->cnpj,
            'abertura' => $m->abertura,
            'status' => $m->status,
            'tipo' => $m->tipo,
            'verificacao' => $m->verificacao,
            'instagram' => $pub['insta'] ?? null,
            'homens' => $entrada['homens'],
            'lider' => PrioridadeDaEntidade::texto($int['lider'] ?? null),
            'contato' => $situacao ?? (is_string($contato) && PrioridadeDaEntidade::texto($contato) !== null ? 'a contatar' : null),
            'ultimo_contato' => is_array($ultimo) ? ($ultimo['data'] ?? null) : null,
            'decisao' => $m->decisao ?? null,
            'cliente' => $entrada['cliente'],
            // Só utilidade pública / cadastro estadual (vindos do Gerente) não é pesquisa feita: segue "a avaliar".
            'nivel' => ! isset($pesquisa['itens']) && ! isset($pesquisa['nivel']) ? null : (int) ($pesquisa['nivel'] ?? PesquisaDeNivel::avaliar((array) ($pesquisa['itens'] ?? []))['nivel']),
            'alcance' => implode(', ', array_map(fn ($a) => $a['rotulo'], array_filter($mrosc['ambitos'], fn ($a) => $a['pode']))) ?: null,
            // Sem abertura do CNPJ (ou num formato que o AlcanceMrosc não entende) não há alcance a calcular.
            'sem_abertura' => $mrosc['abertura'] === null,
            'mrosc' => $mrosc,
            'prioridade' => PrioridadeDaEntidade::calcular($entrada, $hoje),
        ];
    }

    /** @param array<string, mixed> $d @return array<string, mixed> */
    private static function colunas(array $d): array
    {
        $out = [];
        $limites = ['nome' => 191, 'sigla' => 40, 'cidade' => 120, 'regiao' => 40, 'cnpj' => 18, 'abertura' => 10, 'status' => 40, 'tipo' => 60, 'verificacao' => 191];
        foreach ($limites as $c => $max) {
            if (array_key_exists($c, $d)) {
                $v = trim((string) ($d[$c] ?? ''));
                $out[$c] = $v === '' ? null : Str::limit($v, $max, '');
            }
        }
        if (array_key_exists('uf', $d)) {
            $out['uf'] = ($d['uf'] ?? '') !== '' ? strtoupper(substr((string) $d['uf'], 0, 2)) : null;
        }
        if (array_key_exists('nome', $out) && $out['nome'] === null) {
            unset($out['nome']);
        }

        return $out;
    }
}
