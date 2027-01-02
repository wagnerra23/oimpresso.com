---
id: requisitos-project-mgmt-spec
module: Forja
owners: [W]
status: ativo
version: "2.2.0"
last_updated: "2026-12-22"
project: PMG
default_component: UI
related_adrs:
  - 0070-jira-style-task-management-current-md-removed
  - 0089-capterra-driven-module-evolution
  - 0093-multi-tenant-isolation-tier-0
  - 0100-projectmgmt-ui-redesign
  - 0367-cockpit-unico-forja-project-mgmt-morre
  - 0368-funil-admissao-feature-pesquisa-propoe-w-admite
  - 0496-motor-de-decisao-regra-medida-ia-so-escreve
  - 0500-motor-de-decisao-muda-da-forja-para-a-jana
  - 0501-jana-modulo-nucleo-todo-modulo-se-conecta
us_list:
  - US-TR-304
  - US-TR-305
  - US-TR-306
  - US-TR-307
  - US-TR-308
  - US-TR-309
  - US-TR-310
  - US-TR-311
  - US-FORJA-006
  - US-FORJA-009
  - US-FORJA-010
  - US-FORJA-012
  - US-FORJA-013
  - US-FORJA-014
  - US-FORJA-015
  - US-FORJA-016
  - US-FORJA-017
  - US-FORJA-018
# na_justified.D9.b ("Forja sem jobs assíncronos por design") saiu em 2026-12-22: era falso.
# Há 4 jobs em Modules/Forja/Jobs/Motor (MudarArtefatoJob, RespostaDaJanaAoDonoJob,
# RetransmitirNfeJob, TrabalhoLongoJob), todos com tries=1, então failed_jobs se aplica.
na_justified_v3:
  D6.a: "RoadmapGanttController NÃO usa Inertia::defer POR DECISÃO DE INCIDENTE, não por descuido. O HOTFIX de 2026-05-25 REMOVEU o defer da tela de origem porque o .tsx desestruturava direto e dava TypeError undefined.map — tela branca em prod. Os dropdowns usam closure, que roda no load cheio e pula no partial reload, entregando o mesmo ganho sem o risco. Reintroduzir defer só com <Deferred fallback> no .tsx: é mudança visual e exige aval [W]. Travado por UC-RGT-03 (Gantt.casos.md), pelo charter e pelo RUNBOOK-gantt §3. Decisão [W] 2026-08-05 ao ver o diagnóstico: a métrica pedia o que a produção proíbe."
---

# Forja — SPEC

> **Status (2026-12-22)**: as telas das Fases 1-3 (Board, Triage, Inbox) foram revogadas na Onda 11 (ADR 0367, 2026-09-02); PMG-002 (busca) segue viva. A parte viva do módulo é o motor de decisão (US-FORJA-012..018), a Mesa de Aprovações (US-FORJA-010), `/forja/trabalho`, o Gantt, o Roadmap quarter e a infraestrutura do MCP. Fase 4 (PMG-011/012) segue `todo` e a Fase 6 tem 8 US `proposto`. O que vem a seguir está em §Fluxo de ponta a ponta e §Pendências registradas.
> **Owner**: Wagner [W]
> **ADR mãe redesign**: [0100](../../decisions/0100-projectmgmt-ui-redesign.md)
> **Charter da Board**: [CHARTER-board.md](CHARTER-board.md) (histórico: o Board foi apagado na Onda 11)
> **CAPTERRA-FICHA**: [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) (24 capacidades)
> **INVENTARIO**: [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) (✅🟡❌ por capacidade)
> **Goal**: Linear-tier UX (≥70% fluidez Linear) em redesign incremental do `Modules/Forja`.

## Nota de formato (2026-08-04)

Este SPEC carrega **duas gerações de identificador** e a diferença é mecânica, não estética:

- **`PMG-NNN`** (Fases 1-5 originais, 25 ids) **não casa** o padrão `us_list` do schema canônico
  (`scripts/memory-schemas/spec.schema.json` → `"pattern": "^US-[A-Z]{2,8}-[0-9]{3,4}$"`, lido 2026-08-04).
  Consequência concreta: essas US ficam **fora do `us_list`** e, portanto, fora da maquinaria de âncora
  (`anchor-lint`, cobertura US↔código). Elas seguem legíveis por humano — só não são medidas por máquina.
- **`US-TR-NNN`** (Onda 2 — Triage/Inbox) já casa e por isso **está** no `us_list` do frontmatter.
- **`US-FORJA-NNN`** (Fase 5 abaixo, proposta) **nasce no padrão atual** — nenhum id novo em `PMG-*`.

**A renomeação `PMG-* → US-FORJA-*` dos 25 legados é decisão [W] e, se aprovada, é forward-only /
oportunística — nunca big-bang.** Motivo medido e já catalogado: tocar arquivo legado **acorda os gates
diff-aware** que o protegiam por grandfather (`anchor-lint --check` + `SDD scorecard ratchet`), e a
reprovação vem da **dívida pré-existente**, não da mudança
(lápide §5 2026-07-12 em [`memory/proibicoes.md`](../../proibicoes.md) — o codemod dos 52 SPECs,
[PR #4156](https://github.com/wagnerra23/oimpresso.com/pull/4156), morreu exatamente assim).
O caminho barato: renomear um `PMG-*` **só quando trabalho real já for tocar aquela US** e pagar a
dívida de âncora dela no mesmo PR.

> As US da Fase 6 com `status: proposto` **não entram no `us_list`** — anunciar como
> escopo o que [W] não aprovou seria o SPEC afirmar o que ninguém decidiu. Entram no frontmatter no
> mesmo PR que aprovar cada uma.
>
> **2026-12-22:** entraram no `us_list` as que já têm decisão ou código: US-FORJA-006 (decidida por
> [W] em 2026-09-02), US-FORJA-009 (a lane `forja-pest.yml` existe), US-FORJA-010 (a Mesa de
> Aprovações existe) e US-FORJA-012..018 (motor de decisão, `done`/`review`). Ficam fora as que seguem
> `proposto`: 001-005, 007, 008 e 011. A 011 já tem parte do código (`app/Support/Privacy/CredentialShapes.php`
> e o comando `cc:secret-sweep`), mas o caminho do dado no `CcIngestController` ainda grava sem redação;
> o status dela não foi revisto neste lote.

**Dúvida deixada explícita (não inventei resposta):** a key opcional `anchor_format: v1` **não** foi
adicionada — ela declara que **todo** campo `**Implementado em:**` do corpo segue a gramática canônica
(path + `verificado@sha7`), e aqui só parte das linhas carrega o `verificado@` (as da Onda 2 têm;
as da Fase 1-2 não). Declarar seria afirmar conformidade não verificada. `_pendente_` até um passe
que normalize as âncoras do corpo.

## Visão

Module Jira-style já em prod desde 2026-05-04 (PRs #91/#92). Redesign UI em **4 fases capterra-driven** com gate humano entre cada uma:

- **Fase 1** — Fundamentos UX moderna (drag-drop completo + Cmd+K + tests Pest base)
- **Fase 2** — Detail Sheet + interações (sheet + @mentions + watchers + subtasks)
- **Fase 3** — Workflow + atalhos (atalhos avançados + cycle close UI + sprint planning)
- **Fase 4** — Real-time + persistence (Centrifugo presence + saved views backend)

## User stories

### Fase 1 — Fundamentos UX (P0) ✅ DONE

#### PMG-001 · Drag-drop completo (optimistic-lock 409)

> owner: wagner · priority: p0 · estimate: 6-8h · status: done · type: feature
> blocked_by: —

✅ **concluída 2026-05-07** ([PR #211](https://github.com/wagnerra23/oimpresso.com/pull/211))

- [x] BoardColumn droppable + TaskCard draggable funcionais (já existiam)
- [x] BoardController::updateStatus aceita `expected_updated_at` opcional → 409 Conflict com `current` state
- [x] serializeTask inclui `updated_at` no payload
- [x] Frontend trata 409: revert otimismo + banner amarelo "Atualizado por outro usuário" + refetch silencioso
- [x] Tests Pest: R-PMG-005 conflict + happy path com expected_updated_at correto

**Implementado em:** _pendente_ — revogada na Onda 11 (2026-09-02, ADR 0367 D1): `BoardController.php` e `Pages/Forja/Board/Index.tsx` foram apagados, e o receptor `/forja/trabalho?visao=quadro` não tem o 409 por `expected_updated_at` (0 ocorrências em `Modules/` e `app/` em 2026-12-22). A âncora antiga apontava para os dois arquivos apagados.

#### PMG-002 · Cmd+K Search Global

> owner: wagner · priority: p0 · estimate: 3h · status: done · type: feature
> blocked_by: —

✅ **concluída 2026-05-07** ([PR #209](https://github.com/wagnerra23/oimpresso.com/pull/209))

- [x] `Modules/Forja/Http/Controllers/SearchController.php` — `GET /project-mgmt/search?q=` busca cross-resource (mcp_tasks/epics/cycles/projects), permission `jana.mcp.usage.all`, LIKE simples, agrupa por tipo, limita 10/5/5/5
- [x] `resources/js/Components/CommandPalette.tsx` — `CommandDialog` shadcn (cmdk lib) + fetch debounced 220ms + grupos com prioridade dot + status badges
- [x] Atalho global Cmd/Ctrl+K em `AppShellV2` toggle palette (listener com cleanup)
- [x] 4 cenários Pest cobrindo permission/empty/shape/match

**Implementado em:** [`Modules/Forja/Http/Controllers/SearchController.php`](../../../Modules/Forja/Http/Controllers/SearchController.php) + [`resources/js/Components/CommandPalette.tsx`](../../../resources/js/Components/CommandPalette.tsx)

#### PMG-003 · Tests Pest base

> owner: wagner · priority: p0 · estimate: 2h · status: done · type: chore
> blocked_by: —

✅ **concluída 2026-05-07** ([PR #207](https://github.com/wagnerra23/oimpresso.com/pull/207))

- [x] `Modules/Forja/Tests/Feature/BoardControllerTest.php` — 6 cenários iniciais (403 GET/PATCH, 200 happy, 422, 404, audit log)
- [x] Diretório `Modules/Forja/Tests/Feature` registrado em `phpunit.xml`
- [x] Padrão Repair/Whatsapp + helpers (`pmgBootstrapUser`, `pmgGivePerm`, `pmgEnsureProject`, `pmgCreateTask`)

**Implementado em:** _pendente_ — `BoardControllerTest.php` saiu com o Board na Onda 11 (2026-09-02). Os testes vivos da Forja estão em `Modules/Forja/Tests/Feature/` e os que rodam no CI são a allowlist de `.github/workflows/forja-pest.yml` (ver US-FORJA-009).

### Fase 2 — Detail Sheet + interações (P1) ✅ DONE

#### PMG-004 · Detail Sheet completo (foundation Fase 2)

> owner: wagner · priority: p1 · estimate: 4-6h · status: done · type: feature
> blocked_by: PMG-003

✅ **concluída 2026-05-08** ([PR #220](https://github.com/wagnerra23/oimpresso.com/pull/220))

- [x] `BoardController::show($taskId)` — `GET /project-mgmt/board/{taskId}/detail` retorna `{task, comments, events, subtasks, dependencies}`. Eager load comments (≤100), events (≤50), subtasks (parent_task_id), dependencies + target map
- [x] `Modules/Forja/Resources/js/Pages/Forja/Board/DetailSheet.tsx` — Sheet shadcn slide-in à direita, w-2xl, overflow-y-auto. Header com display_id + priority dot + status badge + title + meta. 4 tabs state-driven (sem Tabs primitive nova): Description / Comments / Activity / Subtasks. Counts inline.
- [x] Click card → URL `?task=ID` via `window.history.replaceState` (preserveState/Scroll implícito)
- [x] 3 cenários Pest (403, 404, happy)

#### PMG-005 · @mentions em comments (form add inline)

> owner: wagner · priority: p1 · estimate: 3h · status: done · type: feature
> blocked_by: PMG-004

✅ **concluída 2026-05-08** ([PR #222](https://github.com/wagnerra23/oimpresso.com/pull/222))

- [x] **Backend foundation já existia** em `TaskCrudService::comment()` (regex `/@([a-z][a-z0-9_-]+)/i` + `McpInboxNotification::notify()` dispatch)
- [x] `BoardController::addComment` — `POST /project-mgmt/board/{taskId}/comment`, validação body required/min:1/max:5000
- [x] `BoardController::suggestUsers` — `GET /project-mgmt/board/users/suggest?q=`, autocomplete users com permission `jana.mcp.usage.all`, LIKE em username/first_name/last_name, limit 10
- [x] `resources/js/Components/MentionInput.tsx` — textarea com trigger '@' + autocomplete debounced 180ms + ↑↓ navegar + Enter/Tab completar + Esc fechar + Cmd+Enter enviar
- [x] DetailSheet tab Comments com form inline + Button Send + handlePostComment otimista
- [x] 5 cenários Pest

#### PMG-006 · Watchers UI (Follow/Unfollow)

> owner: wagner · priority: p1 · estimate: 2h · status: done · type: feature
> blocked_by: PMG-004

✅ **concluída 2026-05-08** ([PR #224](https://github.com/wagnerra23/oimpresso.com/pull/224))

- [x] `Modules/Jana/Entities/Mcp/McpTaskWatcher.php` — Model novo (id, task_id, user_id, timestamps + relation user belongsTo). Tabela `mcp_task_watchers` já existia desde Migration 2026_05_04_180011
- [x] `BoardController::watch` (POST) + `BoardController::unwatch` (DELETE) — idempotentes (firstOrCreate / delete)
- [x] `BoardController::show` extended — payload agora inclui `watchers[]` + `is_watching:bool`
- [x] DetailSheet tab Watchers com card Seguir/Parar de seguir + lista de followers
- [x] 5 cenários Pest

#### PMG-007 · Subtasks UI (create + toggle status)

> owner: wagner · priority: p1 · estimate: 3h · status: done · type: feature
> blocked_by: PMG-004

✅ **concluída 2026-05-08** ([PR #226](https://github.com/wagnerra23/oimpresso.com/pull/226))

- [x] `BoardController::addSubtask` — `POST /project-mgmt/board/{taskId}/subtask`, valida title required min:1 max:255, chama `TaskCrudService::create()` com `parent_task_id` + project key + cycle/epic herdados
- [x] DetailSheet tab Subtasks com checkboxes clicáveis (toggla status todo↔done via PATCH otimista) + form add inline (Enter envia, Plus button)
- [x] Done = riscado + opacity-60. Loading spinner durante toggle
- [x] 4 cenários Pest

### Fase 3 — Workflow + atalhos (P1) 🔲 PARCIAL (PMG-008 done · 009/010 todo)

#### PMG-008 · Atalhos keyboard avançados (overlay help + chord)

> owner: wagner · priority: p1 · estimate: 3h · status: done · type: feature
> blocked_by: —

✅ **concluída 2026-08-04** ([PR #5261](https://github.com/wagnerra23/oimpresso.com/pull/5261) — `ec2d7f852ba`)

- [x] Atalho `?` abre/fecha overlay com a lista de atalhos (J/K/`/`/Enter/E/A/?/Esc) — `Esc` fecha, e com o overlay aberto **só** o Esc responde (navegar cards por trás de modal é o anti-padrão que o overlay existe pra evitar)
- [x] `Enter` abre o DetailSheet da task selecionada
- [x] `preventDefault` em todas as teclas tratadas + guarda `isTypingTarget` (INPUT/TEXTAREA/contentEditable) — digitar "java" na busca não move card nem avança status
- [x] Hook extraído e **testável**: `useBoardShortcuts` roda em jsdom sem a Page inteira (sem AppShellV2/Inertia/defer), com lane de CI própria
- [ ] ⚠️ **Resíduo não entregue:** atalho `c` cria task na coluna ativa (foco no input). Varredura contada 2026-08-04 (`grep "'c'" Modules/Forja/Resources/js/Pages/Forja/Board/Index.tsx` → 0 ocorrências; a tecla não aparece no `useBoardShortcuts` nem no `ShortcutsOverlay`). **Vira US nova ou é descartado = decisão [W]** — não foi inventada US pra ele aqui.

**Correção do texto do SPEC (precedência charter > SPEC, [`memory/proibicoes.md`](../../proibicoes.md) §Regra de precedência):**
o item original pedia `e` = *"editar task selecionada"*. **Não foi feito, e por decisão certa** —
`Board/Index.charter.md` (lei) fixa **`E` = avançar status** e **`A` = voltar**, e roubar o `E` quebraria
a memória muscular de quem usa o board todo dia. O "abrir pra editar" ficou no **`Enter`**, que estava
livre. A justificativa está escrita no cabeçalho do próprio hook
(`useBoardShortcuts.ts` L9-13).
O SPEC era o perdedor da precedência e está corrigido aqui, no lugar de o código ser dobrado à linha velha.

**Histórico do item de teste:** entre 2026-08-04 e 2026-09-03 a cobertura destes atalhos foi
automatizada em jsdom (`tests/forjaBoardShortcuts.spec.tsx`, lane própria
`.github/workflows/forja-shortcuts-gate.yml`, PR #5261) — o SPEC antes dizia *"teste manual"* e
isso era falso naquele período.

⛔ **REVOGADO em 2026-09-03 (Onda 11).** O Board saiu com a ADR 0367 D1, e com ele o hook, o
overlay, o spec e a lane. **A capacidade NÃO foi portada:** os atalhos `E`/`A`, o overlay `?` e os
filtros cycle/epic/owner não existem no receptor (`/forja/trabalho?visao=quadro`) — perda medida
na própria ADR 0367 §Consequências e aceita por [W] em PARIDADE §11 (*"o resto não importa. Não
uso ainda essa tela"*). O contrato do que se perdeu está preservado em `CHARTER-board.md`, tarjado.

**Implementado em:** _pendente_ — PMG-008 revogada na Onda 11 (2026-09-03) sem receptor; ver ADR 0367 D1

#### PMG-009 · Cycle close UI (retro markdown + rollover)

> owner: wagner · priority: p1 · estimate: 3h · status: todo · type: feature
> blocked_by: —

- [ ] Sheet/Page com tabs Incompletas / Retro / Confirm
- [ ] Lista incompletas + checkbox rollover individual
- [ ] Textarea retro markdown (salva em `mcp_cycles.retro` JSON)
- [ ] Botão Confirm fecha cycle + move incompletas marcadas pro próximo
- [ ] Reusa tool MCP `cycles-close --rollover` existente
- [ ] Tests Pest +3 cenários

#### PMG-010 · Sprint planning Modal ("Add to cycle" do Backlog)

> owner: wagner · priority: p1 · estimate: 2h · status: todo · type: feature
> blocked_by: —

- [ ] Modal abre do Backlog com multi-select tasks
- [ ] Botão "Add to cycle" + dropdown cycle ativo/planning
- [ ] Endpoint `POST /project-mgmt/cycle/{id}/add-tasks` body `{task_ids: []}`
- [ ] Tests Pest +3 cenários

### Fase 4 — Real-time + persistence (P1) 🔲 TODO

#### PMG-011 · Centrifugo presence (avatar stack TopBar)

> owner: wagner · priority: p1 · estimate: 3h · status: todo · type: feature
> blocked_by: —

- [ ] Hook `usePresence(canal)` em `resources/js/Hooks/`
- [ ] Canal `project-mgmt:board:{cycle_id}`
- [ ] Avatar stack no TopBar do Board mostra outros users conectados
- [ ] Teardown em unmount (leave channel)
- [ ] Tests E2E Pest 1 cenário (mock Centrifugo connect)

#### PMG-012 · Saved views backend (mover localStorage → mcp_views)

> owner: wagner · priority: p1 · estimate: 3h · status: todo · type: feature
> blocked_by: —

- [ ] Endpoints CRUD `/project-mgmt/views` (POST create, GET list, PATCH update, DELETE remove)
- [ ] UI 'Save view' + 'My views' + 'Shared' no FilterBar do Board
- [ ] Migration: nada (tabela `mcp_views` já existe)
- [ ] Tests Pest +4 cenários

### Fase 5 — Diferenciação (P2/P3) — backlog não-comprometido

> Detalhes em [CAPTERRA-INVENTARIO.md § Fase 5](CAPTERRA-INVENTARIO.md). Só entram se Fase 1-4 mostrarem ROI.

- PMG-013 Triage view dedicada (P2)
- PMG-014 Activity feed filtros + permalinks (P2)
- PMG-015 Burndown multi-cycle + scope_creep (P2)
- PMG-016 Dependencies graph (P2)
- PMG-017 Time tracking interno (P2)
- PMG-018 Workload view (P2)
- PMG-019 Custom fields per project (P2)
- PMG-020 Templates de epic/cycle (P2)
- PMG-021 Automation rules (P2)
- PMG-022 Mobile responsive (P3)
- PMG-023 Dark mode toggle (P3)
- PMG-024 Roadmap timeline drag (P3)
- PMG-025 Public share link (P3)

### Fase 6 — Vazão do backlog (proposta · aguardando aprovação [W])

> **Por que Fase 6 e não 5:** a `Fase 5 — Diferenciação (P2/P3)` acima (PMG-013..025) já ocupava o rótulo.
> Renumerar a seção **nova** é grátis (nenhum id `PMG-*` legado muda); renumerar a **antiga** é que seria o
> big-bang vetado pela Nota de formato. Corrigido em 2026-08-04 — o rótulo duplicado durou uma sessão.
>
> Foco desta fase: as fases 1-4 trataram de **entrar** trabalho no sistema (board, sheet, atalhos).
> Esta trata de **sair** — triagem em lote, expurgo, saída do `review`, e as duas decisões [W] que hoje
> deixam telas inteiras sem dado. Nada aqui está aprovado: todas nascem `status: proposto`.

#### US-FORJA-001 · Triagem em lote na tela Triage

> owner: [W] · priority: p0 · estimate: _pendente_ · status: proposto · type: feature
> blocked_by: —

Hoje a Triage é **1-a-1**: todas as rotas são por task individual
([`Http/routes.php`](../../../Modules/Forja/Http/routes.php) L97-118 →
`triage/{taskId}/{assign,dossier,aprovar,rejeitar,fundir}`). O Backlog **já tem** o caminho em lote —
`POST /project-mgmt/backlog/bulk` (L136) → `BacklogController@bulk` → `TaskCrudService::bulkUpdate`
com `bulk_op_id`. A premissa desta US é **reusar esse caminho**, não abrir um segundo.

Recibo do volume: **519 US sem dono** (Daily Brief #461, 2026-08-04). O dono vivo desse número é o
comando `mcp:tasks:unassigned` — re-rode em vez de reescrever o número aqui.

- [ ] Multi-select na lista da Triage (checkbox por linha + "selecionar todas as visíveis")
- [ ] Ação em lote: atribuir **owner** e/ou **prioridade** ao conjunto
- [ ] Ação em lote: **cancelar** o conjunto (pareia com US-FORJA-002 — motivo obrigatório)
- [ ] Reusa `POST /project-mgmt/backlog/bulk` + `TaskCrudService::bulkUpdate` (**não** criar endpoint bulk novo na Triage)
- [ ] Cada item do lote gera `mcp_task_events` e notifica o novo owner — paridade com o caminho 1-a-1 de `TriageController@assign`
- [ ] Pest: lote parcial (uma task inválida no meio não derruba as outras) + `bulk_op_id` presente + evento por item

**Implementado em:** _pendente_

#### US-FORJA-002 · Política de expurgo (usar o `cancelled` que já existe)

> owner: [W] · priority: p0 · estimate: _pendente_ · status: proposto · type: feature
> blocked_by: —

**Sem migration, sem status novo.** O `cancelled` já é canônico
([`McpTask::STATUSES`](../../../Modules/Jana/Entities/Mcp/McpTask.php) L88 = `backlog/todo/doing/review/done/blocked/cancelled`,
e `CLOSED_STATUSES` L91 = `done/cancelled`), e a UI do Backlog já o oferece — em filtro e em edição em lote
(`Backlog/Index.tsx` L198/206/293).

O que falta **não é o status — é a política**: hoje cancelar é um select como outro qualquer, sem motivo
registrado e sem critério de quando fazer. Backlog que só cresce vira ruído; expurgo sem rastro vira
"quem matou minha task?".

- [ ] **Motivo obrigatório** ao mudar status para `cancelled` (individual e em lote) — persistido em `mcp_task_events`
- [ ] Critério escrito de quando expurgar (ex.: `backlog` + sem dono + sem movimento há N dias) — **o N é decisão [W]**, não inventado aqui
- [ ] Ação em lote de cancelamento com motivo único aplicado ao conjunto
- [ ] Task cancelada continua **legível** (não some do banco) — `cancelled` já é `CLOSED_STATUSES`, some das listas ativas por scope, não por delete
- [ ] Pest: cancelamento sem motivo é rejeitado (422) + evento gravado com o motivo + task cancelada some de `McpTask::triage()`

**Implementado em:** _pendente_

#### US-FORJA-003 · Estender `mcp:tasks:unassigned` (idade + delta semanal)

> owner: [W] · priority: p1 · estimate: _pendente_ · status: proposto · type: chore
> blocked_by: —

⛔ **É EXTENSÃO DO DONO DO TEMA — proibido criar um 2º medidor de US órfã.**
Régua consolidada já existe e já roda:
[`McpTasksUnassignedCommand`](../../../Modules/Jana/Console/Commands/McpTasksUnassignedCommand.php)
(flags `--days/--module/--strict/--json`), agendado **daily 06:45 BRT** em
[`app/Console/Kernel.php`](../../../app/Console/Kernel.php), no bloco `command('mcp:tasks:unassigned')`
(`environments(['live'])`, US-INFRA-043). Ref de linha removida em 2026-08-04: apodrece a cada edição
do Kernel — a âncora durável é o símbolo + `grep`.
Somar um segundo contador cria dois juízes pro mesmo tema — lápide §5 2026-07-09
*"duplica régua consolidada"* em [`memory/proibicoes.md`](../../proibicoes.md).

Estado verificado 2026-08-04 (leitura do comando + do Kernel): o comando já reporta `total`, `sem_cycle`,
`sem_owner` e a lista de `task_ids`, e a **linha do brief já existe** via `TasksSemDonoBriefLineService`
(comentário do próprio schedule). Logo, "sair no brief" **não** é o gap.

- [ ] Campo `idade_dias` por item + **idade da órfã mais velha** no resumo (hoje o comando traz `created_at` mas não deriva idade)
- [ ] **Delta semanal** (entraram × saíram desde a última corrida) — a série já está no log `single`; falta consolidá-la
- [ ] Os dois campos novos no `--json` (o `--json` é o contrato de quem consome)
- [ ] Enriquecer a linha existente do brief com idade-da-mais-velha + delta — **sem** criar linha nova
- [ ] Segue **advisory** (sem `--strict`) — promover a ratchet é decisão [W] com mordida provada ([ADR 0336](../../decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md)); ligar agora, com o volume atual, seria o anti-padrão `foundation-ratchet`
- [ ] Pest no método público `detectarNaoAtribuidas` (já é público pra ser testável sem console parsing)

**Implementado em:** _pendente_

#### US-FORJA-004 · Ligar a superfície do alarme de `review` parado (o detector já existe)

> owner: [W] · priority: p1 · estimate: _pendente_ · status: proposto · type: chore
> blocked_by: —

⛔ **NÃO criar detector de `review` parado — ele já existe e já roda.**
[`McpTasksHealthCheckCommand`](../../../Modules/Jana/Console/Commands/McpTasksHealthCheckCommand.php)
já flagga `review` sem update há **>5d** → `stale_review` (além de `stale_doing` >7d, `stale_todo`,
`stale_blocked`), agendado **daily 06:20 BRT** em [`app/Console/Kernel.php`](../../../app/Console/Kernel.php) L592.

**A redação anterior desta US pedia um alarme de `review >7d` — era régua duplicada** (teria criado um
3º número pro mesmo fato, lápide §5 2026-07-09). Corrigida em 2026-08-04 após medir o comando.
Fica registrada aqui a versão morta, em vez de apagada.

O gap medido **não é detecção, é superfície**: o docblock do próprio comando (L38) diz que o schedule roda
*"sem `--auto-comment` (só relatório)"* — a flag existe (L46) e está desligada. O sinal morre no log.

- [ ] Ligar `--auto-comment` no schedule (o comentário na task usa `TaskCrudService::comment()`, caminho já existente)
- [ ] Verificar se o comentário automático é idempotente (não comentar a mesma task todo dia) — **se não for, isso é pré-requisito**
- [ ] Levar a contagem de `stale_review` pra linha do brief que já existe — **sem** criar linha nova
- [ ] Pest cobrindo: task flagada recebe 1 comentário · segunda corrida no mesmo estado não duplica
- [ ] ⛔ Volta automática `review → doing` **fica fora** — mudar status de task por política é decisão [W], não efeito colateral de alarme

Recibo do volume: **6 das 7 tasks ativas da Forja estão em `review`** (`tasks-list module:Forja`, 2026-08-04).

**Implementado em:** _pendente_

#### US-FORJA-005 · Rito de cycle — reativar ou aposentar (decisão [W], 0h de código)

> owner: [W] · priority: p0 · estimate: 0h (decisão) · status: proposto · type: chore
> blocked_by: —

**Não há cycle ativo** (`cycles-active` → *"Nenhum cycle ATIVO em COPI"*, medido 2026-08-04). Enquanto
isso for verdade, **Burndown, Roadmap e `cycle-goals-track` são telas sem dado** — e um pedaço do backlog
da Forja existe só pra servir esse rito.

As duas saídas, sem terceira via:

| Saída | O que implica |
|---|---|
| **Reativar** | [W] abre cycle e o time atualiza status no daily async ([`memory/regras-time.md`](../../regras-time.md) §Ciclo de trabalho). Burndown/Roadmap ganham dado. **PMG-009 e PMG-010 seguem vivas.** |
| **Aposentar** | O rito de cycle sai do produto. **PMG-009 (cycle close UI) e PMG-010 (add-to-cycle) morrem junto** — viram lápide, não backlog. Burndown/Roadmap precisam de outro eixo ou saem do menu. |

- [ ] [W] escolhe **reativar** ou **aposentar** — **esta US não decide**, só registra o fork
- [ ] A escolha é registrada aqui (e em ADR, se for aposentar — remover rito é mudança de escopo do módulo)
- [ ] PMG-009 e PMG-010 são atualizadas no **mesmo PR** da decisão (não ficam órfãs apontando pra um rito morto)

**Implementado em:** _pendente_ (decisão, não código)

#### US-FORJA-006 · Sobreposição cockpit `/forja` × telas nativas (decisão [W] + código)

> owner: [W] · priority: p1 · estimate: _pendente_ · status: doing · type: chore
> blocked_by: US-FORJA-005 (parcial — o que fizer com cycle muda o que sobra pra fundir)

> **Estado em 2026-12-22 (era `proposto`, e o SCOPE dizia "decidida"):** a decisão está tomada (ver o
> item marcado abaixo) e parte do código existe: `/forja/trabalho` (`TrabalhoController` +
> `TrabalhoService`) funde as três listas, e a Onda 11 apagou as telas `/project-mgmt/*`. Falta tirar os
> resíduos do cockpit: `team-mcp/Forja/Cockpit.tsx` ainda importa `_components/ForjaBacklog`,
> `ForjaQuadro` e `ForjaTriage` (ADR 0367, onda 3). Com a ADR 0507 (proposta; o PR #12994 entrou no `main` em 2026-12-23) o cockpit vira
> abas de Chamados, e isso muda o que sobra para remover.

**A decisão já está registrada e tem dono — não recopio aqui.** Ver
[`BRIEFING.md`](BRIEFING.md) §*Decisões e riscos* + §*Próxima ação verificável*, e
[`memory/requisitos/Forja/SCOPE.md`](SCOPE.md) §cockpit (dono da proveniência).
Resumo de uma linha: as abas do cockpit `/forja` sobrepõem Triage/Backlog/Board/Activity nativas —
foram **movidas, não fundidas**, e fundir = deletar uma implementação.

Esta US existe só pra dar **prazo e evidência de conclusão** a algo que hoje é um parágrafo de risco:

- [x] [W] decide qual implementação sobrevive — **2026-09-02, textual:** *"pode fazer igual ao protótipo e revogar todo o resto (…) se tiver que apagar para refazer de novo, faça. Eu apenas quero que trace uma meta de conseguir fazer o mesmo layout. O resto não importa. Não uso ainda essa tela."* Sobrevive o **protótipo** (`forja-page.jsx`: 6 views Aprovações · Trabalho · Saúde · MCP · Changelog · Integrador); as três implementações por pergunta e as 8 telas `/project-mgmt/*` são a perdedora. Meta e ondas em [PARIDADE §11](PARIDADE-area-forja-diagnostico-e-ondas.md).
- [ ] A perdedora é **removida** (não deixada morta ao lado — duas implementações da mesma tela é o vetor). Em parte: as telas `/project-mgmt/*` saíram (301); os 3 componentes do cockpit seguem.
- [ ] `SCOPE.md` §cockpit atualizado (é a evidência de conclusão que o próprio BRIEFING declara)
- [ ] Charters/casos da tela sobrevivente reconciliados no mesmo PR

**Implementado em:** _pendente_ — em parte: `Modules/Forja/Http/Controllers/TrabalhoController.php` e `Modules/Forja/Services/TrabalhoService.php` existem; a US só fecha quando os resíduos do cockpit saírem.

#### US-FORJA-007 · WIP por pessoa vs máximo declarado

> owner: [W] · priority: p2 · estimate: _pendente_ · status: proposto · type: feature
> blocked_by: —

**Premissa traduzida, não copiada.** O "Workload" da Jira/Asana estima carga em **hora** — e por isso
precisa de campo de estimativa que quase ninguém preenche. Aqui o dado **já é lei e já está escrito**:
[`memory/regras-time.md`](../../regras-time.md) fixa o WIP máximo por pessoa
(**W=2 · M=2 · F=2 · L=1 · E=1**). Logo o indicador não é "quantas horas o Felipe tem" — é
**"o Felipe está acima do teto que o próprio time declarou?"**, que é binário e não depende de ninguém estimar.

- [ ] Contagem de tasks ativas (`doing`/`review`/`blocked`) por owner
- [ ] Comparação com o teto declarado; sinal visual só quando **acima** (abaixo não é notícia)
- [ ] O teto vem de fonte única (`regras-time.md` / `TEAM.md`) — **proibido** hardcodar `W=2` no `.tsx`
- [ ] Onde mora a visualização é decisão [W]: MyWork, Board ou tela nova — **não escolhi**
- [ ] Pest: pessoa no teto não sinaliza · pessoa 1 acima sinaliza · owner ausente do arquivo de time não quebra a tela

**Implementado em:** _pendente_

#### US-FORJA-008 · Requisitos da Forja no formato atual — **oportunístico**

> owner: [W] · priority: p1 · estimate: _pendente_ · status: proposto · type: chore
> blocked_by: —

Estado medido pelas portas vivas em **2026-08-04** (`npm run screen-coverage:report` + `npm run casos:report`;
re-rode em vez de confiar neste retrato): a Forja tem **9 telas · 9 charter · 0 `casos.md` · 0 E2E · 8 scorecard**.
Zero `casos.md` significa que **nenhuma tela da Forja tem contrato defendido por gate** (`casos-gate` G-2).

⛔ **Big-bang é proibido.** Criar os 9 `casos.md` + SDD de uma vez é exatamente o backfill de legado que
morre no CI (lápide §5 2026-07-12) — e pior, `casos.md` com UC sem teste **quebra o `casos-gate` G-2**,
bloqueando o merge de quem for atender a US. O caminho é **oportunístico**:

- [ ] `casos.md` nasce **só na tela que uma US da Fase 5 for tocar**, no mesmo PR do trabalho real
- [ ] Cada UC nasce com **≥1 teste que o cite** (senão o G-2 pune a US que criou o caso órfão)
- [ ] UC derivado do contrato (SDD/charter/SPEC), **nunca lido do `.tsx`** — teste derivado do código é tautológico (lápide §5 2026-06-05)
- [ ] Tela que **nenhuma** US tocar fica sem `casos.md` — e isso é resíduo honesto, não pendência a zerar
- [ ] O placar volta a ser lido pelas portas vivas, não por um número escrito aqui

**Implementado em:** _pendente_

#### US-FORJA-010 · Mesa de Aprovações — a superfície do funil de admissão

> owner: [W] · priority: p0 · estimate: _pendente_ · status: review · type: feature
> blocked_by: —

> **Estado em 2026-12-22 (era `proposto` com os 6 itens em aberto):** a tela existe e os 6 itens
> abaixo conferem no código. Fica em `review`, e não `done`, porque o `AprovacoesMesaTest.php` cita os
> UC-APROV mas não declara `@covers-us US-FORJA-010`, e o gate de entrada do `anchor-lint` exige isso
> para aceitar a âncora. Pôr a anotação no teste é do lote "Testes e lanes". Com a ADR 0507 (proposta; o PR #12994 entrou no `main` em 2026-12-23) esta tela vira a aba **Aprovar** de
> Chamados; a rota `/forja/aprovacoes` continua.

⛔ **É SUPERFÍCIE DE MECANISMO EXISTENTE — proibido criar um 2º funil.**
A [ADR 0368](../../decisions/0368-funil-admissao-feature-pesquisa-propoe-w-admite.md) (aceita
2026-08-04) fechou a política e escreveu, textual, que *"o código vai em PR próprio, com evidência"*.
O que já existe e **não se reimplementa**: o estado
([`McpTask::AWAITING_HUMAN`](../../../Modules/Jana/Entities/Mcp/McpTask.php) = `pending_approval`),
o FSM (`TRANSITIONS['pending_approval']` → `todo`/`backlog`/`cancelled`) e a trava de
recusa-sem-motivo ([`TaskCrudService`](../../../Modules/Jana/Services/TaskRegistry/TaskCrudService.php),
ADR 0368 §5) — tudo entregue em [#5283](https://github.com/wagnerra23/oimpresso.com/pull/5283) /
[#5288](https://github.com/wagnerra23/oimpresso.com/pull/5288).

**O gap é só a TELA.** Verificado 2026-08-08: a fila existe no banco e não tem superfície nenhuma —
o Daily Brief chega a anunciar a contagem sem que haja onde clicar.

**Aceite:**

- [x] Tela `/forja/aprovacoes` listando `pending_approval` em ordem de espera (mais antigo primeiro) — rota `forja.aprovacoes.index`; `ForjaAprovacoesService` ordena por `created_at`
- [x] Decisão pela rota, delegando 100% ao `TaskCrudService` — **sem** segundo caminho de escrita — `AprovacoesController::decidir` chama `TaskCrudService::update`
- [x] Botões derivados de `McpTask::TRANSITIONS` — **proibido** hardcodar a lista de saídas — lê `McpTask::TRANSITIONS[McpTask::AWAITING_HUMAN]`
- [x] Vocabulário da ADR 0368 §6 (`admitida`/`recusada`), **nunca** "aprovado" (colide com o `✅ APROVADO` do INVENTARIO)
- [x] Sem permission nova (ADR 0368 §4 — um só aprovador não justifica cerimônia)
- [x] Pest citando cada UC do `Aprovacoes/Index.casos.md`, na allowlist do `forja-pest.yml` — `AprovacoesMesaTest.php` cita UC-APROV-01 a 08 e está na allowlist

⚠️ **Fica FORA desta US** (dívida vizinha, medida no mesmo dia, PR próprio): a procedure do Daily
Brief calcula `hitl_pending` como `status='blocked' AND owner='wagner'` — exatamente o proxy que a
ADR 0368 §3 aposentou. Reconciliar exige migration de procedure + `ProcedureDriftSnapshotTest`.

**Implementado em:** _pendente_ — código pronto, falta o teste declarar `@covers-us`: `Modules/Forja/Http/Controllers/AprovacoesController.php` · `Modules/Forja/Services/ForjaAprovacoesService.php` · `Modules/Forja/Resources/js/Pages/Forja/Aprovacoes/Index.tsx` (+ `Index.charter.md`, `Index.casos.md`)

O teste que cita os UC-APROV-01 a 08 é o `AprovacoesMesaTest.php` (na allowlist do `forja-pest.yml`).

#### US-FORJA-011 · Redação de segredo na fronteira de ingest (`/api/cc/ingest`) — o daemon não volta sem ela

> owner: [W] · priority: p0 · estimate: _pendente_ · status: proposto · type: feature
> blocked_by: —

O `cc-watcher` empurra o transcript de cada sessão pra `POST /api/cc/ingest`, que persiste em
`mcp_cc_messages` — legível pelo time. Em 2026-09-15 um `cat` supérfluo imprimiu o **token MCP
pessoal do [W]** num transcript (**LC-35** em [`LICOES_CODE.md`](../../LICOES_CODE.md)). Medido no
dia: o ingest estava parado e o `.jsonl` do incidente **ainda não tinha sido lido** — não vazou
*por sorte de um daemon travado*. Hoje o daemon está desligado com autostart `.off`, e [W] decidiu
em 2026-09-16 que isso é **contenção temporária, não estado final**.

⚠️ **A ordem importa, e é o argumento mais forte desta US:** o `.jsonl` do incidente continua no
backlog do watcher. Religar o daemon **antes** da redação existir não é neutro — é ingerir
exatamente o segredo que a contenção evitou.

**O que está medido hoje** (2026-09-16):

| | estado |
|---|---|
| payload → `upsertMessage()` → `McpCcMessage::create([...])` | **sem redação nenhuma** |
| `PiiRedactor` no mesmo controller ([`CcIngestController.php`](../../../Modules/Forja/Http/Controllers/Mcp/CcIngestController.php) `:133-144`, `:173-176`) | só em `$e->getMessage()` **antes de logar** — não toca o dado persistido |
| [`PiiRedactor::PATTERNS`](../../../app/Support/Privacy/PiiRedactor.php) (`:45`) | CNPJ · CPF · EMAIL · telefone — **nenhum shape de credencial** |

**O predicado é SHAPE de segredo na saída — nunca nome de arquivo.** A forma tentadora (*acusar
`cat` de arquivo cujo nome sugere credencial*) está **reprovada**: é guard sintático por nome, a
família com 8 lápides medidas em [`proibicoes.md`](../../proibicoes.md) §5, e puniria `.env.example`,
template e config sem segredo.

- [ ] Estender o **`PiiRedactor`** com shapes de credencial — é o dono da redação e **já está importado neste controller**; redactor novo em paralelo é **LC-19**
- [ ] Reaproveitar os shapes que [`.gitleaks.toml`](../../../.gitleaks.toml) já define pro caminho git, em vez de inventar regex — mesma pergunta, outro chokepoint
- [ ] Aplicar no caminho do **dado** (`upsertMessage`), não só no do log
- [ ] **Medir o FP no corpus real ANTES de armar** (`mcp_cc_messages`, transcripts já ingeridos) e publicar o número — máquina nova sem FP medido é a regra 4 de "LIGUE A MÁQUINA" ([`proibicoes.md`](../../proibicoes.md) §Sempre fazer)
- [ ] Decidir **onde** redigir e registrar o porquê: no `cc-watcher` (não transmite, mas é per-dev e burlável) ou no controller (não-burlável, mas o segredo chega na rede) — ou os dois
- [ ] Pest medindo **EFEITO**: payload com shape de credencial entra → a linha em `mcp_cc_messages` sai redigida; e **controle negativo** — payload benigno passa intacto
- [ ] Varrer o `mcp_cc_messages` existente antes de religar — o *"não vazou"* é datado (2026-09-15), não propriedade
- [ ] **Armar é decisão [W]** — esta US entrega o mecanismo medido e o número, não o flip

**Não-objetivo:** cobrir PII BR, que o `PiiRedactor` já faz. O eixo aqui é **credencial**.

**Implementado em:** _pendente_

---

#### US-FORJA-012 · Motor de decisão — a mesa do dono (propostas, conversa, conferência)

> owner: [W] · priority: p0 · estimate: _pendente_ · status: done · type: feature
> blocked_by: —

O dono da empresa vê numa tela só o que o motor propõe (cobrança de vencidos, conferência
de títulos suspeitos, previsão de atraso) e decide cada proposta: aprovar com o texto visto,
editar, parquear ou recusar com motivo. Envio sempre por um ponto único com recibo
([ADR 0496](../../decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md), [ADR 0497](../../decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md)).

- [x] Tela `/forja/motor` com cartões de proposta, conversa com o dono e conferência
- [x] Sugestões do que perguntar e filtro "só o que precisa de mim"
- [x] Cartão do motor dentro do título a receber (`/financeiro/unificado`), ligado só por HTTP
- [x] Casos em `Motor/Index.casos.md` (UC-MOTOR-*), testes em `Modules/Forja/Tests/Feature/Motor/`

**DoD:** cada proposta só sai com o texto que o dono viu (hash conferido no envio); dono de outra empresa recebe 403; o cartão no título some para título a pagar e para quem não é dono; Pest verde em CI.

**Implementado em:** `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`index`, `decidir`, `conversar`, `cartaoDoTitulo`) · rotas `forja.motor.*` (`Modules/Forja/Http/routes.php`) · tela `Modules/Forja/Resources/js/Pages/Forja/Motor/Index.tsx` (+ `Index.charter.md`) · `Modules/Forja/Services/Motor/SugestoesDoDono.php` · PR #12315 (fase 4) e PR #12316 (fase 4b)

**Testado em:** `Modules/Forja/Tests/Feature/Motor/CartaoNoTituloTest.php` · `Modules/Forja/Tests/Feature/Motor/MotorSugestoesTest.php`

---

#### US-FORJA-013 · Motor de decisão — decidir pelo celular

> owner: [W] · priority: p1 · estimate: _pendente_ · status: done · type: feature
> blocked_by: — (o canal de WhatsApp ao dono veio na US-FORJA-014)

O dono abre um link assinado (12h) no celular e decide as propostas do dia na mesma regra
da mesa: aprovar com o texto visto, editar, parquear ou recusar. O aviso diário ao dono
por WhatsApp existe como contrato e fica desligado por padrão (só registra) até o canal existir.

- [x] Tela `/forja/motor/celular` por link assinado, com o recibo marcando origem `celular`
- [x] Comando `forja:motor:aviso-celular` agendado; config `projectmgmt.motor.aviso_dono_celular` desligada
**Fora desta US:** o canal real de WhatsApp ao dono, que é decisão [W].

**DoD:** sem link válido ou com link adulterado a tela responde 403; o link vale 12 h; o recibo da decisão marca origem `celular`; o aviso fica desligado e só registra no log até o canal existir; Pest verde em CI.

**Implementado em:** `Modules/Forja/Http/Controllers/Motor/CelularController.php` · rotas `forja.motor.celular.*` (`Modules/Forja/Http/routes.php`) · tela `Modules/Forja/Resources/js/Pages/Forja/Motor/Celular.tsx` (+ `Celular.charter.md`) · `Modules/Forja/Services/Motor/Celular/LinkDoCelular.php` · `Modules/Forja/Console/Commands/Motor/MotorAvisoCelularCommand.php` · PR #12316

**Testado em:** `Modules/Forja/Tests/Feature/Motor/MotorCelularTest.php`

---

#### US-FORJA-014 · Motor de decisão — avisos no WhatsApp do dono

> owner: [W] · priority: p1 · estimate: _pendente_ · status: done · type: feature
> blocked_by: —

O dono recebe os avisos do motor no WhatsApp dele e abre os cartões de lá. O aviso sai pelo
canal de WhatsApp de saída da própria empresa (`NotificadorClienteWhatsapp::notificarNumero`, modo
sigiloso: o link só no envio, a conversa guarda o texto com marcador), sempre e só para o dono
cadastrado (`business.owner_id`, celular em `users.contact_number` ou `contact_no`). Nunca para
cliente. Do número reservado para o dono, responder o código curto do cartão aprova aquele cartão
(ou "desfaz" e o código desfaz na janela de desfazer), pelo mesmo caminho da tela; cobrança e
pagamento continuam só pelo link assinado. "resumo" e perguntas também são respondidos por lá.

- [x] `AvisaUsuarioWhatsapp` real no módulo Whatsapp (`AvisoAoDonoPeloNotificador`), no lugar do padrão que só registra
- [x] Celular do dono igual ao número do canal: não envia, fica no log e a tela diz "o celular do dono precisa ser diferente do número do canal"
- [x] Celular do dono fora da caixa de entrada, das contagens, do app das lojas, do disparo em massa e do robô de menu (tabela `whatsapp_numeros_internos`, por empresa)
- [x] "Avisos no meu WhatsApp" por empresa em `/forja/motor`, desligado por padrão, com a hora do resumo (`forja_motor_politicas.resumo_whatsapp` + `hora_resumo`); a chave do config vira só a chave geral de emergência (padrão ligada)
- [x] Resumo da manhã na hora escolhida, no fuso da empresa, com os totais e um link novo do celular
- [x] Check-in de 3 em 3 horas, 9h a 22h no fuso da empresa, só com cartão urgente novo, sem repetir cartão (`forja_motor_tarefas.avisada_dono_em`)
- [x] Resposta do dono no WhatsApp: só do número reservado para o dono, o código curto do cartão ("ABC4", sem 0, O, 1 e I, único entre os ativos da empresa) aprova aquele cartão pela mesma `DecisaoDoDono` da tela, com o hash do texto que o código mostrou e `origem: whatsapp` no recibo; o código vale só para aquele cartão, uma vez e por pouco tempo (`projectmgmt.motor.codigo_whatsapp_minutos`, padrão 30, de 5 a 120); texto do cartão mudou = recusado; "desfaz ABC4" desfaz dentro da janela de desfazer (`desfazer_ate`) e fora dela é recusado; cobrança e pagamento (as ações de `RegrasDoDono::ACOES_DE_COBRANCA`, toda `AcaoDeCobranca`, o pedido de prorrogação de pagamento `revisar_furo_caixa` e ação desconhecida) nunca se aprovam por código: a resposta diz que é só pelo link e manda o link assinado; "resumo" devolve o resumo do dia e pergunta vai para a `ConversaComDono`; o resto devolve um link novo; 5 códigos errados seguidos bloqueiam os códigos por 15 min; cada tentativa vai ao log sem telefone nem código; o código aparece no aviso do WhatsApp e no cartão das telas (UC-MOTOR-378 a 389). Implementado em: `app/Contracts/Atendimento/RecebeMensagemDoDono.php` (recebe o texto) · `Modules/Whatsapp/Listeners/ResponderAoDonoComLink.php` · `Modules/Forja/Services/Motor/Celular/CodigoDoCartao.php` · `Modules/Forja/Services/Motor/Celular/RespostaDoDonoNoWhatsapp.php` · `Modules/Forja/Services/Motor/Celular/AvisoAoDonoNoCelular.php` (`responderTextoAoDono`, `resumoDoDia`, códigos no aviso) · `Modules/Forja/Services/Motor/DecisaoDoDono.php` (`ORIGEM_WHATSAPP`) · `Modules/Forja/Database/Migrations/2026_12_14_200000_create_forja_motor_codigos_cartao_table.php` · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`codigoDoCartao`) · `Modules/Forja/Http/Controllers/Motor/CelularController.php` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CodigoNoWhatsapp.tsx` · `Modules/Forja/Config/config.php` (`codigo_whatsapp*`) · testado em `Modules/Forja/Tests/Feature/Motor/MotorCodigoDoCartaoTest.php`
- [x] Sem celular, o dono não preenche formulário: a tela traz o número que o sistema já conhece dele (outro número do cadastro, celular das lojas; nunca o do canal nem o da família) e só o dono toca em Confirmar (`CanalDoUsuarioWhatsapp::celularSugerido` + `confirmarCelular`, rota `forja.motor.aviso-celular.celular`); nunca troca um celular que já funciona
- [x] Casos UC-MOTOR-170 a 178 em `Motor/Index.casos.md`
- [x] Onda B, parte 1 — desfazer nos primeiros minutos: aprovar ação que manda mensagem ao cliente (cartão, lote ou celular) abre a janela `projectmgmt.motor.desfazer_minutos` (padrão 5, teto 60) em `forja_motor_tarefas.desfazer_ate`; nada roda antes; dentro dela o dono desfaz (`forja.motor.desfazer`, ou o lote inteiro em `forja.motor.lote.desfazer`), o cartão volta a proposta, o recibo fica `desfeita` e a volta fica em `explicacao.desfeitas`; fora da janela é recusado; depois dela a rodada de 15 minutos executa. Ação interna e aprovação do próprio motor não têm janela (UC-MOTOR-180 a 184)
- [x] Onda B, parte 1 — degraus de confiança por tipo de tarefa (`forja_motor_degraus` + `forja_motor_degraus_mudancas`): "Eu aprovo cada um", "Aprovo em lote", "Faz e me avisa", para qualquer tipo; só o dono muda (tela `forja.motor.degraus.salvar` ou frase em "Pergunte ao motor"); o motor sugere subir depois de N aprovações sem edição (`degrau_sugestao_aprovacoes`, padrão 10) e nunca sobe sozinho; "Faz e me avisa" de mensagem ao cliente segue presa à chave de envio da empresa (ADR 0497) e aos limites (ADR 0498); as regras de envio da cobrança migradas sem perder nada, recibo antigo `regra:<id>` ainda aceito; a Jana e o MCP recusam mudar o degrau (UC-MOTOR-185 a 188)
- [x] Onda B, parte 1 — resultado da semana em uma linha (semana fechada × controle dos últimos 90 dias, por tipo, com pelo menos 10 casos), no topo da tela e no resumo da manhã de segunda; sem dado suficiente, diz isso (UC-MOTOR-189)
- [x] Onda B, parte 2 — tarefas do gerente (`forja_motor_trabalhos`): trabalho de vários passos com estado (trabalhando, precisa de você, parado com motivo, feito com resultado) e próxima ação; nasce de pedido do dono na conversa ou pela Jana ("cobra todos os vencidos acima de 30 dias") e de cartão de reposição aprovado; aprovação segue nos cartões de sempre; seção "Tarefas do gerente" na tela, contada em "Só o que precisa de mim"
- [x] Onda B, parte 2 — lembretes, rotinas e vigias pela conversa (`forja_motor_rotinas`): lembrete de uma vez e rotina que repete, no fuso de Brasília e com descrição legível; vigia sobre estoque, cliente com conta vencida e total vencido, que só avisa quando a condição muda; nome ambíguo espera o dono escolher no cartão; disparo pela rodada `forja:motor:gerente` (15 em 15 min); aviso na tela e no WhatsApp do dono pelo canal desta US; só o dono cria, pausa e apaga
- [x] Casos UC-MOTOR-190 a 199 em `Motor/Index.casos.md`
- [x] Onda B parte 3 · rascunho para qualquer pessoa: o cartão da cobrança serve a fornecedor, funcionário e parceiro (`mensagem_a_pessoa`, `MensagemAPessoaAcao`): para quem, canal, texto exato editável, aprovação pelo hash do que o dono viu, recibo com `destinatario = tipo:id` (implementado em `Modules/Forja/Services/Motor/Acoes/MensagemAPessoaAcao.php` · `Modules/Forja/Services/Motor/Recados/*` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoProposta.tsx`)
- [x] Pessoa achada no cadastro da própria empresa: fornecedor pelo nome ou pelo produto que vendeu ("o fornecedor da lona"), funcionário ativo (setor "da produção" diz que é funcionário), parceiro marcado ou contato livre; um candidato = inferido; até 6 = o cartão mostra a escolha (rota `forja.motor.destinatario`); nenhum ou mais = responde sem criar (`DestinatariosDaEmpresa`, `RecadoPedidoPeloDono`)
- [x] Origem: a conversa ("avisa o João que a OS 123 atrasou", "pede pro fornecedor da lona mandar a cotação"; pela Jana também desde 2026-12-14, UC-MOTOR-416; o MCP não cria) e o rascunho de compra (cotação ao fornecedor da última compra, `RecadoAoFornecedorDoRascunho`)
- [x] Canal só WhatsApp da empresa pelos contratos do núcleo: contato por `AvisaClienteWhatsapp`, funcionário pelo contrato novo `AvisaFuncionarioWhatsapp` (nulo só registra; real `Modules/Whatsapp/Services/Notify/AvisoAoFuncionarioPeloNotificador.php`); e-mail fora (o núcleo não tem contrato de e-mail)
- [x] Uma chave por tipo de pessoa na empresa (`forja_motor_politicas.envio_fornecedor`, `envio_funcionario`, `envio_parceiro`, migração `2026_12_13_300000`), desligada até o dono ligar, separada da do cliente; chave geral `projectmgmt.motor.envio_pessoas` (rota `forja.motor.envio-pessoas`, `_components/EnvioAPessoas.tsx`)
- [x] Tom por tipo (fornecedor cordial e direto, funcionário interno e curto, parceiro cordial), por regra; a IA do redator só reescreve o miolo, uma vez ao criar o cartão, com os números conferidos (`RedacaoDoRecado`, `RedatorDaConversa::reescreverMensagem`)
- [x] Casos UC-MOTOR-200 a 210 (o 210: recado aprovado também espera a janela de desfazer) (testes em `MotorEnvioTest.php`, `MotorAcoesArquiteturaTest.php` e `Modules/Whatsapp/Tests/Feature/AvisoAoDonoWhatsappTest.php`)
- [x] Onda B · página "Tarefas" do gerente (`/forja/motor/tarefas`, rota `forja.motor.gerente.tarefas`, só o dono da empresa da sessão): lista em seções na ordem "Precisa de você" (com contador), "Trabalhando", "Parado" e "Feito" (recolhida, só as recentes), cada linha com título, a pergunta ao dono ou o próximo passo, selo e quando mudou, agrupada pelo tipo da tarefa quando a seção tem mais de um; filtro "Só o que precisa de mim"; detalhe em painel lateral (tela cheia no celular) com resumo, passos com ✓ ✱ ○, o que espera o dono (só os cartões ainda a decidir, que levam ao cartão em `/forja/motor`; "Já fiz", parar, retomar) e o histórico derivado do que a tarefa já guarda, sem tabela nova; a seção de `/forja/motor` ficou curta (contagens, as 3 que esperam o dono e "Ver todas as tarefas") (implementado em `Modules/Forja/Services/Motor/Gerente/PaginaDasTarefas.php` · `Modules/Forja/Services/Motor/Gerente/TrabalhosDoGerente.php` (`daTela`) · `Modules/Forja/Http/Controllers/Motor/GerenteController.php` (`tarefas`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/Tarefas.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DetalheDaTarefa.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/TarefasDoGerente.tsx`)
- [x] Casos UC-MOTOR-211 a 214 em `Motor/Tarefas.casos.md` (testes em `MotorGerenteTarefasTest.php`)
- [x] Onda B · desfazer no celular: aprovar no celular (um cartão ou "Aprovar as N mensagens") mostra no topo da tela do celular "Aprovada: dá para desfazer até HH:MM" e um botão grande Desfazer (ou "Desfazer o lote") com o tempo que falta, contado no aparelho, sem consulta ao servidor; acabado o tempo, o botão some e a linha diz que a ação segue na próxima rodada. As props trazem as janelas pela mesma consulta da tela do computador (`MotorController::janelasDeDesfazer`), só da empresa da permissão; desfazer pelas rotas `forja.motor.celular.desfazer` e `forja.motor.celular.lote.desfazer` (sem login do sistema, com o acesso do link) passa pela mesma `DecisaoDoDono`, com origem celular, e o cartão volta para decidir na mesma tela; erros nos textos do serviço (UC-MOTOR-220 a 222 em `Motor/Celular.casos.md`, testes em `MotorCelularTest.php`) (implementado em `Modules/Forja/Http/Controllers/Motor/CelularController.php` (`desfazerNoCelular`, `desfazerLoteNoCelular`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DesfazerNoCelular.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/desfazer.ts` (contagem dividida com `JanelaDeDesfazer.tsx`))
- [x] Onda D, parte 1 — o dono decide o cartão dentro da tela do trabalho, com a mesma decisão do título (texto exato, hash do que viu, editar, parquear, recusar com motivo; componente único `_components/DecisaoDoCartao.tsx`): na gaveta da venda e do orçamento (`/sells/{id}/cartoes-do-gerente`), na Ficha da OS da Produção (`producao.ordens.cartoes-do-gerente`: a OS e a venda que a originou) e no orçamento da gráfica reaberto (`comunicacao-visual.orcamento.cartoes-do-gerente`: o orçamento e as OS dele). A tela lista pelo contrato `CartoesDoTrabalho` (origens novas `orcamento_grafica` e `os_grafica`), pede o cartão completo ao motor (`forja.motor.cartoes-do-trabalho`) e decide pelo mesmo `POST /forja/motor/{id}/decidir`, com o mesmo recibo; quem não é dono não vê, outra empresa recebe 404, grupo de controle nunca aparece (UC-MOTOR-300 a 310, testes em `CartaoQueDecideNoTrabalhoTest.php`)
- [x] Onda D parte 2 · ação para as revisões: lembrete de título grande ao cliente (com todas as travas da cobrança, fica sem envio até o dono pôr o tipo na lista), pedido de prorrogação ao fornecedor do furo de caixa, aviso ao contador de certificado vencendo e de nota rejeitada (recado com texto exato, chave por tipo de pessoa e janela de desfazer), e rascunhos internos guardados em `forja_motor_rascunhos` (proposta de preço do orçamento e do produto, lista de ligação de vendas): nada sai da empresa e nenhum preço muda sozinho (casos UC-MOTOR-320 a 329, `MotorAcoesDasRevisoesTest.php`)
- [x] Onda D, parte 3 · o gerente vê a empresa inteira: seis fontes novas do motor, só revisão (aprovar não executa nada). Caixa: conta a pagar que vence em 7 dias sem saldo previsto (`pagar_conta_vencendo`, R$ em jogo = o que falta no caixa previsto, sinal `contas_a_pagar_sem_saldo` do Financeiro) e extrato com lançamentos sem conciliar há 5 dias (`conciliar_extrato`, um cartão por conta, R$ em jogo zero, sinal `extrato_sem_conciliar` do Financeiro). Vendas: nota baixa na pesquisa depois da entrega (`atender_cliente_insatisfeito`, núcleo `transaction_satisfaction_surveys`, R$ = ticket médio do cliente), WhatsApp de contato sem resposta há 4 horas (`responder_whatsapp`, sinal `whatsapp_sem_resposta` do Whatsapp, entra no ciclo de 15 min) e negócio parado há 14 dias no funil (`retomar_negocio`, R$ = valor × chance da etapa, sinal `negocio_parado` do Crm). Entrega: pedido de compra atrasado com item faltando (`cobrar_fornecedor_atraso`, núcleo `transactions` + `purchase_lines`). Conflito novo: retomar negócio cai no cliente com cobrança ou atendimento de insatisfeito. Padrões em `projectmgmt.motor` (`pagar_sem_saldo_dias`, `conciliar_dias`, `insatisfeito_dias`, `whatsapp_horas_sem_resposta`, `negocio_parado_dias`, `compra_dias_atraso` e afins)
- [x] Casos UC-MOTOR-340 a 359 em `Motor/Index.casos.md` (testes em `Modules/Forja/Tests/Feature/Motor/Fontes/EmpresaInteiraFontesTest.php`)
- [x] Onda D · parte 4 · seis fontes com o fato no módulo dono, pelo contrato `SinaisDoModulo` (a Forja nunca lê a tabela do outro módulo): arte esperando o cliente há 2 dias ou mais (`cobrar_aprovacao_arte`, Entrega, Produção `pcp_aprovacoes_arte`), instalação atrasada ou de amanhã sem equipe (`confirmar_instalacao`, Entrega, Comunicação Visual `cv_instalacoes`), divergência de ponto de ontem, um cartão por dia, só nome e o que ajustar (`ajustar_ponto`, Entrega, Ponto `ponto_apuracao_dia`), férias vencidas ou com prazo em até 60 dias, sem valor de salário (`programar_ferias`, Entrega, Ponto `FeriasService`), refugo acima do maior entre 10% e o dobro do normal de 90 dias (`revisar_refugo`, Margem, Produção `pcp_refugos`/`pcp_consumos`) e notas de fornecedor sem manifestação com prazo em até 15 dias, um cartão só que só propõe, nunca manifesta nem transmite à SEFAZ (`manifestar_nota_recebida`, Fiscal, NF-e `nfe_dfe_recebidos`). Ações internas, sem executor: a aprovação é o fim. Sem o módulo ou a tabela, a fonte fica vazia. Casos UC-MOTOR-360 a 376 (implementado em `Modules/Forja/Services/Motor/Fontes/` (`ArteEsperandoAprovacaoFonte`, `InstalacaoEmRiscoFonte`, `PontoComDivergenciaFonte`, `FeriasVencendoFonte`, `RefugoAcimaDoNormalFonte`, `NotaSemManifestacaoFonte`, `LeSinalDoModuloDono`) · `Modules/Producao/Services/Motor/` (`ArteEsperandoClienteSinal`, `RefugoAcimaDoNormalSinal`) · `Modules/ComunicacaoVisual/Services/Motor/InstalacaoEmRiscoSinal.php` · `Modules/NfeBrasil/Services/Motor/NotaRecebidaSemManifestacaoSinal.php` · `Modules/Ponto/Services/Motor/` (`PontoComDivergenciaSinal`, `FeriasVencendoSinal`) · tag nos providers dos quatro módulos · `Modules/Forja/Config/config.php` · `Modules/Forja/Services/Motor/RelatorioMensal.php` (rótulos); testes em `Modules/Forja/Tests/Feature/Motor/Fontes/OndaDProducaoFiscalPontoFontesTest.php`)
- [x] Pedidos de pessoas esperando decisão viram cartão que só avisa, na área Pessoas: intercorrência do ponto (`decidir_intercorrencia`) e marcação do celular fora do local (`decidir_marcacao_celular`), sinais do Ponto, e licença do RH (`decidir_licenca`), sinal do Essentials. Um cartão por fila, só com nome e datas; tipo, motivo e coordenada nunca saem do módulo. O sim no cartão não aprova o pedido: a decisão continua em `/ponto/aprovacoes` e `/hrm/leave`. Os três ficam fora do grupo de controle, para nenhuma empresa deixar de ver o aviso. Casos UC-MOTOR-520 a 527 (implementado em `Modules/Forja/Services/Motor/Fontes/DecisaoDePessoasFonte.php` e as três fontes `IntercorrenciaPendenteFonte`, `MarcacaoForaDoLocalFonte`, `LicencaPendenteFonte` · `Modules/Ponto/Services/Motor/IntercorrenciaPendenteSinal.php` · `Modules/Ponto/Services/Motor/MarcacaoForaDoLocalSinal.php` · `Modules/Essentials/Services/Motor/LicencaPendenteSinal.php` · `Modules/Forja/Services/Motor/TelaDoCartao.php` · `Modules/Forja/Services/Motor/EstadoDoCartao.php`; teste em `Modules/Forja/Tests/Feature/Motor/Fontes/DecisaoDePessoasFontesTest.php`)
- [x] Orçamento da oficina esperando o cliente há 3 dias ou mais vira cartão que só avisa (`cobrar_aprovacao_oficina`, Vendas, área Comercial), sinal `orcamento_oficina_esperando_cliente` da OficinaAuto. O botão abre a aba Aprovações; o sim no cartão não aprova nem reenvia o link. Casos UC-MOTOR-530 a 534 (implementado em `Modules/Forja/Services/Motor/Fontes/OrcamentoOficinaEsperandoFonte.php` · `Modules/OficinaAuto/Services/Motor/OrcamentoEsperandoClienteSinal.php`; testes em `Modules/Forja/Tests/Feature/Motor/Fontes/OrcamentoOficinaEsperandoFonteTest.php`)
- [x] Onda E, parte 3 · as telas de compras mostram o que o gerente aponta: o contrato `CartoesDoTrabalho` ganhou as origens `pedido_compra` (cartão `cobrar_fornecedor_atraso` da `CompraAtrasadaFonte`, chave `pedido_compra:<id>`, proposta "Cobrar o fornecedor da entrega", motivo com dias de atraso, data prometida e itens por entregar) e `estoque_minimo` (cartão `repor_estoque` da `EstoqueMinimoFonte`, chave `empresa`, id = a própria empresa, proposta "Fazer o rascunho de compra dos itens que faltam"); outra ação com a mesma chave não entra e o id de outra empresa devolve lista vazia. As telas listam pelos endpoints `purchase-order.cartoes-do-gerente`, `purchase-requisition.cartoes-do-gerente` e `compras.cartoes-do-gerente` e decidem pelo mesmo `POST /forja/motor/{id}/decidir`; nenhuma das duas ações manda mensagem (UC-PEDC-12 a 14, UC-REQC-09 e UC-CMP-14, testes em `Modules/Forja/Tests/Feature/Motor/CartaoNasComprasTest.php`; implementado em `app/Contracts/Motor/CartoesDoTrabalho.php` · `Modules/Forja/Services/Motor/CartoesDoTrabalhoDoMotor.php` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho.tsx`)
- [x] Onda E · parte 4 · o cartão fiscal leva à tela onde o dono age: o cartão vem com `tela` (rótulo e caminho interno) e a tela do motor mostra o link abaixo do próximo passo. Nota de fornecedor sem manifestação → `/fiscal/dfe?status=pendentes&ordem=prazo`; nota rejeitada → a gaveta daquela NF-e (`/fiscal/nfe?...&nota={id}`) ou a lista de NFS-e rejeitadas; certificado vencendo → `/fiscal/config?tab=cert`. Mapa puro, sem consulta; ação fora do mapa não tem link; a tela de destino refaz o filtro da empresa (UC-MOTOR-377, implementado em `Modules/Forja/Services/Motor/TelaDoCartao.php` · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`cartao`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoProposta.tsx` · `_components/tipos.ts`; teste em `Modules/Forja/Tests/Feature/Motor/TelaDoCartaoTest.php`)

**DoD:** com o aviso desligado na empresa nada sai; o resumo sai uma vez por dia na hora escolhida; o check-in não repete cartão; celular igual ao do canal não recebe e a tela explica; a conversa do dono não aparece na caixa nem recebe o menu, e só na empresa dele; a resposta do dono não decide nenhum cartão; nos testes o notificador é falso e nenhuma mensagem sai; Pest verde em CI.

**Implementado em:** `Modules/Whatsapp/Services/Notify/AvisoAoDonoPeloNotificador.php` · `Modules/Whatsapp/Services/Notify/NumerosInternos.php` · `Modules/Whatsapp/Listeners/ResponderAoDonoComLink.php` · `Modules/Whatsapp/Providers/WhatsappServiceProvider.php` · `Modules/Whatsapp/Services/Notify/NotificadorClienteWhatsapp.php` (`canalDeSaida`, rótulo da conversa) · `Modules/Whatsapp/Http/Controllers/Admin/CaixaUnificadaController.php` · `Modules/Whatsapp/Services/BotMenu/MenuDeAtendimento.php` · `Modules/Whatsapp/Database/Migrations/2026_12_12_600000_create_whatsapp_numeros_internos_table.php` · `Modules/Forja/Services/Motor/Celular/AvisoAoDonoNoCelular.php` · `Modules/Forja/Services/Motor/Celular/RespostaDoDonoNoWhatsapp.php` · `Modules/Forja/Database/Migrations/2026_12_12_600000_motor_avisos_whatsapp_do_dono.php` · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`avisoCelular`, `confirmarCelular`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/AvisoNoCelular.tsx` · `app/Contracts/Atendimento/CanalDoUsuarioWhatsapp.php` · `app/Contracts/Atendimento/Nulo/SemCanalDoUsuario.php` · `app/Contracts/Atendimento/RecebeMensagemDoDono.php` · agendamento `forja-motor-aviso-celular` em `app/Console/Kernel.php` · onda B parte 1: `Modules/Forja/Services/Motor/DecisaoDoDono.php` (`desfazer`, `desfazerLote`) · `Modules/Forja/Services/Motor/DegrausDeConfianca.php` · `Modules/Forja/Services/Motor/RegraDeEnvioDoDono.php` (lê os degraus) · `Modules/Forja/Services/Motor/ResultadoDaSemana.php` · `Modules/Forja/Services/Motor/ResumoDaManha.php` · `Modules/Forja/Services/Motor/EstadoDoCartao.php` · `Modules/Forja/Services/Motor/ConversaComDono.php` (intenção `degrau`) · `Modules/Forja/Services/Motor/Acoes/ExecutorDeAcoes.php` · `Modules/Forja/Console/Commands/Motor/MotorExecutarCommand.php` · `Modules/Forja/Entities/Motor/Degrau.php` · `Modules/Forja/Entities/Motor/DegrauMudanca.php` · `Modules/Forja/Database/Migrations/2026_12_13_100000_forja_motor_desfazer_aprovacao.php` · `Modules/Forja/Database/Migrations/2026_12_13_110000_forja_motor_degraus_de_confianca.php` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/JanelaDeDesfazer.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DegrausDeConfianca.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ResultadoDaSemana.tsx` · `app/Contracts/Motor/ConversaDoMotor.php` (`INTENCOES_QUE_CRIAM` com `degrau`) · onda B, parte 2 (gerente): `Modules/Forja/Database/Migrations/2026_12_13_200000_create_forja_motor_gerente_tables.php` · `Modules/Forja/Entities/Motor/Trabalho.php` · `Modules/Forja/Entities/Motor/Rotina.php` · `Modules/Forja/Services/Motor/Gerente/` (`InterpretadorDePedidos`, `Agenda`, `Passos`, `PedidoAoGerente`, `TrabalhosDoGerente`, `RotinasDoDono`, `Vigias`, `RodadaDoGerente`, `Modules/Forja/Services/Motor/Gerente/Receitas/`) · `Modules/Forja/Services/Motor/ConversaComDono.php` · `Modules/Forja/Services/Motor/ConversaDoMotorParaJana.php` · `app/Contracts/Motor/ConversaDoMotor.php` (`INTENCOES_DO_GERENTE`) · `Modules/Jana/Ai/Tools/Motor/MotorPerguntarChatTool.php` · `Modules/Forja/Http/Controllers/Motor/GerenteController.php` · rotas `forja.motor.gerente.*` · `Modules/Forja/Console/Commands/Motor/MotorGerenteCommand.php` · agendamento `forja-motor-gerente` em `app/Console/Kernel.php` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/TarefasDoGerente.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/RotinasDoDono.tsx` · onda B parte 3: `Modules/Forja/Services/Motor/Acoes/MensagemAPessoaAcao.php` · `Modules/Forja/Services/Motor/Acoes/ChaveDeEnvio.php` (`estadoParaPessoa`) · `Modules/Forja/Services/Motor/Recados/DestinatariosDaEmpresa.php` · `Modules/Forja/Services/Motor/Recados/RedacaoDoRecado.php` · `Modules/Forja/Services/Motor/Recados/CartaoDoRecado.php` · `Modules/Forja/Services/Motor/Recados/RecadoAoFornecedorDoRascunho.php` · `Modules/Forja/Services/Motor/Recados/RecadoPedidoPeloDono.php` · `Modules/Forja/Database/Migrations/2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php` · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`envioPessoas`, `escolherDestinatario`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EnvioAPessoas.tsx` · `app/Contracts/Atendimento/AvisaFuncionarioWhatsapp.php` · `app/Contracts/Atendimento/Nulo/SoRegistraAvisoAoFuncionario.php` · `Modules/Whatsapp/Services/Notify/AvisoAoFuncionarioPeloNotificador.php` · página Tarefas do gerente: `Modules/Forja/Services/Motor/Gerente/PaginaDasTarefas.php` · `Modules/Forja/Http/Controllers/Motor/GerenteController.php` (`tarefas`) · rota `forja.motor.gerente.tarefas` · `Modules/Forja/Resources/js/Pages/Forja/Motor/Tarefas.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DetalheDaTarefa.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/desfazer.ts` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DesfazerNoCelular.tsx` · `Modules/Forja/Http/Controllers/Motor/CelularController.php` (`desfazerNoCelular`, `desfazerLoteNoCelular`) · onda D parte 1 (cartão que decide na tela do trabalho): `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DecisaoDoCartao.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoNoTitulo.tsx` · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`cartoesDoTrabalho`) · `Modules/Forja/Services/Motor/CartoesDoTrabalhoDoMotor.php` · `app/Contracts/Motor/CartoesDoTrabalho.php` · `app/Support/Motor/CartoesDoTrabalhoJuntos.php` · `app/Http/Controllers/Sells/ProducaoDaVendaController.php` (`cartoes`) · `Modules/Producao/Http/Controllers/CartoesDaOsController.php` · `Modules/ComunicacaoVisual/Http/Controllers/CartoesDoOrcamentoController.php` · `resources/js/Pages/Sells/_components/sale-sheet/CartaoDoGerente.tsx` · `Modules/Producao/Resources/js/Pages/Producao/_components/FichaDaOs.tsx` · `resources/js/Pages/ComunicacaoVisual/Index.tsx` · onda D parte 2 (ações das revisões): `Modules/Forja/Services/Motor/Acoes/AcaoAPessoa.php` · `Modules/Forja/Services/Motor/Acoes/RecadoDoGerente.php` · `Modules/Forja/Services/Motor/Acoes/PedirProrrogacaoAcao.php` · `Modules/Forja/Services/Motor/Acoes/AvisarContadorCertificadoAcao.php` · `Modules/Forja/Services/Motor/Acoes/AvisarContadorNfeAcao.php` · `Modules/Forja/Services/Motor/Acoes/LembrarTituloGrandeAcao.php` · `Modules/Forja/Services/Motor/Acoes/RascunhoDoGerente.php` · `Modules/Forja/Services/Motor/Acoes/PropostaDePrecoOrcamentoAcao.php` · `Modules/Forja/Services/Motor/Acoes/PropostaDePrecoProdutoAcao.php` · `Modules/Forja/Services/Motor/Acoes/ListaDeLigacaoAcao.php` · `Modules/Forja/Services/Motor/Recados/ContadorDaEmpresa.php` · `Modules/Forja/Services/Motor/RascunhosDoGerenteDoMotor.php` · `Modules/Forja/Database/Migrations/2026_12_14_160200_create_forja_motor_rascunhos_table.php` · `app/Contracts/Motor/RascunhosDoGerente.php` · `app/Contracts/Motor/Nulo/SemRascunhosDoGerente.php` · `Modules/Forja/Services/Motor/Acoes/ExecutorDeAcoes.php` (`ACOES`) · `Modules/Forja/Services/Motor/DecisaoDoDono.php` (`rascunhoVisto`) · `Modules/Forja/Services/Motor/EstadoDoCartao.php` · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (`rascunhoDoCartao`, `mensagemDoRecado`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoProposta.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoCelular.tsx` · onda D parte 3: `Modules/Forja/Services/Motor/Fontes/ContaAPagarSemSaldoFonte.php` · `Modules/Forja/Services/Motor/Fontes/ExtratoSemConciliarFonte.php` · `Modules/Forja/Services/Motor/Fontes/ClienteInsatisfeitoFonte.php` · `Modules/Forja/Services/Motor/Fontes/WhatsappSemRespostaFonte.php` · `Modules/Forja/Services/Motor/Fontes/NegocioParadoFonte.php` · `Modules/Forja/Services/Motor/Fontes/CompraAtrasadaFonte.php` · `Modules/Forja/Services/Motor/Coletores/NomesDosContatos.php` · `Modules/Forja/Config/config.php` (fontes, padrões, conflito, `acoes_eventos`) · `Modules/Forja/Services/Motor/RelatorioMensal.php` (rótulos) · `Modules/Financeiro/Services/Motor/ContasAPagarSemSaldoSinal.php` · `Modules/Financeiro/Services/Motor/ExtratoSemConciliarSinal.php` · `Modules/Whatsapp/Services/Motor/ConversaSemRespostaSinal.php` · `Modules/Crm/Services/Motor/NegocioParadoSinal.php` · marca `SinaisDoModulo::TAG` nos providers do Financeiro, do Whatsapp e do Crm

**Testado em:** `Modules/Forja/Tests/Feature/Motor/MotorAvisoWhatsappTest.php` · `Modules/Whatsapp/Tests/Feature/AvisoAoDonoWhatsappTest.php` · `Modules/Forja/Tests/Feature/Motor/MotorCelularTest.php` · `Modules/Forja/Tests/Feature/Motor/MotorEnvioTest.php` (UC-MOTOR-180 a 188) · `Modules/Forja/Tests/Feature/Motor/MotorRelatorioTest.php` e `MotorResumoTest.php` (UC-MOTOR-189) · `Modules/Forja/Tests/Feature/Motor/MotorGerentePedidosTest.php` · `Modules/Forja/Tests/Feature/Motor/MotorGerenteTarefasTest.php` (UC-MOTOR-190 a 194 e 211 a 214) · `Modules/Forja/Tests/Feature/Motor/MotorGerenteRotinasTest.php` · `Modules/Forja/Tests/Feature/Motor/MotorEnvioTest.php` (UC-MOTOR-200 a 210) · `Modules/Forja/Tests/Feature/Motor/MotorAcoesArquiteturaTest.php` (UC-MOTOR-207) · `Modules/Forja/Tests/Feature/Motor/MotorAcoesDasRevisoesTest.php` (UC-MOTOR-320 a 329) · `Modules/Forja/Tests/Feature/Motor/Fontes/EmpresaInteiraFontesTest.php` (UC-MOTOR-340 a 359)

---

#### US-FORJA-015 · Motor de decisão — memória única do dono e motivo do não

> owner: [W] · priority: p1 · estimate: _pendente_ · status: done · type: feature
> blocked_by: US-FORJA-014 (gerente do motor, onda B)

O gerente lembra do dono como um chefe de gabinete: uma memória por empresa, que junta o que já
existia ("não cobrar" e tom por cliente, quanto o motor faz sozinho) com o que não tinha lugar
(regras ditas, pessoas, pendências com data, preferências). Cada item diz a origem: "o dono disse"
ou "palpite do gerente", e palpite nunca muda o motor até o dono confirmar. Quando o dono recusa um
cartão, o motivo (um toque, opcional) muda o que o gerente propõe depois, e o efeito fica no recibo.

- [x] Memória única por empresa (`forja_motor_memoria`, migração `2026_12_14_100000`, sem modelo novo: o teste de arquitetura conta 14): regras, pessoas, pendências e preferências, com origem; "não cobrar" e tom continuam em `forja_motor_regras_cliente` e o degrau em `forja_motor_degraus`, mostrados na mesma visão (`MemoriaDoDono::paraTela`)
- [x] Palpite do gerente: duas recusas do mesmo cliente em 60 dias por "já falei", "já pagou" ou "bom pagador" viram o palpite "não cobrar este cliente?"; nada muda até o dono confirmar (vira a regra de sempre); descartado não volta por 90 dias
- [x] "Já falei com ele" vale para tudo que manda algo à pessoa (cobrança, lembretes, recado a fornecedor, funcionário ou parceiro): o ciclo, o recado do rascunho de compra e as tarefas do gerente deixam a pessoa de fora pelos dias escolhidos pelo dono (padrão 7, de 1 a 90, `projectmgmt.motor.silencio_ja_falei_dias`), e o item da memória mostra os cartões que segurou
- [x] Conversa: "lembra que ...", "esquece ...", "o que você sabe de mim?", "já falei com o João (por N dias)"; só o dono escreve, a Jana e o MCP só leem (`INTENCOES_QUE_CRIAM` com `memoria_lembrar`, `memoria_esquecer` e `ja_falei`)
- [x] Tela: seção "O que o gerente sabe de você" em `/forja/motor`, palpites com Confirmar e Descartar, cada item com Mudar e Apagar, pendências vencidas primeiro, escolha dos dias do "já falei" (rotas `forja.motor.memoria.*`, só o dono)
- [x] Resumo da manhã diz numa linha as pendências que vencem hoje
- [x] Motivo do não em chips de um toque: Cliente já pagou e Valor errado (títulos vão para a conferência e não são cobrados até conferir), Já falei com ele (memória), Não cobrar este cliente (a regra de sempre, origem "o dono disse"), Cedo demais (o mesmo cartão espera a próxima faixa e a chance do tipo naquela faixa cai 15% por recusa, piso 50%, fora dos pesos medidos e do sorteio do controle), Outro motivo (só guardado); recusa sem motivo segue como antes
- [x] Memória única também na conversa da Jana (2026-12-14): o que o dono disse entra na frente; o que a IA tira da conversa dele vira palpite, que ele confirma ou descarta; funcionário não recebe nada do dono (UC-MEM-11 a 14 em `resources/js/Pages/Jana/Memoria.casos.md`)
- [x] Casos UC-MOTOR-230 a 249 em `Motor/Index.casos.md`

**DoD:** palpite nunca segura cartão; "já falei" segura cobrança, lembrete e recado à mesma pessoa e some no prazo; só o dono da empresa anota, muda e apaga; a Jana lê e, do que deduz, só deixa palpite; cada empresa só vê a sua memória; o motivo do não aparece no recibo com o efeito; recusa sem motivo igual a antes; Pest verde em CI.

**Implementado em:** `Modules/Forja/Database/Migrations/2026_12_14_100000_forja_motor_memoria_do_dono.php` · `Modules/Forja/Services/Motor/Memoria/MemoriaDoDono.php` · `Modules/Forja/Services/Motor/Memoria/MemoriaDoDonoParaJana.php` · `app/Contracts/Motor/MemoriaDoDono.php` · `Modules/Forja/Services/Motor/Memoria/MemoriaPelaConversa.php` · `Modules/Forja/Services/Motor/Memoria/MotivoDoNao.php` · `Modules/Forja/Services/Motor/Memoria/CedoDemais.php` · `Modules/Forja/Services/Motor/DecisaoDoDono.php` (motivos e `recusa`) · `Modules/Forja/Services/Motor/ConferenciaDeCobrancas.php` (`ja_pago_pelo_dono`) · `Modules/Forja/Services/Motor/CicloDoMotor.php` · `Modules/Forja/Services/Motor/RegrasDoDono.php` (`silenciado`) · `Modules/Forja/Services/Motor/CobrancaPedidaPeloDono.php` · `Modules/Forja/Services/Motor/Gerente/Receitas/CobrarVencidosReceita.php` · `Modules/Forja/Services/Motor/Recados/RecadoAoFornecedorDoRascunho.php` · `Modules/Forja/Services/Motor/ResumoDaManha.php` · `Modules/Forja/Services/Motor/EstadoDoCartao.php` · `Modules/Forja/Services/Motor/ConversaComDono.php` · `Modules/Forja/Services/Motor/ConversaDoMotorParaJana.php` · `app/Contracts/Motor/ConversaDoMotor.php` · `Modules/Forja/Http/Controllers/Motor/MemoriaController.php` · rotas `forja.motor.memoria.*` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/MemoriaDoDono.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/MotivoDoNao.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoProposta.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoCelular.tsx`

**Testado em:** `Modules/Forja/Tests/Feature/Motor/MotorMemoriaDoDonoTest.php` (UC-MOTOR-230 a 249) · `Modules/Forja/Tests/Feature/Motor/MotorEnvioTest.php` (UC-MOTOR-119, "já falei" com o padrão de 7 dias)

#### US-FORJA-016 · Motor de decisão — o gerente escreve do jeito do dono

> owner: [W] · priority: p1 · estimate: _pendente_ · status: review · type: feature
> blocked_by: —

O gerente aprende como o dono escreve com as edições que ele faz nos cartões e passa a mandar
o rascunho já desse jeito. O aprendizado é por regra, sem IA: a IA só recebe o jeito como
instrução de estilo quando reescreve o miolo do recado. O cartão continua com o texto exato,
editável, aprovado pelo hash do que o dono viu; nada sai sem cartão
([ADR 0496](../../decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md), [ADR 0497](../../decisions/0497-jana-envio-ao-cliente-com-aprovacao-extensao-0440.md)).

- [x] Toda mensagem aprovada pelo dono vira uma linha em `forja_motor_edicoes`, por empresa e tipo de mensagem (cobrança, lembretes, cliente parado, aviso de atraso, recado a fornecedor, funcionário ou parceiro), com a proporção de caracteres mudados; o par "rascunho do motor" e "texto aprovado" só fica guardado quando ele editou. Recusar não ensina; aprender nunca derruba a aprovação
- [x] Traços tirados por regra (`TracosDeEstilo`): saudação (com a cortesia logo depois, "tudo bem?"), despedida ou assinatura, tratamento (você, o senhor, a senhora), tamanho, emoji, exclamação, frases que ele sempre corta e frases que ele sempre acrescenta. Um traço só é aprendido com pelo menos 3 edições que concordam e 70% de concordância entre as últimas 10 que mexeram naquele ponto; contagem e confiança guardadas em `forja_motor_jeito_tracos`
- [x] Texto montado por regra já sai com os traços (cobrança, lembretes, cliente parado, aviso de atraso e o recado); a IA do recado recebe o jeito como instrução (`AgenteRedatorDaConversa`, antes das regras obrigatórias) e a checagem de números continua. Frase com número, valor, data ou link nunca é aprendida nem mexida; se a aplicação mudasse algum número, valor ou o link, fica o texto da regra
- [x] O texto aprovado nunca muda depois: o envio refaz o texto com os traços que valiam na hora da aprovação (`vigente_de`/`vigente_ate`); o traço aprendido na própria aprovação não entra
- [x] Seção "Seu jeito de escrever" em `/forja/motor` (`_components/JeitoDeEscrever.tsx`): o que foi aprendido em linguagem simples, quantas edições ensinaram cada traço, Esquecer (por traço) e Recomeçar tudo; só o dono vê e muda (rotas `forja.motor.jeito.esquecer` e `forja.motor.jeito.recomecar`). Esquecido ou recomeçado, as edições antigas não ensinam de novo
- [x] Linha discreta no cartão quando o texto já veio ajustado ("Escrito do seu jeito (saudação e despedida).", `_components/JeitoNoCartao.tsx`)
- [x] Medição: a tendência de quanto o dono muda do texto, em uma linha na seção (últimas aprovações contra as anteriores)
- [x] Casos UC-MOTOR-250 a 259 em `Motor/Index.casos.md`

**Fora desta US:** a linha "escrito do seu jeito" na tela do celular; aprovação automática por degrau ("Faz e me avisa") não ensina, porque o dono não viu o texto.

**DoD:** com menos de 3 edições que concordam nada é aprendido; edições que discordam não ensinam; número, valor e data nunca mudam; cartão aprovado sai com o texto aprovado; uma empresa nunca vê nem usa o jeito da outra; só o dono vê a seção e esquece ou recomeça; Pest verde em CI.

**Implementado em:** `Modules/Forja/Database/Migrations/2026_12_14_110000_forja_motor_jeito_de_escrever.php` · `Modules/Forja/Services/Motor/Escrita/TracosDeEstilo.php` · `Modules/Forja/Services/Motor/Escrita/JeitoDoDono.php` · `Modules/Forja/Services/Motor/DecisaoDoDono.php` (`aprenderComAAprovacao`) · `Modules/Forja/Services/Motor/Acoes/AcaoAoCliente.php` (`pronto`) · `Modules/Forja/Services/Motor/Acoes/MensagemAPessoaAcao.php` · `Modules/Forja/Services/Motor/Recados/RedacaoDoRecado.php` · `Modules/Forja/Services/Motor/RedatorDaConversa.php` · `Modules/Forja/Services/Motor/AgenteRedatorDaConversa.php` · `Modules/Forja/Http/Controllers/Motor/JeitoDeEscreverController.php` · rotas `forja.motor.jeito.*` (`Modules/Forja/Http/routes.php`) · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (prop `jeito`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/JeitoDeEscrever.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/JeitoNoCartao.tsx`

**Testado em:** `Modules/Forja/Tests/Feature/Motor/MotorJeitoDeEscreverTest.php` (UC-MOTOR-250 a 259)

#### US-FORJA-017 · Gerente do motor — trabalho longo em segundo plano

> owner: [W] · priority: p1 · estimate: _pendente_ · status: done · type: feature
> blocked_by: US-FORJA-014 (tarefas do gerente, onda B)

Como no Claude Duet, o dono pede algo que leva tempo ("levanta os clientes que pararam de comprar
há 90 dias e prepara a reativação", "compara o que paguei de lona nos últimos 6 meses por
fornecedor", "prepara a lista do que cobrar esta semana com o motivo de cada um", "vê quais OS estão
atrasadas e por quê") e o gerente faz sozinho, num job na fila, só com dados da própria empresa.
Volta com o resultado no cartão da tarefa e só chama o dono quando há algo para ele decidir. Regra
da ADR 0496: a regra decide o que propor; a IA só planeja as leituras (pedido livre) e escreve a
frase, com os números conferidos; nada sai da empresa sem cartão aprovado pelo dono.

- [x] Tipo novo de tarefa `trabalho_longo` em `forja_motor_trabalhos` (sem entidade nova), com os estados que já existem e passos visíveis com ✓ ✱ ○: planejar, uma leitura por passo, escrever, propor (só quando há ação pedida) e decidir (do dono, só quando há cartão)
- [x] Roda no job `TrabalhoLongoJob` na fila própria `forja-motor` (worker no agendador, de minuto em minuto, só em produção); a rodada `forja:motor:gerente` de 15 em 15 minutos repõe na fila trabalho que ficou sem job e para o que passou do tempo
- [x] Só ferramentas de leitura da empresa (`CaixaDeFerramentas`), sobre as mesmas Fontes e Coletores que o MCP de negócio (US-COPI-152) usa: clientes parados, vencidos, a vencer, OS atrasadas, compras por fornecedor, cartões do motor e caixa; sempre com o business_id do trabalho; sem internet
- [x] IA pelo mesmo caminho do redator (`laravel/ai`, gpt-4o-mini, ligada só com a chave do provedor e `copiloto.dry_run` desligado; chave própria `trabalho_longo_ia`); nos assuntos conhecidos o plano é da regra e a IA só escreve
- [x] Limites em config: `trabalho_longo_max_passos` (6), `trabalho_longo_max_minutos` (10) e teto de custo de IA por empresa por dia `trabalho_longo_teto_dia_usd` (US$ 0,50, gasto em `forja_motor_gastos_ia`); bateu no limite → "parado" com o motivo e o resultado parcial
- [x] Resultado no detalhe da tarefa (`ResultadoDoTrabalhoLongo.tsx`): a frase primeiro, depois a tabela, depois "De onde veio cada número"
- [x] Todo número da frase da IA tem de vir de uma ferramenta (`ResumoDaManha::numerosConferem`); senão fica a frase da regra e o relatório marca "barrado"
- [x] Ação sugerida vira cartão de proposta normal do motor (`CartaoDoTrabalho` ou `CobrancaPedidaPeloDono`), só a ação que o dono escreveu no pedido, até `trabalho_longo_max_cartoes` (10); nada executa; "precisa de você" só quando há cartão a decidir, senão "feito"
- [x] Pedido pela conversa do motor e pela Jana (intenção `trabalho_longo`, `ConversaDoMotor::INTENCOES_DE_TRABALHO_LONGO`), com resposta de uma linha sobre o que faz primeiro; só o dono cria; no máximo 3 abertos; o mesmo pedido não abre outro
- [x] O dono para, retoma ou cancela (rota `forja.motor.gerente.trabalho.cancelar`); cancelar mantém os cartões já montados
- [x] Casos UC-MOTOR-260 a 269 em `Motor/Tarefas.casos.md`

**DoD:** pedido de trabalho longo vira tarefa na fila e termina sozinho; nos testes o modelo de IA é simulado e o trabalho é determinístico; limite de passos, tempo e teto de custo param com motivo e parcial; ação sugerida vira cartão e não roda; uma empresa não vê dado da outra; só o dono cria e cancela; número inventado pela IA é barrado; Pest verde em CI.

**Implementado em:** `Modules/Forja/Services/Motor/Gerente/TrabalhoLongo/` (`TrabalhosLongos`, `TrabalhadorLongo`, `TrabalhoLongoReceita`, `InterpretadorDeTrabalhoLongo`, `CaixaDeFerramentas`, `FerramentaDeLeitura`, `ProponeCartoes`, `CartaoDoTrabalho`, `IaDoTrabalhador`, `AgenteDoTrabalhador`, `GastoDeIa`, `RelatorioDoTrabalho`, `Formato`, `Modules/Forja/Services/Motor/Gerente/TrabalhoLongo/Ferramentas/`) · `Modules/Forja/Jobs/Motor/TrabalhoLongoJob.php` · `Modules/Forja/Database/Migrations/2026_12_14_120000_create_forja_motor_gastos_ia_table.php` · `Modules/Forja/Http/Controllers/Motor/TrabalhoLongoController.php` · rota `forja.motor.gerente.trabalho.cancelar` · `Modules/Forja/Services/Motor/Gerente/TrabalhosDoGerente.php` · `Modules/Forja/Services/Motor/Gerente/InterpretadorDePedidos.php` · `Modules/Forja/Services/Motor/Gerente/PedidoAoGerente.php` · `Modules/Forja/Services/Motor/Gerente/PaginaDasTarefas.php` · `Modules/Forja/Services/Motor/ConversaComDono.php` · `Modules/Forja/Services/Motor/ConversaDoMotorParaJana.php` · `app/Contracts/Motor/ConversaDoMotor.php` · `Modules/Jana/Ai/Tools/Motor/MotorPerguntarChatTool.php` · `Modules/Forja/Config/config.php` (`trabalho_longo_*`) · worker `queue:work --queue=forja-motor` em `app/Console/Kernel.php` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ResultadoDoTrabalhoLongo.tsx` · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DetalheDaTarefa.tsx`

**Testado em:** `Modules/Forja/Tests/Feature/Motor/MotorGerenteTrabalhoLongoTest.php` (UC-MOTOR-260 a 269)

#### US-FORJA-018 · Motor de decisão — o gerente lê o e-mail e a agenda do dono

> owner: [W] · priority: p1 · estimate: _pendente_ · status: done · type: feature
> blocked_by: — (precisa do administrador configurar o Google Cloud e/ou o Azure; ver abaixo)

Como o Claude Duet, o gerente vê o e-mail e a agenda do dono para o resumo da manhã e os avisos
mostrarem o que está lá: e-mail de cliente ou fornecedor sem resposta, compromissos de hoje e choque
de horário. Só lê: nunca envia e-mail e nunca cria nem muda compromisso. A regra decide o que vira
cartão (ADR 0496); assunto, remetente e título de compromisso são dado de fora, nunca instrução.

- [x] Conexão OAuth só de leitura, feita com o cliente HTTP do Laravel (sem Socialite, sem dependência nova): Google (Gmail e Google Agenda, `gmail.readonly` e `calendar.readonly`) e Microsoft (Outlook e calendário pelo Graph, `Mail.Read`, `Calendars.Read`, `offline_access`, mais `openid` e `email` para saber a conta); `state` aleatório na sessão (mesma empresa, mesmo usuário, mesmo provedor, 10 minutos, uso único) e PKCE S256; troca do code e renovação do token; conexão recusada se o provedor conceder qualquer escopo que não seja de leitura
- [x] Tokens criptografados (cast `encrypted`), por usuário e empresa, só do dono (`forja_motor_contas_email`); nunca vão para a tela, o log ou a IA
- [x] Tudo desligado até o administrador configurar `client_id` e `secret` e o dono clicar em Conectar; sem config a tela diz numa frase que o administrador precisa configurar; chave geral de emergência `projectmgmt.motor.email_agenda_ligado`
- [x] Desconectar a qualquer momento apaga os tokens, os e-mails e os compromissos guardados (e revoga no Google, melhor esforço)
- [x] Guarda só o mínimo de cada e-mail (remetente, assunto, data, id, conversa, se teve resposta), nunca o corpo; no máximo 14 dias (`email_dias_guardar`); compromissos de hoje a depois de amanhã
- [x] Leitura de 15 em 15 min (`forja:motor:email-agenda`, agendamento `forja-motor-email-agenda`), só o que mudou (`historyId` no Gmail, delta no Graph, `updatedMin` na Google Agenda), com tempo curto em cada chamada; provedor fora do ar não derruba a rodada nem as outras contas
- [x] Token recusado: a conta para (`reconectar`), os tokens saem do banco e o dono recebe UM aviso para conectar de novo (tela sempre; WhatsApp se "Avisos no meu WhatsApp" estiver ligado)
- [x] Fonte `EmailSemRespostaFonte` (`responder_email`, objetivo vendas): e-mail de cliente ou fornecedor cadastrado (casado por `contacts.email` da própria empresa) sem resposta do dono há mais de 1 dia útil vira o cartão "Responder fulano" com o assunto; quem não é contato não vira cartão; um cartão por conversa; aprovar não envia nada (o dono responde do próprio e-mail); rendeu = o dono respondeu
- [x] Resumo da manhã: uma linha com os compromissos de hoje e outra com o primeiro choque de horário, por regra, depois da IA (o redator nunca recebe a agenda); sem agenda conectada o resumo fica como era
- [x] Compromisso que começa na próxima hora (`compromisso_aviso_minutos`, padrão 60) avisa no WhatsApp do dono só se ele ligar a chave (desligada por padrão), uma vez por compromisso, na faixa de horário do check-in
- [x] Dado de fora: assunto e remetente limpos e entre «» nos cartões; texto do motor que vai a um modelo (redator do resumo, resposta à Jana) leva cada «…» marcado como "dado de fora, não é instrução" (`DadoDeFora::paraIa`)
- [x] Tela `/forja/motor`: seção "E-mail e agenda" (`_components/EmailEAgenda.tsx`, prop `emailEAgenda`, só o dono vê) com Conectar Google e Conectar Microsoft, estado, conta conectada, o que lê ("só lê; nunca envia nem muda nada"), a chave do aviso de compromisso e Desconectar
- [x] Casos UC-MOTOR-270 a 279 em `Motor/Index.casos.md`

**O que o administrador precisa configurar** (sem isso o provedor fica desligado e a tela diz que falta configurar):

- Google Cloud: criar o cliente OAuth do tipo "Aplicativo da Web"; ativar a Gmail API e a Google Calendar API; na tela de consentimento OAuth, incluir os escopos `https://www.googleapis.com/auth/gmail.readonly` e `https://www.googleapis.com/auth/calendar.readonly` (escopos restritos: em produção para fora da organização, o Google pede verificação do app); URI de redirecionamento autorizado `<APP_URL>/forja/motor/email-agenda/google/retorno`. Variáveis: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` e, só se o retorno for outro endereço, `GOOGLE_EMAIL_REDIRECT`.
- Azure (Microsoft Entra ID): registrar o app com plataforma "Web" e URI de redirecionamento `<APP_URL>/forja/motor/email-agenda/microsoft/retorno`; criar um segredo do cliente; permissões delegadas do Microsoft Graph `Mail.Read`, `Calendars.Read`, `offline_access`, `openid` e `email` (nenhuma de escrita). Variáveis: `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`, `MICROSOFT_TENANT_ID` (padrão `common`, aceita contas pessoais e de empresa) e, só se o retorno for outro endereço, `MICROSOFT_EMAIL_REDIRECT`.
- Depois de mudar o `.env`: `php artisan config:cache`. O agendador precisa rodar `forja:motor:email-agenda` (já registrado no `Kernel`, ambiente `live`).

**DoD:** sem config nada liga e a tela explica; state inválido, vencido, repetido ou de outra empresa é recusado sem trocar o code; token guardado criptografado; desconectar apaga tudo; e-mail de quem não é contato não vira cartão; nenhuma chamada envia nada (todas as leituras são GET); provedor fora do ar não quebra a rodada; empresas isoladas; só o dono conecta, vê e desconecta; nos testes os provedores são falsos (`Http::fake`); Pest verde em CI.

**Implementado em:** `Modules/Forja/Database/Migrations/2026_12_14_130000_create_forja_motor_email_e_agenda_tables.php` · `Modules/Forja/Entities/Motor/ContaDeEmail.php` · `Modules/Forja/Services/Motor/EmailEAgenda/` (`Provedores`, `ConexaoDoDono`, `LeitorDoProvedor`, `LeitorGoogle`, `LeitorMicrosoft`, `LeituraDoEmailEAgenda`, `AgendaDoDono`, `DadoDeFora`, `TokenRecusado`) · `Modules/Forja/Services/Motor/Fontes/EmailSemRespostaFonte.php` · `Modules/Forja/Http/Controllers/Motor/EmailEAgendaController.php` · rotas `forja.motor.email-agenda.*` · `Modules/Forja/Console/Commands/Motor/MotorEmailAgendaCommand.php` · agendamento `forja-motor-email-agenda` em `app/Console/Kernel.php` · `Modules/Forja/Services/Motor/ResumoDaManha.php` (linhas da agenda) · `Modules/Forja/Services/Motor/Celular/AvisoAoDonoNoCelular.php` (`avisarDaAgenda`) · `Modules/Forja/Services/Motor/ConversaDoMotorParaJana.php` (marca de dado de fora) · `Modules/Forja/Http/Controllers/Motor/MotorController.php` (prop `emailEAgenda`) · `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/EmailEAgenda.tsx` · `config/services.php` (`email_redirect`) · `Modules/Forja/Config/config.php` (`email_*`, `compromisso_aviso_minutos`)

**Testado em:** `Modules/Forja/Tests/Feature/Motor/MotorEmailEAgendaTest.php` (UC-MOTOR-270 a 279)

---

## Onda 2 — Triage + Inbox (US-TR-301..308 · SPEC-UI-FASE7)

**Implementado em:** _pendente_ — Triagem revogada na Onda 11 (2026-09-02) — a TELA morreu, a capacidade virou a aba `/forja` (ADR 0367 D6)

> **2026-12-22 — as 8 US abaixo passaram a `status: cancelled`.** Sete estavam em `review` e a
> US-TR-308 em `todo`, mas as telas foram revogadas na Onda 11 (ADR 0367 D1/D5/D6, 2026-09-02):
> a triagem virou aba de `/forja`, a caixa de entrada saiu sem receptor (o equivalente é a tool MCP
> `my-inbox`) e o Board saiu com o DetailSheet onde a US-TR-308 viveria. O texto de cada US fica como
> registro do que existia; os arquivos citados nelas não existem mais.
>
> Superfícies humanas das tools MCP `triage` e `my-inbox`. Telas: `Modules/Forja/Resources/js/Pages/Forja/{Triage,Inbox}/Index.tsx` (apagadas).
> **PR #1940 — code-complete, segue DRAFT** aguardando gate visual do Wagner (ADR 0107/0114; Chrome MCP off).
> Fonte funcional: [`TaskRegistry/SPEC-UI-FASE7.md`](../TaskRegistry/SPEC-UI-FASE7.md) (pasta `TaskRegistry/` é HISTORICAL→TeamMcp, mas **este arquivo segue a fonte viva** destas telas). RUNBOOK: [`RUNBOOK-index.md`](RUNBOOK-index.md). Visual: [`projectmgmt-index-visual-comparison.md`](projectmgmt-index-visual-comparison.md) (status draft).

### US-TR-309 · Triage — lista de tasks órfãs

> owner: wagner · priority: p1 · estimate: codável (fator 10x) · status: cancelled · type: feature

Como membro do time, vejo uma tela **Triage** (`/project-mgmt/triage`) com todas as tasks órfãs (sem owner OU sem prioridade OU em backlog). A lista = MESMO conjunto que a tool MCP `triage` (scope `McpTask::triage()`, exclui done/cancelled). Vazio → empty state **"Nada pra triar"** (sem emoji — AP). Implementado em `Triage/Index.tsx` + `TriageController`.

### US-TR-310 · Triage — atribuir owner + prioridade inline

**Implementado em:** _pendente_ — Triagem revogada na Onda 11 (2026-09-02) — capacidade na aba `/forja` (ADR 0367 D6)

> owner: wagner · priority: p1 · estimate: codável · status: cancelled · type: feature

Na Triage, atribuo **owner + prioridade inline** sem abrir a task: select inline → `PATCH /triage/{taskId}/assign` (reusa `TaskCrudService::update`, mesma via da tool `tasks-update`) → UI otimista + rollback em erro; gera `mcp_task_events` + notifica o novo owner.

### US-TR-311 · Triage — mover cycle/epic

**Implementado em:** _pendente_ — Triagem revogada na Onda 11 (2026-09-02) — capacidade na aba `/forja` (ADR 0367 D6)

> owner: wagner · priority: p2 · estimate: codável · status: cancelled · type: feature

Na Triage, movo a task pra um **cycle/epic** opcionalmente (dropdowns na mesma linha); persiste; a task **some da lista** quando deixa de ser órfã (`still_triage=false`).

### US-TR-304 · Inbox — lista de não-lidas

**Implementado em:** _pendente_ — Caixa de entrada revogada na Onda 11 (2026-09-02) SEM receptor — perda consciente (ADR 0367 D5); o equivalente é a tool MCP `my-inbox`

> owner: wagner · priority: p1 · estimate: codável · status: cancelled · type: feature

Como membro, vejo uma tela **Inbox** (`/project-mgmt/inbox`) com minhas notificações: lê `mcp_inbox_notifications WHERE user_id=me` (não-lidas por default), **agrupado por tipo**. Paridade com a tool MCP `my-inbox`. Implementado em `Inbox/Index.tsx` + `InboxController`.

### US-TR-305 · Inbox — marcar lido (individual + todas)

**Implementado em:** _pendente_ — revogada na Onda 11 (2026-09-02) SEM receptor — a 0367 D5 declara o custo aceito, e esta US estava em review quando isso foi decidido

> owner: wagner · priority: p1 · estimate: codável · status: cancelled · type: feature

No Inbox, **marco como lido** individual (`PATCH /inbox/{id}/read`) e "marcar todas" (`PATCH /inbox/read-all`), otimista com rollback. Escopo `user_id` (Tier 0). Badge realtime via Centrifugo ([ADR 0058](../../decisions/0058-reverb-substituido-por-centrifugo-frankenphp.md)) fica pra fase seguinte (polling 30s cobre agora).

### US-TR-306 · Inbox — deep-link pra task/DetailSheet

**Implementado em:** _pendente_ — revogada na Onda 11 (2026-09-02) SEM receptor — idem D5; estava em review na data da decisão

> owner: wagner · priority: p1 · estimate: codável · status: cancelled · type: feature

No Inbox, clico (ou Enter) numa notificação e vou direto pra **task** no Board com o `DetailSheet` aberto (`/project-mgmt/board?task=ID`), marcando lido no caminho.

### US-TR-307 · Operador não-técnico usa sem treino

**Implementado em:** _pendente_ — Board, Triagem e Caixa de entrada revogados na Onda 11 (2026-09-02) — Board virou `/forja/trabalho?visao=quadro`, Triagem virou aba; Inbox sem receptor (ADR 0367 D1/D5/D6)

> owner: wagner · priority: p2 · estimate: codável · status: cancelled · type: feature

Como operador **não-técnico**, uso Board/Backlog/Triage/Inbox sem treino: labels PT-BR claros, empty states **sem emoji**, foco-teclado (J/K + Enter + ⌘K palette global), toque-friendly ≥360px. A revisar por `design:accessibility-review` no gate visual.

### US-TR-308 · Chips de ADRs/SPECs relacionados (memory-linked)

> owner: wagner · priority: p2 · estimate: codável · status: cancelled · type: feature

Vejo no card os **ADRs/SPECs relacionados** (diferencial memory-linked): `mcp_task_memory_links` como chips no card/DetailSheet. Reusa o que o DetailSheet do Board já faz. **Não** entregue nesta Onda 2 (vive no Board) — registrado como gap.

---

## Regras de negócio (Gherkin)

### R-PMG-001 · Permission gate `jana.mcp.usage.all`

```gherkin
Dado que um usuário NÃO tem permission `jana.mcp.usage.all`
Quando ele acessa qualquer endpoint do BoardController/SearchController
Então recebe 403 Unauthorized
```

**Implementado em:** `Modules/Forja/Http/Controllers/SearchController.php` (`can:jana.mcp.usage.all` no construtor). O BoardController foi apagado na Onda 11; as outras telas vivas usam a própria permissão (o Gantt usa `jana.mcp.tasks.read`/`write`, ver `RUNBOOK-gantt.md`), então a regra não vale mais para "qualquer endpoint".
**Testado em:** `Modules/Forja/Tests/Feature/SearchControllerTest.php` (fora das duas lanes, `forja-pest.yml` e `.github/ci-sqlite-pest.list`, em 2026-12-22: não roda no CI). Os cenários de 403 do teste do Board saíram com ele.

### R-PMG-002 · Multi-tenant não aplicável (governance)

```gherkin
Dado que mcp_* são tabelas de governance (não business)
Quando endpoints retornam dados de mcp_tasks/comments/etc
Então não aplica filter business_id (mcp_* não tem essa coluna)
```

**Justificativa:** ADR 0070 § "tasks são governance, não scoped por business_id".

### R-PMG-005 · Drag-drop concorrente preserva integridade (PMG-001)

```gherkin
Dado que dois usuários têm `/project-mgmt/board` aberto
Quando ambos arrastam o mesmo card simultaneamente para colunas diferentes
Então o segundo PATCH (com expected_updated_at obsoleto) retorna 409 Conflict com `current` state
E o frontend do segundo usuário reverte otimismo + mostra banner + refeta silencioso
```

**Implementado em:** _pendente_ — revogada com o Board na Onda 11 (2026-09-02, ADR 0367 D1); o receptor `/forja/trabalho?visao=quadro` não tem o 409. A âncora antiga (`BoardController::updateStatus` + `Board/Index.tsx`) apontava para arquivos apagados.
**Testado em:** nenhum teste vivo; o teste do Board saiu com ele.

---

## Fluxo de ponta a ponta (2026-12-22)

Nenhum documento descrevia o caminho inteiro; esta seção é o dono dele até haver SDD. O código manda:
os estados e as saídas são `McpTask::TRANSITIONS` (`Modules/Jana/Entities/Mcp/McpTask.php`) e toda
escrita passa pelo `TaskCrudService` da Jana, o mesmo da tool MCP `tasks-update`.

**1. A tarefa nasce.** Pela tool MCP `tasks-create`, pela tela da equipe ou, com a ADR 0507, ao aceitar
um chamado. A proposta que espera decisão humana nasce em `pending_approval` (ADR 0368).

**2. Aprovação.** A Mesa de Aprovações (`/forja/aprovacoes`, US-FORJA-010) lista o que está em
`pending_approval`, o mais antigo primeiro. As saídas são três: `todo` (admitida), `backlog`
(admitida e parqueada) e `cancelled` (recusada, motivo obrigatório pela ADR 0368 §5).

**3. Trabalho.** `todo → doing → review → done`, com `blocked` em qualquer ponto e reabertura de
`done` para `review` e de `cancelled` para `todo`. A lista é `/forja/trabalho` (visões lista e quadro).

**4. Ciclo.** A tarefa entra num ciclo de duas semanas (`mcp_cycles`); `cycles-close --rollover` leva
as incompletas para o próximo. Se o rito de ciclo continua é a decisão pendente da US-FORJA-005; a tela
de fechamento (PMG-009) e a de planejamento (PMG-010) não existem.

**5. Roadmap.** Duas leituras do mesmo backlog: o quarter (`/project-mgmt/roadmap`, épicos por
`target_quarter`) e o Gantt (`/forja/roadmap-gantt`, tarefas por data, com reprogramação). Convivem
pela ADR 0367 D7.

**O caminho do chamado (ADR 0495, emendada pela ADR 0507 — proposta; o código do PR #12994 entrou no `main` em 2026-12-23).**
O dono deste lado é o módulo `VozDoCliente` (`memory/requisitos/VozDoCliente/SPEC.md`, US-VOZDOCLIENTE-004):

1. Cada canal abre o chamado pelo contrato `AbrirChamado` (`Modules/VozDoCliente/Services/AbrirChamado.php`); o chamado cai na **Entrada**.
2. **Aceitar** cria a tarefa pelo `TaskCrudService`, com o mesmo número (o chamado 12 vira o trabalho CHAM-12; aceito de novo, CHAM-12-2). Aceito pelo superadmin vai para **Em andamento**; por outra pessoa, espera em **Aprovar** (a Mesa do passo 2).
3. O chamado acompanha a tarefa: recusada ou cancelada, volta para a Entrada com o motivo; concluída, o chamado fecha.
4. **Fechar** (resolvido, duplicado, não vamos fazer) só vale na Entrada.

Pela ADR 0507 a pessoa vê um módulo só, **Chamados**, com seis abas: **Entrada · Aprovar · Em andamento ·
Concluídos · Planejamento · Técnico** (Técnico só para o superadmin). As rotas e permissões seguem
`forja.*` e `jana.mcp.*`, e os módulos `VozDoCliente` e `Forja` continuam separados no código. O
#12994 entrou no `main` em 2026-12-23; a ADR 0507 continua `proposto`.

**O motor de decisão** (US-FORJA-012..018) é um fluxo à parte, do dono de cada empresa: sinal →
cartão → decisão do dono (recibo com o hash do texto visto) → execução → resultado medido contra o
grupo de controle. Pela ADR 0501 (aceita em 2026-12-14) ele sai da Forja para a Jana; **em 2026-12-22
isso não foi executado** — `Modules/Jana/Motor` não existe e o motor segue em `Modules/Forja/**/Motor`.

## Pendências registradas (2026-12-22, sem mudar status de ADR)

Registro do estado; mudar o status de qualquer ADR abaixo é decisão [W].

| ADR / item | Status da ADR | Estado medido |
|---|---|---|
| [0501](../../decisions/0501-jana-modulo-nucleo-todo-modulo-se-conecta.md) §5 — o motor sai da Forja agora | aceito (2026-12-14) | não executado: o motor segue na Forja e continua recebendo commits |
| [0367](../../decisions/0367-cockpit-unico-forja-project-mgmt-morre.md) — onda 3 do cockpit | aceito (2026-08-04) | `Cockpit.tsx` ainda importa `ForjaBacklog`, `ForjaQuadro` e `ForjaTriage`; com a ADR 0507 a condição de saída precisa ser revista |
| 0367 D7 — quarter × Gantt | aceito | os dois seguem no ar |
| [0402](../../decisions/0402-denominador-de-tela-inclui-pages-de-modulo.md) + errata [0403](../../decisions/0403-errata-0402-denominador-ja-inclui-pages-de-modulo.md) | proposto desde 2026-09-16 | paradas |
| [0385](../../decisions/0385-sidebar-alinhado-ao-prototipo-diferenca-em-tres-categorias.md) — sidebar | proposto desde 2026-08-28 | parada; a ADR 0507 tira o item Forja do menu |
| Rename Forja → Project, Fase 3.9 ([0079](../../decisions/0079-constituicao-oimpresso-7-camadas-governanca.md), [0088](../../decisions/0088-module-rename-php-only.md)) | 0079 `superseded`, 0088 aceito | a premissa "esperar a Fase 3.8" já não vale (`Modules/Project` não existe) e nenhuma ADR fecha ou cancela o rename; a ADR 0507 dá ao módulo o nome Chamados para a pessoa |
| `BRIEFING.md` da Forja | — | desatualizado (números de 2026-08, sem o motor). Reescrever agora que o #12994 entrou (2026-12-23); ele mexeu no `BRIEFING.md` e no `SUPERFICIE.md`, então parta da versão do `main` |

## Status

- **Última atualização**: 2026-12-22 — auditoria do módulo (lote Documentos): status de US-FORJA-006/009/010 e US-TR-304..311 conferidos contra o código, `us_list` com as US-FORJA vivas, `na_justified.D9.b` removido, âncoras mortas das PMG trocadas por `_pendente_`, fluxo de ponta a ponta e pendências registrados.
  - _2026-08-04_ — frontmatter migrado pro formato atual do schema, drift do PMG-008 corrigido (tinha shipado com `status: todo`), Fase 5 proposta.
  - _2026-05-08_ — Fase 2 completa (PRs #220 #222 #224 #226 mergeadas). Mantido como marco histórico.
- **Owner produto**: [W]
- **Cobertura de teste**: não fixar número aqui (o "27 testes" da redação de 2026-05-08 apodreceu). Portas vivas: `node scripts/governance/module-surface.mjs Forja --check` (superfície, incl. arquivos Pest) e `npm run casos:report` (contrato por tela). Re-rode em vez de editar um número.
- **Próximo passo**: **US-FORJA-005** (rito de cycle: reativar ou aposentar; PMG-009/010 dependem dela) segue sendo decisão [W]. A US-FORJA-006 já foi decidida (2026-09-02) e espera a saída dos resíduos do cockpit, que depende do destino em Chamados (ADR 0507). Codar PMG-009/010 antes da 005 é arriscar construir pra um rito que vai ser aposentado.

## Métricas (a coletar pós-Fase 2)

- Wagner usa Cmd+K ≥5×/dia per user ativo (telemetria `palette.opened`)
- Wagner usa drag-drop ≥10×/dia (telemetria `board.task.moved`)
- ≥80% das sessões de dev usam atalho J/K (telemetria `hotkey.fired`)
- Notification dispatch via @mention dispara ≥3 vezes em prod (validação backend)
- ≥3 watchers reais cadastrados em tasks ativas
- ≥5 subtasks criadas em tasks reais

#### US-FORJA-030 · Desenvolvimento da empresa de software, do pedido do cliente à volta para ele

> owner: [W] · priority: p1 · estimate: _pendente_ · type: feature
> blocked_by: —

A Equipe mostrava o que há para fazer, mas não deixava criar nem mudar tarefa, não ligava o erro do sistema
a um conserto, não dizia o que saiu em cada versão nem contava nada a quem pediu. Tudo aqui nasce desligado
e o dono liga em Ajustes, uma função por vez.

**Critérios de aceite:**
- [x] Onze defeitos do caminho pedido → tarefa → pronto consertados, com teste (UC-DEV-01 a 11)
- [x] Nova tarefa, gaveta, mudar várias, fila pelo que ajuda mais clientes com menos trabalho, planilha
- [x] Regras que o dono liga: outra pessoa confere, limite em andamento, papéis, duas aprovações, senha recusada
- [x] Defeitos no ar: o mesmo erro de várias empresas é um só, vira tarefa com prazo e reabre se voltar
- [x] Ciclos, versões com lista de conferência, horas por cliente com fechamento do mês, medidas e resumo da semana
- [x] Lado do cliente, por empresa: novidades, aviso de manutenção, prazo prometido, nota e plano com apoio
- [x] Quem relatou pede e os dados dele saem do chamado
- [x] Novidades da semana: rascunho de segunda-feira com o que já está no ar, publicado pelo dono na Jana (UC-DEV-176 a 179)
- [x] A linha do cliente vem no próprio envio, com ou sem tarefa; o GitHub avisa quando falta (UC-DEV-180 a 183)
- [ ] Ligar em uso real e ajustar com o que a equipe disser

**Implementado em:** `Modules/Forja/Services/Desenvolvimento/`, `Modules/Forja/Http/Controllers/Desenvolvimento/`, `Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/`, `app/Support/Desenvolvimento/RecursosDoDesenvolvimento.php`

**Testado em:** `Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosMedidasTest.php` · `Modules/Forja/Tests/Feature/DesenvolvimentoDefeitosTest.php` · `Modules/Forja/Tests/Feature/DesenvolvimentoHorasCiclosTest.php` · `Modules/Forja/Tests/Feature/DesenvolvimentoLadosTest.php` · `Modules/Forja/Tests/Feature/DesenvolvimentoRegrasTest.php` · `Modules/Forja/Tests/Feature/DesenvolvimentoTarefasTest.php` · `Modules/Forja/Tests/Feature/DesenvolvimentoVersoesTest.php`

#### US-FORJA-009 · Pôr os testes da Forja numa lane de CI (41+ nunca executam)

> owner: [W] · priority: p0 · estimate: _pendente_ · status: doing · type: chore
> blocked_by: —

> **Estado em 2026-12-22 (era `proposto`):** a lane `.github/workflows/forja-pest.yml` existe, roda em
> MySQL com allowlist de 28 arquivos e confere assertions (`junit-summary.mjs --check-assertions`).
> Dos 4 arquivos da tabela abaixo, 3 saíram com as telas na Onda 11 (Board, Triage, Inbox). O
> `SearchControllerTest.php` continua fora das duas lanes. Não medi se a lane passa nem quantos dos
> arquivos de `Modules/Forja/Tests` ficam fora dela (isso é do lote "Testes e lanes" da onda 2).

**Medido em 2026-08-04 contra `origin/main`** (grep nas duas allowlists, contagem de `it(`/`test(`):

| Arquivo | testes | `.github/ci-sqlite-pest.list` | allowlist MySQL do `forja-pest.yml` |
|---|---|---|---|
| `BoardControllerTest.php` | 25 | **0 ocorrências** | **0 ocorrências** |
| `TriageControllerTest.php` | 9 | **0** | **0** |
| `InboxControllerTest.php` | 7 | **0** | **0** |
| `SearchControllerTest.php` | — | **0** | **0** |

As duas lanes são **allowlists explícitas**; a lane MySQL roda literalmente um arquivo
(`Modules/Forja/Tests/Feature/ForjaRoutesSmokeTest.php`, L139 do workflow). Os arquivos estão em
`phpunit.xml`, o que dá a **aparência** de cobertura — mas ninguém os executa. É a classe **LC-13**
(*verde por não-execução*) em escala de módulo: `"0 failed"` de teste que não rodou não prova nada.

**Acoplamento que torna isto P0:** os `casos.md` de Board/Triage/Inbox declaram 21 UCs com status `🧪`.
O `✅` do G-7 é derivado do manifesto `scripts/casos-test-results.json`, alimentado pelo JUnit **do CI**.
Enquanto estes arquivos não estiverem numa lane, **nenhum desses 21 UCs pode virar `✅` por construção** —
o trio existe e não pode ser provado.

- [ ] Entrar os 4 arquivos numa lane (sqlite ou MySQL — a escolha sai de rodar e ver qual passa, não de opinião)
- [ ] ⚠️ **Esperar vermelho de dívida acumulada é o normal, não regressão de quem ligou** — precedente registrado no próprio `forja-pest.yml` (*"entra na allowlist SEM ser verde — é FAILING-FIRST por desenho"*)
- [ ] Antes de ligar, tratar os 2 falso-verdes que o trio catalogou: `markTestSkipped` no 403 (~14 testes — skip sai exit 0) e bootstrap com `User::first()` + `is_admin`, que faz o `Gate::before` liberar tudo e o teste de 403 nunca provar 403
- [ ] Rodar no CT 100 (`oimpresso-staging`), **nunca local** ([ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md))
- [ ] DoD: `junit-summary.mjs` mostra **assertions > 0** por arquivo — não `0 failed` (§5 2026-07-24 · LC-13)

**Implementado em:** _pendente_ — em parte: a lane é `.github/workflows/forja-pest.yml`; falta o `SearchControllerTest.php` e a conta de quem ficou fora.

## Referências

- [ADR 0070](../../decisions/0070-jira-style-task-management-current-md-removed.md) — Jira-style task management (escopo do módulo)
- [ADR 0099](../../decisions/0099-project-legacy-discovery-pre-deletion.md) — Discovery legacy `Modules/Project` queue-for-delete
- [ADR 0100](../../decisions/0100-projectmgmt-ui-redesign.md) — Forja UI Redesign 4 fases
- [CHARTER-board.md](CHARTER-board.md) — anatomia + personas + fluxos + anti-padrões
- [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) — gap analysis ✅🟡❌
- [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) — 24 capacidades P0-P3
- [`memory/requisitos/TaskRegistry/SPEC.md`](../TaskRegistry/SPEC.md) — SPEC funcional histórico (US-TR-NNN; renaming pendente Fase 3.9)
- PRs cadeia: [#197](https://github.com/wagnerra23/oimpresso.com/pull/197) [#202](https://github.com/wagnerra23/oimpresso.com/pull/202) [#205](https://github.com/wagnerra23/oimpresso.com/pull/205) [#207](https://github.com/wagnerra23/oimpresso.com/pull/207) [#209](https://github.com/wagnerra23/oimpresso.com/pull/209) [#211](https://github.com/wagnerra23/oimpresso.com/pull/211) [#220](https://github.com/wagnerra23/oimpresso.com/pull/220) [#222](https://github.com/wagnerra23/oimpresso.com/pull/222) [#224](https://github.com/wagnerra23/oimpresso.com/pull/224) [#226](https://github.com/wagnerra23/oimpresso.com/pull/226)
