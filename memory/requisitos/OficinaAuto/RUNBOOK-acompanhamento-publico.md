---
id: requisitos-oficina-auto-runbook-acompanhamento-publico
title: "RUNBOOK — Acompanhar a OS (OficinaAuto/AcompanhamentoPublico)"
module: OficinaAuto
tela: OficinaAuto/AcompanhamentoPublico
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

# RUNBOOK — Acompanhar a OS

- Link: `AcompanhamentoDaOs::link`, assinado, 60 dias. Quem atende copia em **Atendimento**, na OS.
- Rota: `GET /acompanhar-os/{token}` → `AcompanhamentoController@os`. Pedido JSON recebe os mesmos dados.
- Invalidar um link antes do prazo: desligar a função `acompanhamento` na empresa.
