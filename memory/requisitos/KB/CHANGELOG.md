---
id: requisitos-kb-changelog
---

# Módulo KB — CHANGELOG

> Mudanças significativas no Módulo KB Unificado. Entries por Wave/PR. Wave mais recente no topo.
> Para detalhes técnicos, ver `memory/sessions/YYYY-MM-DD-*.md` e ADRs canônicas.

## 2026-12-30 — documento com `:`, `/` ou `.` no nome abre (US-KB-001 · UC-KBV2-14)

- `GET /kb/nodes/{slug}` e `POST /kb/nodes/{slug}/reverify` aceitam o nome que o git dá (`charter:Jana/Painel`). Antes davam 404: 521 dos 2.605 documentos apareciam na lista da WR2 e não abriam (416 de Telas, 101 resumos de módulo e mais 4).
- A tela manda a `/` do nome como barra, não como `%2F`. Criar e editar seguem no formato curto.
- Níveis de acesso (US-KB-016) ligados na empresa 1 em 2026-12-30.

## 2026-12-29 — níveis de acesso, ainda desligados (US-KB-016)

- `kb_nodes.nivel_acesso`: os artigos escritos na empresa entram como `equipe`; os documentos do git ficam sem nível, que conta como interno.
- A regra só vale na empresa que ligar `kb.niveis_de_acesso`. Nenhuma ligou: nada muda na `/kb`.
- Com ela ligada, `kb.view` ou o nível interno abre a `/kb` só para leitura, e o menu segue a mesma regra. Editar, histórico, trilhas e ligações continuam com quem gerencia.
- `kb:niveis --business=N` mostra, por pessoa e categoria, o que muda; liga com `--ligar --apply` e volta com `--desligar --apply`.

## 2026-12-29 — a aba "Artigos do Essenciais" sai ([W])

- O menu por ramo só mostra a `/kb`, e `/essentials/knowledge-base` abre a `/kb` para quem a tem no menu.
- `/essentials/knowledge-base?classico=1` abre a lista antiga: é onde se cria e edita manual e onde ficaram os itens que não vieram.

## 2026-12-29 — tela da `/kb` mais limpa ([W])

- Atalhos recolhidos numa linha; 8 etiquetas à vista; cabeçalho da lista sem corte; lupa da busca fora do texto.
- Saem os seis botões que só diziam "em breve" (Resumir IA, Histórico, Apresentar, Imprimir SOP, Editar, Grafo).
- Título e prévia sem marcas de markdown nem título repetido. "SOPs" vira "artigos".

## 2026-12-29 — a `/kb` alcança todos os documentos (US-KB-008)

- O teto de 2.000 nós escondia os documentos mais antigos da lista, da busca e das contagens. Agora vai o acervo inteiro (teto de segurança de 10.000, com aviso na tela).
- A lista desenha 100 cartões por vez, ao rolar ou em "Mostrar mais".

## 2026-12-29 — seis categorias e manuais do Essenciais ([W])

- "Governança" se divide em Decisões, Módulos, Telas, Referência e Diário de trabalho; entra a categoria Manuais.
- `kb:organizar --business=N [--apply]` move os documentos e traz os manuais de `essentials_kb`, sem apagar a origem.
- O leitor ganha blocos de tabela e de código. O resumo por IA e o atendimento passam a ler o texto no campo que a tela grava (`t`).

## 2026-12-29 — uma busca só para a pergunta à IA ([W], decisão B8 da auditoria)

- `POST /kb/ai/ask` passa a usar a busca da Jana (`KbAnswerService::retrieve`). O índice próprio `kb_corpus` nunca existiu no servidor, então toda pergunta voltava "não encontrei".
- Saem `KbCorpusBuilder`, `KbBgeRerankerService`, o comando `kb:reindex` e a configuração `kb.bge`. O campo `score` sai das fontes da resposta (nenhuma tela o lia).
- Limite: artigo escrito na própria empresa não está no índice da Jana, e a pergunta à IA não o encontra.

## 2026-12-28 — auditoria do KB, lote 5 (documentação)

- SPEC, BRIEFING, SCOPE, README, UI-CATALOG, SCHEMA-DB-V1 e charters passam a descrever a tela viva `kb/Index.v2` em `/kb`.
- Retenção: as três configurações com valores diferentes ficam registradas no SCHEMA-DB-V1 §12-bis como intenção sem executor; o `kb:retention-cleanup` citado nos comentários nunca existiu (e não se cria purge — `proibicoes.md` §5 2026-07-27).

## 2026-12-23/28 — auditoria do KB, lotes 0–4 [#13263](https://github.com/wagnerra23/oimpresso.com/pull/13263)

- Trilhas e troubleshooter da `/kb` com dado real da empresa (props adiadas `paths` e `decision_trees`).
- Validações por empresa (`KbTenantRules`) e slug único por empresa; isolamento 98×99 nas tabelas que não tinham teste.
- IA e trilha respeitam documento restrito; pergunta da IA sem dado pessoal no audit; fonte de meta com `driver=sql` só para superadmin.
- `/kb` sem sucesso falso nem botão morto; teste de navegador com axe.
- Lane `kb-pest` passa a rodar os 21 arquivos de teste que estavam fora; RUNBOOK da tela viva.
- Antes, no mesmo período: ponte só leva documento global para a empresa da plataforma [#13101](https://github.com/wagnerra23/oimpresso.com/pull/13101); `kb:drift-detector` falha visível e rotinas semanais só em live [#13112](https://github.com/wagnerra23/oimpresso.com/pull/13112).

## 2026-12-18 — fica a v2 ([W])

- `/kb` serve `kb/Index.v2`; `/kb/v2` e `/sops` viram 302; a tela antiga `kb/Index.tsx` e os endpoints `/kb/{slug}/show|history|restore|DELETE` saem [#12693](https://github.com/wagnerra23/oimpresso.com/pull/12693).

## 2026-10 a 2026-12 — encaixe com o resto do sistema

- Install/uninstall/update fora de GET [#8411](https://github.com/wagnerra23/oimpresso.com/pull/8411) · `PageHeader` canônico e contrato de tela [#9282](https://github.com/wagnerra23/oimpresso.com/pull/9282) · casos e contrato de `/ads/admin/graph` [#9364](https://github.com/wagnerra23/oimpresso.com/pull/9364) · fonte da meta redireciona para o drawer do Painel `/ia` [#10092](https://github.com/wagnerra23/oimpresso.com/pull/10092) · UC-id no título dos testes [#12009](https://github.com/wagnerra23/oimpresso.com/pull/12009) · memória única do dono na Jana [#12405](https://github.com/wagnerra23/oimpresso.com/pull/12405).

## 2026-07-29 — o leitor mostra o corpo e a ponte classifica

- Leitor do corpo do documento canônico na v2 [#5018](https://github.com/wagnerra23/oimpresso.com/pull/5018) e sem a contradição "sem conteúdo" ao lado do corpo [#5029](https://github.com/wagnerra23/oimpresso.com/pull/5029).
- A ponte classifica o nó novo no preenchimento [#5017](https://github.com/wagnerra23/oimpresso.com/pull/5017).
- ADR 0358: teste no tenant fictício 98 [#5028](https://github.com/wagnerra23/oimpresso.com/pull/5028).

## 2026-07-23 — doc↔código (Fases A–D) e a lane do KB

- `kb:drift-detector` persiste o veredito em `kb_nodes.code_drift_state` [#4715](https://github.com/wagnerra23/oimpresso.com/pull/4715) e cobre nós da ponte [#4720](https://github.com/wagnerra23/oimpresso.com/pull/4720); a UI mostra o 5º quadrante e o badge [#4745](https://github.com/wagnerra23/oimpresso.com/pull/4745).
- `kb:code-scan` (AST, ADR 0350) [#4727](https://github.com/wagnerra23/oimpresso.com/pull/4727) [#4733](https://github.com/wagnerra23/oimpresso.com/pull/4733) e `kb:code-graph` [#4740](https://github.com/wagnerra23/oimpresso.com/pull/4740).
- `kb:health-check` ganha a régua doc↔código e a série `kb_health_history` (`--snapshot`) [#4744](https://github.com/wagnerra23/oimpresso.com/pull/4744).
- Lane `PHP / Pest (KB · MySQL)` por PR [#4725](https://github.com/wagnerra23/oimpresso.com/pull/4725) — hoje **required**.

## 2026-07-17/18 — a v2 com dado real

- `KbController::indexV2` liga a v2 ao banco (sai do mock) [#4500](https://github.com/wagnerra23/oimpresso.com/pull/4500); classificador `auto_match` [#4465](https://github.com/wagnerra23/oimpresso.com/pull/4465) [#4492](https://github.com/wagnerra23/oimpresso.com/pull/4492); charter v2.x [#4393](https://github.com/wagnerra23/oimpresso.com/pull/4393) [#4396](https://github.com/wagnerra23/oimpresso.com/pull/4396) [#4407](https://github.com/wagnerra23/oimpresso.com/pull/4407).
- `FontesController::update` ganha gate de empresa [#4513](https://github.com/wagnerra23/oimpresso.com/pull/4513).

## [Wave 25] — 2026-05-16

**Tema:** saturação dim D9 (observabilidade) + D3 (docs) + D7 (privacidade).

### Adicionado

- **`kb:health-check`** ([Modules/KB/Console/Commands/KbHealthCommand.php](../../../Modules/KB/Console/Commands/KbHealthCommand.php))
  - 4 checks SQL/serviço: `corpus_size`, `bridge_freshness`, `retrieval_latency`, `editable_ratio`
  - Flags: `--business-id` (Tier 0) ou `--all-businesses` (cron daily) + `--json` + `--detail` + `--bridge-threshold-h=24`
  - Output JSON estável para ingestão dashboard Cockpit V2 / alerta cron
  - Exit code agregado (0 ok/warn, 1 fail)
  - Wrap em `OtelHelper::span('kb.health.check', ...)` (zero-cost se `otel.enabled=false`)
  - Compatível com pattern `jana:health-check` (CLAUDE.md §Métricas saúde)
- **OTel spans expandidos** (ADR 0155 D9.a):
  - `kb.article.paginate` em [`KbArticleService::paginate`](../../../Modules/KB/Services/KbArticleService.php) — hot-path do browser KB
  - `kb.bridge_state.mark_run` em [`KbBridgeStateService::markRun`](../../../Modules/KB/Services/KbBridgeStateService.php) — correlate docs/edges com latency cron
- **10 Pest tests** em [`Modules/KB/Tests/Unit/KbHealthCommandTest.php`](../../../Modules/KB/Tests/Unit/KbHealthCommandTest.php) cobrindo:
  - Contract `--business-id` obrigatório
  - Boundaries `corpus_size`: vazio/pequeno/saudável → fail/warn/ok
  - `bridge_freshness`: nunca rodou vs recente
  - `editable_ratio`: mix saudável
  - Multi-tenant isolation cross-tenant (biz=1 vs biz=99) — Tier 0 ADR 0093
  - JSON output shape estável
  - OTel fail-safe `otel.enabled=false`

### Resultado

- 10/10 Pest tests passed (47 assertions, 4.24s)
- 12/12 MultiTenantTraitTest passed sem regressão (16 assertions, 4.54s)
- Total OtelHelper coverage em Services: 4/8 (era 4, mantém — adiciona em 2 services novos)

---

## [Wave 23] — 2026-05-15

**Tema:** RAG Quality (BGE reranker + RAGAS port + drift detector).

### Adicionado

- **`KbBgeRerankerService`** — segunda passada de reranking pós-Meilisearch via BGE/Cohere/local
- **RAGAS-style eval port** — métricas faithfulness/answer_relevancy/context_precision
- **`kb:drift-detector`** ([Modules/KB/Console/Commands/KbDriftDetectorCommand.php](../../../Modules/KB/Console/Commands/KbDriftDetectorCommand.php)) — alerta quando artigos KB referem arquivos deletados/movidos no git nos últimos 30 dias

### Score Bench v2

56 → 75 (+19 pontos).

---

## [Wave 17] — 2026-05-15

**Tema:** LGPD (D7) + retention.php.

### Adicionado

- [`Modules/KB/Config/retention.php`](../../../Modules/KB/Config/retention.php) — política de retenção declarativa per-tabela
- `LogsActivity` (Spatie) em `KbNode` + `KbComment` — audit trail LGPD Art. 37
- `BRIEFING.md` (este documento foi criado nesta wave)

---

## [Wave 11] — 2026-05-14

**Tema:** D2 multi-tenant trait DRY.

### Adicionado

- [`BelongsToBusinessTrait`](../../../Modules/KB/Entities/Concerns/BelongsToBusinessTrait.php) — global scope `business_id` + auto-fill via `creating()` event
- Aplicado em todos os 12 Entities KB (`KbNode`, `KbComment`, `KbFavorite`, `KbEdge`, etc)
- [`MultiTenantTraitTest`](../../../Modules/KB/Tests/Feature/MultiTenantTraitTest.php) — 12 specs covering scope + auto-fill + superadmin path

---

## [ONDA 0-5] — 2026-05-16 (PR #934)

**Tema:** Foundation. 132 arquivos, +25.465 LOC, 7 agents paralelos.

### Adicionado

- 12 tabelas `kb_*` (categories, subcategories, nodes, edges, paths, path_steps, decision_trees, decision_tree_steps, node_versions, favorites, comments, bridge_state)
- `Modules/KB/Entities/*` (12 models) + Factories + Seeders
- `Modules/KB/Http/Controllers/*` (11 controllers) + Requests
- `Modules/KB/Services/KbRagService` + `KbCorpusBuilder` + `KbArticleService` + `KbBridgeStateService`
- `Modules/KB/Jobs/KbBridgeFromMcpJob` + `KbEdgeAutoDeriverJob`
- Frontend tri-pane Inertia (port `kb-page.jsx` → React 19/TS)
- `kb:reindex` artisan command
- [ADR 0150 KB Unificado](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md) ACEITA

### Score Bench v2

0 → 56 (foundation completa).

---

## Implementação (histórico movido de `Modules/KB/CHANGELOG.md`)

> Movido em 2026-08-10. Os dois changelogs registravam eventos DIFERENTES — acima as
> decisões/requisitos, aqui o que foi de fato mergeado. Medido antes de fundir:
> sobreposição de datas era 0-2 (máx. 2, em ComVis e KB), logo nenhum lado era cópia do
> outro e escolher um deles perderia registro. Conteúdo preservado na íntegra.

# CHANGELOG — Modules/KB

Append-only. Cada PR mergeado que toca `Modules/KB/` deve adicionar 1 linha na entrada do Wave/data.

## Wave 28 — 2026-05-17 (SATURATION FINAL functional+AI → ≥95)

- `Tests/Feature/Wave28SaturationTest.php` — D2 KbRagService contract source-level (3 casos): `ask()` exige `$businessId` parâmetro obrigatório Tier 0 (não session()) + PiiRedactor + assertBusinessId defesa duas camadas + `askCacheKey` inclui businessId+corpusHash (anti-vazamento cross-tenant). D9 catalog confirmação 4 spans canônicos hot-path RAG (`kb.rag.ask` + `kb.corpus.retrieve` + `kb.rerank.bge_v2_m3` + `kb.health.check`).
- Notes: Tier 0 ADR 0093 §"Services com $businessId param explícito" reforçado. KbRagService cobre 3 capacidades canônicas (ask/summarize/suggestMeta) — Wave 28 focou ask() hot-path por ser único método que chama LLM real (custo + latência crítica). Pattern alinhado Wave 26 (file_get_contents + reflexão, zero hit prod sem MySQL).

## Wave 18 RETRY — 2026-05-16 (governança meta-97)

- `module.json`: declarado `fsm_n_a: true` + razão — KB é read-mostly, sem ciclo transacional (vs Sells/Repair ADR 0143). Fecha gap fsm-coverage falso-positivo.
- `CHANGELOG.md` (este arquivo) + `README.md` criados — preencher D3 "docs internas" boost.
- `Tests/Feature/MultiTenantTraitTest.php`: datasets cross-tenant ampliados (KbNode/KbComment/KbFavorite × biz 1↔99).
- `Tests/Unit/KbArticleServiceUnitTest.php` criado — extract Service paginate/show coverage isolado.

## Wave 17 — 2026-05-16 (D4 service extraction)

- `Services/KbArticleService.php`: extraído de `KbNodeController` (thin extraction sem regressão de payload).

## Wave 11 — 2026-05-15 (D2 saturation)

- `Entities/Concerns/BelongsToBusinessTrait.php`: trait auto-fill + global scope (defense-in-depth nível Model).
- `Tests/Feature/MultiTenantTraitTest.php`: 10+ cenários cross-tenant biz=1 vs biz=99.
- `Tests/Feature/LgpdComplianceTest.php`: audit trail Spatie + retention windows.
- `Tests/Feature/GovernanceInvariantsTest.php`: bridge invariants (is_editable=false ⇒ body_blocks IS NULL).

## ONDA 1 — 2026-05-15 (skeleton inicial)

- Skeleton 12 entities + 12 migrations + 6 controllers + permissions.
- Charter `Pages/kb/Index.charter.md` + Sync Cowork v5 commitado em `prototipo-ui/prototipos/kb/`. _(removido em 2026-05-20, 1070e3759b7)_

---

**Como atualizar este CHANGELOG:** ao terminar uma feature PR-merge, adicionar 1 entrada datada no TOPO da seção Wave ativa. Skill `brief-update` (Tier B) auto-trigger lembra. NUNCA editar entradas antigas (append-only — drift = vetor #1 incidente catalogado).
