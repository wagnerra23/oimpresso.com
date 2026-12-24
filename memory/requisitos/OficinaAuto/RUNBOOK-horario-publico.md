---
id: requisitos-oficina-auto-runbook-horario-publico
title: "RUNBOOK — Pedir horário (OficinaAuto/HorarioPublico)"
module: OficinaAuto
tela: OficinaAuto/HorarioPublico
owner: W
status: ativo
last_validated: "2026-12-24"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
preconditions:
  - "Função ligada na empresa (RUNBOOK-recursos-por-empresa)"
steps:
  - "Ler o charter e o casos.md da tela antes de editar"
  - "Rodar AutomacaoTest e tests/js/oficina-automacao.test.tsx"
---

# RUNBOOK — Pedir horário

- Link: `AcompanhamentoDaOs::linkDeHorario`, assinado, um ano. A oficina copia em **Gestão, Automação**.
- Rotas: `GET` e `POST /pedir-horario/{token}` → `AcompanhamentoController`.
- O pedido vira registro em `oficina_os_eventos` (`pedido_horario`); aceitar cria o agendamento e grava `pedido_resolvido`.
- No máximo 50 pedidos esperando por empresa. Acima disso o cliente é avisado para ligar.
- Invalidar o link: desligar a função `automacao`.
