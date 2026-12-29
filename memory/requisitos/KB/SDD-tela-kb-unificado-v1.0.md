---
id: requisitos-kb-sdd-tela-kb-unificado-v1-0
slug: kb-sdd
title: "SDD — KB Unificado (família /kb · /kb/graph · /ads/admin/graph)"
type: sdd
module: KB
status: ativo
owner: wagner
version: 1.1.0
last_updated: 2026-12-28
related_docs:
  - SPEC.md
  - BRIEFING.md
  - SCHEMA-DB-V1.md
  - CAPTERRA-FICHA.md
  - SUPERFICIE.md
  - UI-CATALOG.md
  - kb-index-v2-gap.md
  - RUNBOOK-kb-index-v2.md
related_adrs:
  - 0150-kb-unificado-grafo-conhecimento-modulo-ia-central
  - 0053-mcp-server-governanca-como-produto
  - 0093-multi-tenant-isolation-tier-0
  - 0061-conhecimento-canonico-git-mcp-zero-automem
  - 0035-stack-ai-canonica-wagner-2026-04-26
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
  - 0104-processo-mwart-canonico-unico-caminho
  - 0264-governanca-executavel-trio-dominio-e2e
  - 0351-sdd-from-source
related_us:
  - US-KB-001
  - US-KB-002
  - US-KB-003
  - US-KB-004
  - US-KB-005
  - US-KB-006
  - US-KB-007
  - US-KB-010
  - US-KB-011
  - US-KB-013
---

# SDD — KB Unificado (família de telas do módulo KB)

> **Como este documento nasceu.** Derivado pelo agent [`sdd-from-source`](../../../.claude/agents/sdd-from-source.md)
> ([ADR 0351](../../decisions/0351-sdd-from-source.md)) em 2026-07-28, tela-âncora `kb/Index`.
> **v1.1 (2026-12-28):** a tela antiga `kb/Index` saiu em 2026-12-17 ([W]: *"fica a v2"*, #12693) e os
> lotes 0–4 da auditoria mudaram a v2 (#13263). §0.2, §1.1, §4–§10 foram reescritos para a tela viva
> `kb/Index.v2` em `/kb`. Os CU que só existiam na tela antiga ficam em §6.5 como aposentados, com o id
> preservado (não se reaproveita id de CU).
> **Nenhuma seção foi escrita do zero** — cada afirmação vem de uma das fontes de §0.1 e cita
> a âncora. O que não tinha fonte está marcado ⬜ ou como pergunta pra [W], nunca preenchido no chute.
>
> **Formato:** imita [`Produto/SDD-tela-cadastro-produto-v1.0.md`](../Produto/SDD-tela-cadastro-produto-v1.0.md)
> (não reabrir — imitar). Este SDD é do **MÓDULO/família**, nunca de uma tela: fluxo novo entra
> como `F<n>` em §5.3, caso novo entra na numeração `CU-KB-NN` de §6.

---

## 0. Base empírica

### 0.1 Fontes cruzadas (e as que NÃO existem)

| # | Fonte | Estado | O que deu |
|---|---|---|---|
| 1 | **Documentação canon** | ✅ | [`SPEC.md`](SPEC.md) US-KB-001..007 · [`BRIEFING.md`](BRIEFING.md) · [`SCHEMA-DB-V1.md`](SCHEMA-DB-V1.md) · charters `kb/Index`, `kb/Index.v2` (v5), `kb/Graph` · [ADR 0150](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md) (mãe) · [ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md) (o acervo canon) |
| 2 | **React/Laravel vivo** | ✅ | `Modules/KB/Http/routes.php` · `KbController@indexV2` · `KbNodeController` · `KbPathController` · `KbDecisionTreeController` · `KbAiController` · `KbArticleService` · `KbNode` · `Pages/kb/{Index.v2,Graph}.tsx` · `Pages/ads/Admin/Graph.tsx` (rota na Forja). *Em 2026-07-28 a âncora era `KbController@index` + `Pages/kb/Index.tsx`, removidos em 2026-12-17.* |
| 3 | **Blade AdminLTE legada** | ❌ **NÃO EXISTE** | Varredura contada: `Modules/KB/Resources/views/` **não existe**; `find resources/views Modules/*/Resources/views -iname "*kb*" -o -iname "*memoria*"` → **0 arquivos**; `git log --all --diff-filter=A` sobre esses globs (repo **completo**, `is-shallow=false`) → **0 commits**. O módulo **nasceu Inertia**: o predecessor declarado no cabeçalho de `Pages/kb/Index.tsx` é `Pages/Copiloto/Admin/Memoria/Index.tsx` (React→React, não Blade→React). **Não há paridade Blade a defender aqui** — e isso é fato medido, não ausência de busca |
| 4 | **Delphi / Office Comercial** | ❌ **NÃO EXISTE** | `find memory -iname "*ANTI-REGRESSAO*"` → 2 arquivos, **ambos do Produto**. O KB não tem antecessor no WR Comercial (é capacidade nova, não migração). **Gap declarado, não inventado** |

> ⚠️ **Consequência honesta da ausência de 3 e 4:** o contrato de paridade deste módulo é **mais fraco**
> que o do Produto. Não existe "o legado fazia X e o React precisa manter" — existe só *"o canon
> promete X e o código faz Y"*. Todo CU aqui é ancorado em **doc canon + código**, nunca em memória
> de sistema antigo.

### 0.2 O que a triangulação expôs

> *Re-medido em 2026-12-28 contra `origin/main` depois do #13263. A v1.0 (2026-07-28) listava quatro
> achados; três foram fechados e ficam aqui como histórico.*

1. ~~Dois KBs no mesmo módulo com isolamento diferente~~ — **fechado em 2026-12-17**: a tela antiga
   (`mcp_memory_documents`) saiu; `/kb` lê só `kb_nodes`. O documento canônico continua repo-wide, mas
   chega à tela só por nó-ponte, e o nó obedece à regra do documento de origem (`KbNode::acessivelPara`).
2. ~~A tela-âncora não tinha contrato executável~~ — **fechado**: `Index.v2.casos.md` + `KbIndexV2ContractTest`
   + `tests/js/kb-index-v2-honestidade.test.tsx` + `tests/Browser/KB/KbIndexBrowserTest.php`.
3. ~~O conteúdo não repetia o filtro da lista~~ — **fechado**: `KbNodeController@show` aplica
   `acessivelPara` (UC-KB-02, `KbNodeBodyReaderTest`).
4. **`/kb/graph` segue fachada** — closure sem props; `/kb/graph/data` hardcoded vazio. O grafo que
   funciona é `/ads/admin/graph` (rota na Forja, controller do KB — US-KB-013). Ver §9 D-3.

---

## 1. Visão geral

O KB é o **cérebro consultável** do oimpresso: ADRs, sessions, charters, runbooks, briefings e artigos
operacionais em um lugar só, com busca, leitura, RAG e (prometido) grafo — [ADR 0150](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md).

### 1.1 Família de telas

| Tela | Rota(s) | Fonte de dado | Isolamento | Estado |
|---|---|---|---|---|
| **`kb/Index.v2`** (tri-pane — âncora desde v1.1) | `GET /kb` (`kb.index`); `/kb/v2` (`kb.v2`) e `/sops` (`sops.index`) são 302 para `/kb` com a query | `kb_nodes` (+ corpo do nó-ponte por JOIN em `mcp_memory_documents`) | `business_id` global scope ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)) + regra do documento de origem | 🟢 viva, dado real |
| **`kb/Graph`** | `GET /kb/graph` (`kb.graph.page`) | **nenhuma** (closure sem props) | n/a | 🔴 fachada — cai em `_lib/mockGraphData.ts` |
| **`ads/Admin/Graph`** | `GET /ads/admin/graph` (`ads.admin.graph.index`, declarada em `Modules/Forja/Http/routes.php`) | 5 fontes reais (memória, skills, política, tools) | superadmin | 🟢 viva (charter `draft`) |

> A tela antiga `kb/Index` (V3, sobre `mcp_memory_documents`) foi removida em 2026-12-17 (#12693), com
> charter, casos e contrato. O SDD documentava as três telas sem eleger; [W] elegeu a v2 (decisão D2).

---

## 2. Público-alvo e personas

> 🖐 **curado: foto que envelhece** — sai do [BRIEFING](BRIEFING.md) (reescrito 2026-07-17 contra o
> banco de produção), não de leitura de código.

### P1 · Wagner / governança (biz=1) — persona REAL, dono do acervo
Lê ADR/session/reference/spec, cruza dependências e acompanha o drift doc↔código. É quem
`/kb` serve hoje. Densidade 1440px. O BRIEFING mediu: o acervo é **99,8% documento de governança**.

### P2 · Larissa / balcão (biz=4, vestuário) — persona ASPIRACIONAL
SOP, trilha e troubleshooter no balcão 1280px (US-KB-002/004/005/007). ⚠️ O BRIEFING corrige a v1
do SPEC: *"a 'operadora de gráfica' era ficção do corpus mock"* — biz=4 tem **poucos** `article`.
**Não escrever CU que assuma volume operacional dessa persona sem medir o acervo dela.**

### P3 · Time MCP (Felipe/Maiara/Luiz/Eliana)
Consomem o mesmo acervo pelas tools MCP (`decisions-search`, `kb-answer`) — mesmo modelo de
permissão (`scope_required` via `McpMemoryDocument::scopeAcessiveisPara`), superfície diferente.

---

## 3. Governança aplicável

### 3.1 Tier 0 — IRREVOGÁVEL

| Invariante | Vale pra | Âncora |
|---|---|---|
| `business_id` global scope | **`kb_*`** (`KbNode`, `KbPath`, `KbEdge`, …) via `BelongsToBusinessTrait` | [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) |
| **Repo-wide by design** (`business_id` nullable = plataforma) | **`mcp_memory_documents`** | [ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md) + docblock de `McpMemoryDocument` (*"REPO-WIDE: ADR 0053 docs canon do git são da plataforma, não per-business"*) |
| Canon append-only: nó bridge (`is_editable=false`) **nunca** tem `body_blocks` local | `kb_nodes` | [ADR 0061](../../decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md) + `KbNodeObserver` |
| Ollama/embedder **só** no CT 100 | RAG | [ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md) |
| Testes no tenant fictício 98 (cruzado com 99) — **NUNCA biz=4** | toda a suíte | [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) + guard `LogicException` em `kbActAsUser`/`kbCreateBusinessRow` |

> **A distinção da 1ª × 2ª linha.** `mcp_memory_documents` é repo-wide por decisão (ADR 0053) e
> pertence à Forja; o KB só o lê. Na tela viva ele aparece apenas como corpo de um nó-ponte, e o nó
> aplica a regra do documento (`admin_only` / `scope_required`) por `KbNode::acessivelPara` — na lista
> e no corpo (UC-KB-02). A divergência D-4 da v1.0 (charter da tela antiga) saiu com a tela.

### 3.2 Processo de mudança
Tela = MWART 5 fases ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) + gate visual [W] ([ADR 0114](../../decisions/0114-prototipo-ui-cowork-loop-formalizado.md)).
Contrato = trio charter/casos/teste ([ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).
Lane: `.github/workflows/kb-pest.yml` (`PHP / Pest (KB · MySQL)`, **required**) — lista explícita de
arquivos de teste. Desde o #13263 ela inclui os testes que estavam fora (Unit, `Http/*ControllerTest`,
`GovernanceInvariants`, `KbGraphContrato`, `KbHealthSnapshot`, `KbMigrationsRegistered`). A lista é a
fonte: `grep "Test.php" .github/workflows/kb-pest.yml`.

---

## 4. Design system aplicável

- **`kb/Index.v2`:** tri-pane Cockpit V2 sobre `AppShellV2` + `PageHeader`, tokens OKLCH; layout pelos
  primitivos desde o #13263. Dívida de cor crua: dono do contrato = `UI Lint ratchet vs baseline (LEI)`,
  required — ver `Index.v2.casos.md` UC-KBV2-09; **não** duplicar régua aqui. A11y: axe no
  `KbIndexBrowserTest` (step advisory do `visual-regression.yml`).
- **`kb/Graph`:** Reactflow 11 (decisão registrada no cabeçalho de `Pages/kb/Graph.tsx`) — o SPEC
  US-KB-006 ainda diz "Cytoscape". Divergência de doc, ver §9 D-3.

---

## 5. Arquitetura

> ⚙️ **derivado** — re-rodável do caminho real Controller→Service→Model. Cite **símbolo**, não linha:
> os `arquivo:linha` apodrecem no primeiro refactor.

### 5.1 Visão em camadas

```
┌───────────────────────────────────────────────────────────────────────┐
│ FRONTEND — Inertia/React (resources/js/Pages/kb/)                     │
│  Index.v2.tsx (tri-pane · /kb) · Graph.tsx (fachada)                  │
│  _components/{NodeReader,NodeList,CategorySidebar,HealthPanel,        │
│    PathsDialog,TroubleshooterDialog,KbCommandPalette,…}               │
│  _lib/{useKbNodeBody,arvoreDeDecisao,useKbFavorites,useKbRecent,      │
│    useKbPathProgress,mockData,mockGraphData}                          │
│  Modules/KB/Resources/js/Pages/ads/Admin/Graph.tsx (/ads/admin/graph) │
├───────────────────────────────────────────────────────────────────────┤
│ HTTP — Modules/KB/Http/routes.php                                     │
│  stack: web · SetSessionData · auth · language · timezone ·           │
│         AdminSidebarMenu · CheckUserLogin                             │
│  /kb → KbController@indexV2 · /kb/v2 e /sops → 302 para /kb           │
│  /kb/graph → closure Inertia::render (SEM props → mock)               │
│  /kb/nodes/* (show, reverify, versions, favorite, comments)           │
│  /kb/paths/* · /kb/decision-trees/* (kb.dt.*) · /kb/edges/*           │
│  /kb/ai/* (kb.ai.ask · summarize · suggest-meta, throttle)            │
├───────────────────────────────────────────────────────────────────────┤
│ CONTROLLERS — Modules/KB/Http/Controllers/                            │
│  KbController (indexV2) · KbNodeController · KbVersionController ·    │
│  KbPathController · KbDecisionTreeController · KbEdgeController ·     │
│  KbFavoriteController · KbCommentController · KbAiController ·        │
│  MemoriaController · FontesController ·                               │
│  Admin/GraphController ← rota em Modules/Forja (ads.admin.graph.index)│
│  gate: can:jana.mcp.memory.manage (grosso); kb.* só nos flags da tela │
├───────────────────────────────────────────────────────────────────────┤
│ SERVIÇOS — Modules/KB/Services/                                       │
│  KbArticleService::buildListQuery · KbRagService::ask ·               │
│  KbBridgeStateService · busca da IA = KbAnswerService (Jana) ·        │
│  KbEdgeAutoDeriver · KbAutoClassifierService                          │
├───────────────────────────────────────────────────────────────────────┤
│ DADOS — MySQL                                                          │
│  kb_* (13 tabelas, SCHEMA-DB-V1 §1) ← business_id global scope        │
│  mcp_memory_documents (Forja, repo-wide) ← lido só pelo nó-ponte       │
├───────────────────────────────────────────────────────────────────────┤
│ JOBS/CMDs — KbBridgeFromMcpJob (15/15 min, classifica no fill) ·      │
│  kb:drift-detector e kb:health-check --snapshot (semanais, só live) · │
│  kb:classify · kb:code-scan · kb:code-graph ·                         │
│  KbEdgeAutoDeriverJob                                                 │
└───────────────────────────────────────────────────────────────────────┘
```

### 5.2 Modelo de dados (núcleo)

- **`mcp_memory_documents`** — cache governado do git (`memory/**`), sincronizado por webhook GitHub.
  Colunas que a tela `/kb` usa: `slug`, `type`, `module`, `title`, `content_md`, `scope_required`,
  `admin_only`, `git_sha`, `git_path`, `pii_redactions_count`, `indexed_at`, `deleted_at` (SoftDeletes).
  **`business_id` é nullable e NULL = plataforma** (ADR 0053).
  **`scope_required`** vem do frontmatter **ou** da heurística `IndexarMemoryGitParaDb::inferirScopeRequired`
  (slug com `credenciais`/`secret` → `copiloto.mcp.admin`; `session` com `audit` → `copiloto.mcp.audit.read`).
  ⚠️ *Recibo do tamanho da população: 6 arquivos casam "credenciais|secret" e 28 sessions casam "audit" —
  **medido no DISCO (`ls memory/**`) em 2026-07-28, NÃO em `mcp_memory_documents`**. O dono do número é a
  query no banco; isto é só prova de que a população **não é vazia**.* (Lei "fato derivado não se restateia" —
  [proibicoes §5 2026-07-17](../../proibicoes.md).)
- **`kb_nodes`** — grafo multi-tenant: `type` (`adr|session|charter|article|reference|…`), `is_editable`,
  `body_blocks` (JSON), `source_doc_id` → `mcp_memory_documents.id`, `category_id`/`subcategory_id`,
  `status`, `pinned`, `last_verified_at`, `code_drift_state` (JSON — veredito do `kb:drift-detector`).
- **`kb_edges`** — `supersedes` · `cross-link` · `references-data` · `fix-of-decision`, UNIQUE
  (biz, from, to, edge_type).
- **`kb_paths`/`kb_path_steps`** · **`kb_decision_trees`/`kb_decision_tree_steps`** (invariante do
  Observer: exatamente um de `next_step` OU `fix` por ramo) · `kb_favorites` · `kb_comments` ·
  `kb_node_versions` (append-only por save).

### 5.3 Fluxos críticos

> Cada `F<n>` é o caminho REAL rota→controller→service→model. Fluxo novo de tela irmã entra AQUI,
> nunca num §5 paralelo. *v1.1: F1–F9 reescritos para a tela viva; os fluxos da tela antiga saíram com
> ela (§6.5).*

**F1 · Abrir `/kb` e listar o acervo** — `GET /kb` → `KbController@indexV2` →
`KbArticleService::buildListQuery($request)` (global scope de empresa + `acessivelPara` do usuário) →
`orderByDesc('pinned')->orderByDesc('updated_at')->paginate(LISTA_MAX)` + `KbCategory` + `KbSubcategory` +
`business.name` + mapa `can[]` (`kb.write`, `kb.comment`, `kb.ai.ask`, …). Busca, categoria e
subcategoria filtram **no cliente** sobre esse payload; a lateral só mostra categoria com documento
(`CategorySidebar`, UC-KBV2-12). Vai o acervo inteiro (teto de
segurança `LISTA_MAX`, 10.000); a lista é desenhada em blocos de 100 e a tela avisa se faltar nó (UC-KBV2-16, US-KB-008).

**F2 · Ler o corpo de um documento** — seleção na lista → `_lib/useKbNodeBody` →
`GET /kb/nodes/{slug}` → `KbNodeController@show` → `KbNode::where(slug)->acessivelPara($user)` →
nó-ponte devolve `content_md` do documento de origem (JOIN) + `github_url`; nó editável devolve
`body_blocks`. Documento `admin_only` ou com `scope_required` que o usuário não tem → 404, e não aparece
na lista (UC-KB-02). O corpo nunca vira `body_blocks` local (ADR 0061, `KbNodeObserver`).

**F3 · Trilhas de aprendizado** — `indexV2` envia `paths` **adiado** (`Inertia::defer`): só trilhas
publicadas da empresa, com passos e o nó de cada passo. Enquanto a prop não chega, o diálogo diz que
está carregando; `[]` = a empresa não tem trilha. Progresso por dispositivo em `localStorage`
(`useKbPathProgress`). O `MOCK_PATHS` só vale fora do controller (UC-KBV2-15).

**F4 · Troubleshooter** — `indexV2` envia `decision_trees` adiado (só publicadas da empresa) →
`_lib/arvoreDeDecisao.ts::fromDecisionTree` converte passos ligados por id em passos por posição
(raiz = `root_step_id`; ligação para passo inexistente vira fim de caminho) → `TroubleshooterDialog`.
CRUD de árvore pelas rotas `kb.dt.*`. **Não há checagem de árvore cíclica** (§9 D-8).

**F5 · Favoritos e recentes** — **por dispositivo**: `useKbFavorites`/`useKbRecent` gravam em
`localStorage` prefixado (UC-KBV2-07). O servidor tem `POST /kb/nodes/{slug}/favorite`
(`KbFavoriteController@toggle`, tabela `kb_favorites`), mas a tela não o chama (§9 D-9).

**F6 · Drift doc↔código e re-verificação** — `kb:drift-detector` (semanal, só em live, falha visível
desde #13112) grava o veredito em `kb_nodes.code_drift_state`; `indexV2` o serve e o `HealthPanel`
mostra o 5º quadrante + badge no nó (UC-KBV2-13). No leitor, **Re-verificar** →
`POST /kb/nodes/{slug}/reverify` (`kb.nodes.reverify`), só com `kb.write`; a tela diz sucesso só depois
do 2xx (UC-KBV2-10).

**F7 · Grafo (`/kb/graph`)** — rota é **closure** `Inertia::render('kb/Graph')` **sem props**;
`/kb/graph/data` devolve `{nodes:[],edges:[],kpis:null}` hardcoded → `Graph.tsx` cai em
`_lib/mockGraphData.ts` com badge "modo mock". Nenhum controller do KB serve esta tela. Contrato da
fachada: `Graph.casos.md` (UC-KBG-01..03, `KbGraphContratoTest`, na lane). Ver §9 D-3.

**F8 · Pergunta RAG** — `POST /kb/ai/ask` (`kb.ai.ask`, throttle) → `KbAiController@ask` →
`KbRagService::ask(query, businessId, userId, opts)` → `Modules/Jana/Ai` (laravel/ai + Meilisearch
hybrid); cache por hash do corpus e empresa (SPEC §4). Documento restrito não entra no corpus de quem não
pode lê-lo; a pergunta vai ao audit sem dado pessoal (#13263). **Na tela `/kb` o botão "Perguntar ao KB"
não aparece** até a decisão B9 de [W] (UC-KBV2-10).

**F9 · Ponte canon → grafo e classificação** — `KbBridgeFromMcpJob` (a cada 15 min) lê
`mcp_memory_documents` e materializa `kb_nodes` (`is_editable=false`, `source_doc_id`), idempotente por
UNIQUE(business_id, source_doc_id); documento global só vai para a empresa da plataforma (#13101). No fim
do run chama `KbAutoClassifierService`, que preenche `category_id`/`subcategory_id` pelo `auto_match` das
subcategorias; `kb:classify` faz o mesmo sob demanda (US-KB-011). `KbEdgeAutoDeriver` deriva
`supersedes`/`cross-link`; `kb_bridge_state` guarda `last_bridge_at`. A ponte copia metadata; o corpo
vem pelo JOIN do F2.

### 5.4 Pendências estruturais

| Tema | Estado em 2026-12-28 | Onde |
|---|---|---|
| Permissão | rotas no `can:jana.mcp.memory.manage` (grosso); `kb.*` só governam os flags da tela e a IA | SCHEMA-DB-V1 §12 · decisão B3 de [W] |
| Criar/editar artigo na tela | CRUD de backend pronto; "Novo SOP" fora da tela até a B9 | US-KB-002 |
| Volume | acervo inteiro no payload (teto 10.000, com aviso) e filtro no cliente | US-KB-008 |
| Grafo do KB | fachada em `/kb/graph`; o grafo real é o de governança em `/ads/admin/graph` | D-3 |
| Retenção | declarada em três configs com valores diferentes; nada a executa e não se cria purge | SCHEMA-DB-V1 §12-bis |

---

## 6. Casos de uso

> ⚙️+🖐 **misto** — o **enunciado** de cada CU é derivado de §0.1 (canon + código) e é re-rodável;
> o **estado** (✅/🟡/🔴/⬜/🧪) é curado e sai do **veredito da lane**, nunca da minha leitura.
>
> **Convenção:** `[must]`/`[should]` · `[T0]` invariante de isolamento ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) /
> [ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md) conforme a tabela) · `[LGPD]` ·
> `[perf]`. **Não há `[V0]`** neste módulo: nenhum fluxo do KB toca preço, custo, margem, `num_uf` ou
> estoque (varredura contada em `Modules/KB/**`: 0 ocorrências de `num_uf`/`final_total`/`qty_available`).

### 6.1 Tela `/kb` (`kb/Index.v2`)

> O contrato executável mora em [`Index.v2.casos.md`](../../../resources/js/Pages/kb/Index.v2.casos.md);
> cada CU aponta o UC que o exercita. 1 tema = 1 dono: o detalhe do critério fica no casos.md.

#### CU-KB-01 — Listar o acervo com filtro, busca e categoria `[must]` 🧪
*Dado* um usuário com acesso ao módulo; *quando* abre `/kb`; *então* recebe `kb/Index.v2` com os nós da
empresa ativa, categorias e subcategorias, e filtra por busca, categoria e subcategoria.
1. `[must]` `/kb/v2` e `/sops` redirecionam para `/kb` preservando a query (UC-KBV2-02).
2. `[must]` A lateral só mostra categoria com documento; "Tudo" sempre fica (UC-KBV2-12).
3. `[should]` "Buscando em «empresa»" ao lado da busca, sem seletor de empresa (UC-KBV2-11).
4. `[perf]` 1 página com o acervo inteiro, desenhada em blocos de 100; acima de 10.000 nós a tela avisa que falta (US-KB-008).
   Âncora: F1 · `KbController@indexV2`.

#### CU-KB-02 — Só se vê o que se pode ver `[must][T0]` 🧪
1. `[must][T0]` Nó de outra empresa nunca chega no payload (UC-KBV2-05, V5).
2. `[must][T0]` Nó-ponte de documento `admin_only` ou com `scope_required` que o usuário não tem não
   aparece na lista **nem** entrega o corpo pelo slug (UC-KB-02, `KbNodeBodyReaderTest`).
3. `[must][T0]` Trilhas e árvores adiadas vêm só da empresa ativa (UC-KBV2-15).
   Âncora: `KbNode::acessivelPara` + `BelongsToBusinessTrait`.

#### CU-KB-03 — Ler o documento no leitor `[must]` 🧪
1. `[must]` O leitor busca o corpo sob demanda (`GET /kb/nodes/{slug}`) e mostra o `content_md` do
   documento de origem do nó-ponte, com link para o GitHub quando há `git_path` (UC-KBV2-14).
2. `[must]` O corpo do nó-ponte nunca vira editável nem `body_blocks` local (ADR 0061).
   Âncora: F2 · `useKbNodeBody` · `KbNodeController@show`.

#### CU-KB-08 — Abrir a tela é leitura pura `[must]` 🧪
1. `[must]` `GET /kb` não escreve em `kb_nodes`/`kb_node_versions` (UC-KBV2-03).
2. `[must]` `GET /kb` não enfileira Job nem chama IA (UC-KBV2-04).
3. `[must]` Anônimo é barrado pela stack `auth` (UC-KBV2-01).
   *(Mesmo id da v1.0, mesmo enunciado; a tela mudou de `kb/Index` para `kb/Index.v2`.)*

#### CU-KB-10 — Tri-pane, atalhos e persistência local `[must]` 🧪
1. `[must]` ⌘K abre a paleta, Esc fecha; tri-pane cabe a 1280px (UC-KBV2-08).
2. `[must]` Estado client-side só em `localStorage` prefixado `oimpresso.kb.*` (UC-KBV2-07).
3. `[should]` Zero cor crua nova — o juiz é o `ui:lint` (UC-KBV2-09).

#### CU-KB-11 — Trilhas de aprendizado com dado da empresa `[must][T0]` 🧪
1. `[must]` A trilha vem do servidor (prop adiada `paths`), só publicada e da empresa ativa (UC-KBV2-15).
2. `[must]` Carregando ≠ vazio: `undefined` = carregando, `[]` = a empresa não tem trilha.
3. `[should]` Progresso por dispositivo em `localStorage`.
   Âncora: F3 · US-KB-004.

#### CU-KB-12 — Troubleshooter com dado da empresa `[must][T0]` 🧪 · checagem de ciclo ⬜
1. `[must]` A árvore vem do servidor (prop adiada `decision_trees`), só publicada e da empresa (UC-KBV2-15).
2. `[must]` Ligação para passo inexistente vira fim de caminho, nunca erro (`arvoreDeDecisao.ts`).
3. ⬜ `[should]` Árvore cíclica é recusada ao salvar — **não existe** (§9 D-8).
   Âncora: F4 · US-KB-005.

#### CU-KB-13 — Favoritos e recentes `[should]` 🧪 · servidor sem consumidor 🟡
1. `[should]` Favoritar e recentes persistem por dispositivo (`localStorage`, UC-KBV2-07).
2. 🟡 O endpoint de servidor (`kb.nodes.favorite`) existe e não é chamado pela tela (§9 D-9).
   Âncora: F5.

#### CU-KB-14 — Drift visível e re-verificação honesta `[must]` 🧪
1. `[must]` O veredito do `kb:drift-detector` aparece no 5º quadrante e no badge do nó, sem vazar drift
   de outra empresa (UC-KBV2-13, V7).
2. `[must]` Re-verificar só aparece com `kb.write`, chama `POST /kb/nodes/{slug}/reverify` e diz sucesso
   só depois do 2xx; erro diz erro (UC-KBV2-10).
3. `[must]` Nenhuma ação afirma sucesso sem gravar; "Perguntar ao KB" e "Novo SOP" não aparecem até a B9
   (UC-KBV2-10).
   Âncora: F6 · US-KB-010.

### 6.2 Grafo (`CU-KB-09`)

#### CU-KB-09 — Visualizar o grafo do conhecimento `[should]` 🔴 **fachada**
1. `[should]` `/kb/graph` deveria renderizar nós+arestas reais da empresa (US-KB-006).
2. 🔴 Hoje: closure sem props + `/kb/graph/data` hardcoded vazio → `mockGraphData.ts`; contrato da
   fachada em `Graph.casos.md` (UC-KBG-01..03).
3. ✅ O grafo de governança real é `/ads/admin/graph` — rota declarada em `Modules/Forja/Http/routes.php`,
   controller e page do KB (US-KB-013). Não é o grafo do KB por empresa.
4. ⬜ Lib: código diz **Reactflow 11**; SPEC US-KB-006 diz **Cytoscape**. Divergência de doc.

### 6.3 Rotinas sem tela

#### CU-KB-15 — Classificar o acervo por categoria `[must]` 🧪
1. `[must]` Todo nó novo da ponte sai classificado: o `KbBridgeFromMcpJob` chama o
   `KbAutoClassifierService` no fim do run (US-KB-011).
2. `[should]` `kb:classify --business=N [--apply]` reclassifica sob demanda, com dry-run por padrão.
   Âncora: F9 · `KbAutoClassifierTest`.

### 6.4 Non-goals explícitos (por design, não regressão)

- ❌ A tela `/kb` **não edita** documento canônico — o canon é append-only via git ([ADR 0061](../../decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md));
  edição só existe em `kb_nodes` com `is_editable=true` (US-KB-002), e hoje sem tela.
- ❌ `/kb` **não** é chat livre — RAG focado com citações, e o botão está fora da tela até a B9.
- ❌ Imprimir SOP (US-KB-007) **não existe** — `PrintSopController` está comentado em `routes.php` e o
  `KBPrintSOP` é `TODO` no `Index.v2.tsx`.
- ❌ Apagar dado por TTL — a retenção é declarada e não executada; não se cria purge (SCHEMA-DB-V1 §12-bis).

### 6.5 CU aposentados (só existiam na tela antiga `kb/Index`)

> Ids preservados para não serem reaproveitados. A tela, o charter, o `Index.casos.md` e o contrato
> saíram em 2026-12-17 (#12693).

| CU | Enunciado (v1.0) | Por que saiu |
|---|---|---|
| CU-KB-04 | Soft-delete LGPD de documento canon com `CONFIRMO` | o endpoint `DELETE /kb/{slug}` saiu com a tela; documento canon some apagando o arquivo no git |
| CU-KB-05 | Restaurar documento deletado | idem (`POST /kb/{slug}/restore`) |
| CU-KB-06 | Histórico de revisões do documento canon | idem; versões de nó editável seguem em `GET /kb/nodes/{slug}/versions`, sem tela |
| CU-KB-07 | KPIs do acervo canon | idem; o `HealthPanel` da v2 conta os nós da empresa |

---

## 7. Requisitos não-funcionais

| NFR | Alvo | Estado medido |
|---|---|---|
| FCP `/kb` | <800ms (charter) | ⬜ não medido — nós vão eager (até 10.000); `paths` e `decision_trees` adiados |
| Switch de nó | <100ms | ⬜ não medido — corpo por `fetch` a cada seleção |
| Payload | cap 10.000 nós | ✅ explícito no `indexV2` (`LISTA_MAX`); acima disso a tela avisa. Medido em 2026-12-29: 2.782 nós = 3,1 MB (0,6 MB comprimido), consulta em 19 ms |
| RAG | cache por hash do corpus e empresa | ✅ `KbRagService` (SPEC §4) |
| Observabilidade | OTel span `kb.*` | ✅ `git grep -n "OtelHelper::span" -- Modules/KB` |
| A11y | WCAG 2.1 AA | 🧪 axe no `KbIndexBrowserTest` (step advisory) |
| Multi-tenant | 98 × 99 em toda tabela `kb_*` | 🧪 `KbIsolamento98x99Test` + `CrossTenantIsolationTest` |

---

## 8. Estratégia de qualidade e rollout

### 8.1 Testes
- **Lane:** `.github/workflows/kb-pest.yml` (`PHP / Pest (KB · MySQL)`), always-run + skip-as-pass,
  lista explícita de arquivos. **Força do veredito:** consta em
  [`governance/required-checks-baseline.json`](../../../governance/required-checks-baseline.json) →
  **required**. *(A v1.0 dizia advisory; estava errado desde a promoção.)*
- **Sqlite lane** (`.github/ci-sqlite-pest.list`): os arquivos do KB que rodam sem MySQL.
- **Frontend:** `tests/js/kb-index-v2-honestidade.test.tsx` (job *Frontend / Vite build* do `ci.yml`).
- **Navegador:** `tests/Browser/KB/KbIndexBrowserTest.php` com axe (step advisory do `visual-regression.yml`).
- **Local:** nunca — Pest roda no CT 100 (`memory/proibicoes.md` §Ambiente).

### 8.2 Rollout
MWART 5 fases + gate visual [W]; RUNBOOK da tela viva em [`RUNBOOK-kb-index-v2.md`](RUNBOOK-kb-index-v2.md).
O cutover V2×V3 está feito (2026-12-17).

---

## 9. Riscos e dívidas conhecidas

| # | Dívida | Estado em 2026-12-28 | Dono |
|---|---|---|---|
| D-1 | Conteúdo e KPIs fora do filtro de acesso da lista | **fechado** — a tela antiga saiu e o `KbNodeController@show` aplica `acessivelPara` (UC-KB-02) | — |
| D-2 | Tela-âncora sem contrato executável | **fechado** — trio da v2 + testes de navegador e de frontend | — |
| **D-3** | `/kb/graph` é fachada | closure sem props + `/kb/graph/data` vazio; o grafo real de governança é `/ads/admin/graph` | **construir o controller é decisão de produto [W]** |
| D-4 | Charter da tela antiga com restrição Tier 0 que a tabela não tinha | **fechado** — saiu com a tela | — |
| D-5 | Sem `Inertia::defer` | **parcial** — `paths` e `decision_trees` adiados; os nós seguem eager (US-KB-008) | técnica, medir antes |
| D-6 | Leitor sem corpo | **fechado em 2026-07-29** — corpo pelo JOIN (UC-KBV2-14) | — |
| D-7 | `category_id` NULL | **fechado em 2026-07-29** — classificação no fill da ponte (US-KB-011); o template por vertical segue na decisão D6 de [W] | [W] (D6) |
| **D-8** | Troubleshooter aceita árvore cíclica | não há checagem no `KbDecisionTreeController` | técnica |
| **D-9** | Favorito do servidor sem consumidor | `kb.nodes.favorite` existe; a tela usa só `localStorage` | produto: por dispositivo ou por usuário? [W] |
| **D-10** | Permissão grossa | rotas em `can:jana.mcp.memory.manage` | **[W]** (B3) |

---

## 10. Roadmap de evolução

1. **Permissão fina (D-10)** — decisão B3 de [W]; depois trocar o gate das rotas e cobrir com teste.
2. **Edição na tela (US-KB-002) e "Perguntar ao KB"** — decisão B9 de [W] sobre quais diálogos entram.
3. **Checagem de ciclo no troubleshooter (D-8)** — validação no store/update + caso no casos.md.
4. **Volume (US-KB-008 / D-5)** — medir FCP com o acervo real antes de paginar no servidor.
5. **Grafo do KB (D-3)** — controller servindo `kb_nodes`/`kb_edges` da empresa com `Inertia::defer`;
   até lá o badge "modo mock" fica, e é honesto.
6. **Favorito por usuário (D-9)** — se [W] quiser, a tela passa a usar `kb.nodes.favorite`.
7. **US-KB-007 (imprimir SOP)** — não começou; âncora `_pendente_` no SPEC.

---

## 11. Referências

- [ADR 0150](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md) — KB unificado (mãe)
- [ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md) — MCP server / o acervo canon repo-wide
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) · [ADR 0061](../../decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md) · [ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md) — trio/casos-gate · [ADR 0351](../../decisions/0351-sdd-from-source.md) — este processo
- [`SPEC.md`](SPEC.md) · [`BRIEFING.md`](BRIEFING.md) · [`SCHEMA-DB-V1.md`](SCHEMA-DB-V1.md) · [`SUPERFICIE.md`](SUPERFICIE.md)
- Contratos de tela: [`Index.v2.casos.md`](../../../resources/js/Pages/kb/Index.v2.casos.md) · [`Graph.casos.md`](../../../resources/js/Pages/kb/Graph.casos.md) · `Index.casos.md` (tela antiga, removido em 2026-12-17)
- [`RUNBOOK-kb-index-v2.md`](RUNBOOK-kb-index-v2.md) · [`kb-index-v2-gap.md`](kb-index-v2-gap.md)

---

## Changelog

| Versão | Data | Mudança |
|---|---|---|
| 1.0.0 | 2026-07-28 | Nascimento. Derivado pelo `sdd-from-source` (ADR 0351) com tela-âncora `kb/Index`. Fontes 3 (Blade) e 4 (Delphi) **medidas como inexistentes**, não assumidas. Expõe: os dois modelos de isolamento (§5.4), a assimetria `acessiveisPara` lista×conteúdo (§5.3 F2 / D-1), a fachada do `/kb/graph` (D-3) e a ausência total de contrato executável da tela-âncora (D-2). |
| 1.1.0 | 2026-12-28 | Tela-âncora passa a ser `kb/Index.v2` em `/kb` (a `kb/Index` saiu em 2026-12-17) e o documento absorve os lotes 0–4 da auditoria (#13263). F1–F9 reescritos (lista, corpo, trilhas, troubleshooter, favoritos, drift, grafo, RAG, ponte e classificação); §6 aponta cada CU para o UC que o exercita; CU-KB-04..07 aposentados em §6.5; CU-KB-11..15 novos; §8.1 corrige a lane para required; §9 fecha D-1/D-2/D-4/D-6/D-7 e abre D-8..D-10. |
