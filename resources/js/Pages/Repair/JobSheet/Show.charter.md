---
id: resources-js-pages-repair-job-sheet-show-charter
page: /repair/job-sheet/{id}
component: resources/js/Pages/Repair/JobSheet/Show.tsx
related_prototype: n/a (herda PT-03 Detalhe; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-05-15"
parent_module: Repair
related_us: [US-REPA-007]
related_adrs: [104, 143, 93, 149]
tier: A
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/os-page.jsx"
  blueprint_screenshot_approval: "SYNC_LOG (pendente)"
  derived_screens: [Show]
  divergence_from_blueprint: "FSM panel é elemento adicional não presente no blueprint (módulo FSM canônico ADR 0143)"
related_runbook: memory/requisitos/Repair/RUNBOOK-jobsheet-show.md
---

# Page Charter — /repair/job-sheet/{id}

## Mission

Detalhe completo de OS com FSM panel pra executar transições canônicas (ADR 0143 quando pipeline iniciado) OU mostrar empty state "Iniciar pipeline FSM" quando legacy.

## Goals — Features

- Header: OS#, status (badge legacy ou FSM stage), botões Edit/AddParts/Print
- Detalhes: cliente, aparelho (brand/device/model/serial), defects, condition
- Checklist read
- Parts usadas (peças cobradas)
- Anexos (foto + docs via `HasArquivos`)
- Timeline activities (activity_log)
- **FSM Panel** lateral: actions disponíveis ou "Iniciar pipeline"
- **Cobrança** abaixo do painel: valor e link para o título da venda que a OS gerou, ou por que ainda não há (UC-JSS-09). Só leitura

## Non-Goals

- ❌ Edit inline (vai pra /edit)
- ❌ UPDATE direto `current_stage_id` (proibido — FSM service)
- ❌ Delete inline (vai pra confirm dialog)
- ❌ Print PDF inline (rota separada)

## UX Targets

- FSM panel renderiza em <500ms (chama `/api/repair/job-sheets/{id}/fsm-actions` async)
- Activities defer (lista pode ser grande)
- Anexos defer
- 1280px ok

## UX Anti-patterns

- ❌ Modal redundante pra ação non-critical FSM
- ❌ Toast spam

## Automation Hooks

- FSM execute via POST `/repair/job-sheets/{id}/fsm-action` → `ExecuteStageActionService` (ADR 0143)
- `business_id` scope
- Permission `job_sheet.view_all` OU `view_assigned`

## Automation Anti-hooks

- ❌ NÃO faz UPDATE direto em `current_stage_id` (trait `GuardsFsmTransitions` bloqueia)
- ❌ NÃO acessa OS de outro biz (Tier 0)
- ❌ NÃO chama LLM no render

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-15 | Agent W3-E | Charter inicial Wave 3 B6 Repair |
| 2026-12-21 | [CC] | Seção Cobrança e peças em lista (UC-JSS-08/09) |
