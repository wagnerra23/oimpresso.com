---
last_validated: "2026-12-31"
slug: runbook-todo
title: "RUNBOOK — /essentials/todo (Tarefas)"
type: runbook
module: Essentials
page: /essentials/todo
component: resources/js/Pages/Essentials/Todo/Index.tsx
status: rascunho
updated_at: 2026-12-31
version: 0.1
owner: W
---

# RUNBOOK — /essentials/todo (Tarefas)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela(s) que
> **já estão em React**. Criado no lote de usabilidade do Essentials (2026-12-12, alvo screen-grade 98): o hook
> `block-mwart-violation` exige RUNBOOK antes de qualquer edição, e esta área não tinha.
> Telas: `Essentials/Todo/Index`, `Todo/Create`, `Todo/Edit`, `Todo/Show`.

## 1. Estrutura

- Controller: `Modules/Essentials/Http/Controllers/ToDoController.php`.
- A Page só mostra e envia o que o controller já define; esta onda **não** muda prop, rota, validação nem payload.

## 2. Escopo desta onda (só usabilidade)

- Create/Edit: PageHeader canon modo FOCO, seletor de atribuídos com busca (`_components/SeletorUsuarios`), horas estimadas como número, erro por campo, Ctrl+S e aviso ao sair sem salvar.
- Index/Show: cores de status e prioridade por token do DS (sem `amber/sky/emerald/rose` crus), alvos de clique e rótulos acessíveis.

Fora de escopo: contrato de dado/endpoint, cálculo de valor/estoque, Blade legado.

### Onda seguinte: tarefa ligada à OS (US-ESS-024, 2026-12-31)

Esta muda payload e validação:

- `essentials_to_dos` ganha `os_tipo` + `os_id` (sem FK, porque a OS pode estar em quatro tabelas). Nulos = tarefa avulsa.
- Create/Edit recebem a prop adiada `ordens`, vinda do contrato `App\Contracts\Producao\OrdemDaTarefa`; Edit/Show recebem `os` e `os_oculta`.
- O par anda junto. Ausente no envio, a ligação não muda; os dois nulos, desliga. Com `os_oculta`, a tela não envia o par.

## 3. Multi-tenant Tier 0 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

O escopo por `business_id` é do controller; a Page não filtra tenant. Os testes de contrato da tela (`TodoFormsContratoTest`, `TodoTest`, `MultiTenantTodoTest`)
seguem como a prova de isolamento e não mudam nesta onda.

## 4. QA (F4)

Smoke de tela em biz=1 (nunca biz=4): abrir, salvar o caminho feliz, conferir o aviso de alteração não salva e o
Ctrl+S. Scorecards em `memory/governance/scorecards/screens/essentials-*.yaml`.
