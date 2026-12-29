<?php

namespace App\Http\Controllers;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Jana\Entities\Mcp\McpMemoryDocument;

/**
 * Documentação do sistema em /documentacao — só para o nível Interno (PERMISSAO_INTERNO).
 *
 * DESENHO — por que renderiza em runtime e não serve HTML gerado:
 * a doutrina do projeto é "derivado e enforçado sobrevive; escrito e lembrado
 * apodrece" (ADR 0256). Um HTML commitado seria uma CÓPIA do documento dono e
 * drifaria dele em silêncio. Aqui a página É o dono, renderizado.
 *
 * A BUSCA não constrói índice novo: usa o FULLTEXT que já existe em
 * `mcp_memory_documents` (índice `mcp_md_fulltext_idx` sobre title+content_md),
 * a mesma tabela que o webhook do git sincroniza e que a Jana consulta.
 *
 * Sem dependência nova: league/commonmark já vem no vendor (illuminate/mail).
 */
class DocumentacaoController extends Controller
{
    /**
     * Nível Interno da base de conhecimento: decisões, contratos de tela e plano da empresa que faz
     * o sistema. Concedida por pessoa (`documentacao:nivel-interno`), nunca pelo editor de papéis.
     */
    public const PERMISSAO_INTERNO = 'documentacao.interno.ver';

    /**
     * A trava mora no controlador, e não em cada rota: rota nova desta classe já nasce fechada.
     * "Casos de uso por tela" tem controlador e permissão próprios e não passa por aqui.
     */
    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_unless(self::podeVer($request->user()), 403);

            return $next($request);
        });
    }

    /** Sem `can()`: o Gate::before daria a documentação ao dono (`Admin#{biz}`) de qualquer empresa. */
    public static function podeVer(?User $user): bool
    {
        return CasosPorTelaController::pode($user, self::PERMISSAO_INTERNO);
    }

    /** Documento dono da leitura guiada, relativo à raiz do repo. */
    private const FONTE = 'memory/GUIA-DO-SISTEMA.md';

    /** Plano dono do programa de documentação (Trilha D), relativo à raiz do repo. */
    private const PLANO = 'memory/requisitos/_Governanca/programa-ondas/PLANO-MESTRE.md';

    /** Base para reescrever links relativos do markdown (que apontam pra árvore do git). */
    private const BLOB = 'https://github.com/wagnerra23/oimpresso.com/blob/main/';

    /** Pasta a partir da qual os links relativos do markdown se resolvem. */
    private const BASE_LINKS = 'memory';

    /**
     * Tipos que são DOCUMENTAÇÃO — decisão [W] 2026-08-02.
     *
     * Fora de propósito: `session` e `handoff` (diário de bordo, não guia — misturá-los
     * piora a busca: procurar "financeiro" traria 40 handoffs antes do briefing do
     * módulo), e `audit`/`changelog`/`comparativo`/`current`/`tasks`/`other`, que são
     * retratos datados. Os abaixo são os que respondem "como isto funciona".
     *
     * `feature` entrou em 2026-08-04 (pedido [W]): é o trio
     * `memory/requisitos/<Mod>/features/<slug>/{requirements,plan,tasks}.md` — o degrau
     * "spec por feature" (proposal `feature-trio-requirements-plan-tasks`). Não é retrato
     * datado: é contrato vivo de UMA feature (acceptance EARS + plug-points + DoD), a
     * mesma natureza do `spec`, um nível abaixo.
     *
     * `charter` e `casos` entraram em 2026-08-25 (decisão [W] — a que este docblock
     * registrava como pendente desde 2026-08-02). São o TRIO DE TELA colado ao `.tsx`:
     * `<Tela>.charter.md` (a lei — mission, non-goals, anti-hooks, UX targets) e
     * `<Tela>.casos.md` (o contrato UC + aceite). Indexados desde 2026-08-02 (B3), com
     * slug `charter:<Mod>/<Tela>`; a PII já é redigida na entrada pelo indexador.
     * Escala medida na data: 293 charters + 189 casos, contra ~855 docs do acervo —
     * a busca cresce ~56%, o que era o custo declarado da decisão.
     *
     * ⚠️ O slug deles tem `:` E `/`, e a rota `/documentacao/{slug}` precisou aceitar
     * ambos — ver o `where()` em routes/web.php. Sem isso o documento aparece na busca
     * e o link dá 404: foi exatamente o que aconteceu com `briefing` (slug
     * `briefing:<mod>`) entre 2026-08-05 e 2026-08-25, medido em produção.
     *
     * `briefing` entrou em 2026-08-05 (autorização [W]: *"pode incluir"*). Era o único tipo
     * que não estava nem na lista nem entre as exclusões justificadas acima — assinatura de
     * omissão, não de decisão. É o dono da camada de PRODUTO por módulo (`requisitos/<Mod>/
     * BRIEFING.md`, entrada da Camada A no README), já indexado com `type='briefing'` desde
     * 2026-07-22 e já buscável pela Jana (`KbAnswerService::TIPOS_VALIDOS`) — só a rota
     * humana não o enxergava. Não é retrato datado: é estado vivo do módulo, mantido por
     * PR (skill `brief-update`) e vigiado por `briefing-code-staleness.mjs`.
     */
    private const TIPOS_DOC = ['adr', 'reference', 'spec', 'runbook', 'feature', 'briefing', 'charter', 'casos'];

    /**
     * Rótulo humano de cada tipo — para a PROSA das views ("cobre decisões, referências…").
     *
     * Só o rótulo mora aqui; QUAIS tipos entram é sempre `TIPOS_DOC`. Esta tabela precisa
     * cobrir TODOS os tipos de lá — e quem cobra isso é o PHPStan, porque `escopoEmProsa()`
     * indexa direto, sem fallback: tipo novo sem rótulo derruba o CI nomeando o tipo.
     *
     * O defeito que motivou tudo isto: até 2026-08-05 as views enumeravam
     * "adr · reference · spec · runbook" DIGITADO em 4 lugares, e a lista ficou mentindo
     * duas vezes seguidas — `feature` entrou em 08-04, `briefing` em 08-05, e nenhum dos
     * quatro rótulos acompanhou. Descrição de máquina mora dentro da máquina; o que a view
     * mostra é derivado dela, nunca redigitado ([W] 2026-08-05 · ADR 0256).
     */
    private const TIPOS_DOC_ROTULO = [
        'adr' => 'decisões (ADR)',
        'reference' => 'referências',
        'spec' => 'specs',
        'runbook' => 'runbooks',
        'feature' => 'features',
        'briefing' => 'briefings de módulo',
        'charter' => 'charters de tela',
        'casos' => 'casos de uso de tela',
    ];

    private const POR_PAGINA = 25;

    /** Pasta de onde a navegação é derivada. Doc sem `nav_group` fica fora do rail. */
    private const PASTA_NAV = 'memory/reference';

    /** Rótulo de cada grupo, na ordem em que o rail os apresenta. */
    private const GRUPOS_NAV = [
        'start' => 'Comece aqui',
        'dominio' => 'Domínio',
        'fluxo' => 'Fluxos',
        'tecnico' => 'Técnico',
        'governanca' => 'Governança',
    ];

    private const LENTES = ['operar' => 'Operar', 'construir' => 'Construir'];

    /**
     * Os tipos do acervo em prosa PT-BR: "a, b, c e d".
     *
     * Deriva de `TIPOS_DOC` — a lista de tipos é dona; este método só a veste, na ordem
     * dela.
     *
     * A busca é DIRETA, sem `?? $slug` de fallback, e isso é deliberado: quem garante que
     * todo tipo tem rótulo é o **PHPStan**. Adicionou tipo em `TIPOS_DOC` e esqueceu o
     * rótulo? O CI falha com `Offset 'novo' does not exist`, nomeando o tipo. Um fallback
     * aqui só empurraria o defeito pra produção em forma de slug cru — e, pior, seria
     * código comprovadamente morto (PHPStan reprovou o `??` exatamente por isso em
     * 2026-08-05). A garantia mora no analisador, não numa linha inalcançável.
     *
     * O caso em `DocumentacaoRouteTest` cobre a mesma invariante por outro caminho
     * (diferença de conjuntos), pra ela não depender de uma ferramenta só.
     *
     * Sem guard de lista curta, pelo mesmo motivo: com `TIPOS_DOC` sabidamente não-vazio,
     * qualquer `if (count(...) < 2)` é comparação estaticamente sempre-falsa — PHPStan
     * reprovou uma dessas junto com o `??`. O formato assume ≥2 tipos, o que é verdade
     * desde que o acervo existe.
     */
    private static function escopoEmProsa(): string
    {
        $rotulos = [];

        foreach (self::TIPOS_DOC as $tipo) {
            $rotulos[] = self::TIPOS_DOC_ROTULO[$tipo];
        }

        $ultimo = array_pop($rotulos);

        return implode(', ', $rotulos) . ' e ' . $ultimo;
    }

    /**
     * Capa — Inertia desde a US-DOC-001 (onda 2b). Mesmas fontes da Blade: o Guia lido do
     * disco a cada acesso, convertido em HTML AQUI (o cliente não roda parser de markdown) e o
     * rail derivado do frontmatter. Só a camada de render mudou.
     *
     * `escopo` vai como prop em toda tela da superfície: Inertia não enxerga variável
     * compartilhada de Blade, e desde o cutover da US-DOC-001 não sobrou view Blade aqui.
     */
    public function index(Request $request): InertiaResponse
    {
        $caminho = base_path(self::FONTE);

        if (! File::exists($caminho)) {
            // Falha honesta: diz QUAL arquivo falta, em vez de página vazia.
            abort(503, 'Documento fonte ausente no deploy: ' . self::FONTE);
        }

        $markdown = File::get($caminho);

        [$html, $sumario] = $this->comSumario($this->paraHtml($markdown));

        return Inertia::render('Documentacao/Index', [
            'html' => $html,
            'sumario' => $sumario,
            'fonte' => self::FONTE,
            'blob' => self::BLOB . self::FONTE,
            'atualizadoEm' => $this->dataDoFrontmatter($markdown),
            'buscaDisponivel' => $this->corpusDisponivel(),
            'nav' => $this->navegacao($this->lenteAtiva($request)),
            'atual' => null,   // a capa não é item do rail; é a rota raiz
            // O botão só aparece pra quem abre a página (equipe da plataforma, não o dono da empresa).
            'podeVerCasosPorTela' => \App\Http\Controllers\CasosPorTelaController::pode($request->user(), \App\Http\Controllers\CasosPorTelaController::PERMISSAO_VER),
            'escopo' => ['tipos' => self::TIPOS_DOC, 'prosa' => self::escopoEmProsa()],
        ]);
    }

    /**
     * Programa de documentação (Trilha D) — a vista estruturada do plano.
     *
     * MESMA DOUTRINA DA CAPA, um passo adiante: a capa renderiza o markdown do Guia;
     * esta rota LÊ O PLANO e o apresenta como ciclo, ondas e caminhos. Em nenhum dos
     * dois casos existe cópia commitada — mudou o plano por PR, a tela muda no próximo
     * acesso (ADR 0256).
     *
     * POR QUE PARSEAR EM VEZ DE ESCREVER OS ONZE PASSOS NA VIEW: uma lista escrita aqui
     * seria um segundo dono do mesmo fato, e drifaria do plano em silêncio — exatamente
     * o que a § Trilha D proíbe ("ponteiro > cópia"). Se a estrutura esperada some do
     * plano, a rota falha alto (503 dizendo o que faltou) em vez de exibir tela vazia:
     * ausência de fonte é defeito, não conteúdo.
     *
     * O ESTADO DE EXECUÇÃO NÃO mora aqui, nem no plano, nem no `.tsx`: sai das tasks MCP
     * com `parent_plan=programa-ondas` (ADR 0070), agrupadas pela meta-line `> onda: D<n>`
     * que o TaskParserService grava em `custom_fields` (convenção [W] 2026-09-28). Até a
     * US-DOC-002 esta rota lia a onda de uma célula ESCRITA À MÃO no `## Status vivo` do
     * plano, enquanto o rodapé dizia ao leitor que aquilo era estado vivo — o defeito
     * AR-DOC-068. Sem MCP, o estado volta `disponivel=false` e a tela diz que não sabe.
     *
     * Inertia desde a US-DOC-002 (thread 02 do playbook `programa-doc`). A rota ganhou o
     * stack de sessão na própria declaração (routes/web.php) — o AppShellV2 precisa dele.
     */
    public function programa(Request $request): InertiaResponse
    {
        $caminho = base_path(self::PLANO);

        if (! File::exists($caminho)) {
            abort(503, 'Plano ausente no deploy: ' . self::PLANO);
        }

        $markdown = File::get($caminho);

        $ondas = $this->linhasDeTabela($this->secaoDoPlano($markdown, 'D.3'));
        $estacoes = $this->estacoesDoCiclo($this->secaoDoPlano($markdown, 'D.4'));
        $caminhos = $this->linhasDeTabela($this->secaoDoPlano($markdown, 'D.5'));
        $batimento = $this->linhasDeTabela($this->secaoDoPlano($markdown, 'D.6'));
        $dod = $this->itensDeLista($this->secaoDoPlano($markdown, 'D.7'));

        // Falha honesta: sem as quatro estruturas não há o que apresentar, e uma tela
        // com seções vazias mentiria dizendo "o programa não tem ondas".
        foreach (['D.3 ondas' => $ondas, 'D.4 estações' => $estacoes, 'D.5 caminhos' => $caminhos, 'D.6 batimento' => $batimento, 'D.7 DoD' => $dod] as $qual => $bloco) {
            if ($bloco === []) {
                abort(503, 'Estrutura ausente na § Trilha D do plano: ' . $qual);
            }
        }

        return Inertia::render('Documentacao/Programa', [
            'fonte' => self::PLANO,
            'blob' => self::BLOB . self::PLANO,
            'atualizadoEm' => $this->dataDoFrontmatter($markdown),
            'ondas' => $ondas,
            'estacoes' => $estacoes,
            'caminhos' => $caminhos,
            'batimento' => $batimento,
            'dod' => $dod,
            // Deferred: lê `mcp_tasks` (Tier 0 — prop com consulta vai em defer). O plano, que é
            // a matéria da tela, chega no 1º render; o estado chega logo depois.
            'estado' => Inertia::defer(fn () => $this->estadoDoPrograma($this->tasksDoPrograma(), $ondas)),
            'buscaDisponivel' => $this->corpusDisponivel(),
            'nav' => $this->navegacao($this->lenteAtiva($request)),
            'atual' => null,   // o Programa não é item do rail (AR-DOC-066)
            'escopo' => ['tipos' => self::TIPOS_DOC, 'prosa' => self::escopoEmProsa()],
        ]);
    }

    /**
     * Casos de uso do catálogo de fluxos (UC-FLX-NN) na documentação do sistema.
     *
     * DERIVADO, NÃO ESCRITO: a lista sai de `CatalogoModelos::casos()` em runtime — a mesma
     * que a aba "Casos de uso" de /fluxos consome: os do protótipo, que `CatalogoModelosFluxoTest`
     * compara com o .jsx, e os prontos de cada ramo, que `CasosDosRamosTest` prova. Id, título,
     * regra, estado e US nunca são copiados pra markdown nem pro `.tsx` (ADR 0256). O estado vem rotulado por `CasosDoPrototipo::ESTADOS`.
     */
    public function casos(Request $request): InertiaResponse
    {
        $catalogo = \App\Domain\Fsm\Modelos\CasosDoPrototipo::class;
        $processos = [];
        $casos = [];

        foreach (\App\Domain\Fsm\Modelos\CatalogoModelos::casos() as $caso) {
            ['id' => $id, 'titulo' => $titulo, 'processo' => $processo, 'etapa' => $etapa, 'regra' => $regra,
                'fontes' => $fontes, 'porte' => $porte, 'estado' => $estado, 'us' => $us] = $caso;
            $processos[$processo] = true;
            [$rotuloEstado, $tom] = $catalogo::ESTADOS[$estado];

            $casos[] = [
                'id' => $id,
                'titulo' => $titulo,
                'processo' => $processo,
                'etapa' => $etapa,
                'regra' => $regra,
                'fontes' => array_map(static fn (string $f): string => $catalogo::FONTES[$f][0], $fontes),
                'porte' => $catalogo::PORTES[$porte][0],
                'estado' => $estado,
                'estadoRotulo' => $rotuloEstado,
                'estadoTom' => $tom,
                'us' => $us,
            ];
        }

        return Inertia::render('Documentacao/CasosDeUso', [
            'casos' => $casos,
            // Deferred: varre SPECs e `.casos.md` (cache curto) e consulta o acervo pelo git_path.
            // A tabela chega no 1º render; os links para os artefatos, logo depois.
            'artefatos' => Inertia::defer(fn () => app(\App\Services\Documentacao\RastroDosCasos::class)
                ->paraCasos(
                    array_map(static fn (array $c): array => ['id' => $c['id'], 'us' => $c['us']], $casos),
                    fn (array $paths): array => $this->slugsNoAcervo($paths),
                    self::BLOB,
                )),
            'processos' => array_keys($processos),
            'estados' => array_map(static fn (array $e): array => ['rotulo' => $e[0], 'tom' => $e[1]], $catalogo::ESTADOS),
            'fonte' => 'app/Domain/Fsm/Modelos/CatalogoModelos.php',
            'blob' => self::BLOB . 'app/Domain/Fsm/Modelos/CatalogoModelos.php',
            'buscaDisponivel' => $this->corpusDisponivel(),
            'nav' => $this->navegacao($this->lenteAtiva($request)),
            'atual' => null,
            'escopo' => ['tipos' => self::TIPOS_DOC, 'prosa' => self::escopoEmProsa()],
        ]);
    }

    /** `parent_plan` do programa de ondas — o mesmo slug que o `## Status vivo` do plano declara. */
    private const PARENT_PLAN = 'programa-ondas';

    /**
     * Balde humano de cada status de task. O vocabulário canônico é o do MCP; a tela só
     * recebe o balde, nunca o status cru — e status fora da lista vira `outro`, sem palpite.
     */
    private const BALDE_STATUS = [
        'backlog' => 'fila', 'todo' => 'fila',
        'doing' => 'andamento', 'review' => 'andamento', 'blocked' => 'andamento', 'pending_approval' => 'andamento',
        'done' => 'concluida',
        'cancelled' => 'cancelada',
    ];

    /**
     * As tasks do programa, lidas do MCP. `null` = NÃO MEDIDO (tabela ausente ou banco fora),
     * que é diferente de "zero tasks" e a tela mostra diferente.
     *
     * `McpTask` é cross-tenant por desenho (ADR 0070 — planejamento é da plataforma), e daqui
     * só sai `task_id`, `status` e a onda: nada de tenant, dono ou descrição.
     *
     * @return list<array{id:string,status:string,onda:?string}>|null
     */
    private function tasksDoPrograma(): ?array
    {
        try {
            if (! Schema::hasTable('mcp_tasks')) {
                return null;
            }

            $tasks = [];
            foreach (\Modules\Jana\Entities\Mcp\McpTask::query()->get(['task_id', 'status', 'custom_fields']) as $t) {
                $cf = is_array($t->custom_fields) ? $t->custom_fields : [];
                // Mesma normalização do `jana:plan-drift`: vale o 1º token kebab ("programa-ondas (etapa X)" conta).
                preg_match('/^[a-z0-9][a-z0-9-]*/i', trim((string) ($cf['parent_plan'] ?? '')), $slug);
                if (strtolower($slug[0] ?? '') !== self::PARENT_PLAN) {
                    continue;
                }
                $onda = strtoupper(trim((string) ($cf['onda'] ?? '')));
                $tasks[] = [
                    'id' => (string) $t->task_id,
                    'status' => strtolower((string) $t->status),
                    'onda' => preg_match('/^D\d+$/', $onda) === 1 ? $onda : null,
                ];
            }

            return $tasks;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Projeta as tasks sobre as ondas do plano. PURO: recebe as tasks, não consulta nada —
     * é o que o teste exerce.
     *
     * Onda sem task marcada fica `sem_task`; nunca herda estado de outra nem do plano. A
     * ordem de precedência do estado da onda é andamento > fila > concluída, porque uma onda
     * com qualquer task aberta ainda não terminou.
     *
     * @param  list<array{id:string,status:string,onda:?string}>|null  $tasks
     */
    private function estadoDoPrograma(?array $tasks, array $ondas): array
    {
        if ($tasks === null) {
            return ['disponivel' => false, 'total' => 0, 'porBalde' => [], 'ondas' => [], 'semOnda' => []];
        }

        $porBalde = [];
        $porOnda = [];
        $semOnda = [];

        foreach ($tasks as $t) {
            $balde = self::BALDE_STATUS[$t['status']] ?? 'outro';
            $porBalde[$balde] = ($porBalde[$balde] ?? 0) + 1;
            $item = ['id' => $t['id'], 'balde' => $balde];

            if ($t['onda'] === null) {
                $semOnda[] = $item;
            } else {
                $porOnda[$t['onda']][] = $item;
            }
        }

        $estadoOndas = [];
        foreach ($ondas as $onda) {
            $codigo = $onda['codigo'];
            if ($codigo === null) {
                continue;
            }
            $itens = $porOnda[$codigo] ?? [];
            $baldes = array_column($itens, 'balde');
            $estadoOndas[$codigo] = [
                'estado' => match (true) {
                    $itens === [] => 'sem_task',
                    in_array('andamento', $baldes, true) => 'andamento',
                    in_array('fila', $baldes, true) => 'fila',
                    in_array('concluida', $baldes, true) => 'concluida',
                    default => 'outro',
                },
                'tasks' => $itens,
            ];
        }

        return [
            'disponivel' => true,
            'total' => count($tasks),
            'porBalde' => $porBalde,
            'ondas' => $estadoOndas,
            'semOnda' => $semOnda,
        ];
    }

    /**
     * Recorta uma subseção `### <codigo> ...` até o próximo `###`/`##`.
     *
     * Casa pelo CÓDIGO (`D.3`), não pelo título: o título é prosa e pode ser reescrito
     * sem aviso; o código é o identificador estável dentro da seção.
     */
    private function secaoDoPlano(string $markdown, string $codigo): string
    {
        $padrao = '/^###\s+' . preg_quote($codigo, '/') . '\s.*?$(.*?)(?=^#{2,3}\s|\z)/ms';

        return preg_match($padrao, $markdown, $m) === 1 ? $m[1] : '';
    }

    /**
     * Linhas de uma tabela markdown → [rotulo, colunas].
     *
     * O cabeçalho é descartado pela ESTRUTURA (tudo que vem antes da linha separadora
     * `|---|`), não por aparência. A primeira versão exigia `**` na 1ª célula pra
     * distinguir dado de cabeçalho, e isso derrubou a tabela inteira do batimento, cujos
     * rótulos não são negrito — a tela escondia a seção sem erro nenhum. Formatação não
     * é contrato; a separadora é.
     */
    private function linhasDeTabela(string $trecho): array
    {
        $linhas = [];
        $passouCabecalho = false;

        foreach (preg_split('/\R/', $trecho) ?: [] as $linha) {
            $linha = trim($linha);

            if (! str_starts_with($linha, '|')) {
                continue;
            }

            if (preg_match('/^\|[\s:\-|]+\|$/', $linha) === 1) {
                $passouCabecalho = true;

                continue;
            }

            if (! $passouCabecalho) {
                continue;
            }

            $celulas = array_map('trim', explode('|', trim($linha, '|')));

            if ($celulas === [] || $celulas[0] === '') {
                continue;
            }

            $rotulo = trim(str_replace('**', '', $celulas[0]));

            $linhas[] = [
                'rotulo' => $rotulo,
                'codigo' => preg_match('/^(D\d+)\s*·\s*(.*)$/u', $rotulo, $m) === 1 ? $m[1] : null,
                'nome' => isset($m[2]) ? $m[2] : $rotulo,
                'colunas' => array_slice($celulas, 1),
            ];
        }

        return $linhas;
    }

    /**
     * Itens `- ...` de uma lista markdown, sem o marcador.
     *
     * Sem `?? []` no grupo 1: `preg_match_all` sempre popula o índice, então o coalesce
     * seria código comprovadamente morto — e o PHPStan reprova. É a mesma lição que o
     * `escopoEmProsa()` acima já carrega, de 2026-08-05.
     */
    private function itensDeLista(string $trecho): array
    {
        preg_match_all('/^-\s+(.*?)(?=^-\s|\z)/ms', $trecho, $m);

        return array_values(array_filter(array_map(
            static fn (string $item): string => trim((string) preg_replace('/\s+/', ' ', rtrim(trim($item), ';.'))),
            $m[1]
        )));
    }

    /**
     * Estações do ciclo: itens `N. **Título:** corpo` da D.4.
     *
     * Numeradas na fonte, então a ordem e a contagem vêm do documento — a view nunca
     * escreve "onze".
     */
    private function estacoesDoCiclo(string $trecho): array
    {
        preg_match_all('/^(\d+)\.\s+\*\*(.+?):?\*\*:?\s*(.*?)(?=^\d+\.\s|\z)/ms', $trecho, $m, PREG_SET_ORDER);

        return array_map(static function (array $item): array {
            return [
                'n' => str_pad($item[1], 2, '0', STR_PAD_LEFT),
                'titulo' => trim($item[2]),
                'corpo' => trim(preg_replace('/\s+/', ' ', $item[3])),
            ];
        }, $m);
    }

    /**
     * Busca full-text no corpus sincronizado do git.
     *
     * Inertia desde a US-DOC-001 (onda 4). `resultados` fica EAGER, contra o default de
     * `Inertia::defer`: a migração é regida por contrato de paridade, e deferir muda o momento em
     * que o resultado chega — logo o que os casos observam (RUNBOOK-busca §Estados).
     */
    public function buscar(Request $request): InertiaResponse
    {
        $termo = trim((string) $request->query('q', ''));
        $indisponivel = ! $this->corpusDisponivel();
        $resultados = [];

        // Sem corpus a tela diz `indisponivel` com HTTP 200 — não finge resultado vazio e não dá
        // 503 (AR-DOC-021). Termo curto não consulta o banco (AR-DOC-022).
        if (! $indisponivel && Str::length($termo) >= 2) {
            $resultados = $this->consultaBase()
                ->where(function ($sub) use ($termo) {
                    // FULLTEXT ignora palavra < 4 chars (ft_min_word_len) e stopwords —
                    // por isso o LIKE no título entra como rede de segurança, não como
                    // substituto: sem ele, buscar "NFe" ou "MCP" devolveria vazio.
                    $sub->whereRaw(
                        'MATCH(title, content_md) AGAINST (? IN NATURAL LANGUAGE MODE)',
                        [$termo]
                    )->orWhere('title', 'like', '%' . $termo . '%');
                })
                ->orderByRaw(
                    'MATCH(title, content_md) AGAINST (? IN NATURAL LANGUAGE MODE) DESC',
                    [$termo]
                )
                ->limit(self::POR_PAGINA)
                ->get(['slug', 'type', 'module', 'title', 'git_path', 'content_md'])
                ->map(fn (McpMemoryDocument $d) => [
                    'slug' => $d->slug,
                    'type' => $d->type,
                    'module' => $d->module,
                    'title' => $d->title,
                    'git_path' => $d->git_path,
                    'trecho' => $this->trecho($d->content_md, $termo),
                ])
                ->all();
        }

        return Inertia::render('Documentacao/Busca', [
            'termo' => $termo,
            'resultados' => $resultados,
            'indisponivel' => $indisponivel,
            'nav' => $this->navegacao($this->lenteAtiva($request)),
            'atual' => null,
            'escopo' => ['tipos' => self::TIPOS_DOC, 'prosa' => self::escopoEmProsa()],
        ]);
    }

    /**
     * Abre um documento do corpus com o mesmo visual da leitura guiada.
     *
     * Inertia desde a US-DOC-001 (onda 3). `doc` é MOLDADO, não o model: em Blade o model ficava
     * no servidor; em Inertia ele viraria JSON no cliente, levando `content_md`, `metadata`,
     * `scope_required` e `admin_only` junto (RUNBOOK-doc §Props · AR-DOC-051).
     */
    public function documento(Request $request, string $slug): InertiaResponse
    {
        if (! $this->corpusDisponivel()) {
            abort(503, 'Índice de documentação indisponível no momento.');
        }

        $doc = $this->consultaBase()->where('slug', $slug)->first();

        if (! $doc) {
            // 404 honesto: ou não existe, ou é de um tipo fora da documentação
            // (session/handoff), ou exige permissão que este usuário não tem.
            abort(404, 'Documento não encontrado na documentação.');
        }

        // A base dos links é a PASTA DO PRÓPRIO documento, não `memory/`: este acervo
        // tem doc em subpasta (`memory/reference/…`, `memory/requisitos/<Mod>/…`), e o
        // link relativo dele foi escrito a partir de onde ele mora.
        [$html, $sumario] = $this->comSumario(
            $this->paraHtml((string) $doc->content_md, $this->pastaDe($doc->git_path))
        );

        return Inertia::render('Documentacao/Doc', [
            'doc' => [
                'slug' => $doc->slug,
                'title' => $doc->title,
                'type' => $doc->type,
                'module' => $doc->module,
                'git_path' => $doc->git_path,
                'git_sha' => $doc->git_sha ? substr((string) $doc->git_sha, 0, 8) : null,
                // cast 'datetime' no model: sem format() sairia o timestamp inteiro
                'indexed_at' => $doc->indexed_at?->format('Y-m-d'),
                'pii_redactions_count' => (int) $doc->pii_redactions_count,
            ],
            'html' => $html,
            'sumario' => $sumario,
            'blob' => self::BLOB . $doc->git_path,
            'nav' => $this->navegacao($this->lenteAtiva($request)),
            'atual' => $slug,
            'escopo' => ['tipos' => self::TIPOS_DOC, 'prosa' => self::escopoEmProsa()],
        ]);
    }

    /**
     * Monta o rail a partir do FRONTMATTER dos documentos — nada escrito à mão.
     *
     * POR QUE DERIVADO EM RUNTIME, e não um JSON gerado e commitado: um manifesto no
     * repositório seria mais uma cópia da estrutura, e cópia drifa (ADR 0256). É a mesma
     * razão de o sumário da página ser recalculado a cada acesso. Documento novo com
     * `nav_group` aparece sozinho; documento que perde o campo some junto.
     *
     * OPT-IN de propósito: sem `nav_group` o doc não entra. Os ~130 arquivos de referência
     * legados não viram menu porque alguém criou um rail — viram quando alguém decidir.
     *
     * O ORDINAL não sai de `nav_order`. Ele numera a ordem VISÍVEL na lente ativa; se
     * viesse do campo, filtrar a lente deixaria buracos (1, 3, 7) e o leitor pensaria
     * que sumiu conteúdo. `nav_order` só ordena.
     *
     * @return array{grupos: list<array{id:string, titulo:string, itens:list<array<string,mixed>>}>, linear: list<array<string,mixed>>, lente: ?string, lentes: array<string,string>}
     */
    private function navegacao(?string $lente): array
    {
        $docs = [];

        foreach (File::glob(base_path(self::PASTA_NAV . '/*.md')) as $arquivo) {
            $meta = $this->frontmatter(File::get($arquivo));

            $grupo = $meta['nav_group'] ?? null;
            if (! is_string($grupo) || ! isset(self::GRUPOS_NAV[$grupo])) {
                continue;
            }

            // `lente` ausente = aparece em todas. Domínio é UMA página vista por dois
            // públicos — nunca duas cópias.
            $lentes = $meta['lente'] ?? [];
            if ($lente !== null && $lentes !== [] && ! in_array($lente, $lentes, true)) {
                continue;
            }

            $titulo = $meta['name'] ?? basename($arquivo, '.md');

            $docs[] = [
                'id' => $meta['id'] ?? basename($arquivo, '.md'),
                'grupo' => $grupo,
                'ordem' => (int) ($meta['nav_order'] ?? 999),
                'titulo' => $titulo,
                // No rail o item já está sob o cabeçalho do grupo, então "Domínio — Venda"
                // vira "Venda": repetir o grupo em cada linha rouba a largura do rótulo.
                // A página em si continua com o título inteiro.
                'rotulo' => trim(Str::after($titulo, '—')) ?: $titulo,
                'descricao' => $meta['description'] ?? null,
            ];
        }

        // Ordena por (grupo na ordem do rail, nav_order, título) — determinístico.
        $posicaoGrupo = array_flip(array_keys(self::GRUPOS_NAV));
        usort($docs, fn ($a, $b) => [$posicaoGrupo[$a['grupo']], $a['ordem'], $a['titulo']]
            <=> [$posicaoGrupo[$b['grupo']], $b['ordem'], $b['titulo']]);

        $grupos = [];
        $linear = [];
        $n = 0;

        foreach (self::GRUPOS_NAV as $id => $titulo) {
            $itens = array_values(array_filter($docs, fn ($d) => $d['grupo'] === $id));
            if ($itens === []) {
                continue;   // grupo vazio não vira cabeçalho órfão
            }

            foreach ($itens as $i => $item) {
                $itens[$i]['ordinal'] = ++$n;   // ordinal = ordem VISÍVEL, não nav_order
                $linear[] = $itens[$i];
            }

            $grupos[] = ['id' => $id, 'titulo' => $titulo, 'itens' => $itens];
        }

        return ['grupos' => $grupos, 'linear' => $linear, 'lente' => $lente, 'lentes' => self::LENTES];
    }

    /**
     * Lente ativa: query string manda, cookie lembra, ausência = tudo.
     *
     * Valor fora do enum vira null em vez de lista vazia — filtro que ninguém pediu e que
     * esconde a página inteira é pior do que ignorar o parâmetro.
     */
    private function lenteAtiva(Request $request): ?string
    {
        // A escolha só se torna preferência quando é EXPLÍCITA (veio na URL). Ler o
        // cookie e regravá-lo a cada request renovaria sozinho uma escolha que o
        // usuário talvez tenha feito uma vez, meses atrás.
        if ($request->query->has('lente')) {
            $escolha = $request->query('lente');
            $valida = is_string($escolha) && isset(self::LENTES[$escolha]) ? $escolha : null;

            // 1 ano; `null` apaga (o link "Tudo" desfaz a preferência de verdade).
            Cookie::queue($valida === null
                ? Cookie::forget('doc_lente')
                : cookie('doc_lente', $valida, 60 * 24 * 365));

            return $valida;
        }

        $lembrado = $request->cookie('doc_lente');

        return is_string($lembrado) && isset(self::LENTES[$lembrado]) ? $lembrado : null;
    }

    /**
     * Frontmatter YAML — só o suficiente para a navegação (escalar e lista inline).
     *
     * Escrito à mão de propósito: o projeto não tem parser YAML no runtime da web, e a
     * alternativa seria uma dependência nova para ler 4 campos. Se um dia o frontmatter
     * usar YAML de verdade (aninhado, multilinha), isto vira insuficiente — e o caso de
     * contrato quebra, que é o sinal certo para trocar por parser real.
     *
     * @return array<string, mixed>
     */
    private function frontmatter(string $markdown): array
    {
        if (! preg_match('/\A---\R(.*?)\R---\R/s', $markdown, $bloco)) {
            return [];
        }

        $meta = [];

        foreach (preg_split('/\R/', $bloco[1]) as $linha) {
            if (! preg_match('/^([a-z_][a-z0-9_]*):\s*(.*)$/i', $linha, $m)) {
                continue;   // indentado, comentário ou vazio — fora do escopo
            }

            $valor = trim($m[2]);

            if (str_starts_with($valor, '[') && str_ends_with($valor, ']')) {
                $itens = array_filter(array_map(
                    fn ($v) => trim($v, " \t\"'"),
                    explode(',', trim($valor, '[]'))
                ), fn ($v) => $v !== '');
                $meta[$m[1]] = array_values($itens);
                continue;
            }

            $meta[$m[1]] = trim($valor, "\"'");
        }

        return $meta;
    }

    /**
     * Base de TODA consulta ao corpus — o filtro de acesso mora aqui, num lugar só.
     *
     * `admin_only` e `scope_required` são colunas do próprio schema (o corpus já
     * nasceu com modelo de acesso). Conservador de propósito: documento com
     * `scope_required` fica fora até alguém mapear a permissão Spatie correspondente
     * — melhor não listar do que listar o que o usuário não deveria ver.
     */
    private function consultaBase()
    {
        return McpMemoryDocument::query()
            ->whereIn('type', self::TIPOS_DOC)
            ->where('admin_only', false)
            ->whereNull('scope_required');
    }

    /**
     * `git_path → slug` dos arquivos que a rota de documento abre — mesma `consultaBase()`, então o
     * link interno só existe se `/documentacao/{slug}` mostra o documento. Sem corpus, mapa vazio.
     *
     * @param  list<string>  $paths
     * @return array<string, string>
     */
    private function slugsNoAcervo(array $paths): array
    {
        if (! $this->corpusDisponivel()) {
            return [];
        }

        try {
            return $this->consultaBase()->whereIn('git_path', $paths)->pluck('slug', 'git_path')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** O corpus vive numa tabela sincronizada por webhook; pode não existir no ambiente. */
    private function corpusDisponivel(): bool
    {
        try {
            return Schema::hasTable('mcp_memory_documents');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Trecho ao redor da primeira ocorrência — dá contexto sem abrir o documento. */
    private function trecho(?string $conteudo, string $termo): string
    {
        $texto = trim(preg_replace('/\s+/', ' ', (string) $this->semFrontmatter((string) $conteudo)));
        if ($texto === '') {
            return '';
        }

        $pos = stripos($texto, $termo);
        $inicio = $pos === false ? 0 : max(0, $pos - 90);

        return ($inicio > 0 ? '…' : '') . Str::limit(substr($texto, $inicio), 230);
    }

    /**
     * Converte o markdown, já sem frontmatter e com links relativos utilizáveis na web.
     *
     * O markdown foi escrito para ser lido na árvore do git, então os links são relativos
     * a `memory/`. Na web isso não resolve sozinho — cada um vira link pro blob do GitHub.
     *
     * DOIS DEFEITOS CORRIGIDOS AQUI (medidos no guia em 2026-08-03, 9 de 56 links):
     *   1. `../` era APAGADO da string em vez de subir um nível, então `../README.md`
     *      virava `memory/README.md` — caminho que não existe (o README é da raiz).
     *   2. só `.md` era reescrito, então `../Modules/Jana/` saía como href relativo cru
     *      e dava 404 na própria página.
     * Agora o caminho é normalizado segmento a segmento, e qualquer alvo relativo entra —
     * o que também é o que faz *apontar pro código* funcionar de dentro do texto.
     *
     * TERCEIRO DEFEITO (medido 2026-08-03): a base era a constante `memory/` para TODO
     * documento. Vale pro guia, que mora ali — mas `/documentacao/{slug}` serve o acervo
     * inteiro, e doc em subpasta tem link escrito a partir da pasta DELE. Medição em
     * `memory/reference/` (130 docs, 71 com link relativo): **482 links** resolviam pra
     * caminho inexistente — `../decisions/0275-….md` virava `decisions/0275-….md`, que
     * não existe, em vez de `memory/decisions/0275-….md`. Passou invisível porque o caso
     * de contrato varre só o guia. Agora a base vem do `git_path` do próprio documento.
     */
    private function paraHtml(string $markdown, ?string $base = null): string
    {
        $base ??= self::BASE_LINKS;

        $html = Str::markdown($this->semFrontmatter($markdown), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return preg_replace_callback(
            '/href="(?!https?:|#|mailto:|data:|\/)([^"#]+)(#[^"]*)?"/i',
            fn ($m) => 'href="' . self::BLOB . $this->resolveRelativo($base, $m[1])
                . ($m[2] ?? '') . '" rel="noopener" target="_blank"',
            $html
        );
    }

    /**
     * Pasta de um documento do acervo, para resolver os links relativos dele.
     *
     * `git_path` é relativo à raiz do repo, com `/` (ver ReindexarDocumentoJob). Documento
     * na raiz devolve string vazia — que `resolveRelativo` trata como a própria raiz.
     * Sem `git_path` (registro antigo), cai na base do guia em vez de arriscar caminho pior.
     */
    private function pastaDe(?string $gitPath): string
    {
        if (! $gitPath) {
            return self::BASE_LINKS;
        }

        $pasta = str_contains($gitPath, '/') ? dirname($gitPath) : '';

        return $pasta === '.' ? '' : $pasta;
    }

    /**
     * Resolve um caminho relativo contra a pasta base, tratando `..` como subir um nível.
     *
     * Feito à mão de propósito: `realpath()` resolveria contra o disco do servidor e
     * devolveria caminho absoluto de máquina; aqui o alvo é uma URL do GitHub, então a
     * normalização é puramente textual — e não pode escapar acima da raiz do repo.
     */
    private function resolveRelativo(string $base, string $href): string
    {
        $partes = [];

        foreach (explode('/', $base . '/' . trim($href)) as $segmento) {
            if ($segmento === '' || $segmento === '.') {
                continue;
            }
            if ($segmento === '..') {
                array_pop($partes);   // pop em array vazio é no-op: não sobe acima da raiz
                continue;
            }
            $partes[] = $segmento;
        }

        return implode('/', $partes) . (str_ends_with(trim($href), '/') ? '/' : '');
    }

    /**
     * Injeta `id` nos títulos e devolve o sumário — DERIVADO do HTML, nunca escrito à mão.
     *
     * POR QUE ASSIM: uma lista de links escrita no markdown seria uma CÓPIA da estrutura
     * do documento e drifaria dele no primeiro título novo — ninguém lembra de sincronizar
     * um sumário (ADR 0256). Aqui o trilho é recalculado a cada acesso: título que nasce
     * aparece; título que some, some junto.
     *
     * ÂNCORA ESTÁVEL: quando o título começa por `A3.`/`B6.`, o id é `a3`/`b6` — esses
     * códigos são referenciados de fora do documento (o próprio guia manda "ver B6.1"),
     * então o link precisa sobreviver a reescrita do resto do título. Sem código, cai no
     * slug do texto.
     *
     * @return array{0: string, 1: list<array{id:string, nivel:int, codigo:?string, rotulo:string}>}
     */
    private function comSumario(string $html): array
    {
        $sumario = [];
        $usados = [];

        $html = preg_replace_callback(
            // h4 entra porque 14 seções deste guia são h4 — incluindo TODO o B8 ("quem
            // pode alterar o quê"), que foi pedido explícito do [W]. Casar só h2|h3
            // deixava-as inalcançáveis pelo trilho: existiam na página e não na navegação.
            '/<h([234])>(.*?)<\/h\1>/su',
            function (array $m) use (&$sumario, &$usados): string {
                $nivel = (int) $m[1];

                // strip_tags porque o título pode conter link e <code>; decode porque o
                // conversor escapa `—`, aspas e afins.
                $texto = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if ($texto === '') {
                    return $m[0];
                }

                // Captura o código INTEIRO, sub-nível incluso: "B8.1" precisa virar `b8-1`,
                // não `b6`-com-sufixo-de-desempate. A regex antiga (`^([AB]\d{1,2})\.`)
                // parava no primeiro ponto, então "B6.1 — …" devolvia "B6" e colidia com a
                // própria B6 — a âncora do sub-tópico saía como `b6-2`, instável (muda
                // sozinha quando um irmão nasce acima) e ilegível.
                $codigo = preg_match('/^([AB]\d{1,2}(?:\.\d{1,2})?)[.\s]/u', $texto, $c) ? $c[1] : null;

                // Ponto vira hífen: `b8.1` é id válido em HTML mas quebra seletor CSS e
                // âncora copiada. As âncoras de h2/h3 já existentes não mudam (`B7.` → `b7`).
                $id = $codigo !== null ? str_replace('.', '-', Str::lower($codigo)) : Str::slug($texto);
                if ($id === '') {
                    $id = 'secao';
                }

                // Título repetido não pode roubar a âncora do primeiro.
                $usados[$id] = ($usados[$id] ?? 0) + 1;
                if ($usados[$id] > 1) {
                    $id .= '-' . $usados[$id];
                }

                // O rótulo do trilho corta o aparte entre parênteses — neste documento ele
                // é sempre explicação, não identidade ("A4. Onde roda (Tier 0 …)" → "Onde
                // roda"). O título da página continua inteiro; só o trilho encurta.
                $rotulo = trim(preg_replace('/\s*\(.*$/us', '', $texto));
                if ($codigo !== null) {
                    // Str::after($rotulo, "$codigo.") não servia pro sub-nível: o texto é
                    // "B6.1 — Como pedir…" (traço, não ponto), o needle "B6.1." não casava
                    // e o rótulo saía com o código repetido dentro. Aqui o separador é
                    // opcional e cobre ponto, traço e travessão.
                    $rotulo = trim(preg_replace(
                        '/^' . preg_quote($codigo, '/') . '\s*[.\x{2013}\x{2014}-]?\s*/u',
                        '',
                        $rotulo,
                    ));
                }
                if ($rotulo === '') {
                    $rotulo = $texto;
                }

                $sumario[] = [
                    'id' => $id,
                    'nivel' => $nivel,
                    'codigo' => $codigo,
                    'rotulo' => $rotulo,
                ];

                return '<h' . $nivel . ' id="' . $id . '">' . $m[2] . '</h' . $nivel . '>';
            },
            $html
        );

        return [$html, $sumario];
    }

    /** Remove o bloco YAML do topo — ele é metadado, não conteúdo de leitura. */
    private function semFrontmatter(string $markdown): string
    {
        return (string) preg_replace('/\A---\R.*?\R---\R/s', '', $markdown);
    }

    /** Lê `last_updated` do frontmatter. Retorna null se ausente — nunca inventa data. */
    private function dataDoFrontmatter(string $markdown): ?string
    {
        return preg_match('/^last_updated:\s*"?([0-9]{4}-[0-9]{2}-[0-9]{2})"?/m', $markdown, $m)
            ? $m[1]
            : null;
    }
}
