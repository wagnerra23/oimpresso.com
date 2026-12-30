---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Producao · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 35 |
| CU no SDD | 0 |
| Telas (.tsx) | 8 |
| Telas com `casos.md` | 9 |
| UC declarados | 253 |
| UC com teste que os cita | 247 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-PCP-001` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Schema base + migrations (4 tabelas + triggers append-only)  |
| `US-PCP-002` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — DECISÃO D1 — Pcp vs IProduction (renomeação ou módulo novo)  |
| `US-PCP-003` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Models + global scopes `HasBusinessScope` — **P0** |
| `US-PCP-004` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — CRUD `pcp_workstations` Inertia (Index/Create/Edit) — **P0** |
| `US-PCP-007` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Service `RegisterAppointment` (idempotent) — **P0** |
| `US-PCP-008` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Endpoint API JWT `POST /api/pcp/scan` — **P0** |
| `US-PCP-009` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — PWA mobile shell + scanner QR (camera API) — **P0** |
| `US-PCP-010` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — QR token na label OS + endpoint print extended — **P0** |
| `US-PCP-015` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — `pcp_schedules` agendamento drag-drop calendário — **P2** |
| `US-PCP-017` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Dashboard PCP Inertia (4 cards KPI + Kanban embed + heatmap) |
| `US-PCP-028` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Prazo de entrega calculado pela fila (UC-FLX-06) — **P2** |
| `US-PCP-034` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Custo do fabricado numa conta só, para Fabricação e Produção |
| `US-PCP-035` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — O material da OS é custo no Lucro e prejuízo, configurável p |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-PCP-005 | `todo` | CRUD `pcp_operations` Inertia — **P0** |
| US-PCP-006 | `superseded` | FSM actions intermediárias (5 actions seed) — **P0** |
| US-PCP-011 | `todo` | Kanban shared infra adicionar agrupador configurável (8 agrupadores Delphi) — ** |
| US-PCP-012 | `todo` | Detect bottleneck (cron 15min) + alerta UI + Jana RAG context — **P1** |
| US-PCP-013 | `todo` | Capacidade dia/semana view agregada + dashboard card — **P1** |
| US-PCP-014 | `todo` | Performance operador (view + dashboard table com permission guard) — **P1** |
| US-PCP-016 | `todo` | Integração BoM `MfgRecipe` (consumo automático ao concluir operação) — **P2** |
| US-PCP-018 | `todo` | Broadcast Centrifugo (Kanban realtime + fila workstation) — **P2** |
| US-PCP-019 | `todo` | Smoke biz=4 ROTA LIVRE (canary 7d + cutover) — **P2** |
| US-PCP-020 | `todo` | Documentação RUNBOOK + Charter páginas — **P0** |
| US-PCP-021 | `desconhecido` | A OS baixa o material apontado em cada etapa, pelo custo do lote que saiu (UC-FL |
| US-PCP-022 | `desconhecido` | A regra da compra (congela | vivo) vale para a OS aberta (UC-FLX-36) — **P1** |
| US-PCP-023 | `desconhecido` | Romaneio de impressão peça a peça (UC-FLX-12) — **P2** |
| US-PCP-024 | `desconhecido` | Simulador de aproveitamento de mídia na bobina (UC-FLX-13) — **P2** |
| US-PCP-031 | `desconhecido` | Reserva o insumo na venda, baixa real na produção (UC-FLX-14) — **P1** |
| US-PCP-029 | `desconhecido` | Alocador decide quem e quando começa cada etapa (UC-FLX-10) — **P1** |
| US-PCP-027 | `desconhecido` | Refugo e retrabalho com motivo somam custo à OS (UC-FLX-16) — **P1** |
| US-PCP-030 | `desconhecido` | Operadores por posto: só eles são responsáveis e começam a etapa (UC-FLX-08) — * |
| US-PCP-032 | `desconhecido` | OS liberada sem material fica Aguardando material (D3) — **P1** |
| US-PCP-033 | `todo` | Inspeção e não conformidade na etapa da OS — **P2** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-APPAPT-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-01 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-FLX-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-06 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-FLX-07 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-FLX-08 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-FLX-09 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-10 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-FLX-11 | Apontamento/Index | 📝 sem_teste |
| UC-FLX-12 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-13 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-14 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-15 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-16 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-18 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-20 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-FLX-28 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-36 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLX-37 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLXT-20 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-FLXT-21 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-JUNICA-36 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-LOS-01 | LucroPorOs/Index | 🧪 aguarda veredito da lane |
| UC-LOS-02 | LucroPorOs/Index | 🧪 aguarda veredito da lane |
| UC-LOS-03 | LucroPorOs/Index | 🧪 aguarda veredito da lane |
| UC-LOS-04 | LucroPorOs/Index | 🧪 aguarda veredito da lane |
| UC-LOS-05 | LucroPorOs/Index | 🧪 aguarda veredito da lane |
| UC-LOS-06 | LucroPorOs/Index | 📝 sem_teste |
| UC-LOS-07 | LucroPorOs/Index | 📝 sem_teste |
| UC-LOS-08 | LucroPorOs/Index | 🧪 aguarda veredito da lane |
| UC-MOTOR-300 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-MOTOR-307 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCAGM-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAGM-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAGM-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAGM-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAGM-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-02 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-03 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-04 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-05 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-06 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCALO-07 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-07 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-08 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPA-09 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPV-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPV-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPV-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPV-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCAPV-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-07 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-PCART-08 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCART-09 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCCAN-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCCAN-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCCAN-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCCAN-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-02 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-03 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-04 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-05 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-06 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-07 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-08 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-09 | Postos/Index | 📝 sem_teste |
| UC-PCCH-10 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-11 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCCH-12 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCESC-01 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCESC-02 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCESC-03 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCESC-04 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCIMP-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCIMP-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCIMP-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCISO-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCISO-02 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCISO-03 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-PCISO-04 | Quadro/Index | 🧪 aguarda veredito da lane |
| UC-PCISO-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCISO-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-07 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIB-08 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCLIN-01 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCLIN-02 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-07 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-08 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-09 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMAT-10 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCMOU-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOPE-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOPE-02 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOPE-03 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOPE-04 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOPE-05 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOPE-06 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-01 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-02 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-03 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-04 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-05 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-06 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOS-07 | Ordens/Index | 🧪 aguarda veredito da lane |
| UC-PCOSA-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSA-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSA-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSA-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSA-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSF-01 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-02 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-03 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-04 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-05 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-06 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCOSF-07 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-08 | Quadro/Index | 🧪 aguarda veredito da lane |
| UC-PCOSF-09 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCOSF-10 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-11 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-12 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-13 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSF-14 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCOSR-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSR-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSR-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSR-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCOSR-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPAC-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPNL-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPOS-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPOS-02 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPOS-03 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPOS-04 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPR-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPR-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPR-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPR-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPR-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-01 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-02 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-03 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-04 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-05 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-06 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-07 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-08 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCPRZ-09 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCQUA-01 | Quadro/Index | 🧪 aguarda veredito da lane |
| UC-PCQUA-02 | Quadro/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCREF-07 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-06 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-07 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCRES-08 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROB-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROB-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROM-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROM-02 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROM-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROM-04 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROM-05 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-01 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-02 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-03 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-04 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-05 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-06 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-07 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-08 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-09 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-10 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-11 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-12 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-13 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-14 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-15 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-16 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCROT-17 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCTEL-01 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCTEL-02 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCTEL-03 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCV-01 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-PCV-02 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-PCV-03 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-04 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-PCV-05 | Quadro/Index | 🧪 aguarda veredito da lane |
| UC-PCV-06 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCV-07 | Quadro/Index | 🧪 aguarda veredito da lane |
| UC-PCV-08 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCV-09 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCV-10 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-PCV-11 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-13 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-PCV-16 | _components/FichaDaOs | 📝 sem_teste |
| UC-PCV-19 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-20 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-21 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-22 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-23 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-29 | Painel/Index | 🧪 aguarda veredito da lane |
| UC-PCV-30 | Linha/Index | 🧪 aguarda veredito da lane |
| UC-PCV-31 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-32 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-PCV-33 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-34 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-35 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-36 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-37 | Apontamento/Index | 🧪 aguarda veredito da lane |
| UC-PCV-48 | Apontamento/Index | 📝 sem_teste |
| UC-QUO-09 | Postos/Index | 🧪 aguarda veredito da lane |
| UC-SHELL-09 | _components/FichaDaOs | 🧪 aguarda veredito da lane |
| UC-V443 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-V447 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-V449 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-V450 | Roteiros/Index | 🧪 aguarda veredito da lane |
| UC-VSHOW-14 | Postos/Index | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
