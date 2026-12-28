---
module: Whatsapp
purpose: "Plataforma de atendimento do oimpresso (/atendimento/*): caixa unificada, canais, filas, macros, CSAT, métricas, IA de apoio na thread e voz do cliente. Canal implementado hoje = WhatsApp (Meta Cloud default; baileys/evolution/whatsapp-web.js proibidos, ADR 0202); Instagram, Messenger, Email e Mercado Livre são tipos declarados sem driver."
migracao_ui: "concluido — 0 Blade servido"
contains:
  - "ConversaAtendimentoController"  # Atendimento da conversa (US-WA-335)
  - "PainelAtendimentoController"  # Painel do atendimento (US-WA-335)
  - "CanalSocialWebhookController"  # Entrada de canal social (US-WA-335)
  - "CanalEmailWebhookController"  # E-mail do cliente vira conversa (US-WA-335), desligado por empresa
  - "AjudaController"  # Artigos de ajuda públicos (US-WA-335)
  # Install (ADR 0024)
  - "InstallController — extends BaseModuleInstallController (rotas install/uninstall/update)"
  - "DataController — 3 hooks UltimatePOS (user_permissions/modifyAdminMenu/superadmin_package)"
  # Admin Inertia (US-WA-001/012/013/057)
  - "Admin/SettingsController — wizard 2 passos Z-API+Meta + gating LGPD (BusinessSettingsRequest)"
  # Admin/ConversationsController foi REMOVIDO em US-WA-091 (#590, "remover legacy
  # /whatsapp/conversations") e ficou listado aqui depois de deixar de existir — o
  # mesmo padrão do BriefController do Jana. A capacidade que esta linha descrevia
  # (Inbox Cockpit + send manual + Centrifugo) vive em Admin/InboxController e
  # Admin/CaixaUnificadaController, ambos já declarados abaixo.
  - "Admin/CsatController — dashboard pesquisa pós-atendimento (CSAT) PR-6 CYCLE-07"
  - "Admin/MacrosController — CRUD respostas prontas (macros) inbox"
  - "Admin/MacroVariantsController — variants A/B/n por macro pra teste"
  - "Admin/MetricsController — KPIs operacionais inbox (volume, TMR, SLA)"
  - "Admin/TemplatesController — sync HSM Meta + criar template LOCAL Z-API/Baileys"
  - "Admin/ChannelsController — CRUD Channel polimórfico /atendimento/canais (ADR 0135 Fase 0, coexiste Settings legacy)"
  - "Admin/InboxController — UI omnichannel /atendimento/inbox lê schema novo (US-WA-067/069 ADR 0135)"
  - "Admin/CaixaUnificadaController — UI omnichannel V4 /atendimento/caixa-unificada redesign Cowork F3 MWART (PR-D 2026-05-15, coexiste Inbox legacy canary 7d)"
  - "Admin/QueuesController — CRUD filas de atendimento whatsapp_queues (US-WA-301 ADR 0267, painel QueuesSheet da Caixa Unificada V4)"
  - "Admin/BotMenuController — menu do bot por canal (opções → fila, captura de nome, saudação) PUT /atendimento/canais/{id}/menu-bot (US-WA-327); motor em Services/BotMenu, atrás de WHATSAPP_BOT_MENU_ENABLED"
  - "Services/BotMenu/AssistenteVirtual + RegistrosDoAssistente, Jobs/ResponderComoAssistenteJob — assistente virtual que responde pelo contrato App/Contracts/Motor/AtendenteDoCliente (US-WA-333), atrás de WHATSAPP_ROBO_ENABLED"
  - "Admin/ReguaRelacionamentoController — régua de aniversário e recompra por empresa, PUT /atendimento/canais/regua-relacionamento (US-WA-328); motor em Services/Regua, atrás de WHATSAPP_REGUA_RELACIONAMENTO_ENABLED"
  - "Admin/BroadcastController — broadcast fase 1: pre-flight audiencia (opt-in LGPD + janela 24h) + draft auditavel whatsapp_broadcasts (US-WA-306 ADR 0268; disparo = fase 2 gate W)"
  - "Admin/InboxAiController — IA na thread V4 (resumir/perguntar/sugerir resposta) via laravel/ai InboxAssistAgent; PII redigida (PiiRedactor Jana) + dry_run gateia custo (PR-9 brief CC 2026-06-10)"
  - "Admin/ClientFeedbackController — captura Voice of Customer canon a partir de bubble inbox (PR #1711 2026-05-27); ADR UI-0016 + ADR 0105 cliente-como-sinal"
  # Público sem auth (US-INFRA-002)
  - "Publico/FeedbackFormController — canal web_form: o CLIENTE reporta direto em /feedback (link assinado 30d), sem o [W] transcrever do inbox. Órgão sensor da ADR 0334; grava na mesma clients_feedbacks do canal whatsapp. Tier 0: sem auth o global scope é no-op — business_id vem do HMAC da URL, nunca do input"
  - "Publico/MidiaParaProvedorController — o provedor de WhatsApp baixa a mídia que vamos enviar, em GET /atendimento/midia-provedor/{mensagem} (US-WA-072); link assinado que expira, uma mensagem por link. Tier 0: sem auth o global scope é no-op — só serve mídia de saída e só do diretório da empresa dona da mensagem"
  # API webhooks (US-WA-010/010b/002d)
  - "Api/MetaWebhookController — recebe events Meta Cloud (HMAC SHA-256 verify)"
  - "Api/ZapiWebhookController — recebe events Z-API (Client-Token timing-safe)"
  - "Api/BaileysWebhookController — recebe events daemon Node CT 100 schema legacy (Bearer timing-safe)"
  - "Api/ChannelBaileysWebhookController — recebe events daemon Node CT 100 schema novo via channel_uuid (ADR 0135)"
  - "Api/WhatsmeowWebhookController — recebe events daemon Go WuzAPI CT 100 (middleware VerifyWhatsmeowSignature HMAC global)"
  - "Api/CustomerProfileController — Customer Memory profile endpoint (US-WA-VOZ-001 PR #919)"
  - "Api/EmployeeScorecardController — Employee scorecard reclamações 30d (US-WA-VOZ-002 PR #919)"
  - "Api/AppAtendimentoController — atendimento WhatsApp do app das lojas, /api/app/atendimento (tela 41, PR 18 propostas-app); implementa o contrato App/Contracts/Atendimento/AtendimentoDoApp"
  # Services / Drivers
  - "Services/Drivers/{ZapiDriver, MetaCloudDriver, BaileysDriver, NullDriver, DriverFactory} — abstração + fallback runtime"
  - "Services/Centrifugo/{CentrifugoPublisher, CentrifugoTokenIssuer} — real-time UI ADR 0058"
  # Jobs / Listeners / Observers
  - "Jobs/{SendWhatsappMessageJob, ProcessIncomingWebhookJob, WhatsappDriverHealthCheckJob}"
  - "Listeners/{NotifyRepairCustomer, PublishMessage{Received,Sent}ToCentrifugo, DispatchToJanaBot}"
  - "Observers/WhatsappMessageObserver — append-only enforcement Tier 0"
  # Console
  - "Console/Commands/DriverHealthCheckAllCommand — schedule cron 6h"
  - "Console/Commands/FeedbackLinkCommand — feedback:link {biz}: gera a URL assinada (30d) do canal público web_form (US-INFRA-002)"
not_contains:
  - "OS / Kanban de reparo → Modules/Repair (Whatsapp só NOTIFICA status)"
  - "Agenda de instalação da CV → Modules/ComunicacaoVisual (Whatsapp só AVISA o cliente, ouvindo o evento InstalacaoAgendada)"
  - "Boleto / cobrança recorrente → Modules/RecurringBilling + Modules/PaymentGateway"
  - "Lembrete financeiro (regra de negócio) → Modules/Financeiro"
  - "Bot / memória conversacional / RAG → Modules/Jana"
  - "Consulta pública de OS → Modules/ConsultaOs"
  - "Emissão de NF-e / DANFE → Modules/NfeBrasil (Whatsapp só ENVIA a DANFE ao cliente, ouvindo o evento NFeAutorizada)"
trust_required: L3
owner: wagner
permission_prefix: whatsapp.*
url_prefixes:
  - /whatsapp/*
  - /atendimento/*
  - /feedback/*
  - /api/atendimento/*
  - /api/whatsapp/* (grupo whatsapp/webhook, api.php:30 — serve 4 drivers: meta :32/:36 · zapi :41 · baileys :46 · whatsmeow :54)
drift_alerts: []
---

# SCOPE — Modules/Whatsapp/

Resumo executivo do escopo deste módulo. Documento curto pra dev novo entender em 2 minutos.

## Decisão arquitetural mãe

[ADR 0096](../../decisions/0096-modulo-whatsapp-meta-cloud-api-direto.md) — **Z-API default + Meta Cloud fallback obrigatório Sprint 1; BaileysDriver custom Sprint 3 (estrutura customizada de atendimento); Evolution PROIBIDO permanente**.

## O que este módulo faz

Whatsapp transacional unificado pro setor comunicação visual (gráficas/printers): status OS Repair, boleto+NFe RecurringBilling, lembrete Financeiro, acompanhamento ConsultaOs, bot conversacional Jana com HITL.

## Drivers

### Sprint 1 (este Lote 2a + Lote 2b/2c próximos)
- **`ZapiDriver`** (default) — Z-API SaaS BR via Baileys. Onboarding 5 min. Risco ban Meta MUITO ALTO mitigado por fallback obrigatório + termo LGPD + health check.
- **`MetaCloudDriver`** (fallback obrigatório) — Oficial Meta. Onboarding 1-3 dias. Free 1k conv/mês.
- **`NullDriver`** (dev/CI) — implementado neste Lote 2a.

### Sprint 3 (autorizado emenda 4 ADR 0096 — anotado pra construir depois)
- **`BaileysDriver` custom** — daemon Node próprio CT 100 rodando lib `@whiskeysockets/baileys`. Estrutura customizada de atendimento (schema, logs OTel, métricas Prometheus, dashboard Grafana próprios). Justificativa: Wagner viu Evolution banir números, schema dele não atender, falta de observabilidade. Plano detalhado em [ARCHITECTURE.md §16](../../requisitos/Whatsapp/ARCHITECTURE.md#16-sprint-3--baileysdriver-custom-estrutura-customizada-de-atendimento).

### PROIBIDOS permanentes
- **`EvolutionDriver`** — ❌ Wagner: bans em produção real + schema não atende + falta observabilidade.
- **`whatsapp-web.js`** — ❌ Sobreposição funcional com BaileysDriver custom.

## Lotes do Sprint 1

| Lote | Conteúdo | Status |
|---|---|---|
| **2a** | Scaffold (este PR) — module.json + Providers + DataController + InstallController + Routes/web.php (3 rotas Install + 3 admin placeholder) + topnav + lang + Driver interface + NullDriver | ✅ scaffold |
| 2b | Migrations 4 tabelas (whatsapp_business_configs/conversations/messages/templates) + Eloquent Models com global scope business_id + ZapiDriver + MetaCloudDriver + DriverFactory + Pest com Http::fake() | pendente |
| 2c | SendWhatsappMessageJob + Listener Repair NotifyRepairCustomer + FormRequest wizard 2 passos + Settings/Templates/Conversations Inertia pages + Webhook controllers (Zapi + Meta) | pendente |

Sprint 2 (após Sprint 1 validado em produção): Inbox UI Cockpit + Health Check + Fallback automático + Bot Jana HITL.

Sprint 3 (estrutura customizada de atendimento): BaileysDriver custom + daemon Node CT 100 + container Docker + observabilidade rica. Anotado, não comece sem Sprint 1+2 validados.

## Não-escopo

- Marketing em massa (UX ruim Whatsapp + risco ban) → outras tools (RD Station, Active Campaign).
- Whatsapp pessoal (não-Business) — só Whatsapp Business Cloud API.
- Voice (chamadas Whatsapp) — beta Meta.
- Evolution API — PROIBIDO permanente (ADR 0096 emenda 4).
- whatsapp-web.js / wrappers Whatsapp Web de terceiros — PROIBIDOS.

## Padrões obrigatórios

- **Multi-tenant Tier 0** ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)) — global scope `business_id` em todas Models; jobs com `$businessId` no constructor; webhook URL com `business_uuid` no path.
- **Hostinger ≠ CT 100** ([ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md)) — UI + webhook receiver no Hostinger; Job consumer no CT 100 Horizon. Sprint 3: container `whatsapp-baileys` no CT 100 (não no Hostinger).
- **Fallback gating duro** — FormRequest rejeita 422 se `driver` ∈ {`zapi`, `baileys`} sem `meta_*` cadastrado.
- **Termo LGPD obrigatório** quando `driver` ∈ {`zapi`, `baileys`} (registrado em `lgpd_acknowledged_at`).
- **PII redacted** em logs via `App\Support\PiiRedactor` (skill `commit-discipline`).

## Documentos

- [SPEC.md](../../requisitos/Whatsapp/SPEC.md) — US + regras Gherkin (US-WA-002d BaileysDriver Sprint 3)
- [ARCHITECTURE.md](../../requisitos/Whatsapp/ARCHITECTURE.md) — schema DB + fluxos + jobs + middlewares + §16 plano detalhado BaileysDriver custom
- [CAPTERRA-FICHA.md](../../requisitos/Whatsapp/CAPTERRA-FICHA.md) — concorrentes + pricing + por que Z-API default + por que BaileysDriver custom Sprint 3
- [README.md](../../requisitos/Whatsapp/README.md) — pitch + revenue + roadmap 3 sprints
