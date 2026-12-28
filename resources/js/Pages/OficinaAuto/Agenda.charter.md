---
id: resources-js-pages-oficina-auto-agenda-charter
page: /oficina-auto/agenda
component: resources/js/Pages/OficinaAuto/Agenda.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-agenda.md
visual_source: oficina-page.jsx
related_us: [US-OFICINA-049]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0265-oficina-reparo-erradica-locacao
tier: A
charter_version: 1
---

# Charter — Oficina Auto · Agenda

> **v1 · 2026-12-22.** Forma aprovada pelo [W] no protótipo (`oficina-page.jsx` §Agenda).

## Mission
Mostrar que veículos chegam em cada dia e transformar a chegada em OS sem digitar tudo de novo.

## Goals
- **Dias** em botões, com quantos veículos cada um tem: hoje, os seis seguintes e os dias adiante com entrada.
- **Marcar entrada**: veículo, dia, hora e motivo.
- **Uma ação por situação**: hoje, "Chegou, abrir OS"; em outro dia, "Confirmar". Cancelar pede confirmação.
- **Chegada vira OS**: a Nova OS abre com veículo, cliente e motivo, e a entrada fica ligada à OS criada.
- **Não vieram**: entrada de dia passado, ainda sem OS, continua à vista por 30 dias.
- **Mesmos dados e regras do app das lojas** (`AppMobile/api/oficina-agenda.md`).

## Non-Goals
- NÃO avisa o cliente: marcar, confirmar e cancelar só mudam a agenda.
- NÃO é agendamento feito pelo cliente na internet (`OficinaAuto.charter.md`).
- NÃO reserva box nem mecânico sem a função `equipe` ligada na empresa; sem ela, dois veículos no mesmo horário valem.

## UX targets
- A 1280 px a linha cabe sem rolagem horizontal, com o menu lateral aberto. No celular vira um bloco.

## Automation hooks
- `only: ['entradas', 'flash', 'errors']` em cada mudança.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca criar a OS fora da transação que marca a entrada como atendida.
- Nunca tirar o escopo da empresa das consultas de entrada, veículo ou cliente.
- Nunca criar um `status` novo para "confirmado": o app das lojas não o conhece.
- Nunca vocabulário de locação ou caçamba.
