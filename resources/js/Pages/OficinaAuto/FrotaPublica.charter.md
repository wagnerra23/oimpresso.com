---
id: resources-js-pages-oficina-auto-frota-publica-charter
page: /frota/{token}
component: resources/js/Pages/OficinaAuto/FrotaPublica.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-frota-publica.md
related_prototype: n/a (sem protótipo; segue a AprovacaoPublica)
related_us: [US-OFICINA-050]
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

# Charter — Oficina Auto · Página da frota (gestor)

> **v1 · 2026-12-24.** Pedido do Wagner: casos de uso de oficina pequena, média e grande.

## Mission
O gestor da frota vê os carros, as OS e os valores dele, contesta e conta defeito sem ligar.

## Goals
- **Veículos** com o que está vencido.
- **Ordens de serviço** com situação e valor, por carro.
- **Contestar** uma OS e **contar um defeito**.

## Non-Goals
- NÃO mostra nada de outro cliente, nem custo da oficina.
- NÃO aprova orçamento nem paga por aqui.

## UX targets
- Funciona em 360 px sem rolagem horizontal.

## Automation hooks
- `POST /frota/{token}` com `acao` contestar ou relatar.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca aceitar carro ou OS que não seja do cliente do link.
- Nunca enviar o link sozinho: quem atende copia.
