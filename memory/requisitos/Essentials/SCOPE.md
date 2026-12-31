---
module: Essentials
will_extract_partial_to: Notas
will_extract_at_phase: 3.10
purpose: "Infraestrutura interna compartilhada herdada do UltimatePOS: RH sob /hrm/* (licenças e tipos de licença, feriados, metas de venda, folha em Blade, vales e descontos) e produtividade sob /essentials/* (tarefas, lembretes, mensagens, documentos, base de conhecimento). Não é vertical vendável; é fundação consumida por todos os business. Presença e escala/turno NÃO são deste módulo: são do Ponto (ADR 0014, emendas 2026-09-24 e 2026-09-29)."
migracao_ui: "pendente — tem Blade servido, sem duvida de escopo; fila em module-surface --migracao"
contains:
  - "DashboardController"
  - "DataController"
  - "DocumentController"
  - "DocumentShareController"
  - "EssentialsAllowanceAndDeductionController"
  - "EssentialsController"
  - "EssentialsHolidayController"
  - "EssentialsLeaveController"
  - "EssentialsLeaveTypeController"
  - "EssentialsMessageController"
  - "EssentialsSettingsController"
  - "InstallController"
  - "KnowledgeBaseController"
  - "PayrollController"
  - "ReminderController"
  - "SalesTargetController"
  - "CalendarioDaEmpresaService — implementa App\\Contracts\\Rh\\CalendarioDaEmpresa: feriados da empresa e da loja (mesma regra do Ponto) e o expediente do turno fixo, para o prazo da produção em dias úteis (US-PCP-028 · UC-FLX-06)"
  - "TarefasNaProducao — implementa App\\Contracts\\Tarefas\\TarefasDaProducao: as tarefas vistas e mudadas pela aba Tarefas da Produção, um campo por vez (US-PCP-037 · UC-PCTAR-01..08)"
  - "ToDoController"
not_contains:
  - "módulo `Notas` (PROPOSTO — não existe em Modules/) — KB pessoal + tarefas + arquivo cliente"
  - "presença, marcação de ponto, espelho e importação de batidas — Modules/Ponto (ADR 0014 emenda 2026-09-24, D1)"
  - "escala e horário contratual (turno) — Modules/Ponto, ponto_escalas (ADR 0014 emenda 2026-09-29, D4)"
trust_required: L3
owner: W
permission_prefix: essentials.*
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
url_prefixes:
  - /essentials/*
  - /hrm/* (RH — leave · leave-type · payroll · allowance-deduction · sales-target · holiday · settings; attendance e shift só redirecionam para o Ponto)
drift_alerts: []
---

# Modules/Essentials

## Missão

UltimatePOS HRM herdado. Notas (NEW) extrai gradual em Fase 3.10.

## O que saiu para o Ponto

Presença (marcação, espelho, importação) e escala/turno são do `Modules/Ponto`
([ADR 0014](../../decisions/0014-essentials-pontowr2-integracao.md), emendas 2026-09-24 e 2026-09-29).
As rotas antigas de `/hrm/attendance*` e `/hrm/shift*` respondem 301 para `/ponto/*`
(`Modules/Essentials/Routes/web.php`). `AttendanceController` e `ShiftController` saem do repo no lote 8
([#13117](https://github.com/wagnerra23/oimpresso.com/pull/13117)) e por isso não estão em `contains`. O dado de
`essentials_attendances` e `essentials_shifts` continua e migra para o Ponto em PR próprio. Presença e escala:
o dono é o Ponto.

O feriado continua aqui e o Ponto lê (emenda 2026-09-29, D5). A licença aprovada também: o Ponto lê
`essentials_leaves` na apuração.

## Trust level

**L3** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
- **v1.1.0** (2026-12-22) — presença e turno saem do escopo (cedidos ao Ponto pela ADR 0014 emendada); `AttendanceController` e `ShiftController` saem de `contains` (apagados no #13117); `owner` no vocabulário W/F/M/L/E. Auditoria do Essentials, achado E3.
