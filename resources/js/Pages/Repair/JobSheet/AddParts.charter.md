---
id: resources-js-pages-repair-job-sheet-add-parts-charter
page: /repair/job-sheet/add-parts/{id}
component: resources/js/Pages/Repair/JobSheet/AddParts.tsx
related_prototype: n/a (herda PT-02 Form-Drawer; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-05-15"
parent_module: Repair
related_adrs: [104, 93]
related_us: [US-REPA-007]
tier: A
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/os-page.jsx"
  blueprint_screenshot_approval: "SYNC_LOG (pendente)"
  derived_screens: [AddParts]
  divergence_from_blueprint: "form add-peças não existe no blueprint OS (assumido fluxo POS) — reuso parcial header+stats apenas"
related_runbook: memory/requisitos/Repair/RUNBOOK-jobsheet-add-parts.md
---

# Page Charter — /repair/job-sheet/add-parts/{id}

## Mission

Adicionar peças (variations) à OS pra cobrar do cliente. Form com lista editável (variation + qty).

## Goals

- Tabela peças (add/remove rows)
- Variation lookup (select async)
- Submit POST → `saveParts`
- Avisar que as peças entram na venda e saem do estoque quando a OS conclui

## Non-Goals

- ❌ Sem FSM (action não-transitiva)
- ❌ Sem edit OS

## UX Targets

- Add row sem recarregar página
- 1280px ok

## UX Anti-patterns

- ❌ Tabela sem header sticky em muitas peças

## Automation Hooks

- POST `/repair/job-sheet/save-parts/{id}` legacy preservado
- Permission `job_sheet.create` OR `edit`

## Automation Anti-hooks

- ❌ NÃO consome estoque ao salvar parts (a baixa é na conclusão da OS, `VendaDaOs`). Com a OS já aprovada no fluxo, salvar ajusta só a reserva (UC-JSP-11)
- ❌ NÃO chama LLM

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-15 | Agent W3-E | Inicial |
| 2026-12-21 | [W+C] | Decisão [W]: a venda da OS soma as peças e baixa o estoque; a tela avisa |
| 2026-12-28 | [W+C] | Salvar peças ajusta a reserva da OS já aprovada; o saldo não muda |
| 2026-12-29 | [W+C] | O pedido de conclusão é de uma OS só (UC-JSP-13); concluída ou com venda valendo, as peças não mudam (UC-JSP-14); no celular a lista cabe na tela |
