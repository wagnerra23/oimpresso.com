---
id: resources-js-pages-relatorios-itens-index-charter
page: /reports/items-report
component: resources/js/Pages/Relatorios/Itens/Index.tsx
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
  derived_screens: [Relatorios/Itens]
  divergence_from_blueprint: "tela própria em vez de aba (hub D2 pendente)"
related_runbook: memory/requisitos/Relatorios/RUNBOOK-itens.md
---

# Page Charter — /reports/items-report (DRAFT)

> Draft · responde no endereço de sempre ([W] 2026-12-25 "Começar agora"); a Blade só com `?classico=1` · casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Mostrar de qual compra saiu cada item vendido ou baixado, para quem foi e por quanto.

## Goals

- Uma linha por saída ligada a um lote de compra (venda, ajuste, transferência ou fabricação), 25 por página, em ordem de produto.
- Valores da mesma consulta do DataTable (`consultaItens`); o total das saídas soma todas as páginas.
- Dois períodos: o da saída e o da compra.
- Busca, arquivo e impressão.

## Non-Goals

- ❌ Calcular, somar ou arredondar valor na tela.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | A porta é a mesma da Blade | `ReportController::itemsReport` e a rota |
| R2 | Só compras do negócio da sessão e das lojas permitidas | `consultaItens` |
| R3 | Preço de compra e valor das saídas que não são venda só para quem tem `view_purchase_price` | `telaItens` |

## Refs

RUNBOOK: [`RUNBOOK-itens.md`](../../../../../memory/requisitos/Relatorios/RUNBOOK-itens.md) · ADR 0093 · ADR 0104 · ADR 0358.
