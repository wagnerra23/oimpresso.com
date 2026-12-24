---
id: requisitos-oficina-auto-runbook-frota-publica
title: "RUNBOOK — Página da frota (OficinaAuto/FrotaPublica)"
module: OficinaAuto
tela: OficinaAuto/FrotaPublica
owner: W
status: ativo
last_validated: "2026-12-24"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
preconditions:
  - "Função ligada na empresa (RUNBOOK-recursos-por-empresa)"
steps:
  - "Ler o charter e o casos.md da tela antes de editar"
  - "Rodar TelasDosRecursosTest e tests/js/oficina-recursos.test.tsx"
---

# RUNBOOK — Página da frota

- Link: `AcompanhamentoDaOs::linkDaFrota`, assinado, 60 dias. Quem atende copia em **Gestão, Frota**.
- Rotas: `GET` e `POST /frota/{token}` → `AcompanhamentoController`.
- Contestação e relato: viram registro em `oficina_os_eventos`; o relato vira OS só quando a oficina aceita.
- Invalidar um link antes do prazo: parar o contrato do cliente ou desligar a função `frota`.
