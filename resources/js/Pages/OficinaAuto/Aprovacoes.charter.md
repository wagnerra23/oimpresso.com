---
id: resources-js-pages-oficina-auto-aprovacoes-charter
page: /oficina-auto/aprovacoes
component: resources/js/Pages/OficinaAuto/Aprovacoes.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-aprovacoes.md
visual_source: oficina-page.jsx
related_us: [US-OFICINA-041]
owner: wagner
status: draft
last_validated: "2026-12-22"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0265-oficina-reparo-erradica-locacao
tier: A
charter_version: 1
---

# Charter — Oficina Auto · Aprovações

> **v1 · 2026-12-22.** Forma aprovada pelo [W] no protótipo (`oficina-page.jsx` §Aprovacoes).

## Mission
Mostrar os orçamentos que dependem da resposta do cliente, quanto somam, e deixar cobrar ou enviar sem abrir OS por OS.

## Goals
- **Valor parado** no topo: soma do que foi enviado e ainda não teve resposta.
- **Com o cliente**: do envio mais antigo para o mais novo, com a resposta e o tempo de espera.
- **Ainda sem orçamento enviado**: OS em diagnóstico, com quantos itens faltam para enviar.
- **Uma ação por linha**: reenviar ou enviar o link, separar as peças do aprovado, rever o recusado.
- **Mesma regra** do Pátio e da gaveta: resposta de `ServiceOrder::approval_state`, conferência do
  `StageGateEvaluator`, ações de `acoesDaOs.ts`.

## Non-Goals
- NÃO registra a resposta no lugar do cliente: ele responde pelo link com PIN.
- NÃO é a página pública do cliente (`AprovacaoPublica.tsx`).

## UX targets
- A 1280 px a linha cabe sem rolagem horizontal, com o menu lateral aberto. No celular vira um bloco.
- Envio ao cliente saindo do diagnóstico pede confirmação.

## Automation hooks
- `router.reload({ only: ['aprovacoes'] })` depois de cada mudança.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca dizer "enviado" por conta da tela: o aviso é o do servidor, que sabe se o link saiu.
- Nunca mudar a etapa fora de `fsm/execute`, nem enviar o link quando a etapa foi recusada.
- Nunca tirar o escopo da empresa das consultas de OS ou etapa.
- Nunca vocabulário de locação ou caçamba.
