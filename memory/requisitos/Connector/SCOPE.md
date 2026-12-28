---
module: Connector
purpose: "Porta REST externa única do oimpresso (Passport auth:api, contrato congelado): expõe o núcleo do ERP a integrações de fora, avisa sistemas externos da venda finalizada (webhook de saída) e sustenta o handshake de licenciamento, registro e versão dos clientes Delphi WR Comercial em migração."
migracao_ui: "concluido — 0 Blade servido"
contains:
  - "Webhooks de saída assinados por empresa (connector_webhook_destinos/entregas, evento venda.finalizada) — US-CONN-021"
  - "Api/ApiController"
  - "Api/AttendanceController"
  - "Api/BaseApiController"
  - "Api/BrandController"
  - "Api/BusinessController"
  - "Api/BusinessLocationController"
  - "Api/CashRegisterController"
  - "Api/CategoryController"
  - "Api/CheckUpdateController"
  - "Api/CommonResourceController"
  - "Api/ContactController"
  - "Api/Crm/CallLogsController"
  - "Api/Crm/FollowUpController"
  - "Api/EntradasNaLojaController"
  - "Api/ExpenseController"
  - "Api/LicencaComputadorController"
  - "Api/MensalidadeController"
  - "Api/OImpressoRegistroController"
  - "Api/ProductController"
  - "Api/ProductSellController"
  - "Api/SellController"
  - "Api/SuperadminController"
  - "Api/TableController"
  - "Api/TaxController"
  - "Api/TypesOfServiceController"
  - "Api/UnitController"
  - "Api/UserController"
  - "ClientController"
  - "DataController"
  - "DocumentacaoController — documentação da API para quem integra, com arquivo para o Postman"
  - "Api/EntradasNaLojaController — entradas de pessoas na loja, mandadas pelo contador (veio com o #13382)"
  - "InstallController"
  - "WebhookDestinoController e PainelWebhooks — cadastro e lista de destinos na aba Webhooks do painel"
  - "DisparadorWebhookSaida — monta e enfileira o aviso de venda finalizada (Services/WebhookSaida)"
  - "EnviarWebhookSaidaJob — entrega assinada, com novas tentativas"
  - "VendaFinalizadaParaWebhookSaida — listener do evento de venda"
  - "ConnectorHealthCommand — connector:health, diário 06:15 BRT"
  - "Api/EntradasNaLojaController — entradas na loja pela API, da empresa do token"
  - "Resources/js/Pages/Api/Index.tsx — painel do superadmin em /connector/client"
  - "Api/EntradasNaLojaController — contador de entradas da porta, por loja e hora (chave de loja entradas_na_loja)"
not_contains:
  - "Middleware log.delphi e tabelas licenca_computador/licenca_log → Modules/Officeimpresso — a API só responde com ele ligado (declarado em Modules/Officeimpresso/module.json)"
  - "Pacotes e assinaturas → Modules/Superadmin — lidos por active-subscription e packages; salvar-cliente cria os do cliente Delphi novo"
  - "Contrato, fatura e regras da mensalidade → Modules/RecurringBilling — a API só lê e o webhook só avisa"
  - "Regras de follow-up e lead → Modules/Crm — a API só expõe"
  - "Marcação de ponto → Modules/Ponto — get-attendance, clock-in e clock-out respondem 410"
  - "API do app das lojas → routes/api.php (contrato em AppMobile/API-CONTRATO-v1.md)"
  - "Conhecimento canônico (ADRs, sessions) → Modules/KB"
  - "Tasks Jira-style → Modules/Forja"
  - "MCP server admin → Modules/Forja"
depends_on:
  - Officeimpresso
  - Superadmin
  - Crm
db_tables_owned:
  - connector_webhook_destinos
  - connector_webhook_entregas
trust_required: L0
owner: wagner
permission_prefix: superadmin
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
url_prefixes:
  - /connector/*
drift_alerts: []
---

# Modules/Connector

## Missão

API externa do oimpresso: licenciamento do desktop Delphi, integrações por token e webhook de saída.

O módulo não registra permissão própria: `DataController::user_permissions()` devolve lista vazia. O painel e o item de menu exigem `superadmin`. O módulo oferece `connector_module` nos pacotes, mas nem o menu nem as rotas da API conferem esse item.

## Dono

[W] decide; [F] é o responsável técnico, junto com [W] ([SPEC](SPEC.md)).

## Trust level

**L0** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
- **v1.1.0** (2026-12-22) — `contains` com webhook, health e painel; dependências de Officeimpresso, Superadmin e Crm declaradas; `permission_prefix` passa a citar a permissão que o código confere.
