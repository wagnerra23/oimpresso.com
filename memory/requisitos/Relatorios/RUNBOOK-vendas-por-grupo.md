---
slug: relatorios-runbook-vendas-por-grupo
title: "Relatórios — Runbook do relatório Vendas por produto, abas Por categoria e Por marca"
type: runbook
module: Relatorios
tela: Relatorios/VendasPorGrupo/Index
owner: W
status: ativo
last_validated: "2026-12-28"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
---

# RUNBOOK — Vendas por categoria e por marca

## 1. Objetivo

`GET /reports/product-sell-grouped-by` responde Inertia `Relatorios/VendasPorGrupo/Index`: uma linha por categoria ou, com
`group_by=brand`, por marca (estoque atual, quantidade vendida, subtotal), 25 por página, com o rodapé da página como o da
Blade. O XHR sem `X-Inertia` segue sendo o JSON do DataTable das abas da Blade.

## 2. Pré-condições

Permissão `purchase_n_sell_report.view` (a da Blade). Nada de schema.

## 3. Passo-a-passo (F1–F4)

1. **F1** — este RUNBOOK + charter + casos ao lado da Page.
2. **F2** — `tests/Feature/Relatorios/VendasEVendedoresPorPadraoTest.php`: o JSON da Blade, as props da Page e a conta à mão.
3. **F3** — a consulta sai do ramo `ajax()` para `consultaVendasPorGrupo()` e `somaPorGrupo()`, sem mudança de regra.
4. **F4** — smoke comparando com as abas da Blade em `/reports/product-sell-report?classico=1`.

## 4. Divergências declaradas

- **Estoque atual:** a Blade mostra o saldo de um dos produtos vendidos do grupo; a Page soma todos, nas lojas que a pessoa pode ver.
- Ordem por nome (a Blade abre sem ordem definida).

## 5. Falta para o cutover (F5 — decisão [W])

Apagar a Blade pede 30 dias sem uso dela.
