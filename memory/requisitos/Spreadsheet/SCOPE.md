---
module: Spreadsheet
purpose: "Planilhas Luckysheet dentro do ERP — CRUD, pastas e compartilhamento com usuário, papel ou tarefa do próprio negócio. Vendido por assinatura (spreadsheet_module)."
migracao_ui: "concluida — lista e editor em React; as Blades sairam no F5 de 2026-12-17"
contains:
  - "DataController"
  - "InstallController"
  - "SpreadsheetController"
not_contains:
  - "Conhecimento canônico (ADRs, sessions) → Modules/KB"
  - "Tasks Jira-style → Modules/Forja"
  - "MCP server admin → Modules/Forja"
trust_required: L4
owner: wagner
permission_prefix: spreadsheet.*
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
url_prefixes:
  - /spreadsheet/*
drift_alerts: []
---

# Modules/Spreadsheet

## Missão

Planilhas dentro do ERP para o time de cada negócio que tem o módulo no pacote: criar, editar,
organizar em pastas e compartilhar com gente do próprio negócio.

## Trust level

**L4** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
