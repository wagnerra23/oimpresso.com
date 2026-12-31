---
id: resources-js-pages-relatorios-ajustes-index-charter
page: /reports/stock-adjustment-report
component: resources/js/Pages/Relatorios/Ajustes/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/relatorios-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: Relatorios
related_adrs: [93, 104, 358]
related_us: [US-REL-002]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/relatorios-page.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [Relatorios/Ajustes]
  divergence_from_blueprint: "tela própria em vez de aba (hub D2 pendente)"
related_runbook: memory/requisitos/Relatorios/RUNBOOK-ajustes.md
---

# Page Charter — /reports/stock-adjustment-report (DRAFT)

> Draft · responde no endereço de sempre ([W] 2026-12-25 "Começar agora"); a Blade só com `?classico=1` · casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Mostrar quanto saiu do estoque por ajuste no período, por motivo e por documento.

## Goals

- Os quatro totais (normal, anormal, total e recuperado) e o total por motivo.
- A lista dos ajustes, 25 por página, do mais novo para o mais antigo; a ref. abre o detalhe.
- Período padrão = ano financeiro, como a Blade.
- Arquivo e impressão.

## Non-Goals

- ❌ Calcular, somar ou arredondar valor na tela.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Ver exige `stock_report.view`, a mesma da Blade | `ReportController::getStockAdjustmentReport` |
| R2 | Só ajustes do negócio da sessão e das lojas permitidas | `consultaAjustes` |
| R3 | A lista segue as permissões da lista de ajustes (`purchase.view`, `purchase.create` ou só os próprios) | `telaAjustes` |
| R4 | Valor só para quem tem `view_purchase_price` | `telaAjustes` |

## Refs

RUNBOOK: [`RUNBOOK-ajustes.md`](../../../../../memory/requisitos/Relatorios/RUNBOOK-ajustes.md) · ADR 0093 · ADR 0104 · ADR 0358.
