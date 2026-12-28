---
module: Cms
purpose: "Site institucional público do próprio oimpresso — home, páginas, blog e contato — servido em Inertia na raiz do domínio. Single-tenant por natureza (não tem business_id) e edição superadmin-only. O formulário de contato é o canal de lead comercial: notifica o e-mail configurado e registra com PII redactada."
migracao_ui: "pendente — tem Blade servido, sem duvida de escopo; fila em module-surface --migracao"
contains:
  - "CmsController"
  - "CmsPageController"
  - "DataController"
  - "InstallController"
  - "SettingsController"
not_contains:
  - "Conhecimento canônico (ADRs, sessions) → Modules/KB"
  - "Tasks Jira-style → Modules/Forja"
  - "MCP server admin → Modules/Forja"
depends_on:
  - Jana
trust_required: L4
owner: wagner
permission_prefix: cms.*
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
url_prefixes:
  - /cms/*
  - /c/* (paginas publicas — page · blog · blogs · contact-us · submit-contact-form)
  - /old (landing legacy)
drift_alerts: []
---

# Modules/Cms

## Missão

Mini CMS — landing page, blog, contact-us. Routes /, /c/page/{x}, /c/blogs.

## Trust level

**L4** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
