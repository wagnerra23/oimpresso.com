---
slug: 0502-cycle-id-estado-vivo-vinculo-task-cycle
number: 502
title: "O vínculo da task com o cycle é estado vivo e se grava pelas tools MCP"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-17"
module: jana
quarter: 2026-Q4
tags: [jana, forja, tasks, cycle, mcp, taskregistry, sync]
supersedes: []
supersedes_partially:
  - "0144-tasks-db-canonico-spec-template"
superseded_by: []
related:
  - "0144-tasks-db-canonico-spec-template"
  - "0070-jira-style-task-management-current-md-removed"
pii: false
review_triggers:
  - "Segundo caminho de vínculo task→cycle criado fora do TaskCrudService"
  - "Decisão de aposentar ou derivar o campo sprint"
---

# ADR 0502 — O vínculo da task com o cycle é estado vivo

## Contexto

Em 2026-12-17 o [W] reativou o rito de cycle (US-FORJA-005) e foi criado o CYCLE-2026-W52. Ao tentar pôr as
20 tasks da semana nele, apareceram dois buracos:

1. **Nada grava o vínculo.** A tool `tasks-update` só aceitava `sprint`, que é outro campo. Na Forja, o
   `UpdateTaskRequest` aceita `cycle_id`, mas nenhuma rota o usa. Só o rollover do `cycles-close` e o
   `jana:cycles-auto-close-expired` gravavam `cycle_id`.
2. **O sync apaga o vínculo.** A ADR 0144 pôs `cycle_id` entre os campos que o SPEC.md reflete. Quase nenhum
   SPEC declara `cycle:` (e sem `project:` no frontmatter a resolução dá null), então o `syncAll()`, que roda
   pelo webhook e a cada 10 minutos, gravava null por cima do vínculo. Isso desfazia até o rollover que já
   existia.

Linear, Jira, Shortcut, GitHub Projects e Plane tratam o ciclo como campo do tracker, mudado ali, e não como
texto do documento da issue.

## Decisão

1. **`cycle_id` é estado vivo** (emenda o quadro da ADR 0144). Ele entra em
   `TaskParserService::LIVE_STATE_FIELDS`. Em task que já existe, o sync não o sobrescreve. Em task nova, o
   valor inicial continua vindo do SPEC (`cycle:` na linha da US ou `default_cycle` no frontmatter).
2. **O vínculo se grava pela tool `tasks-update`**, parâmetro `cycle`: key, id numérico ou `current`; `—`
   desvincula. A gravação passa pelo `TaskCrudService::update`, que já tem lock, auditoria e evento.
3. **Não há vínculo entre projetos.** Se a task tem `project_id`, ele precisa ser o do cycle. Task sem projeto
   (a maioria das US de SPEC) aceita qualquer cycle. Key repetida em dois projetos é recusada como ambígua.
4. **`tasks-list` filtra por cycle** (`cycle:<key|id|current|none>`), o que as tools `cycles-*` já mandavam
   usar.
5. **O campo `sprint` fica como está nesta decisão**: um rótulo livre, sem vínculo. Aposentá-lo ou derivá-lo do
   cycle fica para uma decisão própria; até lá, o vínculo de verdade é só o `cycle_id`.

## Consequências

**Positivas:** o rito reativado tem como receber tasks; o rollover deixa de ser desfeito pelo sync; o filtro
que as tools prometiam passa a existir.

**Negativas / Trade-offs:** mudar `cycle:` no SPEC de uma US que já existe não move mais a task, assim como já
era para status e owner; quem quiser mover usa a tool. Continuam dois campos parecidos (`sprint` e `cycle_id`)
até a decisão do item 5.

## Fora desta decisão

Ação na tela da Forja (US-TR-311, PMG-010), vínculo em lote, entrada automática no cycle ativo quando a task
vai para `doing`, e uma tool para editar goal e metas de um cycle já criado.

## Alternativas descartadas

- **Escrever `cycle:` no SPEC de cada US.** Mistura estado vivo com documentação, o erro que a ADR 0144
  corrigiu para status, e exige um PR a cada vínculo.
- **Usar o campo `sprint` como vínculo.** Nenhuma leitura do cycle (`cycles-active`, `cycles-close`, Gantt)
  olha para ele.
