<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Completa os dossiês com o que veio do antigo Gerente de Associações (ADR 0477 · US-ASSOC-030,
 * pedido de [W] em 2026-12-03: "importe o gerente de associações e as leis e todos os dados para o
 * dossiê das associações"). Usado pelo comando `associacoes:completar-dossies`.
 *
 * Três etapas, todas na empresa da plataforma (`business_id` explícito, ADR 0093):
 *  a. Normaliza o `interno` legado de cada linha de `assoc_mapa` para o formato da ficha e do Dossiê
 *     da entidade, SEM apagar as chaves legadas:
 *       - dataContato/canal/obsContato/contato → um item em `contatos[]` com `por: 'gerente (importado)'`;
 *       - recursos → `oportunidades[]` (id fixo `gerente-recursos`, situação `em_andamento`);
 *       - utilPublica → `pesquisa.utilidade_publica` (nao|mun|est|ambas);
 *       - sigef → `pesquisa.cadastro_estadual` (nao|pre|em|ok);
 *       - temHomens → `publico.homens` quando o público não diz nada (o legado fica).
 *     A pesquisa ganha só esses dois campos (sem `itens` nem `nivel`): a entidade continua "a avaliar".
 *  b. Liga cada ficha de `assoc_associacoes` à sua linha do mapa (`associacao_id`): por CNPJ (só dígitos);
 *     sem CNPJ — ou com CNPJ que não está no mapa —, por sigla + UF entre as linhas sem CNPJ. Não mexe em
 *     linha já ligada a outra ficha (relata o conflito).
 *  c. Relatório de leis: quantas leis da Biblioteca valem para cada entidade (federal + UF + cidade) e
 *     quais UFs e cidades do mapa não têm nenhuma lei estadual/municipal.
 *
 * Idempotente: só acrescenta o que falta (o contato importado é reconhecido pelo `por`, a oportunidade
 * pelo id, a pesquisa pelo campo já preenchido); rodar de novo não muda nada. As funções estáticas são
 * puras (sem banco) e testáveis sozinhas.
 */
class CompletarDossies
{
    public const POR = 'gerente (importado)';

    public const OPORTUNIDADE_RECURSOS = 'gerente-recursos';

    public function __construct(private readonly BibliotecaDeLeis $leis) {}

    /**
     * Plano sem gravar nada (é o dry-run).
     *
     * @return array{
     *   entidades: list<array{id: int, entidade: string, uf: ?string, cidade: ?string, mudancas: list<string>, avisos: list<string>, leis: array{federal: int, estadual: int, municipal: int}}>,
     *   ligacoes: list<array{associacao_id: int, associacao: string, mapa_id: ?int, entidade: ?string, como: ?string, situacao: string, detalhe: string}>,
     *   sem_lei: array{estadual: array<string, int>, municipal: array<string, int>},
     *   resumo: array{entidades: int, a_mudar: int, a_ligar: int, ja_ligadas: int, sem_par: int, conflitos: int}
     * }
     */
    public function planejar(int $biz): array
    {
        return $this->montar($biz, false)['plano'];
    }

    /**
     * Grava o plano numa transação (linhas travadas) e devolve o mesmo relatório.
     *
     * @return array<string, mixed>
     */
    public function aplicar(int $biz): array
    {
        return DB::transaction(function () use ($biz) {
            ['plano' => $plano, 'novos' => $novos] = $this->montar($biz, true);
            foreach ($novos as $id => [$interno, $publico]) {
                DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $id)->update([
                    'interno' => json_encode($interno, JSON_UNESCAPED_UNICODE),
                    'publico' => json_encode($publico, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
            foreach ($plano['ligacoes'] as $l) {
                if ($l['situacao'] === 'ligar' && $l['mapa_id'] !== null) {
                    DB::table('assoc_mapa')->where('business_id', $biz)->where('id', $l['mapa_id'])
                        ->whereNull('associacao_id')
                        ->update(['associacao_id' => $l['associacao_id'], 'updated_at' => now()]);
                }
            }

            return $plano;
        });
    }

    /** @return array{plano: array<string, mixed>, novos: array<int, array{0: array<string, mixed>, 1: array<string, mixed>}>} */
    private function montar(int $biz, bool $travar): array
    {
        $q = DB::table('assoc_mapa')->where('business_id', $biz)->orderBy('id');
        $mapa = ($travar ? $q->lockForUpdate() : $q)->get();
        $associacoes = Schema::hasTable('assoc_associacoes')
            ? DB::table('assoc_associacoes')->where('business_id', $biz)->orderBy('id')->get()
            : collect();
        $todasLeis = Schema::hasTable('assoc_leis') ? $this->leis->listar(BibliotecaDeLeis::empresaCentral() ?? $biz) : [];

        $entidades = [];
        $novos = [];
        $semEstadual = [];
        $semMunicipal = [];
        foreach ($mapa as $m) {
            $interno = EntidadesDaPlataforma::json($m->interno ?? null);
            $publico = EntidadesDaPlataforma::json($m->publico ?? null);
            $n = self::normalizar($interno, $publico);
            if ($n['mudancas'] !== []) {
                $novos[(int) $m->id] = [$n['interno'], $n['publico']];
            }
            $uf = self::uf($m->uf ?? null);
            $cidade = PrioridadeDaEntidade::texto($m->cidade ?? null);
            $leis = self::leisDe($todasLeis, $cidade, $uf);
            if ($uf !== null && $leis['estadual'] === 0) {
                $semEstadual[$uf] = ($semEstadual[$uf] ?? 0) + 1;
            }
            if ($cidade !== null && $leis['municipal'] === 0) {
                $chave = $cidade.($uf !== null ? '/'.$uf : '');
                $semMunicipal[$chave] = ($semMunicipal[$chave] ?? 0) + 1;
            }
            $entidades[] = [
                'id' => (int) $m->id,
                'entidade' => (string) ($m->sigla ?: $m->nome),
                'uf' => $uf,
                'cidade' => $cidade,
                'mudancas' => $n['mudancas'],
                'avisos' => $n['avisos'],
                'leis' => $leis,
            ];
        }
        arsort($semEstadual);
        arsort($semMunicipal);

        $ligacoes = self::ligar(
            $associacoes->map(fn ($a) => ['id' => (int) $a->id, 'nome' => (string) $a->nome, 'sigla' => $a->sigla ?? null, 'uf' => $a->uf ?? null, 'cnpj' => $a->cnpj ?? null])->values()->all(),
            $mapa->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome, 'sigla' => $m->sigla ?? null, 'uf' => $m->uf ?? null, 'cnpj' => $m->cnpj ?? null, 'associacao_id' => isset($m->associacao_id) ? (int) $m->associacao_id : null])->values()->all(),
        );
        $conta = array_count_values(array_column($ligacoes, 'situacao'));

        return [
            'plano' => [
                'entidades' => $entidades,
                'ligacoes' => $ligacoes,
                'sem_lei' => ['estadual' => $semEstadual, 'municipal' => $semMunicipal],
                'resumo' => [
                    'entidades' => count($entidades),
                    'a_mudar' => count($novos),
                    'a_ligar' => $conta['ligar'] ?? 0,
                    'ja_ligadas' => $conta['ja_ligada'] ?? 0,
                    'sem_par' => ($conta['sem_par'] ?? 0) + ($conta['ambigua'] ?? 0),
                    'conflitos' => $conta['conflito'] ?? 0,
                ],
            ],
            'novos' => $novos,
        ];
    }

    // ── a. normalização (pura) ─────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $interno
     * @param  array<string, mixed>  $publico
     * @return array{interno: array<string, mixed>, publico: array<string, mixed>, mudancas: list<string>, avisos: list<string>}
     */
    public static function normalizar(array $interno, array $publico): array
    {
        $mudancas = [];
        $avisos = [];

        // Contato do levantamento → histórico (uma vez só: reconhecido pelo `por`).
        $contatos = EntidadesDaPlataforma::lista($interno['contatos'] ?? [], 'texto');
        $jaImportado = in_array(self::POR, array_map(fn ($c) => $c['por'] ?? null, $contatos), true);
        if (! $jaImportado && ($c = self::contatoLegado($interno)) !== null) {
            $contatos[] = $c;
            $interno['contatos'] = $contatos;
            $mudancas[] = 'contato '.($c['data'] ?? 'sem data').' · '.$c['canal'].' · '.$c['resultado'].' → contatos';
        }

        // Recursos em andamento → oportunidade.
        $recursos = is_scalar($interno['recursos'] ?? null) ? PrioridadeDaEntidade::texto($interno['recursos']) : null;
        $oportunidades = EntidadesDaPlataforma::lista($interno['oportunidades'] ?? [], 'titulo');
        $temRecursos = in_array(self::OPORTUNIDADE_RECURSOS, array_map(fn ($o) => $o['id'] ?? null, $oportunidades), true);
        if ($recursos !== null && ! $temRecursos) {
            $oportunidades[] = ['id' => self::OPORTUNIDADE_RECURSOS, 'titulo' => 'Recursos em andamento', 'detalhe' => $recursos, 'situacao' => 'em_andamento'];
            $interno['oportunidades'] = $oportunidades;
            $mudancas[] = 'recursos → oportunidade (em andamento)';
        }

        // Utilidade pública e cadastro estadual (SIGEF) → campos da pesquisa (sem itens: segue "a avaliar").
        $pesquisa = is_array($interno['pesquisa'] ?? null) ? $interno['pesquisa'] : [];
        if ($pesquisa !== [] && array_is_list($pesquisa)) {
            // Lista de rodadas (formato antigo): não se mexe; o Dossiê lê a mais recente e o legado fica.
            if (array_key_exists('utilPublica', $interno) || array_key_exists('sigef', $interno)) {
                $avisos[] = 'pesquisa em lista de rodadas: utilPublica/sigef ficam como estão — conferir na ficha';
            }
        } elseif (array_key_exists('utilPublica', $interno) && ($pesquisa['utilidade_publica'] ?? null) === null) {
            $up = self::utilidadePublica($interno['utilPublica']);
            if ($up !== null) {
                $pesquisa['utilidade_publica'] = $up;
                $mudancas[] = 'utilPublica → pesquisa.utilidade_publica ('.$up.')';
            } else {
                $avisos[] = 'utilPublica "'.self::curto($interno['utilPublica']).'" não diz a esfera — conferir na ficha';
            }
        }
        $emLista = $pesquisa !== [] && array_is_list($pesquisa);
        if (! $emLista && array_key_exists('sigef', $interno) && ($pesquisa['cadastro_estadual'] ?? null) === null) {
            $ce = self::cadastroEstadual($interno['sigef']);
            if ($ce !== null) {
                $pesquisa['cadastro_estadual'] = $ce;
                $mudancas[] = 'sigef → pesquisa.cadastro_estadual ('.$ce.')';
            } else {
                $avisos[] = 'sigef "'.self::curto($interno['sigef']).'" não reconhecido — conferir na ficha';
            }
        }
        if ($pesquisa !== [] && $pesquisa !== ($interno['pesquisa'] ?? null)) {
            $interno['pesquisa'] = $pesquisa;
        }

        // Homens: o público é quem a lista lê; o legado fica onde está.
        if (! array_key_exists('homens', $publico) && array_key_exists('temHomens', $interno) && ($h = self::sim($interno['temHomens'])) !== null) {
            $publico['homens'] = $h;
            $mudancas[] = 'temHomens → publico.homens ('.($h ? 'sim' : 'não').')';
        }

        return ['interno' => $interno, 'publico' => $publico, 'mudancas' => $mudancas, 'avisos' => $avisos];
    }

    /**
     * O contato registrado no Gerente, no formato da ficha. Só quando houve contato de fato (data, texto
     * ou situação "enviada"/"respondeu"); "a contatar" não vira histórico.
     *
     * @param  array<string, mixed>  $interno
     * @return array{data: ?string, canal: string, texto: ?string, resultado: string, por: string, em: ?string}|null
     */
    public static function contatoLegado(array $interno): ?array
    {
        $dataBruta = is_scalar($interno['dataContato'] ?? null) ? PrioridadeDaEntidade::texto($interno['dataContato']) : null;
        $obs = is_scalar($interno['obsContato'] ?? null) ? PrioridadeDaEntidade::texto($interno['obsContato']) : null;
        $situacao = is_scalar($interno['contato'] ?? null) ? PrioridadeDaEntidade::texto($interno['contato']) : null;
        $canalBruto = is_scalar($interno['canal'] ?? null) ? PrioridadeDaEntidade::texto($interno['canal']) : null;
        $estado = PrioridadeDaEntidade::situacaoDoContato($situacao);
        if ($dataBruta === null && $obs === null && $estado === null) {
            return null;
        }
        $data = self::dataIso($dataBruta);
        $canal = self::canal($canalBruto);
        $resultado = match (true) {
            $situacao !== null && (bool) preg_match('/n[ãa]o respond|sem respost|sem retorno/iu', $situacao) => 'sem_resposta',
            $estado === 'respondeu' => 'respondeu',
            default => 'enviada',
        };
        $texto = implode(' · ', array_filter([
            $obs,
            $situacao !== null ? 'situação no Gerente: '.$situacao : null,
            $canal === 'outro' && $canalBruto !== null ? 'canal no Gerente: '.$canalBruto : null,
            $data === null && $dataBruta !== null ? 'data no Gerente: '.$dataBruta : null,
        ]));

        return [
            'data' => $data,
            'canal' => $canal,
            'texto' => $texto !== '' ? $texto : null,
            'resultado' => $resultado,
            'por' => self::POR,
            'em' => $data,
        ];
    }

    /** Canal livre do Gerente → chave de {@see EntidadesDaPlataforma::CANAIS}. */
    public static function canal(?string $v): string
    {
        $s = Str::lower(Str::ascii(trim((string) $v)));

        return match (true) {
            $s === '' => 'outro',
            (bool) preg_match('/whats|zap|wpp/', $s) => 'whatsapp',
            (bool) preg_match('/insta|direct|\bdm\b/', $s) => 'instagram',
            str_contains($s, 'mail') => 'email',
            (bool) preg_match('/tel|liga|fone|celular/', $s) => 'telefone',
            (bool) preg_match('/reuni|presencial|visita|encontro/', $s) => 'reuniao',
            default => 'outro',
        };
    }

    /** nao | mun | est | ambas; null = não dá para saber (ex.: "sim" sem dizer a esfera). */
    public static function utilidadePublica(mixed $v): ?string
    {
        if (is_bool($v)) {
            return $v ? null : 'nao';
        }
        $s = Str::lower(Str::ascii(trim((string) (is_scalar($v) ? $v : ''))));

        return match (true) {
            $s === '' || (bool) preg_match('/^(nao|n|false|0)\b|^sem\b/', $s) => 'nao',
            str_contains($s, 'ambas') || (str_contains($s, 'mun') && str_contains($s, 'est')) => 'ambas',
            str_contains($s, 'mun') => 'mun',
            str_contains($s, 'est') => 'est',
            default => null,
        };
    }

    /** nao | pre | em | ok; null = texto não reconhecido. */
    public static function cadastroEstadual(mixed $v): ?string
    {
        if (is_bool($v)) {
            return $v ? 'ok' : 'nao';
        }
        $s = Str::lower(Str::ascii(trim((string) (is_scalar($v) ? $v : ''))));

        return match (true) {
            $s === '' || (bool) preg_match('/^(nao|n|false|0)\b|nao (cadastr|inici)|sem cadastro/', $s) => 'nao',
            (bool) preg_match('/pre[ -]?cadastr|^pre\b/', $s) => 'pre',
            (bool) preg_match('/andamento|em cadastro|pendente|aguard|analise|^em\b/', $s) => 'em',
            (bool) preg_match('/cadastrad|^sim\b|^s$|^ok\b|ativ|regular|habilitad|^1$|^true$/', $s) => 'ok',
            default => null,
        };
    }

    // ── b. ligação ficha ↔ mapa (pura) ─────────────────────────────────────

    /**
     * @param  list<array{id: int, nome: string, sigla: ?string, uf: ?string, cnpj: ?string}>  $associacoes
     * @param  list<array{id: int, nome: string, sigla: ?string, uf: ?string, cnpj: ?string, associacao_id: ?int}>  $mapa
     * @return list<array{associacao_id: int, associacao: string, mapa_id: ?int, entidade: ?string, como: ?string, situacao: string, detalhe: string}>
     */
    public static function ligar(array $associacoes, array $mapa): array
    {
        $tomadas = [];
        foreach ($mapa as $m) {
            if ($m['associacao_id'] !== null) {
                $tomadas[$m['id']] = $m['associacao_id'];
            }
        }
        $saida = [];
        foreach ($associacoes as $a) {
            $rotulo = (string) (($a['sigla'] ?? '') !== '' ? $a['sigla'] : $a['nome']);
            $base = ['associacao_id' => $a['id'], 'associacao' => $rotulo, 'mapa_id' => null, 'entidade' => null, 'como' => null];

            $ja = array_values(array_filter($mapa, fn ($m) => $m['associacao_id'] === $a['id']));
            if ($ja !== []) {
                $saida[] = ['mapa_id' => $ja[0]['id'], 'entidade' => self::rotulo($ja[0]), 'situacao' => 'ja_ligada', 'detalhe' => 'já ligada'] + $base;

                continue;
            }

            $digitos = self::digitos($a['cnpj'] ?? null);
            $como = null;
            $achadas = [];
            if (strlen($digitos) === 14) {
                $achadas = array_values(array_filter($mapa, fn ($m) => self::digitos($m['cnpj'] ?? null) === $digitos));
                $como = 'cnpj';
            }
            $sigla = EntidadesDaPlataforma::chaveNome((string) ($a['sigla'] ?? ''));
            if ($achadas === [] && $sigla !== '') {
                $uf = self::uf($a['uf'] ?? null) ?? 'SC';
                // Por sigla + UF só entre as linhas sem CNPJ válido: CNPJ diferente nunca casa.
                $achadas = array_values(array_filter($mapa, fn ($m) => strlen(self::digitos($m['cnpj'] ?? null)) !== 14
                    && EntidadesDaPlataforma::chaveNome((string) ($m['sigla'] ?? '')) === $sigla
                    && self::uf($m['uf'] ?? null) === $uf));
                $como = 'sigla_uf';
            }

            if ($achadas === []) {
                $saida[] = ['situacao' => 'sem_par', 'detalhe' => strlen($digitos) === 14
                    ? 'CNPJ não está no mapa'.($sigla !== '' ? ' e a sigla+UF também não' : ' e a ficha não tem sigla')
                    : ($sigla !== '' ? 'sem CNPJ e a sigla+UF não está no mapa' : 'sem CNPJ e sem sigla')] + $base;

                continue;
            }
            if (count($achadas) > 1) {
                $saida[] = ['como' => $como, 'situacao' => 'ambigua', 'detalhe' => 'casou com '.count($achadas).' linhas do mapa (#'.implode(', #', array_column($achadas, 'id')).')'] + $base;

                continue;
            }
            $m = $achadas[0];
            if (isset($tomadas[$m['id']]) && $tomadas[$m['id']] !== $a['id']) {
                $saida[] = ['mapa_id' => $m['id'], 'entidade' => self::rotulo($m), 'como' => $como, 'situacao' => 'conflito',
                    'detalhe' => 'a linha do mapa já está ligada à ficha #'.$tomadas[$m['id']]] + $base;

                continue;
            }
            $tomadas[$m['id']] = $a['id'];
            $saida[] = ['mapa_id' => $m['id'], 'entidade' => self::rotulo($m), 'como' => $como, 'situacao' => 'ligar',
                'detalhe' => $como === 'cnpj' ? 'por CNPJ' : 'por sigla + UF'] + $base;
        }

        return $saida;
    }

    // ── c. leis (pura) ─────────────────────────────────────────────────────

    /**
     * Quantas leis valem para uma entidade — mesma regra do {@see BibliotecaDeLeis::daAssociacao()}, mas sem
     * UF não há lei estadual (como no Dossiê da entidade).
     *
     * @param  list<array<string, mixed>>  $leis  {@see BibliotecaDeLeis::listar()}
     * @return array{federal: int, estadual: int, municipal: int}
     */
    public static function leisDe(array $leis, ?string $cidade, ?string $uf): array
    {
        $saida = ['federal' => 0, 'estadual' => 0, 'municipal' => 0];
        $slug = $cidade !== null ? Str::slug($cidade) : '';
        foreach ($leis as $l) {
            $nivel = (string) ($l['nivel'] ?? '');
            if ($nivel === 'federal') {
                $saida['federal']++;
            } elseif ($nivel === 'estadual' && $uf !== null && strtoupper((string) ($l['uf'] ?? '')) === $uf) {
                $saida['estadual']++;
            } elseif ($nivel === 'municipal' && $slug !== '' && Str::slug((string) ($l['cidade'] ?? '')) === $slug) {
                $saida['municipal']++;
            }
        }

        return $saida;
    }

    // ── peças ──────────────────────────────────────────────────────────────

    /** AAAA-MM-DD a partir de dd/mm/aaaa, dd/mm/aa ou ISO (com ou sem hora); null se não der. */
    public static function dataIso(?string $v): ?string
    {
        $v = trim((string) $v);
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/', $v, $m)) {
            $ano = strlen($m[3]) === 2 ? '20'.$m[3] : $m[3];

            return checkdate((int) $m[2], (int) $m[1], (int) $ano) ? sprintf('%04d-%02d-%02d', (int) $ano, (int) $m[2], (int) $m[1]) : null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
        }

        return null;
    }

    private static function sim(mixed $v): ?bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if (! is_scalar($v)) {
            return null;
        }

        return ImportarPesquisaSc::sim((string) $v);
    }

    private static function uf(mixed $v): ?string
    {
        $s = strtoupper(trim((string) (is_scalar($v) ? $v : '')));

        return strlen($s) === 2 && ctype_alpha($s) ? $s : null;
    }

    private static function digitos(mixed $v): string
    {
        return (string) preg_replace('/\D/', '', (string) (is_scalar($v) ? $v : ''));
    }

    /** @param array{id: int, nome: string, sigla: ?string} $m */
    private static function rotulo(array $m): string
    {
        return (string) (($m['sigla'] ?? '') !== '' ? $m['sigla'] : $m['nome']);
    }

    private static function curto(mixed $v): string
    {
        $s = is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);

        return mb_strimwidth($s, 0, 40, '…');
    }
}
