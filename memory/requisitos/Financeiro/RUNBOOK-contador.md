---
slug: financeiro-runbook-contador
title: "Financeiro — Runbook Contador parceiro (`/financeiro/configuracoes/contador`)"
type: runbook
module: Financeiro
tela: Financeiro/Configuracoes/Contador
owner: W
status: ativo
last_validated: "2026-12-12"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
---

# RUNBOOK — Contador parceiro (`/financeiro/configuracoes/contador`)

> **Tipo:** F1 PLAN do processo MWART ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)).
> **Origem:** onda 2 de usabilidade ([W] 2026-12-12, alvo screen-grade 98). A tela já existe em React; este
> runbook registra o escopo das passadas de usabilidade, que são **só de apresentação**.

## Escopo permitido (só apresentação)

Rótulo, foco, `aria-*`, contraste por token do DS, estado vazio, erro acionável, confirmação antes de ação
com efeito, densidade e responsividade. Mudança em props, endpoint, payload ou cálculo de valor fica fora:
é Regra Mestre (`memory/proibicoes.md`) e decisão [W].

## Contrato que não muda

Prop `accesses`; `POST /financeiro/configuracoes/contador/grant` e `DELETE /financeiro/configuracoes/contador/{id}`. Consentimento LGPD (Art. 7º, II) segue obrigatório e validado no servidor.

## Validação

- `npx tsc --noEmit -p .` e `npx vitest run` dos testes da tela.
- Pest (contrato do endpoint) só no CT 100.
- Smoke manual em biz=1, nunca biz=4.
