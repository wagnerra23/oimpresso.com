---
id: resources-js-pages-relatorios-vendasporgrupo-index-charter
page: /reports/product-sell-grouped-by
component: resources/js/Pages/Relatorios/VendasPorGrupo/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/relatorios-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-28"
parent_module: Relatorios
related_adrs: [93, 104, 358]
related_us: [US-REL-002]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/relatorios-page.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [Relatorios/VendasPorGrupo]
  divergence_from_blueprint: "tela própria em vez de aba (hub D2 pendente)"
related_runbook: memory/requisitos/Relatorios/RUNBOOK-vendas-por-grupo.md
---

# Page Charter — /reports/product-sell-grouped-by (DRAFT)

> Draft · responde no endereço desde 2026-12-28 ([W] 2026-12-25 "Começar agora"); o JSON do DataTable da Blade não muda (UC-RVG-01) · casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Mostrar quanto saiu de cada categoria ou de cada marca, em quantidade e em valor, e quanto ainda há em estoque.

## Goals

- Uma linha por categoria ou por marca (`group_by=brand`), 25 por página, em ordem de nome.
- Quantidades e valores da mesma consulta do DataTable (`consultaVendasPorGrupo`).
- Rodapé da página como o da Blade.

## Non-Goals

- ❌ Calcular, somar ou arredondar valor ou quantidade na tela.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Ver exige `purchase_n_sell_report.view`, a mesma da Blade | `ReportController::productSellReportBy` |
| R2 | Só vendas finalizadas do negócio da sessão e dos locais permitidos | `consultaVendasPorGrupo` |
| R3 | O estoque soma o saldo de todos os produtos do grupo vendidos no filtro, nas lojas que a pessoa pode ver; a Blade mostra o de um só | `telaVendasPorGrupo` |

## Refs

RUNBOOK: [`RUNBOOK-vendas-por-grupo.md`](../../../../../memory/requisitos/Relatorios/RUNBOOK-vendas-por-grupo.md) · ADR 0093 · ADR 0104 · ADR 0358.
