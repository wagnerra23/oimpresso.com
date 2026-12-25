---
module: Crm
# ⚠️ NÃO existe módulo `Cliente` em `Modules/`: o código do cadastro de Cliente mora parte aqui
# (endpoints do drawer, autosave, lookup, auditoria) e parte no ContactController do núcleo.
# Mas os REQUISITOS do cadastro têm casa própria desde 2026-06-22 ([W] "contacts não é o crm"):
# memory/requisitos/Cliente/. Aqui fica o pipeline CRM — e, por histórico, docs de Cliente ainda
# não movidos (RUNBOOK-cliente-*, cliente-*-visual-comparison, UI-CATALOG).
# Ver memory/reference/crm-e-o-modulo-de-cliente.md
purpose: "Pipeline pré-venda herdado do UltimatePOS (leads, follow-ups, campanhas, propostas, call logs) — EM DEPRECAÇÃO por ADR 0301. Hospeda ainda, por acidente histórico, os endpoints JSON do drawer de Cliente (/cliente/*) e o portal do contato (/contact/*), cujo dono real é o ContactController do core."
migracao_ui: "liberado — decisao [W] 2026-11-03 ('crm pode sim'); cada tela segue o MWART da ADR 0104 e liga por flag so na empresa 1; a captura publica de lead segue desligada ate o [W]"
contains:
  - "AjustesDeVendasController"  # Funções de venda por empresa, tabela e formulário do site (US-CRM-103)
  - "ContratoController"  # Contrato da venda, assinado e mensalidade (US-CRM-107)
  - "ImplantacaoController"  # Implantação por fases (US-CRM-109)
  - "ImplantacaoPublicaController"  # Implantação vista pelo cliente (US-CRM-110)
  - "MigracaoController"  # Fila de migração (US-CRM-112)
  - "NegocioController"  # Página do negócio (US-CRM-100)
  - "OfertaController"  # Proposta com itens (US-CRM-104)
  - "OfertaPublicaController"  # Aceite pelo link (US-CRM-105)
  - "PainelDeVendasController"  # Painel e relatórios de venda (US-CRM-108)
  - "VendasApiController"  # Vendas por integração (US-CRM-113)
  - "VendasController"  # Base dos controllers de venda (US-CRM-100)
  - "CallLogController"
  - "CapturaLeadController"       # Captura pública de lead com origem/UTM no funil (US-CRM-096)
  - "CampaignController"
  - "ClienteAuditoriaController"   # Wave F LGPD (#1344 merged 2026-05-21)
  - "ClienteAutosaveController"    # Drawer 760 autosave draft (Wave A-G refinada #1382)
  - "ClienteIaController"          # Wave E IA cards (#1344 merged 2026-05-21)
  - "FunilController"            # Funil de vendas em kanban /crm/funil (US-CRM-092) — sai da depreciação pela ADR 0441
  - "ClienteLookupController"      # Drawer 760 endpoint lookup CEP/CNPJ (Wave A-G refinada #1382)
  - "ClienteVeiculosController"    # Drawer 760 sub-tab Placas (Daniela @ Martinho #1776 2026-05-27)
  - "ContactAddressController"     # US-CRM-078 — múltiplos endereços do cliente (PR1, drift do check-scope)
  - "ContactBookingController"
  - "ContactLoginController"
  - "CrmDashboardController"
  - "CrmMarketplaceController"
  - "CrmSettingsController"
  - "DashboardController"
  - "DataController"
  - "InstallController"
  - "LeadController"
  - "LedgerController"
  - "ManageProfileController"
  - "OrderRequestController"
  - "ProposalController"
  - "ProposalTemplateController"
  - "PurchaseController"
  - "ReportController"
  - "ScheduleController"
  - "ScheduleLogController"
  - "SellController"
not_contains:
  - "Conhecimento canônico (ADRs, sessions) → Modules/KB"
  - "Tasks Jira-style → Modules/Forja"
  - "MCP server admin → Modules/Forja"
trust_required: L3
owner: wagner
permission_prefix: crm.*
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
url_prefixes:
  - /crm/*
  - /cliente/* (drawer 760 — draft · lookup · {id}; o miolo e co-provido pelo NUCLEO — rotas `/cliente*` do ContactController em routes/web.php, l.820-887 em 2026-12-22 — procure por `/cliente` se as linhas andarem)
  - /contact/* (portal do cliente — profile · ledger · purchases · sells · bookings · order-request)
drift_alerts: []
---

# Modules/Crm

## Missão

Ver `purpose` no frontmatter: pipeline pré-venda herdado do UltimatePOS e os endpoints do drawer de Cliente que moram aqui por histórico.

## Trust level

**L3** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **2026-12-22** — Comentário do frontmatter corrigido: `memory/requisitos/Cliente/` existe e é a casa dos requisitos do cadastro desde 2026-06-22 (não foi "consolidada aqui"). O ponteiro de `/cliente/*` saiu de `routes/web.php:591/607` (que eram `Auth::routes()`/VivaFibro) para o bloco real.
- **2026-11-03** — `migracao_ui` passa de `bloqueado-escopo` a `liberado` por decisão [W] ("crm pode sim"), no programa de levar o protótipo à produção. A ADR 0301 (pipeline em depreciação) segue aceita; a liberação não a revoga.
- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
