---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Forja · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 27 |
| CU no SDD | 0 |
| Telas (.tsx) | 14 |
| Telas com `casos.md` | 14 |
| UC declarados | 643 |
| UC com teste que os cita | 638 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-FORJA-012` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Motor de decisão — a mesa do dono (propostas, conversa, conf |
| `US-FORJA-013` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Motor de decisão — decidir pelo celular |
| `US-FORJA-014` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Motor de decisão — avisos no WhatsApp do dono |
| `US-FORJA-015` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Motor de decisão — memória única do dono e motivo do não |
| `US-FORJA-016` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Motor de decisão — o gerente escreve do jeito do dono |
| `US-FORJA-017` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Gerente do motor — trabalho longo em segundo plano |
| `US-FORJA-018` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Motor de decisão — o gerente lê o e-mail e a agenda do dono |
| `US-TR-309` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Triage — lista de tasks órfãs |
| `US-TR-310` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Triage — atribuir owner + prioridade inline |
| `US-TR-311` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Triage — mover cycle/epic |
| `US-TR-304` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Inbox — lista de não-lidas |
| `US-TR-305` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Inbox — marcar lido (individual + todas) |
| `US-TR-306` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Inbox — deep-link pra task/DetailSheet |
| `US-TR-307` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Operador não-técnico usa sem treino |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-FORJA-001 | `proposto` | Triagem em lote na tela Triage |
| US-FORJA-002 | `proposto` | Política de expurgo (usar o `cancelled` que já existe) |
| US-FORJA-003 | `proposto` | Estender `mcp:tasks:unassigned` (idade + delta semanal) |
| US-FORJA-004 | `proposto` | Ligar a superfície do alarme de `review` parado (o detector já existe) |
| US-FORJA-005 | `proposto` | Rito de cycle — reativar ou aposentar (decisão [W], 0h de código) |
| US-FORJA-006 | `proposto` | Sobreposição cockpit `/forja` × telas nativas (decisão [W] + código) |
| US-FORJA-007 | `proposto` | WIP por pessoa vs máximo declarado |
| US-FORJA-008 | `proposto` | Requisitos da Forja no formato atual — **oportunístico** |
| US-FORJA-010 | `proposto` | Mesa de Aprovações — a superfície do funil de admissão |
| US-FORJA-011 | `proposto` | Redação de segredo na fronteira de ingest (`/api/cc/ingest`) — o daemon não volt |
| US-TR-308 | `todo` | Chips de ADRs/SPECs relacionados (memory-linked) |
| US-FORJA-030 | `desconhecido` | Desenvolvimento da empresa de software, do pedido do cliente à volta para ele |
| US-FORJA-009 | `proposto` | Pôr os testes da Forja numa lane de CI (41+ nunca executam) |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-APROV-01 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-02 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-03 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-04 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-05 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-06 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-07 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-08 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-09 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-APROV-10 | Aprovacoes/Index | 🧪 aguarda veredito da lane |
| UC-CCS-01 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-02 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-03 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-04 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-05 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-06 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-07 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-CCS-08 | CcSessions/Index | 🧪 aguarda veredito da lane |
| UC-DEV-01 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-02 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-03 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-04 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-05 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-06 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-07 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-08 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-09 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-10 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-100 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-101 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-102 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-103 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-104 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-11 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-110 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-111 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-112 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-113 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-114 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-115 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-116 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-120 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-121 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-122 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-123 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-124 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-125 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-126 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-130 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-131 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-132 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-133 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-134 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-140 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-141 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-142 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-143 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-144 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-145 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-146 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-147 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-148 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-149 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-150 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-151 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-152 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-153 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-154 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-155 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-156 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-157 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-158 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-159 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-160 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-161 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-162 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-163 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-164 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-165 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-166 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-167 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-168 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-169 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-170 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-171 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-172 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-173 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-20 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-21 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-22 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-23 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-24 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-25 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-26 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-27 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-28 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-29 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-30 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-31 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-32 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-33 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-34 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-35 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-36 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-37 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-38 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-39 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-40 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-50 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-51 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-52 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-53 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-54 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-55 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-56 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-57 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-58 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-59 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-60 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-61 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-70 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-71 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-72 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-73 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-74 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-75 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-76 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-77 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-80 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-81 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-82 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-83 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-84 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-85 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-90 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-91 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-92 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-93 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-94 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-95 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-DEV-96 | Desenvolvimento/Index | 🧪 aguarda veredito da lane |
| UC-EQP-01 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-02 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-03 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-04 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-05 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-06 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-07 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-08 | Team/Index | 🧪 aguarda veredito da lane |
| UC-EQP-09 | Team/Index | 🧪 aguarda veredito da lane |
| UC-FORJA-01 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-FORJA-02 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-03 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-04 | Forja/Cockpit | 📝 sem_teste |
| UC-FORJA-05 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-06 | CcSessions/Index | 📝 sem_teste |
| UC-FORJA-07 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-FORJA-08 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-09 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-10 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-11 | Forja/Cockpit | 📝 sem_teste |
| UC-FORJA-12 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-13 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-14 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-FORJA-15 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-16 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-17 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-18 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-19 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-20 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-FORJA-21 | Forja/Cockpit | 🧪 aguarda veredito da lane |
| UC-JUNICA-16 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-43 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-78 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-KBV2-09 | Forja/Cockpit | 📝 sem_teste |
| UC-MOTOR-01 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-02 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-03 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-04 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-05 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-06 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-07 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-08 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-10 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-100 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-101 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-102 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-103 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-104 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-105 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-106 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-107 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-108 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-109 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-11 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-110 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-111 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-112 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-113 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-114 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-115 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-116 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-117 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-118 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-119 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-12 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-120 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-121 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-122 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-123 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-124 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-125 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-126 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-127 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-128 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-129 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-13 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-130 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-14 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-140 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-141 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-142 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-143 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-144 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-145 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-146 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-15 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-150 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-151 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-152 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-153 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-154 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-155 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-156 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-157 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-158 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-159 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-16 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-160 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-161 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-162 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-163 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-164 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-165 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-166 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-167 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-168 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-169 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-17 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-170 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-171 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-172 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-173 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-174 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-175 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-176 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-177 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-178 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-179 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-18 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-180 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-181 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-182 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-183 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-184 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-185 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-186 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-187 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-188 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-189 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-19 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-190 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-191 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-192 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-193 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-194 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-195 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-196 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-197 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-198 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-199 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-20 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-200 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-201 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-202 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-203 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-204 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-205 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-206 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-207 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-208 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-209 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-21 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-210 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-211 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-212 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-213 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-214 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-22 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-220 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-221 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-222 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-23 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-230 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-231 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-232 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-233 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-234 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-235 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-236 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-237 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-238 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-239 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-24 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-240 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-241 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-242 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-243 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-244 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-245 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-246 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-247 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-248 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-249 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-25 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-250 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-251 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-252 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-253 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-254 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-255 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-256 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-257 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-258 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-259 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-26 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-260 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-261 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-262 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-263 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-264 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-265 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-266 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-267 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-268 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-269 | Motor/Tarefas | 🧪 aguarda veredito da lane |
| UC-MOTOR-27 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-270 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-271 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-272 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-273 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-274 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-275 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-276 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-277 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-278 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-279 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-28 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-280 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-281 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-282 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-283 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-29 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-30 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-300 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-301 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-302 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-303 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-304 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-305 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-306 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-307 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-308 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-309 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-31 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-310 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-32 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-320 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-321 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-322 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-323 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-324 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-325 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-326 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-327 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-328 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-329 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-33 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-34 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-340 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-341 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-342 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-343 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-344 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-345 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-346 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-347 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-348 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-349 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-350 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-351 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-352 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-353 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-354 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-355 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-356 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-357 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-358 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-359 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-360 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-361 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-362 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-363 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-364 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-365 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-366 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-367 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-368 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-369 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-370 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-371 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-372 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-373 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-374 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-375 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-376 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-377 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-378 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-379 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-380 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-381 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-382 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-383 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-384 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-385 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-386 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-387 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-388 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-389 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-390 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-391 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-392 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-393 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-394 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-395 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-40 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-41 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-410 | Motor/Conferencia | 🧪 aguarda veredito da lane |
| UC-MOTOR-411 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-412 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-413 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-414 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-415 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-416 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-417 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-418 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-42 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-43 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-430 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-431 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-432 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-433 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-434 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-44 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-440 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-441 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-442 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-443 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-444 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-445 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-446 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-447 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-448 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-449 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-45 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-450 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-451 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-452 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-453 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-454 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-455 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-456 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-457 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-458 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-459 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-46 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-460 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-461 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-462 | Motor/Celular | 🧪 aguarda veredito da lane |
| UC-MOTOR-463 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-464 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-47 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-470 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-471 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-472 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-473 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-474 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-475 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-48 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-480 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-481 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-482 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-483 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-484 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-485 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-486 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-487 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-488 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-489 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-490 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-491 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-492 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-493 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-494 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-495 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-496 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-497 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-498 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-499 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-50 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-500 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-501 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-502 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-503 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-504 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-505 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-506 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-507 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-508 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-509 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-51 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-52 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-520 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-521 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-522 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-523 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-524 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-525 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-526 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-527 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-528 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-53 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-530 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-531 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-532 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-533 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-534 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-54 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-55 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-56 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-57 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-58 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-59 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-60 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-61 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-62 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-63 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-64 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-65 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-66 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-67 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-68 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-69 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-70 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-71 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-72 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-73 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-74 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-75 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-76 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-77 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-78 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-79 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-80 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-81 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-82 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-83 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-84 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-85 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-86 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-87 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-88 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-89 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-94 | Motor/Index | 🧪 aguarda veredito da lane |
| UC-PIPE-04 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-PIPE-05 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-RGT-01 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-02 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-03 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-04 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-05 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-06 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-07 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-08 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-09 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-10 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-12 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-13 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RGT-14 | Roadmap/Gantt | 🧪 aguarda veredito da lane |
| UC-RQV-01 | Roadmap/Index | 🧪 aguarda veredito da lane |
| UC-RQV-02 | Roadmap/Index | 🧪 aguarda veredito da lane |
| UC-RQV-03 | Roadmap/Index | 🧪 aguarda veredito da lane |
| UC-RQV-04 | Roadmap/Index | 🧪 aguarda veredito da lane |
| UC-RQV-05 | Roadmap/Index | 🧪 aguarda veredito da lane |
| UC-SC-01 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-02 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-03 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-04 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-05 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-06 | Scorecard/Index | 📝 sem_teste |
| UC-SC-07 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-08 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-SC-09 | Scorecard/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-01 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-02 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-03 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-04 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-05 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-06 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-07 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-08 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-09 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-10 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-11 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-12 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-13 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-14 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-15 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-16 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-17 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-18 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-19 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-20 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-21 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TRAB-22 | Trabalho/Index | 🧪 aguarda veredito da lane |
| UC-TSK-01 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-02 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-03 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-04 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-05 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-06 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-07 | Tasks/Index | 🧪 aguarda veredito da lane |
| UC-TSK-08 | Tasks/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
