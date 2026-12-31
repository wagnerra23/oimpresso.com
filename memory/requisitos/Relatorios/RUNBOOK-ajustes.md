---
slug: relatorios-runbook-ajustes
title: "Relatórios — Runbook do relatório Ajustes de estoque"
type: runbook
module: Relatorios
tela: Relatorios/Ajustes/Index
owner: W
status: ativo
last_validated: "2026-12-31"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
---

# RUNBOOK — Ajustes de estoque

## 1. Objetivo

`GET /reports/stock-adjustment-report` responde Inertia `Relatorios/Ajustes/Index`, 25 linhas por página. O XHR sem `X-Inertia` segue sendo o JSON da
Blade, que abre com `?classico=1`.

## 2. Pré-condições

As permissões do charter. Nada de schema.

## 3. Passo-a-passo (F1–F4)

1. **F1** — este RUNBOOK + charter + casos ao lado da Page.
2. **F2** — `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`: o JSON da Blade, as props da Page e a conta à mão.
3. **F3** — `consultaAjustes()` e `totaisDosAjustes()` saem do ramo `ajax()`, sem mudança de regra.
4. **F4** — smoke comparando com a Blade em `/reports/stock-adjustment-report?classico=1`.

## 4. Divergências declaradas

- Os quatro totais em valor pedem `view_purchase_price`, como a coluna de valor da lista.
- Excluir ajuste não fica aqui: é ação da lista de ajustes.

## 5. Falta para o cutover (F5 — decisão [W])

Apagar a Blade pede 30 dias sem uso dela.
