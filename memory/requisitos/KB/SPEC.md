---
id: requisitos-kb-spec
module: KB
status: ativo
version: "1.1"
last_updated: "2026-12-28"
owner: wagner
---

# KB — SPEC canônico (Knowledge Base unificada)

> Especificação técnica do **Módulo IA Central** `Modules/KB/`.
> Owner: [W] Wagner · Estado por US abaixo (cada uma diz o que existe e o que falta). A tela `/kb` serve `kb/Index.v2` desde 2026-12-17 ([#12693](https://github.com/wagnerra23/oimpresso.com/pull/12693)).
>
> Decisão arquitetural mãe: **[ADR 0150](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md)** (ACEITA 2026-05-16).
> Schema técnico: **[SCHEMA-DB-V1.md](SCHEMA-DB-V1.md)**.
> Estado consolidado 1-pager: **[BRIEFING.md](BRIEFING.md)**.
> Benchmark de mercado: **[CAPTERRA-FICHA.md](CAPTERRA-FICHA.md)** (Bench v5 ~9,55-9,70/10).
> **Design/fluxos/casos de uso: [SDD-tela-kb-unificado-v1.0.md](SDD-tela-kb-unificado-v1.0.md)** (§5.3 fluxos `F1..F9` · §6 `CU-KB-01..15`, com CU-KB-04..07 aposentados).

> ⚠️ **Cobertura destas US ≠ cobertura do módulo (medido 2026-07-28).** A tela `/kb` (`kb/Index`,
> o browser do acervo canon sobre `mcp_memory_documents`) **não é coberta por nenhuma US-KB-***: ela
> descende de `MEM-KB-1` / [ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md),
> anterior a esta numeração (ver o cabeçalho `@memcofre` de `resources/js/Pages/kb/Index.tsx`).
> Seu contrato executável era o `Index.casos.md` (`UC-KB-01..06`) e o SDD §6.1. Em 2026-12-17 [W] decidiu
> *"Fica a v2"* (D2 no [charter da v2](../../../resources/js/Pages/kb/Index.v2.charter.md)): a tela antiga saiu e
> `/kb` passou a servir a `Index.v2`, cujo contrato é o [`Index.v2.casos.md`](../../../resources/js/Pages/kb/Index.v2.casos.md).

## 1. Missão

Cérebro consultável da empresa sobre TODO conhecimento (ADRs, sessions, charters, runbooks, briefings, artigos operacionais de gráfica, dados ERP). Multi-tenant Tier 0, IA RAG nativo, visualização-grafo navegável.

## 2. User Stories canônicas

### US-KB-001 — Bridge canon dos ADRs (ONDA 1, ✅ LIVE)

**Implementado em:** `Modules/KB/Jobs/KbBridgeFromMcpJob.php` · `Modules/KB/Services/KbBridgeStateService.php` · `Modules/KB/Services/KbEdgeAutoDeriver.php` · `Modules/KB/Entities/KbNode.php` · `Modules/KB/Entities/KbEdge.php` · `Modules/KB/Entities/KbBridgeState.php` · `Modules/KB/Observers/KbNodeObserver.php` · `Modules/KB/Tests/Feature/Http/KbNodeControllerTest.php` · `Modules/KB/Tests/Unit/KbBridgeFromMcpJobTest.php` · verificado@98cae0a (2026-06-18)
**Como** Wagner governance,
**quero** ver os ADRs do projeto como nós navegáveis no grafo KB,
**para** poder consultar dependências (supersedes/related/charter-of) sem grep cego em filesystem.

**Testado em:** `Modules/KB/Tests/Feature/CrossTenantIsolationTest.php`

**Critérios de aceite:**
- `KbBridgeFromMcpJob` cria `kb_nodes` (type=adr, is_editable=false, source_doc_id=mcp_memory_documents.id)
- Frontmatter `supersedes:` vira aresta `kb_edges` tipo `supersedes` (auto-derivada)
- Cross-link `#kb-NNN` em body vira aresta `cross-link`
- Idempotente: re-run não duplica nós nem arestas (UNIQUE business_id+source_doc_id)
- Multi-tenant Tier 0: cada business vê seus próprios ADRs (business_id global scope)

### US-KB-002 — Artigo editável (backend pronto · edição na tela `_pendente_`)

**Implementado em:** `Modules/KB/Entities/KbNode.php` · `Modules/KB/Entities/KbNodeVersion.php` · `Modules/KB/Services/KbArticleService.php` · `Modules/KB/Http/Controllers/KbNodeController.php` · `Modules/KB/Observers/KbNodeObserver.php` · `resources/js/Pages/kb/_components/BlockRenderer.tsx` · `Modules/KB/Tests/Feature/Http/KbNodeControllerTest.php` · `Modules/KB/Tests/Unit/KbArticleServiceUnitTest.php` · `Modules/KB/Tests/Feature/LgpdComplianceTest.php` · verificado@98cae0a (2026-06-18)
**Como** Larissa operadora gráfica,
**quero** criar artigo "Como trocar tinta Roland VS-540" com blocks (h1/p/img/code),
**para** consolidar SOP do balcão sem depender de Wagner editar manualmente git.

**Testado em:** `Modules/KB/Tests/Unit/KbArticleServiceUnitTest.php`

**Critérios de aceite:**
- `kb_nodes.type=article` + `is_editable=true` + `body_blocks=array`
- Block editor na tela com tipos: paragraph, heading, image, code, callout — **`_pendente_`**. A v1 deste critério citava um `Composer.tsx` que nunca existiu no repo; na `kb/Index.v2` o botão "Novo SOP" é `TODO[CL]`. O que existe é o CRUD de backend (`KbNodeController` + `KbArticleService`) e a leitura dos blocos (`BlockRenderer.tsx`).
- Versionamento via `kb_node_versions` (snapshot append-only por save)
- Author tracking (`author_user_id`) + LogsActivity (LGPD Art. 37)
- Soft-delete pra reversibilidade

### US-KB-003 — Pergunta IA RAG sobre grafo (ONDA 4, ✅ LIVE)

**Implementado em:** `Modules/KB/Services/KbRagService.php` · `Modules/Jana/Services/Kb/KbAnswerService.php` · `Modules/KB/Services/Dtos/RagResult.php` · `Modules/KB/Http/Controllers/KbAiController.php` · `Modules/KB/Tests/Feature/KbRagServiceMultiTenantTest.php` · `Modules/KB/Tests/Feature/KbAiDocumentoRestritoTest.php` · `Modules/KB/Tests/Feature/KbRagasEvalTest.php` · verificado@98cae0a (2026-06-18)
**Como** Wagner ou Larissa,
**quero** perguntar "qual ADR rege multi-tenant aqui?" e receber resposta com citações,
**para** descobrir conhecimento sem precisar memorizar slugs de ADR.

**Testado em:** `Modules/KB/Tests/Feature/KbRagServiceMultiTenantTest.php`

**Critérios de aceite:**
- `KbRagService` roteia via `Modules/Jana/Ai/` (laravel/ai SDK + MeilisearchDriver hybrid embedder)
- Retorna `RagResult` DTO com a resposta e as citações (nó + trecho)
- Uma busca só, a da Jana (`KbAnswerService::retrieve`, decisão [W] 2026-12-29): as fontes saem na ordem dela, trocadas pelos nós que o usuário pode ler na empresa
- Limite conhecido: artigo escrito na própria empresa não está nesse índice, então a pergunta à IA não o encontra
- Cache com chave que inclui o hash do corpus (contrato no §4)
- Multi-tenant: pergunta de uma empresa nunca recupera nós de outra (teste no tenant fictício 98, [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md))

### US-KB-004 — Trilha de aprendizado Larissa (na tela desde #13263)

> **Estado real (2026-12-28).** Desde o #13263 o `KbController::indexV2` envia `paths` adiado
> (`Inertia::defer`, só trilhas publicadas da empresa) e a tela usa esse dado; o `MOCK_PATHS` só
> vale quando a tela abre fora do controller. Prova: UC-KBV2-15 no `KbIndexV2ContractTest`
> (trilha da empresa 98 chega, nada da 99).

**Implementado em:** `Modules/KB/Entities/KbPath.php` · `Modules/KB/Entities/KbPathStep.php` · `Modules/KB/Http/Controllers/KbPathController.php` · `resources/js/Pages/kb/_components/PathsDialog.tsx` · `Modules/KB/Tests/Feature/Http/KbPathControllerTest.php` · `Modules/KB/Database/Factories/KbPathFactory.php` · `Modules/KB/Database/Factories/KbPathStepFactory.php` · verificado@98cae0a (2026-06-18)
**Como** Larissa,
**quero** trilha "Como abrir OS no balcão" com 7 passos em ordem,
**para** treinar Mateus novo funcionário sem retrabalho de explicar oralmente.

**Testado em:** `Modules/KB/Tests/Feature/Http/KbPathControllerTest.php` · `Modules/KB/Tests/Feature/KbIndexV2ContractTest.php`

**Critérios de aceite:**
- `kb_paths` + `kb_path_steps` (UNIQUE position) ordenam nós
- Persona-target (audience: larissa|wagner|mateus|eliana)
- Progresso por dispositivo via localStorage `oimpresso.kb.paths`
- Visualização tri-pane Cockpit V2 (Cowork [CC])

### US-KB-005 — Troubleshooter Q→Sim/Não→Fix (na tela desde #13263 · checagem de ciclo `_pendente_`)

> **Estado real (2026-12-28).** Desde o #13263 o `indexV2` envia `decision_trees` adiado (só
> árvores publicadas da empresa) e `_lib/arvoreDeDecisao.ts` converte para o diálogo; ligação para
> passo inexistente vira fim de caminho. Rotas do backend: `kb.dt.*`. Prova: UC-KBV2-15 no
> `KbIndexV2ContractTest`. Checagem de árvore cíclica: **não existe** no controller (`_pendente_`).

**Implementado em:** `Modules/KB/Entities/KbDecisionTree.php` · `Modules/KB/Entities/KbDecisionTreeStep.php` · `Modules/KB/Http/Controllers/KbDecisionTreeController.php` · `Modules/KB/Observers/KbDecisionTreeStepObserver.php` · `resources/js/Pages/kb/_components/TroubleshooterDialog.tsx` · `Modules/KB/Tests/Feature/Http/KbDecisionTreeControllerTest.php` · `Modules/KB/Tests/Unit/KbDecisionTreeStepTest.php` · `Modules/KB/Database/Factories/KbDecisionTreeFactory.php` · `Modules/KB/Database/Factories/KbDecisionTreeStepFactory.php` · verificado@98cae0a (2026-06-18)
**Como** Mateus operando Roland VS-540,
**quero** decision-tree "Roland não imprime?" com bifurcações até Fix,
**para** resolver problema sem ligar pra Wagner.

**Testado em:** `Modules/KB/Tests/Feature/Http/KbDecisionTreeControllerTest.php` · `Modules/KB/Tests/Feature/KbIndexV2ContractTest.php`

**Critérios de aceite:**
- `kb_decision_trees` + `kb_decision_tree_steps` (yes_next/yes_fix + no_next/no_fix)
- Invariante: cada step tem EXATAMENTE UM de (next_step OR fix) por branch (Observer)
- Fix pode linkar artigo kb_node via `yes_fix_node_id` → edge `fix-of-decision`

### US-KB-006 — Visualização-grafo (ONDA 5) — 🔴 **FACHADA: front sem backend**

**Implementado em:** `resources/js/Pages/kb/Graph.tsx` · `resources/js/Pages/kb/_components/GraphCanvas.tsx` · `resources/js/Pages/kb/_components/GraphFilters.tsx` · `resources/js/Pages/kb/_components/GraphLegend.tsx` · `resources/js/Pages/kb/_components/GraphNodeDetail.tsx` · `Modules/KB/Entities/KbEdge.php` · verificado@98cae0a (2026-06-18) — **backend `_pendente_`**

> ⚠️ **Errata de âncora (2026-07-28, `sdd-from-source`).** A v1 desta linha citava
> `Modules/KB/Http/Controllers/Admin/GraphController.php` como implementação. **Ele não serve esta
> tela.** Varredura contada (`git grep -n "GraphController" -- '*.php'`, sem corte): 4 linhas, e a
> **única** rota que o instancia é `ads.admin.graph.index` (`/ads/admin/graph`), montando o grafo
> Memory↔Skills↔Policy↔Tools. _Correção 2026-12-22:_ a v1 desta errata dizia que a rota estava em
> `Modules/ADS/Routes/web.php`; o `Modules/ADS` foi removido ([ADR 0363](../../decisions/0363-governance-incorpora-ads-nucleo-sem-receptor.md))
> e a rota hoje vive em `Modules/Forja/Http/routes.php` (procure `ads.admin.graph.index`). Essa tela
> é a US-KB-013. A rota `/kb/graph`
> (`Modules/KB/Http/routes.php`) é uma **closure `Inertia::render('kb/Graph')` sem props**, e
> `/kb/graph/data` devolve `{nodes:[],edges:[],kpis:null}` **hardcoded** → `Graph.tsx` cai em
> `_lib/mockGraphData.ts` com badge "modo mock". O `anchor-lint` já acusava por outro caminho
> (*"US-KB-006 wired porém NÃO-SERVIDO — 0 hits na janela do ledger"*). O arquivo existia, então a
> âncora passava no gate — **path existente não é implementação da US**. Construir o
> `KbGraphController` real é decisão de produto de [W]. Ver [SDD §9 D-3](SDD-tela-kb-unificado-v1.0.md).
>
> Nota de doc: o critério abaixo diz **Cytoscape**; o código escolheu **Reactflow 11** (justificativa
> registrada no cabeçalho de `Graph.tsx`). Divergência não reconciliada — decisão de [W].

**Como** Wagner,
**quero** ver os ADRs num grafo navegável com edges supersedes/related,
**para** entender dependências arquiteturais visualmente.

**Critérios de aceite:**
- `Pages/kb/Graph.tsx` renderiza JSON do `KbGraphController` via Cytoscape
- Filtros por type (adr/session/charter), por business, por categoria
- Performance: paginação server-side se >500 nós
- Densidade Larissa 1280px (sem rounded-xl, sem padding wasted)

### US-KB-007 — Imprimir SOP balcão físico (ONDA 5) — ⬜ **não começou**

**Implementado em:** _pendente_

> Varredura contada 2026-07-28 (`git grep -n "KBPrintSOP\|PrintSop\|print-sop" -- '*.tsx' '*.php'`):
> **2 ocorrências, ambas comentário** — a rota `print-sop` está comentada em
> `Modules/KB/Http/routes.php` e o componente é `TODO[CL]` no `Index.v2.tsx`. Nenhum código.

**Como** Larissa,
**quero** imprimir artigo "Setup tinta Roland" no layout oficial Oimpresso,
**para** colar ao lado da impressora física como referência rápida.

**Critérios de aceite:**
- `KBPrintSOP` component CSS print media query
- Header com logo + business name + última edição + autor
- Footer com URL canon `oimpresso.com/kb/{slug}` (QR Code)

## 3. Inviolabilidades Tier 0 (sem ADR mãe nova é proibido)

- **Multi-tenant ADR 0093**: `business_id` global scope (`BusinessScope` via `BelongsToBusinessTrait`) em TODAS as tabelas `kb_*`. Pest cross-tenant obrigatório em todo Service que toca DB, no tenant fictício 98 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).
- **Canon append-only ADR 0061**: `kb_nodes` bridge canônico (`is_editable=false`) NUNCA tem `body_blocks` local — conteúdo vem do JOIN com `mcp_memory_documents.content_md`. Invariante enforced via `KbNodeObserver`.
- **Stack IA ADR 0035**: KbRagService usa `laravel/ai` SDK + `MeilisearchDriver` hybrid embedder. NUNCA criar provider/wrapper novo (Vizra rejeitada ADR 0048).
- **Runtime ADR 0058+0062**: Ollama embedder roda APENAS em CT 100 (FrankenPHP). NUNCA chamar Ollama do Hostinger.
- **MWART ADR 0104**: F3 Cowork→Inertia/React em `Pages/kb/*.tsx` segue 5 fases obrigatórias.
- **Gate visual ADR 0114**: screenshot Wagner aprova antes de F4 merge.
- **Inertia::defer**: props caras (paginate, eager-load, RAG calls) DEFAULT `Inertia::defer(...)` (RUNBOOK-inertia-defer-pattern). _Estado 2026-12-28:_ o `indexV2` adia `paths` e `decision_trees` (#13263); os nós ainda vão de forma eager (US-KB-008).

## 4. Contratos técnicos (interfaces que NÃO mudam sem ADR)

### `KbRagService::ask(string $query, int $businessId, ?int $userId = null, array $opts = []): RagResult`
- `$opts`: `idempotency_key?`, `top_n?`, `bypass_cache?`
- Valida `businessId` (`assertBusinessId`) antes de qualquer leitura
- Cache: `kb:ai:ask:{sha1(query|corpusHash)}:biz:{biz}` — ou `kb:ai:ask:idem:{sha1(idempotency_key)}:biz:{biz}` quando há chave de idempotência. O hash do corpus na chave invalida a resposta quando o acervo muda
- Span OTel `kb.rag.ask` (sem o texto da pergunta: só um hash curto)

### `KbBridgeFromMcpJob::handle(int $businessId, ?int $sinceTimestamp = null): void`
- Idempotente; incremental se `sinceTimestamp` passado
- Atualiza `kb_bridge_state` (last_bridge_at, docs_processed_last_run)
- Multi-tenant: cada job dispatched per-business (NUNCA cross-tenant)

### `KbEdgeAutoDeriverJob::__construct(int $businessId)` + `handle(KbEdgeAutoDeriver $deriver): void`
- Percorre os `kb_nodes` da empresa (em blocos) e deriva as arestas de cada nó a partir do documento de origem
- Para nós editáveis (artigos, sem documento de origem) só deriva as relações por tag
- UNIQUE (biz, from, to, edge_type) impede duplicação

## 5. Estados / fluxos

- `kb_nodes.status`: `draft|published|archived` (boolean-like — NÃO state machine FSM, ADR 0143 N/A explícito em module.json)
- `kb_paths.status`: idem
- `kb_decision_trees.status`: idem

KB é módulo read-mostly. Sem ciclo transacional. `fsm_n_a=true` em module.json.

## 6. Testes obrigatórios (Pest)

A lista de testes não é mantida aqui (ela envelhecia: a v1 listava 7 arquivos de um diretório que
hoje tem dezenas). Fontes vivas:

- **O que roda no CI:** a allowlist da lane `PHP / Pest (KB · MySQL)` em `.github/workflows/kb-pest.yml` (lane **required**).
- **Quem prova cada US:** a linha `**Testado em:**` de cada US + `node scripts/governance/anchor-lint.mjs --json`.
- **Quem prova cada caso de tela:** `npm run casos:report`.

Testes de isolamento entre empresas são obrigatórios para toda Entity e todo Service que lê o banco.

## 7. Performance / Observabilidade

- OTel spans `kb.*` via `App\Util\OtelHelper` (RAG, reranker, bridge, listagem, classificador, comandos `kb:*`). Lista viva: `git grep -n "OtelHelper::span" -- Modules/KB`
- `Inertia::defer`: só `paths` e `decision_trees` do `indexV2`; os nós seguem eager (ver §3 e US-KB-008)
- Cache hybrid embedder Meilisearch reduz custo IA RAG

## 8. LGPD

- `KbComment.author_user_id` + corpo livre → potencial PII (3y retention, anonymize strategy)
- `KbFavorite.user_id` → preferência pessoal (5y retention)
- `kb_node_versions.author_user_id` → autor revisão (anonymize, conteúdo preservado)
- Activity log (Spatie) habilitado em `KbNode` + `KbComment` (LogsActivity trait)
- `PiiRedactor` referenciado em retention policy

Retenção: há três configurações (`config/retention.KB.php`, `Modules/KB/Config/retention.php` e o bloco `retention` de `Modules/KB/Config/config.php`) com valores diferentes, e **nenhuma é executada** — não existe comando de purge no KB, e não se cria um (num ERP não se apaga PII por varredura, `memory/proibicoes.md` §5 2026-07-27). Os números são intenção declarada; o retrato completo fica no SCHEMA-DB-V1.

## 9. Roadmap (ondas)

Ver [BRIEFING.md §"Plano em 6 ondas"](BRIEFING.md).

## 10. Referências canônicas

- [ADR 0150](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md) — KB unificado grafo (mãe)
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0
- [ADR 0061](../../decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md) — Canon append-only
- [ADR 0035](../../decisions/0035-stack-ai-canonica-wagner-2026-04-26.md) — Stack IA
- [ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md) — MCP server
- [SCHEMA-DB-V1.md](SCHEMA-DB-V1.md) — Contrato técnico de tabelas
- [BRIEFING.md](BRIEFING.md) — Estado consolidado 1-pager
- [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) — Benchmark mercado
- [IA-MATURITY-FICHA.md](IA-MATURITY-FICHA.md) — Maturity IA


### US-KB-008 — A `/kb` alcança todos os documentos da empresa — ✅

**Implementado em:** `Modules/KB/Http/Controllers/KbController.php` · `resources/js/Pages/kb/Index.v2.tsx` · `resources/js/Pages/kb/_components/NodeList.tsx` · `Modules/KB/Tests/Feature/KbIndexV2ContractTest.php` · `tests/js/kb-index-v2-honestidade.test.tsx`

**Como** pessoa que consulta o KB,
**quero** que a lista, a busca e as contagens cubram todos os documentos da minha empresa,
**para** não concluir que um documento não existe só porque ele é antigo.

O `indexV2` mandava só os 2.000 nós atualizados por último (achado de 2026-08-05). Em 2026-12-29 a empresa 1 tinha 2.782: 782 não apareciam na lista, no `⌘K` nem nas contagens, sem aviso.

**Decisão sobre o teto (2026-12-29, [W]: "Corrigir a lista"):** manter o filtro no cliente e mandar o acervo inteiro. A consulta leva 19 ms e o payload vai de 0,42 MB para 0,60 MB comprimido; o que pesava era desenhar todos os cartões, e a lista agora desenha em blocos de 100. Fica um teto de segurança de 10.000 (`LISTA_MAX`) com aviso na tela. Quando o aviso aparecer, é hora de levar o filtro para o servidor.

**Aceite:**
- [x] Com mais de 2.000 documentos, o mais antigo da empresa chega à tela, e nenhum de outra empresa (V9 do contrato).
- [x] Filtro e contagem cobrem a lista toda, mesmo o que ainda não foi desenhado (UC-KBV2-16).
- [x] Se o servidor tiver mais do que mandou, a tela diz quantos a lista cobre.

Não adicionar `->with([...])` só por causa do `perf-static-guard` (`paginate_sem_eager`): a tela não usa as relações do `KbNode`.


### US-KB-009 — Auto-documentação do código: nós e arestas a partir do PHP (ADR 0350) — ✅

**Implementado em:** `Modules/KB/Console/Commands/KbCodeScanCommand.php` · `Modules/KB/Console/Commands/KbCodeGraphCommand.php` · `Modules/KB/Tests/Feature/KbCodeScanTest.php` · `Modules/KB/Tests/Feature/KbCodeGraphTest.php` · verificado@5adfe4dbe8 (2026-12-22)
**Como** Wagner,
**quero** que a estrutura de arquivos PHP vire nós do KB (`kb:code-scan`) e que os `use` entre classes virem arestas de dependência (`kb:code-graph`),
**para** o KB saber qual documento fala de qual código sem eu mapear à mão.

**Testado em:** `Modules/KB/Tests/Feature/KbCodeScanTest.php` · `Modules/KB/Tests/Feature/KbCodeGraphTest.php`

**Critérios de aceite:**
- `kb:code-scan` gera nós `type=reference` lendo o código por AST (`nikic/php-parser`, [ADR 0350](../../decisions/0350-nikic-php-parser-require-direto-doc-gen.md))
- `kb:code-graph` materializa `kb_edges` "classe usa classe" a partir dos `use`
- Por empresa (`business_id` explícito), idempotente

### US-KB-010 — Drift doc↔código: artigo que cita arquivo apagado ou movido — ✅

**Implementado em:** `Modules/KB/Console/Commands/KbDriftDetectorCommand.php` · `Modules/KB/Database/Migrations/2026_07_23_100000_add_code_drift_state_to_kb_nodes.php` · `Modules/KB/Entities/KbNode.php` · `Modules/KB/Tests/Feature/KbDriftDetectorCommandTest.php` · `Modules/KB/Tests/Feature/KbDriftPersistenceTest.php` · `Modules/KB/Tests/Feature/KbDriftDetectorScheduleTest.php` · verificado@5adfe4dbe8 (2026-12-22)
**Como** Wagner,
**quero** ser avisado quando um artigo do KB cita um arquivo que foi apagado ou movido no git,
**para** não manter documentação apontando para código que não existe mais.

**Testado em:** `Modules/KB/Tests/Feature/KbDriftDetectorCommandTest.php` · `Modules/KB/Tests/Feature/KbDriftPersistenceTest.php`

**Critérios de aceite:**
- `kb:drift-detector` confere as referências de arquivo dos nós contra o git
- O veredito fica gravado em `kb_nodes.code_drift_state` (`checked_at` + refs)
- Agendado; o resultado entra na régua do `kb:health-check`

### US-KB-011 — Classificar nós sem categoria — ✅

**Implementado em:** `Modules/KB/Console/Commands/KbClassifyCommand.php` · `Modules/KB/Services/KbAutoClassifierService.php` · `Modules/KB/Tests/Feature/KbAutoClassifierTest.php` · verificado@5adfe4dbe8 (2026-12-22)
**Como** Wagner,
**quero** que os nós que chegam sem categoria sejam classificados pelas regras `auto_match` das subcategorias,
**para** a lista de categorias da tela não ficar com o acervo inteiro em "sem categoria".

**Testado em:** `Modules/KB/Tests/Feature/KbAutoClassifierTest.php`

**Critérios de aceite:**
- `kb:classify` roda em dry-run por padrão; grava só com a opção explícita
- Usa as regras `auto_match` de `kb_subcategories`; não inventa categoria
- Por empresa

### US-KB-012 — Série histórica da saúde do KB (`kb:health-check --snapshot`) — ✅

**Implementado em:** `Modules/KB/Console/Commands/KbHealthCommand.php` · `Modules/KB/Database/Migrations/2026_07_23_110000_create_kb_health_history_table.php` · `Modules/KB/Tests/Feature/KbHealthSnapshotTest.php` · `Modules/KB/Tests/Unit/KbHealthCommandTest.php` · verificado@5adfe4dbe8 (2026-12-22)
**Como** Wagner,
**quero** que o health-check do KB grave uma linha por empresa por dia,
**para** ver se o acervo, a ponte e a régua doc↔código melhoram ou pioram com o tempo.

**Testado em:** `Modules/KB/Tests/Unit/KbHealthCommandTest.php` · `Modules/KB/Tests/Feature/KbHealthSnapshotTest.php`

**Critérios de aceite:**
- `kb:health-check` mede corpus, ponte, latência, curadoria e drift sem julgar (ADR 0256)
- `--snapshot` grava em `kb_health_history`; re-rodar no mesmo dia atualiza a linha (UNIQUE empresa + dia)

### US-KB-013 — Grafo de governança em `/ads/admin/graph` — ✅ (tela `draft`)

**Implementado em:** `Modules/KB/Http/Controllers/Admin/GraphController.php` · `Modules/KB/Resources/js/Pages/ads/Admin/Graph.tsx` · `Modules/Forja/Http/routes.php` · `Modules/KB/Tests/Feature/KbAdsGraphContratoTest.php` · verificado@5adfe4dbe8 (2026-12-22)
**Como** Wagner,
**quero** ver num grafo como memória, skills, políticas e tools se ligam,
**para** entender a governança do sistema sem abrir dezenas de arquivos.

**Testado em:** `Modules/KB/Tests/Feature/KbAdsGraphContratoTest.php`

**Critérios de aceite:**
- Rota `ads.admin.graph.index` (`/ads/admin/graph`), registrada na Forja e servida pelo `Admin/GraphController` do KB
- Grafo montado de fontes reais (não é a tela `kb/Graph`, que segue fachada — US-KB-006)
- Charter e casos ao lado da Page (`Graph.charter.md` / `Graph.casos.md` em `Modules/KB/Resources/js/Pages/ads/Admin/`)

### US-KB-014 — Memória e fonte de meta da Jana servidas pelo KB — ✅

**Implementado em:** `Modules/KB/Http/Controllers/MemoriaController.php` · `Modules/KB/Http/Controllers/FontesController.php` · `Modules/Jana/Http/routes.php` · `Modules/Jana/Tests/Feature/Http/MemoriaPermissaoTest.php` · `Modules/Jana/Tests/Feature/FontesControllerCrossTenantTest.php` · verificado@5adfe4dbe8 (2026-12-22)
**Como** dono da empresa,
**quero** ver e corrigir o que a Jana lembra (`/ia/memoria`) e de onde vem o número de uma meta (`/ia/metas/{id}/fonte`),
**para** confiar na resposta da Jana.

**Testado em:** `Modules/Jana/Tests/Feature/Http/MemoriaPermissaoTest.php` · `Modules/Jana/Tests/Feature/FontesControllerCrossTenantTest.php`

**Critérios de aceite:**
- As rotas `jana.memoria.*` e `jana.fontes.*` (prefixo `/ia`) ficam em `Modules/Jana/Http/routes.php`, mas os controllers são do KB (movidos na Fase 3.7)
- `MemoriaController@index` renderiza `Jana/Memoria`; o `FontesController@show` redireciona para o drawer da meta no Painel `/ia`
- Cada leitura e escrita respeita a empresa ativa

### US-KB-015 — Seis categorias e os manuais do Essenciais na `/kb` — ✅

**Implementado em:** `Modules/KB/Console/Commands/KbOrganizarCommand.php` · `Modules/KB/Services/KbOrganizador.php` · `Modules/KB/Services/Manuais/HtmlParaBlocos.php` · `resources/js/Pages/kb/_components/BlockRenderer.tsx`
**Como** Wagner,
**quero** os documentos separados por assunto e os manuais no mesmo lugar,
**para** achar um manual sem passar por uma categoria "Governança" que junta tudo.

**Testado em:** `Modules/KB/Tests/Feature/KbOrganizarTest.php` · `tests/js/kb-blocos-manual.test.tsx`

**Aceite:**
- [x] Decisões (adr) · Módulos (briefing, spec, runbook) · Telas (charter) · Referência (reference, comparativo) · Diário de trabalho (session) · Manuais.
- [x] `kb:organizar --business=N` só mostra; grava com `--apply`. Rodar de novo não duplica nem desfaz edição.
- [x] O texto do manual chega inteiro; se a conversão mudar uma letra, o item não entra.
- [x] Livro com acesso restrito não entra: quem abre a `/kb` vê a base inteira da empresa.
- [x] Nada é apagado: `essentials_kb` só é lida e "Governança" fica vazia, fora da lateral.
- [x] A aba "Artigos do Essenciais" sai do menu por ramo e o endereço dela abre a `/kb`; `?classico=1` abre a lista antiga.

### US-KB-016 — Níveis de acesso: equipe e interno — ✅ (desligado por empresa)

**Implementado em:** `Modules/KB/Services/AcessoDaKb.php` · `Modules/KB/Http/Middleware/LeituraDaKb.php` · `Modules/KB/Console/Commands/KbNiveisCommand.php` · `Modules/KB/Entities/KbNode.php`
**Como** Wagner,
**quero** que a equipe leia os manuais sem ver os documentos internos,
**para** abrir a `/kb` a quem trabalha na empresa.

**Testado em:** `Modules/KB/Tests/Feature/KbNiveisDeAcessoTest.php` · `Modules/KB/Tests/Feature/KbLeituraDaEquipeTest.php`

**Aceite:**
- [x] `kb_nodes.nivel_acesso` é `equipe` ou `interno`; vazio conta como interno. Artigo da empresa entrou como equipe.
- [x] Só vale na empresa que liga a função `kb.niveis_de_acesso`. Desligada, cada pessoa vê o mesmo de antes.
- [x] Interno é quem tem `documentacao.interno.ver` ou gerencia a `/kb`; não depende de ser administrador.
- [x] A regra é uma só para lista, leitura, IA e atendimento. Sem pessoa (robô, página de ajuda), só nível equipe.
- [x] `kb:niveis --business=N` mostra o que cada pessoa lê hoje e com os níveis. Liga ou desliga só com `--ligar`/`--desligar` e `--apply`, e não liga empresa sem `kb_module` no pacote.
- [x] Com a função ligada, `kb.view` ou o nível interno abre a `/kb` só para leitura, e o menu segue a mesma regra.

---
**Última atualização:** 2026-12-28 — auditoria do KB, lote 5: estado real de US-KB-002/004/005 depois do #13263, contratos do §4 iguais ao código, `Inertia::defer` como regra não cumprida, errata da US-KB-006 sem `Modules/ADS`, US-KB-009..014 para o código que já existia sem US.

2026-05-17 — Wave 26 saturação (D1.a markers + Smoke/Scaffold tests + SPEC canônico + retention mirror).
