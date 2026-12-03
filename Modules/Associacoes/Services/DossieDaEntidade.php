<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Dossiê da entidade (US-ASSOC-031 · protótipo PlatEntidadeDossie, [W] 2026-12-03): a visão da
 * plataforma de uma entidade mapeada que ainda não é cliente (`assoc_mapa`). Mesmos blocos do
 * dossiê da associação, cada um dizendo de onde veio o dado: Prontidão, Documentos e liderança,
 * Oportunidades mapeadas, Pesquisa de nível, Contatos e Leis que se aplicam.
 *
 * Função pura de (linha do mapa, leis, cliente, hoje): não lê banco. Tolera `publico`/`interno`
 * ausentes, nulos, em texto JSON ou com campos faltando — bloco sem dado sai vazio, nunca erro.
 * A tela (Inertia) e o PDF (DomPDF, A4) leem a MESMA saída, então os blocos são iguais nos dois.
 *
 * Campos lidos do `interno` (todos opcionais):
 *  - `documentos` (ou `docs`): lista de chaves do catálogo, lista de {tipo|chave, nome, em, validade}
 *    ou mapa chave => true|data;
 *  - `lider`, `proxPasso`, `prioridade`/`pontos`, `oportunidades` (lista de {titulo, detalhe, situacao});
 *  - `contatos` (ou `historico`): lista de {data, canal, texto, resultado}; sem lista, os campos
 *    antigos do Gerente (`dataContato`, `canal`, `obsContato`, `contato`);
 *  - `pesquisa`: {data, nivel, itens} (ou lista delas: vale a mais recente) — armazenamento da
 *    ADR 0477; `itens` é mapa chave => bool ou lista de {chave|item|rotulo, ok}; ou `niveis` pronto.
 *
 * Prazos do MROSC (Lei 13.019/2014, art. 33, V, a): 1 ano de CNPJ para Municípios, 2 para o
 * Distrito Federal, 3 para Estados e União. Abertura só com mês (AAAA-MM) conta do 1º dia do mês
 * seguinte, para nunca prometer antes da hora.
 */
final class DossieDaEntidade
{
    /** @var array<string, int> esfera => anos mínimos de CNPJ (art. 33, V, a) */
    public const PRAZOS_MROSC = ['Municípios' => 1, 'Distrito Federal' => 2, 'Estados e União' => 3];

    /**
     * Itens da pesquisa de nível (protótipo PlatEntidadePesquisa). A chave casa com a do item salvo
     * ou com o rótulo em slug.
     *
     * @var list<array{titulo: string, itens: array<string, string>}>
     */
    public const NIVEIS_PESQUISA = [
        ['titulo' => 'Nível 1 · apoio (MROSC)', 'itens' => [
            'estatuto' => 'Estatuto registrado', 'ata' => 'Ata de eleição atual', 'cnpj_ativo' => 'CNPJ ativo',
            'certidoes' => 'Certidões negativas em dia', 'balanco' => 'Balanço do último ano',
            'experiencia' => 'Experiência comprovada', 'cadastro_estadual' => 'Cadastro estadual',
            'conselho_saude' => 'Conselho Municipal de Saúde', 'conta_bancaria' => 'Conta bancária própria',
        ]],
        ['titulo' => 'Nível 2 · SUS (CNES)', 'itens' => [
            'cnes' => 'CNES', 'alvara_sanitario' => 'Alvará sanitário', 'alvara_funcionamento' => 'Alvará de funcionamento',
            'espaco_fisico' => 'Espaço físico', 'responsavel_tecnico' => 'Responsável técnico com registro',
        ]],
        ['titulo' => 'Nível 3 · CEBAS', 'itens' => [
            'constituicao_12m' => '12 meses de constituição', 'sus_12m' => '12 meses atendendo pelo SUS',
        ]],
    ];

    private const CURTO = [
        'cnpj' => 'CNPJ', 'estatuto' => 'estatuto', 'ata_diretoria' => 'ata da diretoria',
        'relacao_dirigentes' => 'relação dos dirigentes', 'comprovante_endereco' => 'comprovante de endereço',
        'certidao' => 'certidões', 'conta_bancaria' => 'conta bancária', 'relatorio_anual' => 'relatório de atividades',
        'utilidade_publica_municipal' => 'utilidade pública municipal', 'utilidade_publica_estadual' => 'utilidade pública estadual',
        'fundada_em' => 'data de abertura do CNPJ',
    ];

    private const UFS = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará',
        'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso',
        'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná',
        'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte',
        'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo',
        'SE' => 'Sergipe', 'TO' => 'Tocantins',
    ];

    /** Leis federais mostradas antes de resumir o resto numa linha. */
    private const MAX_FEDERAIS = 5;

    /**
     * @param  array<string, mixed>  $entidade  linha de `assoc_mapa` (id, nome, sigla, uf, cidade, cnpj, abertura, status, publico, interno)
     * @param  array{federal?: list<array<string, mixed>>, estadual?: list<array<string, mixed>>, municipal?: list<array<string, mixed>>}  $leis
     * @param  array{id: int}|null  $cliente  ficha em `assoc_associacoes` com o mesmo CNPJ (já virou cliente)
     * @param  array<string, mixed>|null  $catalogo  `resources/uniafibro/oportunidades.php` (injetável no teste)
     * @return array<string, mixed>
     */
    public static function montar(array $entidade, array $leis = [], ?array $cliente = null, ?CarbonImmutable $hoje = null, ?array $catalogo = null): array
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $catalogo ??= ProntidaoDaRede::catalogo();
        $publico = self::json($entidade['publico'] ?? null);
        $interno = self::json($entidade['interno'] ?? null);

        $nome = trim((string) ($entidade['nome'] ?? '')) ?: 'Entidade sem nome';
        $sigla = trim((string) ($entidade['sigla'] ?? ''));
        $uf = strtoupper(substr(trim((string) ($entidade['uf'] ?? '')), 0, 2));
        $cidade = trim((string) ($entidade['cidade'] ?? ''));
        $cnpj = trim((string) ($entidade['cnpj'] ?? ''));
        $status = trim((string) ($entidade['status'] ?? ''));
        [$abertura, $aproximada] = self::abertura((string) ($entidade['abertura'] ?? ''));

        $mrosc = self::mrosc($abertura, $hoje);
        $docs = self::documentos($interno, $hoje);
        $contatos = self::contatos($interno);

        $blocos = [
            self::blocoProntidao($catalogo, $docs, $cnpj !== '', $abertura, $aproximada, $uf, $hoje),
            self::blocoDocumentos($catalogo, $docs, $cnpj, $status, $interno),
            self::blocoOportunidades($interno),
            self::blocoPesquisa($interno, $publico),
            self::blocoContatos($contatos, $interno),
            self::blocoLeis($leis, $uf, $cidade),
        ];
        $blocos[0]['nota'] = self::textoMrosc($mrosc, $aproximada);

        $titulo = $sigla !== '' ? $sigla : $nome;
        $local = trim($cidade.($uf !== '' ? '/'.$uf : ''), '/');

        return [
            'entidade' => [
                'id' => (int) ($entidade['id'] ?? 0),
                'titulo' => $titulo,
                'nome' => $nome,
                'sigla' => $sigla !== '' ? $sigla : null,
                'cidade' => $cidade !== '' ? $cidade : null,
                'uf' => $uf !== '' ? $uf : null,
                'cnpj' => $cnpj !== '' ? $cnpj : null,
                'abertura' => $abertura?->toDateString(),
                'abertura_aproximada' => $aproximada,
            ],
            'linha' => implode(' · ', array_filter([$sigla !== '' && $sigla !== $nome ? $nome : null, $local ?: null, $cnpj !== '' ? 'CNPJ '.$cnpj : 'sem CNPJ'])),
            'etiquetas' => self::etiquetas($status, $abertura, $aproximada, $contatos, $cliente),
            'cliente' => $cliente !== null ? ['id' => (int) $cliente['id'], 'url' => '/associacoes/'.(int) $cliente['id'].'/dossie'] : null,
            'mrosc' => $mrosc,
            'blocos' => $blocos,
            'texto_conversa' => self::textoConversa($titulo, $local, $blocos, $blocos[0]['nota']),
            'gerado_em' => $hoje->format('d/m/Y'),
        ];
    }

    // ── blocos ─────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, array{nome: string|null, em: string|null, vencida: bool}>  $docs
     * @return array<string, mixed>
     */
    private static function blocoProntidao(array $catalogo, array $docs, bool $temCnpj, ?CarbonImmutable $abertura, bool $aproximada, string $uf, CarbonImmutable $hoje): array
    {
        $tem = array_keys(array_filter($docs, fn ($d) => ! $d['vencida']));
        if ($temCnpj) {
            $tem[] = 'cnpj';
        }
        $linhas = [];
        $prontas = 0;
        foreach ((array) ($catalogo['oportunidades'] ?? []) as $chave => $op) {
            $falta = array_values(array_diff((array) ($op['requisitos'] ?? []), $tem));
            $anos = (int) ($op['anos'] ?? 0);
            // No DF não há município: o prazo de 1 ano vira o de 2 (art. 33, V, a).
            if ($uf === 'DF' && $anos === 1) {
                $anos = 2;
            }
            $aPartir = null;
            $semData = false;
            if ($anos > 0) {
                if ($abertura === null) {
                    $semData = true;
                } elseif ($abertura->addYears($anos)->gt($hoje)) {
                    $aPartir = $abertura->addYears($anos);
                }
            }
            $pode = $falta === [] && $aPartir === null && ! $semData;
            $prontas += $pode ? 1 : 0;
            $prazo = $aPartir !== null ? 'CNPJ completa '.$anos.' '.($anos === 1 ? 'ano' : 'anos').' em '.$aPartir->format('d/m/Y').($aproximada ? ' (aprox.)' : '') : null;
            [$selo, $variante, $sub] = match (true) {
                $pode => ['pronta', 'success', 'Já pode pedir'.(($op['com_quem'] ?? '') !== '' ? ' · '.$op['com_quem'] : '')],
                $falta !== [] => ['falta '.count($falta), 'warning', 'Falta: '.implode(', ', array_map(fn ($f) => self::curto($f, $catalogo), $falta)).($prazo ? ' · '.$prazo : '')],
                $semData => ['sem data do CNPJ', 'warning', 'Informe a abertura do CNPJ na ficha para calcular o prazo'],
                default => ['a partir de '.$aPartir->format('d/m/Y'), 'info', (string) $prazo],
            };
            $linhas[] = ['titulo' => (string) ($op['titulo'] ?? $chave), 'sub' => $sub, 'selo' => $selo, 'variante' => $variante, 'chave' => (string) $chave, 'pode' => $pode];
        }

        return self::bloco('prontidao', 'Prontidão', $prontas.' de '.count($linhas).' '.(count($linhas) === 1 ? 'oportunidade pronta' : 'oportunidades prontas'),
            'documentos anexados na ficha', $linhas, 'Catálogo de oportunidades vazio.');
    }

    /**
     * @param  array<string, mixed>  $catalogo
     * @param  array<string, array{nome: string|null, em: string|null, vencida: bool}>  $docs
     * @param  array<string, mixed>  $interno
     * @return array<string, mixed>
     */
    private static function blocoDocumentos(array $catalogo, array $docs, string $cnpj, string $status, array $interno): array
    {
        $rotulos = (array) ($catalogo['documentos'] ?? []);
        $linhas = [];
        $linhas[] = $cnpj !== ''
            ? ['titulo' => 'Cartão CNPJ', 'sub' => 'Receita Federal · '.($status !== '' ? mb_strtolower($status) : 'situação não informada'), 'selo' => 'ok', 'variante' => 'success']
            : ['titulo' => 'Cartão CNPJ', 'sub' => 'Sem CNPJ na ficha', 'selo' => 'falta', 'variante' => 'danger'];
        foreach ($docs as $chave => $d) {
            if ($chave === 'cnpj') {
                continue;
            }
            $linhas[] = [
                'titulo' => $d['nome'] ?: (string) ($rotulos[$chave] ?? Str::ucfirst(str_replace('_', ' ', $chave))),
                'sub' => $d['em'] !== null ? 'Anexado em '.$d['em'] : 'Anexado na ficha',
                'selo' => $d['vencida'] ? 'vencida' : 'ok',
                'variante' => $d['vencida'] ? 'danger' : 'success',
            ];
        }
        // O que as oportunidades pedem e ainda não está anexado (utilidade pública é título, não documento).
        $pedidos = array_values(array_unique(array_merge(...array_map(fn ($o) => (array) ($o['requisitos'] ?? []), array_values((array) ($catalogo['oportunidades'] ?? [])) ?: [[]]))));
        $faltam = array_values(array_filter($pedidos, fn ($k) => $k !== 'cnpj' && (! isset($docs[$k]) || $docs[$k]['vencida'])));
        if ($faltam !== []) {
            $linhas[] = [
                'titulo' => count($faltam) === 1 ? 'Falta 1 documento' : 'Faltam '.count($faltam).' documentos',
                'sub' => Str::ucfirst(implode(', ', array_map(fn ($f) => self::curto($f, $catalogo), $faltam))),
                'selo' => 'falta', 'variante' => 'danger',
            ];
        }
        $lider = trim((string) ($interno['lider'] ?? ''));
        $linhas[] = $lider !== ''
            ? ['titulo' => 'Liderança', 'sub' => $lider, 'selo' => 'conhecida', 'variante' => 'neutral']
            : ['titulo' => 'Liderança', 'sub' => 'Não levantada', 'selo' => 'a levantar', 'variante' => 'warning'];
        $anexados = count(array_filter(array_keys($docs), fn ($k) => $k !== 'cnpj'));

        return self::bloco('documentos', 'Documentos e liderança', $anexados === 1 ? '1 anexado' : $anexados.' anexados', 'ficha da entidade', $linhas, '');
    }

    /**
     * @param  array<string, mixed>  $interno
     * @return array<string, mixed>
     */
    private static function blocoOportunidades(array $interno): array
    {
        $linhas = [];
        foreach (self::lista($interno['oportunidades'] ?? null) as $o) {
            if (is_string($o) && trim($o) !== '') {
                $o = ['titulo' => $o];
            }
            if (! is_array($o)) {
                continue;
            }
            $titulo = trim((string) ($o['titulo'] ?? $o['nome'] ?? ''));
            if ($titulo === '') {
                continue;
            }
            $situacao = trim((string) ($o['situacao'] ?? $o['status'] ?? '')) ?: 'mapeada';
            // Chave gravada pela ficha (a_avaliar, em_andamento…) aparece com o rótulo.
            $situacao = EntidadesDaPlataforma::SITUACOES_OPORTUNIDADE[$situacao] ?? $situacao;
            $s = mb_strtolower($situacao);
            $linhas[] = [
                'titulo' => $titulo,
                'sub' => trim((string) ($o['detalhe'] ?? $o['obs'] ?? $o['quando'] ?? '')) ?: null,
                'selo' => $situacao,
                'variante' => match (true) {
                    str_contains($s, 'convers') || str_contains($s, 'aprovad') || str_contains($s, 'pront') || str_contains($s, 'consegu') => 'success',
                    str_contains($s, 'mapead') => 'info',
                    str_contains($s, 'descart') || str_contains($s, 'perdid') => 'danger',
                    default => 'neutral',
                },
            ];
        }
        $recursos = trim((string) ($interno['recursos'] ?? ''));
        if ($linhas === [] && $recursos !== '') {
            $linhas[] = ['titulo' => 'Recursos anotados', 'sub' => $recursos, 'selo' => 'anotação', 'variante' => 'neutral'];
        }
        $n = count($linhas);

        return self::bloco('oportunidades', 'Oportunidades mapeadas', $n === 0 ? 'nenhuma anotada' : ($n === 1 ? '1 anotada por você' : $n.' anotadas por você'),
            'suas anotações', $linhas, 'Nenhuma oportunidade anotada. Anote na ficha da entidade (emendas, editais, parcerias).');
    }

    /**
     * @param  array<string, mixed>  $interno
     * @param  array<string, mixed>  $publico
     * @return array<string, mixed>
     */
    private static function blocoPesquisa(array $interno, array $publico): array
    {
        $p = self::pesquisa($interno['pesquisa'] ?? null);
        if ($p === null) {
            // Sem rodada de pesquisa, mas com utilidade pública / cadastro estadual já sabidos (o Gerente
            // trazia `utilPublica` e `sigef`; o associacoes:completar-dossies os põe em `pesquisa`).
            $parcial = is_array($interno['pesquisa'] ?? null) ? $interno['pesquisa'] : [];
            $sabidos = self::linhasDoCadastro($parcial, $interno, $publico);
            // Só a marca de homens (que vem do público) não faz uma pesquisa.
            if (array_filter($sabidos, fn ($l) => $l['titulo'] !== 'Tem homens no grupo') === []) {
                return self::bloco('pesquisa', 'Pesquisa de nível', 'sem pesquisa', 'sua pesquisa', [],
                    'Pesquisa de nível ainda não feita. Faça na aba Pesquisa de nível da ficha da entidade.');
            }

            return self::bloco('pesquisa', 'Pesquisa de nível', 'sem pesquisa', 'sua pesquisa',
                [['titulo' => 'Pesquisa de nível', 'sub' => 'Ainda não feita', 'selo' => 'a fazer', 'variante' => 'warning'], ...$sabidos], '');
        }
        $linhas = [];
        foreach (self::niveis($p) as $n) {
            [$selo, $variante] = match (true) {
                $n['total'] > 0 && $n['feitos'] >= $n['total'] => ['completo', 'success'],
                $n['feitos'] > 0 => ['em andamento', 'warning'],
                default => ['não iniciado', 'danger'],
            };
            $linhas[] = ['titulo' => $n['titulo'], 'sub' => $n['feitos'].' de '.$n['total'].' '.($n['total'] === 1 ? 'item' : 'itens'), 'selo' => $selo, 'variante' => $variante];
        }
        $linhas = [...$linhas, ...self::linhasDoCadastro($p, $interno, $publico)];
        $data = self::data($p['data'] ?? null);
        $nivel = isset($p['nivel']) && $p['nivel'] !== '' ? 'nível '.$p['nivel'] : null;

        return self::bloco('pesquisa', 'Pesquisa de nível', implode(' · ', array_filter([$data?->format('d/m/Y'), $nivel])) ?: 'pesquisa salva',
            'sua pesquisa', $linhas, 'A pesquisa salva não tem itens marcados.');
    }

    /**
     * Utilidade pública, cadastro estadual e homens no grupo (da pesquisa ou, sem ela, dos campos do Gerente).
     *
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>  $interno
     * @param  array<string, mixed>  $publico
     * @return list<array<string, mixed>>
     */
    private static function linhasDoCadastro(array $p, array $interno, array $publico): array
    {
        $linhas = [];
        $up = $p['utilidade_publica'] ?? $interno['utilPublica'] ?? null;
        if ($up !== null && $up !== '') {
            $u = mb_strtolower(trim((string) $up));
            $texto = ['nao' => 'Não tem', 'não' => 'Não tem', 'mun' => 'Municipal', 'est' => 'Estadual', 'ambas' => 'Municipal e estadual', 'sim' => 'Tem'][$u] ?? (string) $up;
            $nao = in_array($u, ['nao', 'não', 'false', '0'], true);
            $linhas[] = ['titulo' => 'Utilidade pública', 'sub' => $texto, 'selo' => $nao ? 'não' : 'sim', 'variante' => $nao ? 'danger' : 'success'];
        }
        $ce = $p['cadastro_estadual'] ?? $interno['sigef'] ?? null;
        if (is_scalar($ce) && (string) $ce !== '') {
            $c = (string) $ce;
            [$selo, $variante] = match ($c) {
                'ok' => ['cadastrado', 'success'],
                'pre', 'em' => ['em andamento', 'warning'],
                'nao' => ['não', 'danger'],
                default => ['conferir', 'neutral'],
            };
            $linhas[] = ['titulo' => 'Cadastro estadual', 'sub' => PesquisaDeNivel::CADASTRO_ESTADUAL[$c] ?? $c, 'selo' => $selo, 'variante' => $variante];
        }
        $homens = $p['homens'] ?? $interno['temHomens'] ?? $publico['homens'] ?? null;
        if ($homens !== null && $homens !== '') {
            $sim = is_bool($homens) ? $homens : ! in_array(mb_strtolower(trim((string) $homens)), ['nao', 'não', 'false', '0', ''], true);
            $linhas[] = ['titulo' => 'Tem homens no grupo', 'sub' => is_bool($homens) ? ($sim ? 'Sim' : 'Não') : (string) $homens, 'selo' => $sim ? 'sim' : 'não', 'variante' => $sim ? 'success' : 'neutral'];
        }

        return $linhas;
    }

    /**
     * @param  list<array{data: CarbonImmutable|null, canal: string, texto: string, resultado: string}>  $contatos
     * @param  array<string, mixed>  $interno
     * @return array<string, mixed>
     */
    private static function blocoContatos(array $contatos, array $interno): array
    {
        $linhas = [];
        foreach (array_slice($contatos, 0, 4) as $c) {
            $r = mb_strtolower($c['resultado']);
            $linhas[] = [
                'titulo' => implode(' · ', array_filter([$c['data']?->format('d/m/Y') ?? 'Sem data', $c['canal'] !== '' ? $c['canal'] : null])),
                'sub' => $c['texto'] !== '' ? $c['texto'] : null,
                'selo' => $c['resultado'] !== '' ? $c['resultado'] : null,
                'variante' => match (true) {
                    str_contains($r, 'respond') => 'success',
                    str_contains($r, 'envi') => 'info',
                    str_contains($r, 'sem resp') || str_contains($r, 'recus') => 'danger',
                    default => 'neutral',
                },
            ];
        }
        $prox = trim((string) ($interno['proxPasso'] ?? $interno['proximo_passo'] ?? ''));
        if ($prox !== '') {
            $linhas[] = ['titulo' => 'Próximo passo', 'sub' => $prox, 'selo' => 'a fazer', 'variante' => 'warning'];
        }
        $pontos = $interno['prioridade'] ?? $interno['pontos'] ?? null;
        if (is_numeric($pontos)) {
            $linhas[] = ['titulo' => 'Prioridade', 'sub' => (int) $pontos.' pontos', 'selo' => (int) $pontos.' pts', 'variante' => 'neutral'];
        }
        $ultimo = $contatos[0]['data'] ?? null;

        return self::bloco('contatos', 'Contatos', $contatos === [] ? 'nenhum contato' : ($ultimo ? 'último em '.$ultimo->format('d/m') : count($contatos).' registrados'),
            'histórico de contatos', $linhas, 'Nenhum contato registrado. Registre na aba Contatos da ficha da entidade.');
    }

    /**
     * @param  array{federal?: list<array<string, mixed>>, estadual?: list<array<string, mixed>>, municipal?: list<array<string, mixed>>}  $leis
     * @return array<string, mixed>
     */
    private static function blocoLeis(array $leis, string $uf, string $cidade): array
    {
        $linhas = [];
        $federais = (array) ($leis['federal'] ?? []);
        $temMrosc = false;
        foreach (array_slice($federais, 0, self::MAX_FEDERAIS) as $l) {
            $temMrosc = $temMrosc || str_contains(preg_replace('/\D/', '', (string) ($l['numero'] ?? '')), '13019');
            $linhas[] = self::linhaLei($l, 'federal');
        }
        if (count($federais) > self::MAX_FEDERAIS) {
            $mais = count($federais) - self::MAX_FEDERAIS;
            $linhas[] = ['titulo' => 'Mais '.$mais.' '.($mais === 1 ? 'lei federal' : 'leis federais'), 'sub' => 'Na Biblioteca de leis', 'selo' => 'federal', 'variante' => 'info'];
        }
        $nomeUf = self::UFS[$uf] ?? ($uf !== '' ? $uf : 'estado não informado');
        foreach ([['estadual', 'Leis de '.$nomeUf], ['municipal', 'Leis de '.($cidade !== '' ? $cidade : 'cidade não informada')]] as [$nivel, $rotulo]) {
            $doNivel = (array) ($leis[$nivel] ?? []);
            if ($doNivel === []) {
                $linhas[] = ['titulo' => $rotulo, 'sub' => 'A levantar na biblioteca', 'selo' => $nivel, 'variante' => 'warning'];
            }
            foreach ($doNivel as $l) {
                $linhas[] = self::linhaLei($l, $nivel);
            }
        }
        foreach ($federais as $l) {
            $temMrosc = $temMrosc || str_contains(preg_replace('/\D/', '', (string) ($l['numero'] ?? '')), '13019');
        }
        if (! $temMrosc) {
            $linhas[] = ['titulo' => 'Lei 13.019/2014 (MROSC)', 'sub' => 'Prazos de CNPJ por esfera (art. 33, V, a)', 'selo' => 'federal', 'variante' => 'info'];
        }

        return self::bloco('leis', 'Leis que se aplicam', 'federal e '.$nomeUf, 'Biblioteca de leis', $linhas, '');
    }

    // ── peças ──────────────────────────────────────────────────────────────

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @return array<string, mixed>
     */
    private static function bloco(string $chave, string $titulo, string $meta, string $origem, array $linhas, string $vazio): array
    {
        return ['chave' => $chave, 'titulo' => $titulo, 'meta' => $meta, 'origem' => 'origem: '.$origem, 'linhas' => $linhas, 'vazio' => $vazio, 'nota' => null];
    }

    /**
     * @param  array<string, mixed>  $l
     * @return array<string, mixed>
     */
    private static function linhaLei(array $l, string $nivel): array
    {
        $numero = trim((string) ($l['numero'] ?? ''));
        $titulo = trim((string) ($l['titulo'] ?? ''));
        $situacao = (string) ($l['situacao'] ?? 'vigor');

        return [
            'titulo' => $numero !== '' ? $numero : $titulo,
            'sub' => Str::limit($titulo !== '' && $titulo !== $numero ? $titulo : (string) ($l['resumo'] ?? ''), 110) ?: null,
            'selo' => match ($situacao) { 'proposta' => 'projeto de lei', 'verificacao' => 'conferir', default => $nivel },
            'variante' => match ($situacao) { 'proposta' => 'neutral', 'verificacao' => 'warning', default => 'info' },
        ];
    }

    /**
     * @param  list<array{data: CarbonImmutable|null, canal: string, texto: string, resultado: string}>  $contatos
     * @param  array{id: int}|null  $cliente
     * @return list<array{texto: string, variante: string}>
     */
    private static function etiquetas(string $status, ?CarbonImmutable $abertura, bool $aproximada, array $contatos, ?array $cliente): array
    {
        $e = [];
        if ($status !== '') {
            $s = mb_strtolower($status);
            $e[] = ['texto' => Str::ucfirst($status), 'variante' => match (true) {
                str_contains($s, 'ativ') && ! str_contains($s, 'inativ') => 'success',
                str_contains($s, 'baix') || str_contains($s, 'inapt') || str_contains($s, 'suspen') || str_contains($s, 'inativ') => 'danger',
                default => 'neutral',
            }];
        }
        if ($abertura !== null) {
            // Abertura só com mês: a data guardada é o 1º dia do mês seguinte; a etiqueta mostra o mês real.
            $e[] = ['texto' => 'CNPJ desde '.($aproximada ? $abertura->subMonth() : $abertura)->format('m/Y'), 'variante' => 'neutral'];
        }
        $ultimo = $contatos[0] ?? null;
        if ($ultimo !== null) {
            $respondeu = str_contains(mb_strtolower($ultimo['resultado']), 'respond');
            $quando = $ultimo['data']?->format('d/m');
            $e[] = ['texto' => ($respondeu ? 'Respondeu' : 'Contato').($quando ? ' em '.$quando : ''), 'variante' => $respondeu ? 'success' : 'info'];
        }
        $e[] = $cliente !== null ? ['texto' => 'Já é cliente', 'variante' => 'success'] : ['texto' => 'Não é cliente', 'variante' => 'warning'];

        return $e;
    }

    /** @return list<array{esfera: string, anos: int, a_partir_de: string|null, pode: bool}> */
    public static function mrosc(?CarbonImmutable $abertura, ?CarbonImmutable $hoje = null): array
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $saida = [];
        foreach (self::PRAZOS_MROSC as $esfera => $anos) {
            $data = $abertura?->startOfDay()->addYears($anos);
            $saida[] = ['esfera' => $esfera, 'anos' => $anos, 'a_partir_de' => $data?->toDateString(), 'pode' => $data !== null && $data->lte($hoje)];
        }

        return $saida;
    }

    /** @param list<array{esfera: string, anos: int, a_partir_de: string|null, pode: bool}> $mrosc */
    private static function textoMrosc(array $mrosc, bool $aproximada): string
    {
        if ($mrosc === [] || $mrosc[0]['a_partir_de'] === null) {
            return 'Tempo de CNPJ (Lei 13.019/2014, art. 33, V, a): sem data de abertura na ficha, os prazos não foram calculados.';
        }
        $partes = array_map(fn ($m) => $m['esfera'].' '.($m['pode'] ? 'já pode' : 'a partir de '.CarbonImmutable::parse($m['a_partir_de'])->format('d/m/Y')), $mrosc);

        return 'Tempo de CNPJ (Lei 13.019/2014, art. 33, V, a): '.implode(' · ', $partes).($aproximada ? ' (abertura só com mês: conta do mês seguinte)' : '').'.';
    }

    /** @param list<array<string, mixed>> $blocos */
    private static function textoConversa(string $titulo, string $local, array $blocos, ?string $mrosc): string
    {
        $pront = $blocos[0]['linhas'];
        $prontas = array_values(array_filter($pront, fn ($l) => $l['pode'] ?? false));
        $falta = array_slice(array_values(array_filter($pront, fn ($l) => ! ($l['pode'] ?? false))), 0, 3);
        $linhas = ['Dossiê · '.$titulo.($local !== '' ? ' ('.$local.')' : '')];
        $linhas[] = $prontas === [] ? 'Ainda nenhuma oportunidade pronta.' : 'Já pode pedir: '.implode('; ', array_map(fn ($l) => $l['titulo'], $prontas)).'.';
        foreach ($falta as $l) {
            $linhas[] = '- '.$l['titulo'].': '.$l['sub'];
        }
        if ($mrosc) {
            $linhas[] = $mrosc;
        }

        return implode("\n", $linhas);
    }

    // ── leitura tolerante ──────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function json(mixed $v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (is_object($v)) {
            return (array) $v;
        }
        if (! is_string($v) || trim($v) === '') {
            return [];
        }
        try {
            $d = json_decode($v, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        return is_array($d) ? $d : [];
    }

    /** @return list<mixed> */
    private static function lista(mixed $v): array
    {
        if (is_string($v)) {
            $v = self::json($v);
        }

        return is_array($v) ? array_values($v) : [];
    }

    private static function data(mixed $v): ?CarbonImmutable
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        $v = trim($v);
        try {
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $v, $m)) {
                return CarbonImmutable::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
                return CarbonImmutable::parse(substr($v, 0, 10))->startOfDay();
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /** @return array{0: CarbonImmutable|null, 1: bool} [data, só com mês] */
    private static function abertura(string $v): array
    {
        $v = trim($v);
        if ($d = self::data($v)) {
            return [$d, false];
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $v, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return [CarbonImmutable::createFromDate((int) $m[1], (int) $m[2], 1)->startOfDay()->addMonth(), true];
        }

        return [null, false];
    }

    /**
     * @param  array<string, mixed>  $interno
     * @return array<string, array{nome: string|null, em: string|null, vencida: bool}>
     */
    private static function documentos(array $interno, CarbonImmutable $hoje): array
    {
        $bruto = $interno['documentos'] ?? $interno['docs'] ?? [];
        if (is_string($bruto)) {
            $bruto = self::json($bruto);
        }
        if (! is_array($bruto)) {
            return [];
        }
        $saida = [];
        foreach ($bruto as $k => $v) {
            if (is_int($k)) {
                if (is_string($v)) {
                    [$chave, $info] = [$v, []];
                } elseif (is_array($v)) {
                    [$chave, $info] = [(string) ($v['tipo'] ?? $v['chave'] ?? ''), $v];
                } else {
                    continue;
                }
            } else {
                if (! $v) {
                    continue;
                }
                [$chave, $info] = [(string) $k, is_array($v) ? $v : (is_string($v) ? ['em' => $v] : [])];
            }
            $chave = Str::slug(trim($chave), '_');
            if ($chave === '' || ! empty($info['removido_em']) || ! empty($info['removido'])) {
                continue;
            }
            $validade = self::data($info['validade'] ?? null);
            $saida[$chave] = [
                'nome' => trim((string) ($info['nome'] ?? $info['descricao'] ?? '')) ?: null,
                'em' => self::data($info['em'] ?? $info['data'] ?? $info['enviado_em'] ?? null)?->format('d/m/Y'),
                'vencida' => $validade !== null && $validade->lt($hoje),
            ];
        }

        return $saida;
    }

    /**
     * @param  array<string, mixed>  $interno
     * @return list<array{data: CarbonImmutable|null, canal: string, texto: string, resultado: string}>
     */
    private static function contatos(array $interno): array
    {
        $lista = self::lista($interno['contatos'] ?? $interno['historico'] ?? null);
        if ($lista === [] && (($interno['dataContato'] ?? '') !== '' || ($interno['obsContato'] ?? '') !== '')) {
            $lista = [['data' => $interno['dataContato'] ?? null, 'canal' => $interno['canal'] ?? '', 'texto' => $interno['obsContato'] ?? '', 'resultado' => $interno['contato'] ?? '']];
        }
        $saida = [];
        foreach ($lista as $c) {
            if (! is_array($c)) {
                continue;
            }
            $saida[] = [
                'data' => self::data($c['data'] ?? $c['em'] ?? null),
                'canal' => trim((string) ($c['canal'] ?? '')),
                'texto' => trim((string) ($c['texto'] ?? $c['resumo'] ?? $c['obs'] ?? $c['acao'] ?? '')),
                'resultado' => trim((string) ($c['resultado'] ?? $c['situacao'] ?? '')),
            ];
        }
        usort($saida, fn ($a, $b) => ($b['data']?->getTimestamp() ?? 0) <=> ($a['data']?->getTimestamp() ?? 0));

        return $saida;
    }

    /** @return array<string, mixed>|null a pesquisa salva mais recente */
    private static function pesquisa(mixed $v): ?array
    {
        if (is_string($v)) {
            $v = self::json($v);
        }
        if (! is_array($v) || $v === []) {
            return null;
        }
        $ehRodada = fn ($x) => is_array($x) && (isset($x['itens']) || isset($x['niveis']) || isset($x['nivel']) || isset($x['data']));
        if (array_is_list($v) && is_array($v[0] ?? null) && ! $ehRodada($v[0])) {
            // Lista de itens soltos, sem a rodada em volta.
            $v = ['itens' => $v];
        } elseif (array_is_list($v) && is_array($v[0] ?? null)) {
            usort($v, fn ($a, $b) => (self::data($b['data'] ?? null)?->getTimestamp() ?? 0) <=> (self::data($a['data'] ?? null)?->getTimestamp() ?? 0));
            $v = $v[0];
        }

        return $ehRodada($v) ? $v : null;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<array{titulo: string, feitos: int, total: int}>
     */
    private static function niveis(array $p): array
    {
        $ok = fn ($x) => is_array($x) ? (bool) ($x['ok'] ?? $x['tem'] ?? $x['feito'] ?? false) : (bool) $x;
        if (is_array($p['niveis'] ?? null) && $p['niveis'] !== []) {
            $saida = [];
            foreach (array_values($p['niveis']) as $i => $n) {
                if (! is_array($n)) {
                    continue;
                }
                $itens = array_values((array) ($n['itens'] ?? []));
                $saida[] = ['titulo' => (string) ($n['titulo'] ?? 'Nível '.($i + 1)), 'feitos' => count(array_filter($itens, $ok)), 'total' => count($itens)];
            }

            return $saida;
        }
        $marcados = [];
        foreach ((array) ($p['itens'] ?? []) as $k => $v) {
            if (is_int($k)) {
                if (! is_array($v)) {
                    continue;
                }
                $k = (string) ($v['chave'] ?? $v['item'] ?? $v['rotulo'] ?? $v['l'] ?? '');
            }
            $marcados[Str::slug((string) $k, '_')] = $ok($v);
        }
        $saida = [];
        foreach (self::NIVEIS_PESQUISA as $n) {
            $feitos = 0;
            foreach ($n['itens'] as $chave => $rotulo) {
                $feitos += ($marcados[$chave] ?? $marcados[Str::slug($rotulo, '_')] ?? false) ? 1 : 0;
            }
            $saida[] = ['titulo' => $n['titulo'], 'feitos' => $feitos, 'total' => count($n['itens'])];
        }

        return $saida;
    }

    /** @param array<string, mixed> $catalogo */
    private static function curto(string $chave, array $catalogo): string
    {
        return self::CURTO[$chave] ?? mb_strtolower((string) ($catalogo['documentos'][$chave] ?? str_replace('_', ' ', $chave)));
    }
}
