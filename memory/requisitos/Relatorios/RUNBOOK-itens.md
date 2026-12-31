---
slug: relatorios-runbook-itens
title: "Relatórios — Runbook do relatório Itens"
type: runbook
module: Relatorios
tela: Relatorios/Itens/Index
owner: W
status: ativo
last_validated: "2026-12-31"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
---

# RUNBOOK — Itens

## 1. Objetivo

`GET /reports/items-report` responde Inertia `Relatorios/Itens/Index`, 25 linhas por página. O XHR sem `X-Inertia` segue sendo o JSON da
Blade, que abre com `?classico=1`.

## 2. Pré-condições

As permissões do charter. Nada de schema.

## 3. Passo-a-passo (F1–F4)

1. **F1** — este RUNBOOK + charter + casos ao lado da Page.
2. **F2** — `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`: o JSON da Blade, as props da Page e a conta à mão.
3. **F3** — `consultaItens()` sai do ramo `ajax()`, sem mudança de regra.
4. **F4** — smoke comparando com a Blade em `/reports/items-report?classico=1`.

## 4. Divergências declaradas

- A clássica mostra a quantidade vendida no lugar da devolvida; a Page mostra a devolvida.
- O rodapé soma quantidade e subtotal; a Blade somava também preços unitários.
- O custo pede `view_purchase_price`, a permissão de ver preço de compra do resto do sistema.

## 5. Falta para o cutover (F5 — decisão [W])

Apagar a Blade pede 30 dias sem uso dela.
