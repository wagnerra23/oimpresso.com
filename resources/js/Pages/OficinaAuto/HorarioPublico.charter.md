---
id: resources-js-pages-oficina-auto-horario-publico-charter
page: /pedir-horario/{token}
component: resources/js/Pages/OficinaAuto/HorarioPublico.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-horario-publico.md
related_prototype: n/a (sem protótipo; segue a AprovacaoPublica)
related_us: [US-OFICINA-051]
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

# Charter — Oficina Auto · Pedir horário (cliente)

> **v1 · 2026-12-24.** Pedido do Wagner: "Inclua automação e ia".

## Mission
O cliente pede um horário sozinho e a oficina decide.

## Goals
- Nome, celular, placa, melhor dia, período e motivo.
- Diz que o horário só vale depois da confirmação.

## Non-Goals
- NÃO mostra a agenda, vagas nem dado de outro cliente.
- NÃO marca sozinho nem manda mensagem.

## UX targets
- Funciona em 360 px sem rolagem horizontal.

## Automation hooks
- `POST /pedir-horario/{token}`, 15 por minuto.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca criar agendamento sem alguém da oficina aceitar.
- Nunca dizer se a placa já é cliente.
