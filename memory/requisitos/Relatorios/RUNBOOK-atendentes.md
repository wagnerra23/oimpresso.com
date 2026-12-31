---
slug: relatorios-runbook-atendentes
title: "Relatórios — Runbook do relatório Atendentes"
type: runbook
module: Relatorios
tela: Relatorios/Atendentes/Index
owner: W
status: ativo
last_validated: "2026-12-31"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0104-processo-mwart-canonico-unico-caminho'
---

# RUNBOOK — Atendentes

## 1. Objetivo

`GET /reports/service-staff-report` responde Inertia `Relatorios/Atendentes/Index`, 25 linhas por página. O XHR sem `X-Inertia` segue sendo o JSON da
Blade, que abre com `?classico=1`.

## 2. Pré-condições

As permissões do charter. Nada de schema.

## 3. Passo-a-passo (F1–F4)

1. **F1** — este RUNBOOK + charter + casos ao lado da Page.
2. **F2** — `tests/Feature/Relatorios/ItensAjustesEAtendentesTest.php`: o JSON da Blade, as props da Page e a conta à mão.
3. **F3** — `telaAtendentes()` lê as mesmas vendas que a Blade pede a `/sells?list_for=service_staff_report`.
4. **F4** — smoke comparando com a Blade em `/reports/service-staff-report?classico=1`.

## 4. Divergências declaradas

- A clássica pede as vendas a `/sells`, que exige também permissão de venda; sem ela a lista dava erro. A Page abre com a permissão do relatório.

## 5. Falta para o cutover (F5 — decisão [W])

Apagar a Blade pede 30 dias sem uso dela.
