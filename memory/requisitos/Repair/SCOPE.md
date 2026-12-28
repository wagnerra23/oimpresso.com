---
module: Repair
purpose: "Ordem de serviço de assistência técnica (aparelho, número de série, defeito, técnico, prazo) em repair_job_sheets, com status legado, etapas FSM, Kanban de produção e a venda de reparo (transactions.sub_type=repair) que a OS gera ao concluir."
migracao_ui: "pendente — tem Blade servido, sem duvida de escopo; fila em module-surface --migracao"
contains:
  - "CustomerRepairStatusController — só redireciona /repair-status ao /consulta-os"
  - "DashboardController"
  - "DataController"
  - "DeviceModelController"
  - "InstallController"
  - "JobSheetController"
  - "ProducaoOficinaController"
  - "RepairController"
  - "RepairFsmActionController"
  - "RepairSettingsController"
  - "RepairStatusController"
  - "VendaDaOs — venda da OS concluída (serviço + peças, baixa de estoque) e estorno ao reabrir"
  - "OsDeGarantiaDaDevolucao — OS de garantia pedida pela devolução de venda"
  - "IndicadoresOsService — indicadores da OS lidos do sale_stage_history"
  - "KanbanProductionService — status da empresa → 5 colunas do Kanban"
  - "JobSheetObserver — dispara VendaDaOs quando o status legado vira concluído"
  - "RepairStatusChanged — evento da troca de status, ouvido pelo Whatsapp"
not_contains:
  - "OS de oficina de veículo (placa, veículo, DVI, aprovação por PIN) → Modules/OficinaAuto"
  - "Portal público de consulta de OS → Modules/ConsultaOs"
  - "Mensagem ao cliente no WhatsApp → Modules/Whatsapp"
  - "Título a receber e baixa → Modules/Financeiro"
  - "OS por item do pedido de venda → Modules/Producao (ADR 0436, proposta)"
trust_required: L3
owner: wagner
permission_prefix: repair.*
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0192-auto-faturar-os-venda-jobsheet-observer
url_prefixes:
  - /repair/*
  - /repair-status (consulta publica — redireciona ao /consulta-os)
drift_alerts: []
---

# Modules/Repair

## Missão

Ordem de serviço da assistência técnica: receber o aparelho, diagnosticar, consertar, entregar e
cobrar. O schema é neutro (`device`, `serial_no`), serve a qualquer oficina de aparelho.

## Fronteira com a OficinaAuto

As duas têm OS, e são OS diferentes. Medido no código em 2026-12-22:

| | Repair | OficinaAuto |
|---|---|---|
| Tabela da OS | `repair_job_sheets` | `service_orders` |
| Objeto | aparelho + número de série | veículo + placa |
| Kanban | `/repair/producao-oficina` (`ProducaoOficinaController` deste módulo) | `/oficina-auto/ordens-servico/board`; o `ProducaoOficinaController` de lá só redireciona para ele |
| Import de código | — | nenhum `use Modules\Repair` (o único hit é um comentário em `Observers/ServiceOrderObserver.php`) |

A OficinaAuto **não** consome o Repair. ComunicacaoVisual e Vestuario também não. Quem consome está
em [ARCHITECTURE.md §6](ARCHITECTURE.md#6-quem-usa-o-repair).

## Trust level

**L3** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **v1.1.0** (2026-12-22) — missão e `purpose` reescritos do código; `contains` ganha os Services, o Observer e o evento; `not_contains` passa a dizer a fronteira real (OficinaAuto, ConsultaOs, Whatsapp, Financeiro, Produção) no lugar do boilerplate KB/Forja. Lote 4.2 da auditoria do Repair.
- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
