---
slug: financeiro-runbook-advisor
title: "Financeiro — Runbook Portal do Contador (`/advisor/login` e `/advisor`)"
type: runbook
module: Financeiro
tela: Financeiro/Advisor/Login + Financeiro/Advisor/Dashboard
owner: W
status: ativo
last_validated: "2026-12-12"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
---

# RUNBOOK — Portal do Contador (`/advisor/login` e `/advisor`)

> **Tipo:** F1 PLAN do processo MWART ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)).
> **Origem:** onda 2 de usabilidade ([W] 2026-12-12, alvo screen-grade 98). A tela já existe em React; este
> runbook registra o escopo das passadas de usabilidade, que são **só de apresentação**.

## Escopo permitido (só apresentação)

Rótulo, foco, `aria-*`, contraste por token do DS, estado vazio, erro acionável, confirmação antes de ação
com efeito, densidade e responsividade. Mudança em props, endpoint, payload ou cálculo de valor fica fora:
é Regra Mestre (`memory/proibicoes.md`) e decisão [W].

## Contrato que não muda

Login: `POST /advisor/login` (`email`, `password`, `remember`) no guard `web-advisor`. Dashboard: props `advisor`, `clientes`, `total_clientes`; `POST /advisor/logout`. Não existe rota de reset de senha (Non-Goal do charter).

## Validação

- `npx tsc --noEmit -p .` e `npx vitest run` dos testes da tela.
- Pest (contrato do endpoint) só no CT 100.
- Smoke manual em biz=1, nunca biz=4.
