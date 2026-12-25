---
id: resources-js-pages-oficina-auto-funcoes-charter
page: /oficina-auto/funcoes
component: resources/js/Pages/OficinaAuto/Funcoes.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-funcoes.md
related_prototype: n/a (sem protótipo; segue o cartão de funções da gráfica)
related_us: [US-OFICINA-050]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
tier: A
charter_version: 1
---

# Charter — Oficina Auto · Funções por empresa

> **v1 · 2026-12-24.** Pedido do Wagner: ligar as funções novas em todas as oficinas, sem travar trabalho em andamento.

## Mission
Quem cuida da plataforma liga as funções da oficina, empresa por empresa, vendo antes o que travaria.

## Goals
- **Uma empresa por cartão**: quantas pessoas, quantas OS em andamento e quantas funções ligadas.
- **Um botão liga o que pode.** O que travaria fica desligado e diz o motivo.
- **Uma a uma**, para quem quer escolher, e **Desligar todas** para voltar atrás na hora.

## Non-Goals
- NÃO aparece para a empresa cliente: só `superadmin`.
- NÃO muda pacote, permissão, limite de IA nem ajuste da empresa.
- NÃO liga em todas as empresas de uma vez: uma por vez, conferindo.

## UX targets
- No celular, os botões descem para baixo do nome e nada rola para o lado.

## Automation hooks
- `PUT /oficina-auto/funcoes/{empresa}` devolve a empresa já conferida de novo.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca ligar função com motivo contra, nem oferecer um jeito de forçar.
- Nunca usar a empresa da sessão: a empresa vem no endereço.
