---
id: resources-js-pages-oficina-auto-acompanhamento-publico-charter
page: /acompanhar-os/{token}
component: resources/js/Pages/OficinaAuto/AcompanhamentoPublico.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-acompanhamento-publico.md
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

# Charter — Oficina Auto · Acompanhar a OS (cliente)

> **v1 · 2026-12-24.** Pedido do Wagner: casos de uso de oficina pequena, média e grande.

## Mission
O cliente vê em que etapa está o carro sem ligar para a oficina.

## Goals
- **Situação agora**, previsão e as etapas do serviço.
- **Funciona no celular**, em 360 px, sem conta nem senha.

## Non-Goals
- NÃO mostra valor, telefone, documento nem nome do cliente.
- NÃO aprova orçamento (é o link com PIN).

## UX targets
- A resposta que importa aparece sem rolar a tela.

## Automation hooks
- Só leitura. O link é copiado por quem atende; nada é enviado sozinho.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca dizer por que o link não vale (vencido, trocado ou função desligada).
- Nunca aceitar o link de uma OS na página da frota, nem o contrário.
