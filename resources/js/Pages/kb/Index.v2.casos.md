---
id: resources-js-pages-kb-index-v2-casos
casos: KB Unificado V2 (tri-pane) — DADO REAL · /kb (302 de /kb/v2 e /sops)
irmaos: Index.v2.charter.md (lei · v4) · Index.charter.md (V3, removido em 2026-12-17 com a decisão D2)
tecnica: Caso de uso = narrativa + critério de aceite verificável
owner: wagner
status_tela: viva-dado-real (roteada em /kb desde 2026-12-17, antes /kb/v2 + /sops, via KbController@indexV2; serve kb_nodes reais; leitor do corpo ligado em 2026-07-29 via GET /kb/nodes/{slug} — JOIN mcp_memory_documents, read-only)
last_run: "2026-12-29"
---

> ℹ️ **`last_run` 2026-12-23 → 2026-12-29 (G-6).** A tela mudou nos UC-KBV2-10, 16 e 18. Rodados nesta data, em vitest:
> UC-KBV2-07, 08 (parte de teclado), 10, 11, 16, 17 e 18. Os demais dependem das lanes de Pest e de navegador do PR; os `Status:` seguem 🧪.

> ℹ️ **`last_run` 2026-12-22 → 2026-12-23 (G-6): a mudança na tela é a do próprio #13263, que escreveu os casos dela.**
> O único toque em `Index.v2.tsx` depois de 2026-12-22 é o merge do [#13263](https://github.com/wagnerra23/oimpresso.com/pull/13263)
> (lotes 0–4 da auditoria do KB), em 2026-12-23. Os sub-PRs dele foram escritos em 2026-12-22 e trouxeram,
> junto com a mudança da tela, os UC que a descrevem (UC-KBV2-10, 11, 12, 15 e UC-KB-02) e os testes
> citados em cada `Status:`. O bump vem no PR do lote 5, que só acrescenta a tabela UC → CU → US no fim
> deste arquivo; **nenhum UC foi reexecutado por ele**, e os `Status:` seguem 🧪 até o manifesto da lane dizer o contrário.

> ℹ️ **`last_run` 2026-09-11 → 2026-12-17 (G-6): o toque em `Index.v2.tsx` foi a troca do cabeçalho, não comportamento.**
> No PR da decisão D2 ("fica a v2") o cabeçalho passou de `@/Components/shared/PageHeader` para o canon
> `@/Components/PageHeader` (ADR 0409): mesmo título, mesma descrição e os mesmos botões, com `icon`→`leading`,
> `description`→`subtitle` e `action`→`actions`. Nenhum handler, prop de dado ou UC mudou; nenhum UC foi reexecutado
> por este bump, que significa *trio reconciliado com a tela nesta data* (mesmo tratamento do #7224 abaixo).

> ℹ️ **`last_run` 2026-08-25 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.v2.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/kb/Index.v2.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de uso — /kb (KB Unificado tri-pane · DADO REAL)

> **Status por UC:** ✅ passa (provado por teste verde) · 🧪 em teste (Pest/Vitest escrito ou a criar, aguarda run verde CT100) · ⬜ não verificado · ❌ quebrou (medido) · ⚠️ contrato pendente de decisão/backend.

> Derivados do charter `Index.v2.charter.md` **v4** (Goals §4 + Non-Goals §5 + Anti-hooks §6 + "Como se prova" §8) + protótipo Cowork `kb-page.jsx`. Persona principal: Wagner / governança (1440px). Secundária: Larissa / balcão (1280px).
>
> **Onde os números vivem (lei "fato derivado não se restateia" — proibicoes.md §5, 2026-07-17):** este contrato **NÃO guarda contagem de acervo**. O dono do número é `kb_nodes` (a query), e o recibo datado mora no **charter §3** (medição 2026-07-17). Quando um critério precisa de um fato medido, ele aponta pra lá ou carrega recibo próprio (query + resultado + data + sistema). Não invente aqui um total que o banco sabe melhor.

> **Contexto de maturidade (âncora honesta, 2026-07-17):** `/kb/v2` (`kb.v2`) e o alias `/sops` (`sops.index`) roteiam pra `KbController@indexV2` (`Modules/KB/Http/routes.php`), que serve **kb_nodes reais** classificados (`usingMock = !props.nodes` → **false**). UC-01..05 blindam o contrato da rota (auth+permissão · render · read-only · sem side-effects · **Tier 0 forte** — V5 serve nodes e isola biz=99). UC-06 (fallback mock) **revogado** com o Controller. UC-07/08 travam client-side (localStorage · atalhos). **UC-13** surface o drift doc↔código (5º quadrante + badge, Fase #5) — backend contratado (V7), lados visuais em smoke/visual. UC-09/10/11/12 = dívida/backlog (cor crua · toasts · indicador de empresa · categoria vazia). **UC-14** liga o **leitor do corpo** (2026-07-29): o corpo vem por **JOIN** em `GET /kb/nodes/{slug}` (endpoint que já existia — faltava o consumidor no `.tsx`), renderizado como markdown e **read-only por construção** (`body_blocks` segue NULL; `PUT` em bridge devolve 422).

> ℹ️ **`last_run` 2026-07-29 → 2026-08-25 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.v2.tsx` foi **comentário de ponteiro de design**: a linha citava um
> caminho de protótipo que não existe mais no repo, e passou a citar o vivo (ou a declarar a
> ausência com data). Zero JSX, zero handler, zero prop, zero copy alterada — `git diff --numstat`
> do PR não tem uma linha sequer fora de comentário. **Nenhum UC desta tela foi reexecutado nem
> revalidado**; o bump é o que o campo significa na prática (*trio reconciliado com a tela nesta
> data*), não afirmação de re-run.
---

## UC-KBV2-01 — Rota viva exige autenticação
Status: 🧪 (`Modules/KB/Tests/Feature/KbIndexV2ContractTest.php` — V1/V1b, GET anônimo redireciona login)
Um visitante não autenticado que abre `/kb` ou `/sops` é barrado pela stack middleware canônica (`auth`) — nunca vê o conteúdo. Âncora: rotas KB com middleware `['web', 'SetSessionData', 'auth', ...]`; ADR 0093 (nada exposto sem sessão).
**Pronto quando:** GET anônimo em `/kb` e `/sops` retorna redirect (302) OU 401/403 — nunca 200 nem 500.

## UC-KBV2-02 — Renderiza o componente Inertia kb/Index.v2
Status: 🧪 (`KbIndexV2ContractTest.php` — V2/V2b/V2c, component + rota nomeada + 302) + `tests/Browser/KB/KbIndexBrowserTest.php` (no navegador, com axe; step advisory do `visual-regression.yml`)
Wagner autenticado (biz=1) abre `/kb` e recebe a página Inertia `kb/Index.v2` (tri-pane). Desde 2026-12-17 ([W]: *"Fica a v2"*) `/kb/v2` e o atalho `/sops` são 302 para `/kb` e levam a query junto. Âncora: charter `component: kb/Index.v2.tsx` + rotas `kb.index`, `kb.v2` e `sops.index`.
**Pronto quando:** `/kb` responde 200 com `assertInertia(component == 'kb/Index.v2')`; `Route::has('kb.v2')` e `Route::has('sops.index')` são true; `/kb/v2` e `/sops` respondem 302 para `/kb`, e `/kb/v2?category=fiscal&q=nfe` vai para `/kb?category=fiscal&q=nfe`.

## UC-KBV2-03 — GET é read-only (não muta estado)
Status: 🧪 (`KbIndexV2ContractTest.php` — V3, nenhuma escrita no render)
Abrir a tela é leitura pura: nada é escrito no banco no render. Âncora: charter §6 Anti-hook "NUNCA escrever no banco ao abrir a tela".
**Pronto quando:** o count de `kb_nodes` (e de `kb_node_versions`) é idêntico antes e depois do GET `/kb`.

## UC-KBV2-04 — Abrir a tela não dispara Jobs nem IA
Status: 🧪 (`KbIndexV2ContractTest.php` — V4, `Queue::fake()` sem push)
Renderizar `/kb` não enfileira nenhum Job e não chama Brain B/Sonnet — a IA RAG só roda na ação explícita "Perguntar ao KB". Âncora: charter §6 "NUNCA disparar Jobs, e-mail, WhatsApp ou IA ao abrir".
**Pronto quando:** com `Queue::fake()`, GET `/kb` resulta em `Queue::assertNothingPushed()`.

## UC-KBV2-05 — Tier 0: governança de um business NUNCA vaza pra outro
Status: 🧪 (prova FORTE — `KbIndexV2ContractTest.php` V5: com o Controller `indexV2`, o payload TEM `nodes.data` e o nó de biz=99 NÃO aparece; global scope isola, não "por construção". + `CrossTenantIsolationTest.php` R5 no modelo. Aguarda run verde CT100)

> **Reforço 2026-07-17 (era ⬜ "passa por construção"):** a V5 do `KbIndexV2ContractTest` (`:139-141`) confessa que passa *"por construção"* — render mock não serve dado, então biz=99 não aparece **porque nada aparece**. Isso não prova isolamento; prova tela vazia. A prova FORTE não depende do render: mora no **global scope de `KbNode`** (`BelongsToBusinessTrait::bootBelongsToBusinessTrait` → `addGlobalScope('business_id', ...)`, ADR 0093 Tier 0), e é medível **hoje** independente do Controller.

O KB é multi-tenant real. Duas direções, ancoradas em **fato medido** (recibo 2026-07-17, `kb_nodes` @ CT 100 `oimpresso-mcp`, biz=1; ver charter §3):
- **(a) Piso já provado no modelo:** nó de outro tenant não é lido. `CrossTenantIsolationTest.php` "blocks kb_node read across businesses (R5)" seeda nó em **biz=99** e prova `KbNode::all()->toHaveCount(0)` atuando como biz=1 (+ 404 no HTTP). **NUNCA biz=4** (ROTA LIVRE prod) — só biz=99 fictício.
- **(b) Direcional de governança (a criar):** o eixo `Governança` (`type = adr`) é 100% de biz=1. Fato de prod: **adr em biz=1 = 498 · adr em biz=4 = 0** (recibo 2026-07-17). O teste seeda `type=adr` em biz=1, atua como **biz=99** e prova `KbNode::where('type','adr')->count() === 0` — Larissa nunca enxerga um ADR do projeto. (A medição real usa biz=4; o teste usa biz=99 pra respeitar ADR 0101.)
- **(c) Payload (CUMPRIDO 2026-07-17):** o Controller `indexV2` chegou. A V5 agora asserta `has('nodes.data')` (o payload serve nós reais) **e** que o slug/título de biz=99 NÃO está lá — a prova forte que antes passava "por construção" agora morde um payload scopado de verdade.

**Pronto quando:** (a) `KbNode::all()` atuando como biz=1 não inclui nó seedado em biz=99 (verde); (b) atuando como biz=99, `KbNode::where('type','adr')->count()` é 0 com ADR seedado só em biz=1; (c) ✅ com Controller vivo (V5), o payload de biz=1 TEM `nodes.data` e NÃO contém slug/título de biz=99.

## ⚰️ UC-KBV2-06 (Fallback mock) — REVOGADO 2026-07-17
O Controller `indexV2` landou (charter §8-bis passo 2), então a tela NÃO cai mais em mock:
`usingMock = !props.nodes` é `false`. A V6 antiga assertava `missing('nodes')` — que agora seria
**falso**. Revogado no MESMO commit do Controller (a regra prevista). O teste `KbIndexV2ContractTest`
V6 foi reescrito pra provar o OPOSTO: a tela serve `nodes`+`categories`+`business` reais. **Não é
mais um UC ativo** — fica esta lápide (o heading acima NÃO começa com `## UC-` pra não contar no
casos-gate G-2; a numeração 06 fica aposentada, não reusada).

## UC-KBV2-07 — Persistência client-side é localStorage prefixado
Status: 🧪 (`tests/kbIndexV2Client.spec.tsx` — prefixo `oimpresso.kb.` + sobrevive remount + zero sessionStorage; aguarda run verde CT100)
Favoritos, recentes e categorias expandidas persistem via `localStorage` prefixado `oimpresso.kb.*` (nunca `sessionStorage`). Chaves reais medidas: `oimpresso.kb.favs.v1` · `oimpresso.kb.recent.v1` · `oimpresso.kb.paths.v1` (`_lib/useKbFavorites.ts:12 (verificado@d4afe95)` · `useKbRecent.ts:9 (verificado@d4afe95)` · `useKbPathProgress.ts:14 (verificado@d4afe95)`). O contrato travado é o **prefixo** `oimpresso.kb.`, não o sufixo (que é versionamento interno).
**Pronto quando:** favoritar + reload mantém o favorito; as chaves são prefixadas `oimpresso.kb.` e `sessionStorage` fica intocado.

> ⚠️ **NÃO é contrato estável (2026-07-16):** existe favorito **server-side real e não usado** — `routes.php:100 (verificado@d4afe95)` → `KbFavoriteController@toggle` grava `kb_favorites` com `business_id` (cross-device, por tenant). O docblock do hook (`useKbFavorites.ts:6-8 (verificado@d4afe95)`) declara o localStorage como **temporário**. Este UC trava uma decisão da era-mock (favorito device-local); **não o use como argumento pra não migrar** pro server-side. Quando [W] decidir o destino da V2 (D2 §7 do charter), este UC é reescrito junto.

## UC-KBV2-08 — ⌘K/Esc (teste) + tri-pane a 1280px sem scroll (manual)
Status: 🧪 (`tests/kbIndexV2Client.spec.tsx` — ⌘K/Ctrl+K abre paleta, Esc fecha, "/" foca busca, controles-negativos; aguarda run verde CT100) + `tests/Browser/KB/KbIndexBrowserTest.php` (a parte "1280px sem scroll" deixou de ser manual; step advisory do `visual-regression.yml`)
A 1280px o layout tri-pane (sidebar + lista + leitor) não gera scroll horizontal; `⌘K`/`Ctrl+K` (ou `/`) abre o CommandPalette; `Esc` fecha o leitor. 0 erros no console. Âncora: charter §4 Goals 4 e 8.
**Pronto quando:** ⌘K/Ctrl+K abre a paleta e Esc fecha (automatizado, com controle-negativo: `k` sem modificador NÃO abre, letra não dispara digitando em input); screenshot 1280px sem barra horizontal + console limpo (**manual/browser** — jsdom não tem layout engine; dividido em vez de fingir).

## UC-KBV2-09 — Tokens semânticos, zero cor crua (dívida — juiz é o `ui:lint`)
Status: ❌ (medido 2026-07-16 — a V2 VIOLA: 68 ocorrências de cor crua absorvidas no baseline do `ui:lint`)
A V2 deveria usar só tokens semânticos Cockpit V2 (`text-primary`, `text-muted-foreground`, `border-border`) + ícones lucide — nenhum `bg-(blue|red|green)-N` cru. Âncora: charter §6 "NUNCA usar cor crua (`bg-blue-100`) no lugar de token".
**Pronto quando:** `php artisan ui:lint --path=resources/js/Pages/kb` reporta 0 violações R1 (cor crua) e R3 (emoji) nos arquivos da V2 — hoje reporta 68 R1 (`NodeReader` 22 · `BlockRenderer` 18 · `NodeList` 8 · `HealthPanel` 8 · `TroubleshooterDialog` 8 · `KbFavStar` 2 · `CategorySidebar` 1 · `PathsDialog` 1).

> **Dono do contrato = mecanismo que JÁ existe** (`app/Console/Commands/UiLintCommand.php`, ratchet **required** `UI Lint ratchet vs baseline (LEI)`; as 68 estão fotografadas em `config/ui-lint-baseline.json` — não pode PIORAR). Por isso este UC **NÃO** ganha teste próprio: seria régua paralela ao juiz consolidado (proibicoes.md §5, "gate redundante com régua consolidada"). Fechá-lo = decisão de design de [W] (D4 §7 do charter, gate visual ADR 0114, pendente desde 2026-05-16), não escolha de agente.

## UC-KBV2-13 — Drift doc↔código surfacado (5º quadrante + badge) · Fase #5
Status: 🧪 (`KbIndexV2ContractTest.php` V7 — payload carrega `code_drift_state` scopado; Tier 0 biz=99 não vaza. Aguarda run verde CT100. Lados client-side (b)/(c) = smoke/visual.)
O sinal `kb_nodes.code_drift_state` (veredito do `kb:drift-detector` — Fase A1/A2, PRs [#4715](https://github.com/wagnerra23/oimpresso.com/pull/4715)/[#4720](https://github.com/wagnerra23/oimpresso.com/pull/4720)) sai do log e aparece na tela: **(a)** 5º quadrante do `HealthPanel` — *"Cita código que sumiu no git"* — agrupa os nós com `code_drift_state != null`, mostrando o(s) path(s) quebrado(s) + quando foi detectado (`checked_at`); **(b)** badge *"cita código removido"* no header do `NodeReader` quando o nó aberto tem `refs`. Ambos só LEEM o que já vem no payload (`indexV2` serve `select *` → o campo já viaja; **nenhuma** mudança de Controller) — zero escrita, zero Job. Âncora: charter `Index.v2.charter.md` **v5** §4 Goal 11 + §6 Anti-hook *"NUNCA afirmar drift sem `checked_at`"* + §8.
**Pronto quando:** (a) o payload de biz=1 com nó driftado carrega `code_drift_state.refs[].path` **e** o nó driftado de biz=99 NÃO aparece (Tier 0 — V7, ADR 0093); (b) o quadrante só renderiza quando há drift (nunca *"— nenhum —"*, nunca afirma *"código ok"* — `null` = sem drift OU nunca checado); (c) o badge do `NodeReader` aparece só quando o nó aberto tem `refs`. (b)/(c) = client-side, cobertos por smoke/visual (jsdom não tem layout engine — dividido, não fingido).

## UC-KBV2-14 — O leitor mostra o CORPO do documento canônico (JOIN), sem torná-lo editável
Status: 🧪 (`Modules/KB/Tests/Feature/KbNodeBodyReaderTest.php` — L1 corpo via JOIN · L2 invariante intacta + PUT 422 · L3 Tier 0 biz=99 → 404 · L4 auth. Aguarda run verde CT100.)

Wagner abre um ADR na lista e **lê o documento inteiro** no painel direito — não o excerpt truncado. O corpo **não vem** de `kb_nodes`: o `KbBridgeFromMcpJob` mantém `body_blocks = NULL` + `is_editable = false` (invariante Tier 0, declarada 3× no job e validada pelo `KbNodeObserver` — [ADR 0061](../../../memory/decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md): doc do git não vira editável no app, senão vira segunda fonte da verdade contra o repositório). O texto vem por **JOIN** com `mcp_memory_documents.content_md`, servido pelo endpoint que **já existia e ninguém chamava**: `GET /kb/nodes/{slug}` → `KbNodeController@show` (contrato em [`NodeReader.charter.md`](_components/NodeReader.charter.md) Goal 2). O que faltava era o **consumidor**: `NodeReader` renderizava um placeholder *"virá com Agent A (ONDA 1)"* — medido 2026-07-29, **21 de 21** menções a `/kb/nodes` em `resources/js/` eram comentário/doc, **zero** `fetch`. Agora `_lib/useKbNodeBody.ts` busca sob demanda e o `BridgeBody` renderiza markdown (GFM — o corpus é cheio de tabela). Rota **nova não foi criada**: um segundo endpoint pro mesmo dado seria 2º oráculo ([proibicoes.md §5](../../../memory/proibicoes.md), "duplica régua consolidada").

**Pronto quando:** (a) `GET /kb/nodes/{slug}` de nó bridgeado devolve `content_md` **igual** ao markdown do doc canônico (igualdade estrita — não "tem a chave", não o excerpt) + `github_url` apontando pro `git_path`; (b) depois de servir o corpo, o nó **continua** `body_blocks IS NULL` e `is_editable = 0` no banco, e `PUT /kb/nodes/{slug}` devolve **422 `NODE_NOT_EDITABLE`** sem alterar o título; (c) Tier 0 — atuando como biz=1, o corpo de um nó de **biz=99** devolve **404** e o conteúdo secreto não aparece na resposta ([ADR 0093](../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)); (d) anônimo não recebe 200; (e) documento com `:`, `/` ou `.` no nome (`charter:Jana/Painel`) abre e re-verifica como os outros, com o mesmo isolamento (L7 e L8; a URL em `tests/js/kb-node-body-url.test.ts`) — até 2026-12-30 a rota recusava esses nomes e 521 dos 2.605 documentos da WR2 davam erro ao abrir. Lados client-side (skeleton de carregamento · erro explícito · "documento sem corpo indexado" · link "Ver no GitHub") = smoke/visual — jsdom não tem layout engine, e o `fetch` é do browser.

### 🧾 Recibo — o endpoint já respondia; faltava o consumidor (medição em PRODUÇÃO)

| campo | valor |
|---|---|
| **sistema medido** | `https://oimpresso.com/kb/v2` + `GET /kb/nodes/{slug}`, sessão logada [W] (biz=1), via browser MCP |
| **quando** | 2026-07-29 |
| **o que a TELA mostrava** | placeholder literal *"Endpoint `/kb/nodes/…` completo virá com Agent A (ONDA 1)"* + **"Sem conteúdo ainda."** + excerpt de **403** chars |
| **o que o ENDPOINT respondia** | **HTTP 200** · `content_md` = **6.933 chars** (17× o excerpt) · `github_url` resolvido · `tem_tabela_gfm: true` |
| **invariante no mesmo payload** | `node.is_editable = false` · `node.body_blocks = null` — intacta |
| **console** | 0 erros |

> Duas leituras que este recibo trava: **(1)** o gap nunca foi de backend — era o `.tsx` não chamar o que já existia (por isso rota nova seria 2º oráculo); **(2)** o corpus real **tem tabela GFM**, então o renderer precisa de `remark-gfm` — o `SimpleMarkdown` de `@/Components/shared` (sem tabela) renderizaria a tabela como parágrafo. O recibo envelhece à vista: se a data incomodar, **re-rode**, não edite o número.

> ⚠️ **Efeito colateral consciente, declarado:** `KbNodeController@show` incrementa `reads_count` (é o contrato do `NodeReader.charter.md` Goal 2 — *"incrementa reads_count atomic"*). Abrir um **nó** escreve essa métrica; abrir a **tela** (`GET /kb/v2`) continua sendo leitura pura (UC-KBV2-03, intacto). Por isso o hook tem debounce de 250ms + `AbortController`: navegar com `j`/`k` não infla a métrica com nós que só passaram de raspão.

## UC-KB-02 — O conteúdo respeita o mesmo escopo que a lista `[must][T0]`
Status: 🧪 (`Modules/KB/Tests/Feature/KbNodeBodyReaderTest.php` — I2 `admin_only` · I2b `scope_required`. Aguarda run verde na lane kb-pest.)

Veio da tela antiga (`kb/Index.casos.md`, removida em 2026-12-17 com a decisão D2 "fica a v2"), com o **mesmo id e a mesma marca crítica**: a regra de acesso não sai com a tela. Na v2 o corpo de um documento canônico chega por nó-ponte (`kb_nodes.source_doc_id` → `mcp_memory_documents`), então a regra é a do **documento de origem**: um documento `admin_only`, ou com `scope_required` que o usuário não tem, é barrado por `McpMemoryDocument::scopeAcessiveisPara`. Até 2026-12-17 a v2 **não** repetia esse filtro — nem a lista (`KbArticleService::buildListQuery`) nem o leitor (`KbNodeController@show`), que devolvia o `content_md` do documento a qualquer um com a permissão do módulo. Agora os dois passam por `KbNode::scopeAcessivelPara`, que delega ao escopo do documento; artigo sem documento de origem não é afetado.

**Pronto quando:** para um nó-ponte cujo documento é `admin_only`, ou pede `scope_required` que o usuário não tem, (a) o nó **não aparece** na lista de `GET /kb` e (b) `GET /kb/nodes/{slug}` **não entrega o corpo** — o texto sensível não sai na resposta. O contrato é *"o conteúdo não aparece"*, não *"a resposta é 404"*: hoje é 404, mas 403 ou payload filtrado satisfariam igualmente.

## UC-KBV2-15 — Trilhas e troubleshooter vêm da empresa, nunca de exemplo `[must][T0]`
Status: 🧪 (`Modules/KB/Tests/Feature/KbIndexV2ContractTest.php` — V8. Aguarda run verde na lane kb-pest.) + `tests/Browser/KB/KbIndexBrowserTest.php` (no navegador, com axe; step advisory do `visual-regression.yml`)

Até 2026-12-22 o diálogo de **Trilhas** caía em `MOCK_PATHS` e o **Troubleshooter** usava `MOCK_TROUBLESHOOTERS` sempre: em produção a empresa via trilhas e árvores de uma gráfica que não existe. Agora `KbController@indexV2` manda `paths` e `decision_trees` da empresa ativa (escopo do `BelongsToBusinessTrait`, [ADR 0093](../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)) como props **adiadas** (`Inertia::defer`), e a tela usa só isso. Atende [US-KB-004](../../../memory/requisitos/KB/SPEC.md) e [US-KB-005](../../../memory/requisitos/KB/SPEC.md) na leitura; criar e editar trilha/árvore segue fora (charter §5).

**Pronto quando:** (a) o primeiro pedido de `GET /kb` não traz `paths` nem `decision_trees` (adiadas); (b) o pedido adiado traz só as **publicadas** da empresa — trilha com os passos e o nó de cada passo, árvore com os passos em ordem; (c) nada de outra empresa (teste: empresa 98 vê a sua, a da 99 não aparece) e rascunho não aparece; (d) na tela, enquanto a prop não chegou o diálogo diz *"Carregando…"*, e sem dado diz que a empresa ainda não tem trilha/troubleshooter — nunca cai em exemplo (`MOCK_*` só vale fora do controller, `usingMock`).

## UC-KBV2-10 — Nenhuma ação afirma sucesso sem gravar; nenhum botão que não abre nada `[must]`
Status: 🧪 (`tests/js/kb-index-v2-honestidade.test.tsx` — describe UC-KBV2-10, 6 casos; roda no job *Frontend / Vite build* do `ci.yml`.) + `tests/Browser/KB/KbIndexBrowserTest.php` (no navegador, com axe; step advisory do `visual-regression.yml`)

Desde 2026-12-29 ([W]: *"Esconder"*), Resumir IA, Histórico, Apresentar, Imprimir SOP, Editar e Grafo também não aparecem: só respondiam "em breve". Cada um volta com a função dele; a página `/kb/graph` segue no ar pelo endereço.

Até 2026-12-22 quatro ações respondiam `toast.success` sem gravar nada (voto útil, voto desatualizado, re-verificar, anexar à OS), e "Perguntar ao KB" e "Novo SOP" mudavam estado sem abrir diálogo nenhum (charter §6 Anti-hook). Agora: **re-verificar** chama `POST /kb/nodes/{slug}/reverify` (`kb.nodes.reverify`), só para quem tem `kb.write`, e diz sucesso só depois do 2xx — em erro, diz que nada foi gravado. **Voto** e **anexar à OS** não aparecem enquanto não houver backend (o `NodeReader` esconde o botão sem handler). **Perguntar ao KB**, **Novo SOP** e os atalhos `a`/`n` ficam fora até a decisão B9 de [W] (quais vistas do protótipo entram). Os "em breve" (resumo IA, apresentar, imprimir, histórico, editar) seguem como `toast.info` — avisam, não afirmam.

**Pronto quando:** com `can.write` e `can.ai_ask` verdadeiros, o cabeçalho não tem "Perguntar ao KB" nem "Novo SOP"; o leitor não tem Útil/Desatualizado/Anexar a OS e tem Re-verificar; clicar faz POST na rota real e o sucesso só aparece com resposta 2xx; resposta 500 → erro, nunca sucesso; sem `kb.write`, Re-verificar não aparece.

## UC-KBV2-11 — "Buscando em «empresa»" ao lado da busca (NOVO-A)
Status: 🧪 (`tests/js/kb-index-v2-honestidade.test.tsx` — describe UC-KBV2-11. O nome vem de `business.name`, que o `indexV2` já injeta — V6 do `KbIndexV2ContractTest`.) + `tests/Browser/KB/KbIndexBrowserTest.php` (no navegador, com axe; step advisory do `visual-regression.yml`)

[W] 2026-07-17: *"qual KB que o cliente está filtrando? isso deveria estar ao lado do buscar."* Rótulo de **leitura** ao lado da busca, lido de `props.business.name` (empresa ativa da sessão). Não é seletor: a troca de empresa vive no `CompanyPicker` da Sidebar (charter §2-bis/§6).

**Pronto quando:** a tela mostra "Buscando em «nome da empresa»" e não renderiza nenhum seletor de empresa (`combobox`).

## UC-KBV2-12 — Categoria sem documento não aparece na lateral (NOVO-B)
Status: 🧪 (`tests/js/kb-index-v2-honestidade.test.tsx` — describe UC-KBV2-12; conta o que está **renderizado** na lateral, não a prop.) + `tests/Browser/KB/KbIndexBrowserTest.php` (no navegador, com axe; step advisory do `visual-regression.yml`)

Categoria seeded mas vazia para a empresa ativa prometia conteúdo que o escopo de empresa nunca libera (charter §6). `CategorySidebar` agora filtra `count > 0` antes de renderizar; "Tudo" sempre fica. Com o `category_id` NULL na quase totalidade dos nós (charter §3), a lateral pode mostrar só "Tudo" — é o comportamento certo, não um defeito.

**Pronto quando:** com uma categoria com documento e outra sem, a lateral mostra a primeira e "Tudo", e não mostra a vazia.

## UC-KBV2-16 — A lista cobre o acervo inteiro da empresa `[must]`
Status: 🧪 (`Modules/KB/Tests/Feature/KbIndexV2ContractTest.php` — V9, 2.005 nós na empresa 98 · `tests/js/kb-index-v2-honestidade.test.tsx` — describe UC-KBV2-16. Aguarda run verde.)

Até 2026-12-29 o `indexV2` mandava só os 2.000 nós atualizados por último. Como filtro, `⌘K`, contagens e painel de saúde são calculados sobre o que chegou, documento mais antigo não aparecia em lugar nenhum, sem aviso (US-KB-008).

**Pronto quando:** (a) com mais de 2.000 nós, o mais antigo da empresa chega à tela, e nenhum de outra empresa; (b) a lista desenha em blocos de 100, mas conta e filtra todos; (c) se o servidor tiver mais nós do que mandou, a tela diz quantos a lista cobre.

## UC-KBV2-17 — O manual do Essenciais abre na `/kb` com tabela, código e quebra de linha
Status: 🧪 (`tests/js/kb-blocos-manual.test.tsx` — describe UC-KBV2-17; a conversão é provada em `Modules/KB/Tests/Feature/KbOrganizarTest.php`, na lane `kb-pest`.)

**Pronto quando:** a tabela tem cabeçalho e linhas, o código aparece como texto com o recuo original, e o parágrafo mantém as quebras de linha.

## UC-KBV2-18 — A lateral é enxuta e o texto aparece sem marcas de markdown
Status: 🧪 (`tests/js/kb-tela-limpa.test.tsx` — describe UC-KBV2-18.)

[W] 2026-12-29: *"diminuir os atalhos (ocupa muito)"*.

**Pronto quando:** (a) os atalhos ocupam uma linha e abrem ao clicar, só com teclas que funcionam; (b) aparecem 8 etiquetas, o resto em "Ver mais", e a que filtra nunca some; (c) título e prévia vêm sem crase, `#` ou `**`, a prévia não repete o título e o corpo aberto não o mostra duas vezes.

## UC-KBV2-19 — Com os níveis ligados, a equipe abre a `/kb` só para ler
Status: 🧪 (`Modules/KB/Tests/Feature/KbLeituraDaEquipeTest.php` — UC-KBV2-19 · `tests/js/kb-index-v2-honestidade.test.tsx`.)

[W] 2026-12-29: a equipe lê os manuais, o nível interno lê também os documentos, e só quem gerencia edita e apaga.

**Pronto quando:** (a) `kb.view` ou o nível interno abre a tela na empresa que ligou `kb.niveis_de_acesso`, e em nenhuma outra; (b) o documento interno não aparece na lista, na busca nem pelo endereço (404) para a equipe; (c) toda rota que grava, o histórico, as trilhas, as árvores e as ligações respondem 403 a quem só lê; (d) o menu mostra a `/kb` só a quem a rota deixa entrar; (e) "Trilhas" e "Troubleshooter" somem para quem só lê.

## Rastreabilidade UC → CU (SDD §6)

> Liga cada caso desta tela ao caso de uso do [SDD do módulo](../../../../memory/requisitos/KB/SDD-tela-kb-unificado-v1.0.md) (v1.1, 2026-12-28).
> Não muda nenhum UC acima; só declara de qual CU ele é prova.

| UC | CU do SDD | US do SPEC |
|---|---|---|
| UC-KBV2-02 | CU-KB-01 | US-KB-001 |
| UC-KBV2-12 | CU-KB-01 | US-KB-001 |
| UC-KBV2-16 | CU-KB-01 | US-KB-008 |
| UC-KBV2-18 | CU-KB-01 | US-KB-001 |
| UC-KBV2-11 | CU-KB-01 | US-KB-001 |
| UC-KBV2-05 | CU-KB-02 | US-KB-001 |
| UC-KB-02 | CU-KB-02 | US-KB-001 |
| UC-KBV2-19 | CU-KB-02 | US-KB-016 |
| UC-KBV2-14 | CU-KB-03 | US-KB-001 |
| UC-KBV2-17 | CU-KB-03 | US-KB-015 |
| UC-KBV2-01 | CU-KB-08 | US-KB-001 |
| UC-KBV2-03 | CU-KB-08 | US-KB-001 |
| UC-KBV2-04 | CU-KB-08 | US-KB-001 |
| UC-KBV2-07 | CU-KB-10 | US-KB-001 |
| UC-KBV2-08 | CU-KB-10 | US-KB-001 |
| UC-KBV2-09 | CU-KB-10 | US-KB-001 |
| UC-KBV2-15 | CU-KB-11 | US-KB-004 |
| UC-KBV2-15 | CU-KB-12 | US-KB-005 |
| UC-KBV2-07 | CU-KB-13 | US-KB-001 |
| UC-KBV2-13 | CU-KB-14 | US-KB-010 |
| UC-KBV2-10 | CU-KB-14 | US-KB-010 |
---

> **Decisão pendente (metabolismo — charter §7):**
> `Index.v2` é **viva mas incompleta**: roteada por 2 caminhos com auth real (UC-01..04 verdes), porém **sem Controller** (`indexV2`) e **sem classificador `auto_match`** — roda mock-only. Dois bloqueadores medidos (charter §3, 2026-07-17): (1) **1.412 de 1.415 nós com `category_id` NULL** → filtro `n.category_id === cat.id` (`Index.v2.tsx:147 (verificado@d4afe95)`) vem vazio pra biz=1; (2) **`auto_match` tem ZERO leitores em PHP** (`KbBridgeFromMcpJob.fill()` não seta `category_id`; só seeders setam) → falta o **classificador**, gated na decisão **D6** (template de categorias por vertical — **ABERTA**, [W] decide). A equipe documenta o trio + especifica o classificador; **não** o implementa aqui.
>
> **Ordem de promoção (charter §8-bis, o dado antes do render):** (1) classificador `auto_match`→`category_id` + backfill dos 1.412 + fix `KbArticleService:49` (slug↔int) → (2) Controller `indexV2` **+ revogar UC-06 no mesmo commit** → (3) corrigir os 4 toasts (UC-10) → (4) cores→tokens (UC-09, D4) → (5) contratar no visreg 1× no estado final + F1.5 [W] + **R1 smoke real com screenshot** (a ordem termina em "abrir a tela e ver", não em "cores"). Enquanto indefinido, estes UCs blindam o piso da rota viva (auth + read-only + sem side-effects + Tier 0) e registram a dívida de dado real à vista.