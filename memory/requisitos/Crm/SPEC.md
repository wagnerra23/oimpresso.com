---
id: requisitos-crm-spec
module: Crm
owner: wagner
alias: crm
version: "1.0"
last_updated: "2026-12-22"
status: ativo
proposal_date: 2026-05-12
proposed_by: opus-4.7 (discovery + research)
needs_wagner_approval: true
parent_adr_proposal: memory/decisions/proposals/drafts/crm-pre-venda-pipeline.md
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0096-modulo-whatsapp-meta-cloud-api-direto
  - 0105-cliente-como-sinal-guiar-sem-mandar
  - 0117-multiplos-numeros-whatsapp-por-business
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
related_modules: [Whatsapp, Sells (FSM canon), Jana, Repair, RecurringBilling]
fsm_handoff: lead_won → transactions.current_stage_id = "quote_draft" (US-SELL-033 processo "Venda Com Produção")
na_justified:
  D8.b: "Crm Blade tem @csrf padrão preservado — auto-pattern UltimatePOS legacy."
---

<!-- schema-allowlist: módulo draft-proposal — US propostas sob "## §6 — User Stories (US-CRM-NNN propostas)"; sem "## US ativas"/"## Backlog ativo" até a ADR-mãe aprovar -->

# Especificação funcional — Crm/Pipeline Pré-venda

> Convenção do ID: `US-CRM-NNN`. Campo `implementado_em` linka com a Page React que atende a story.

> ℹ️ **Estado em 2026-12-22:** o módulo já tem 15 controllers com `Inertia::render` (17 chamadas; `grep -rn "Inertia::render" Modules/Crm/Http`). As US-CRM-060 e 062 têm tela React, e as US-CRM-092 a 098 (depois do §9) têm código. Se as demais propostas do §6 seguem, foram substituídas ou caem é decisão do [W] (ADR 0301 × ADR 0441), e este SPEC não a toma.

> ⚠️ **Draft de proposta** — as US dos Blocos A a F do §6 são **propostas** que dependem de aprovação Wagner via ADR-mãe (`memory/decisions/proposals/drafts/crm-pre-venda-pipeline.md`). Não criar tasks MCP nem PR sem decisão D1-D5 dessa ADR fechada.

> 🔍 **Princípio guia**: este SPEC parte do que JÁ EXISTE no Modules/Crm legacy (herdado UltimatePOS, 21 controllers + 11 entities + 26 migrations) e propõe SOMENTE features incrementais. Cada US cita o gap concreto encontrado no §0.

---

## §0 — O que JÁ EXISTE (discovery 2026-05-12)

### Tabelas, models e controllers JÁ presentes em `Modules/Crm/`

| Conceito CRM | Schema/Código atual no Modules/Crm | Onde fica | Estado |
|---|---|---|---|
| **Lead entity** | `Leaduser` model (`crm_lead_users` pivot) + `CrmContact extends Contact` usando `contacts.type='lead'` + colunas `crm_source`, `crm_life_stage`, `converted_by`, `converted_on` | `Entities/Leaduser.php`, `Entities/CrmContact.php` | ✅ funcional |
| **Lead CRUD** | `LeadController@index/create/store/show/edit/update/destroy/convertToCustomer/postLifeStage` | `Http/Controllers/LeadController.php` | ✅ funcional Blade+DataTables |
| **Kanban view por life stage** | `LeadController@index` modo `lead_view=kanban` → groupBy `crm_life_stage` + drag-to-board | `LeadController.php:215-282` | ✅ funcional Blade |
| **Conversão Lead → Customer** | `LeadController::convertToCustomer($id)` muda `contacts.type='lead' → 'customer'` + activityLog | `LeadController.php:536-570` | ✅ funcional (mas é só flip de coluna, não cria Transaction) |
| **Life stages (funil)** | Tabela `categories` polimórfica com `category_type='life_stage'` — configurável per business | `Category::forDropdown($business_id, 'life_stage')` | ✅ funcional |
| **Sources (origem do lead)** | Tabela `categories` com `category_type='source'` (Google Ads, indicação, etc) | `Category::forDropdown($business_id, 'source')` | ✅ funcional |
| **Atribuição vendedor** | `crm_lead_users` (many-to-many `contact_id` × `user_id`) — vários vendedores podem dividir um lead | Migration `2020_04_09_101052_create_lead_users_table.php` | ✅ funcional |
| **Permissão dono-vs-todos** | `crm.access_all_leads` vs `crm.access_own_leads` + scope `OnlyOwnLeads` | `CrmContact::scopeOnlyOwnLeads`, `LeadController.php:64-66` | ✅ funcional Spatie |
| **Follow-up agendado** | `Schedule` model (`crm_schedules`) com `start_datetime`, `notify_type`, `notify_via` (sms/mail), `followup_category_id`, `is_recursive` | `Entities/Schedule.php`, migration `2020_03_27_133605` + extras 2021 | ✅ funcional |
| **Follow-up log** | `ScheduleLog` model (`crm_schedule_logs`) — registra outcome do follow-up | `Entities/ScheduleLog.php` | ✅ funcional |
| **Follow-up ligado a faturas** | `crm_followup_invoices` (pivot `follow_up_id × transaction_id`) | Migration `2021_02_19_120846` | ✅ funcional |
| **Lembrete automático** | Command `crm:send-follow-up-reminders` via Scheduler 15min (ADR TECH-0001) | `Console/Commands/` + `Kernel.php` | ✅ funcional |
| **Call log** | `CrmCallLog` model (`crm_call_logs`) com `call_type`, `mobile_number`, `start_time`, `end_time`, `duration` | Migration `2021_02_04_120439` + `2021_02_08_172047_add_mobile_name` | ✅ funcional |
| **Campanha** | `Campaign` model (`crm_campaigns`) — broadcast SMS/email a lista contact_ids | `Entities/Campaign.php` + `CampaignController` | ✅ funcional |
| **Proposta comercial** | `Proposal` model (`crm_proposals`) + `ProposalTemplate` (`crm_proposal_templates`) com body, subject, anexos (`App\Media` morphMany) — envio com CC/BCC | Migrations `2021_06_15` + `2021_06_16` + `2022_06_06_073006` | ✅ funcional |
| **Marketplace B2B (importação leads)** | `CrmMarketplace` model + `CrmMarketplaceController::importLeads()` — integração com marketplace externo via `site_key`/`site_id` | Migration `2022_02_09_055012` + `2022_02_17_113045_add_source_id` | ✅ funcional (uso real desconhecido) |
| **Contact login (portal cliente)** | `ContactLoginController` permite contact logar e ver pedidos/extrato | `Routes/web.php:6-19` (prefix `/contact/*`) | ✅ funcional |
| **Comissão por contact-person** | `CrmContactPersonCommission` model | Migration `2022_05_26_061553` | ✅ funcional |
| **Order request (B2B)** | `OrderRequestController` — pedido feito pelo contact via portal, vira venda | `OrderRequestController.php` | ✅ funcional |
| **Dashboard CRM** | `CrmDashboardController@index` — leads por origem, conversão, agenda | `Http/Controllers/CrmDashboardController.php` | ✅ funcional Blade |
| **Relatórios** | `ReportController` — follow-ups por user, por contato, conversão lead→customer com drill-down | `Http/Controllers/ReportController.php` | ✅ funcional Blade |
| **Settings per business** | `business.crm_settings` (column JSON, migration `2021_09_24_065738`) + `CrmSettingsController` | `Entities/Business` + migration | ✅ funcional |

### Whatsapp (Modules/Whatsapp) — discovery cruz

| Feature Whatsapp | Status | Liga a CRM? |
|---|---|---|
| Drivers Z-API/Meta Cloud/Baileys (1 número per business, ADR 0117 → multi-número WR2) | Sprint 1 entregue, Sprint 3 Baileys custom planejado | ❌ NÃO integrado com `crm_leads` hoje — `grep -r "Crm\|CrmContact" Modules/Whatsapp/` retorna ZERO matches |
| `whatsapp_conversations` + `whatsapp_messages` (schema ADR 0135) | Sprint 1 entregue | Conversa fica órfã: sem `contact_id`/`lead_id` apontando pra `contacts` |
| Inbox `/atendimento/inbox` (US-WA-067/069) | Sprint 2 em construção | UI mostra mensagem mas não cria/atualiza Lead automaticamente |
| Bot Jana HITL + classificação intenção | Sprint 2/3 planejado | Não classifica `intencao=lead_potencial` ainda |

### FSM Pipeline (Sells) — handoff de Lead → Transaction

ADR 0143 (FSM live em prod 2026-05-12) define o **processo "Venda Com Produção"** que começa em stage `quote_draft`. O **handoff do CRM** seria: quando `crm_life_stage` virar "Won", criar `Transaction` com `current_stage_id = quote_draft`. Hoje `LeadController::convertToCustomer` só muda `contacts.type` — NÃO cria Transaction, NÃO inicia FSM. Esse é o gap principal.

### Comparação features × mercado × o que oimpresso PRECISA construir

| Feature | UPos legacy / Modules/Crm atual | RD Station / Pipedrive / Agendor | oimpresso PRECISA construir? |
|---|---|---|---|
| Lead capture form manual | ✅ `LeadController@create/store` Blade | ✅ todos | ❌ NÃO duplicar — só migrar Blade → Inertia (MWART) |
| Pipeline kanban drag-and-drop | ✅ `LeadController@index lead_view=kanban` (Blade jKanban) | ✅ todos | 🟡 PARCIAL — migrar kanban Blade pra Inertia + drag entre stages com PATCH `crm_life_stage` |
| Atribuição vendedor + round-robin | ✅ `crm_lead_users` pivot manual | ✅ todos (round-robin auto) | 🟢 NOVO — auto round-robin/load-balance não existe |
| **Lead capture via WhatsApp** | ❌ NÃO INTEGRADO (whatsapp_conversations sem lead_id) | ✅ RD Station "conversa vira lead automático" | 🟢 NOVO — listener `WhatsappMessageReceived` → cria/atualiza Lead |
| **Jana IA classifica intenção (spam/cliente/lead/cobrança)** | ❌ NÃO existe | ✅ RD Station "Rê" assistente IA | 🟢 NOVO — Agent classificador (ADR 0035 stack laravel/ai) |
| **Lead scoring (hot/warm/cold automático)** | 🟡 manual via `priority` field (não-automatizado) | ✅ HubSpot, RD Station | 🟢 NOVO — regras simples Sprint 1 (último contato + valor estimado + origem) → ML Sprint N |
| Follow-up agendado + lembrete automático | ✅ `Schedule` + cron 15min `crm:send-follow-up-reminders` | ✅ todos | ❌ NÃO duplicar — só adicionar canal Whatsapp ao `notify_via` (hoje só sms/mail) |
| **SLA de resposta automatizado (lead novo → alerta vendedor em N min)** | ❌ NÃO existe | ✅ todos (RD, Pipedrive workflow) | 🟢 NOVO — coluna `sla_responder_em` + cron alerta superior |
| **Motivo perda rastreado (taxonomia)** | 🟡 PARCIAL — converte pra customer ou destroy() = lead some sem motivo | ✅ Pipedrive "Lost reason" obrigatório | 🟢 NOVO — `crm_motivos_perda` catálogo + obrigar ao mover pra stage "Perdido" |
| Proposta comercial (envio + tracking abertura) | ✅ `Proposal` + `ProposalTemplate` envio email com CC/BCC | ✅ Pipedrive Smart Docs / RD propostas | 🟡 PARCIAL — falta tracking abertura/aceite + assinatura digital |
| Conversão Lead → Customer | ✅ flip `contacts.type` | ✅ todos | 🟢 INSUFICIENTE — não cria Transaction FSM `quote_draft`. Gap crítico ADR 0143. |
| **Reabordagem 90/180d (lead frio reativação)** | ❌ NÃO existe | ✅ RD Station workflow | 🟢 NOVO — cron `lead:reactivate-cold` + tag "reabordar em N dias" |
| **Histórico interações 360º (call+email+whatsapp+follow-up timeline)** | 🟡 fragmentado (call_logs / schedules / proposals separados, sem timeline unificado) | ✅ todos timeline unificado | 🟢 NOVO — view `crm_lead_timeline_unified` ou tabela `crm_lead_interactions` append-only |
| Dashboard pipeline (conversão por stage, ticket médio, ciclo médio) | ✅ `CrmDashboardController` + `ReportController` Blade | ✅ todos | 🟡 PARCIAL — migrar Blade → Inertia/Recharts + KPIs faltantes (ciclo médio, valor pipeline, forecast) |
| **Lead value estimado / forecast pipeline** | ❌ NÃO existe (lead não tem campo `valor_estimado`) | ✅ Pipedrive Deal Value | 🟢 NOVO — coluna `valor_estimado` + agregação total pipeline por stage |
| Integração marketplace externo (importação leads) | ✅ `CrmMarketplaceController::importLeads` | ✅ RD Station landing → CRM | 🟡 PARCIAL — funciona mas integração específica (B2B marketplace, não landing site) |
| Portal cliente (contact login) | ✅ `ContactLoginController` + `OrderRequestController` | 🟡 Bling/Conta Azul têm | ❌ NÃO duplicar — já existe |
| Campanha massa (SMS/Email broadcast) | ✅ `CampaignController@sendNotification` | ✅ todos | ❌ NÃO duplicar — só somar canal Whatsapp |
| **Tags / segmentação livre de leads** | ❌ NÃO existe (só categories rigid) | ✅ todos | 🟢 NOVO — `crm_lead_tags` morphMany flexível |
| **API REST pública pra integrar form externo (landing/site)** | 🟡 PARCIAL via Marketplace endpoint específico | ✅ todos (POST /api/leads documented) | 🟢 NOVO — endpoint público `/api/crm/leads` com `business_uuid` no token |
| Comissão por contact-person | ✅ `CrmContactPersonCommission` | 🟡 Ploomes tem | ❌ NÃO duplicar |
| Conformidade LGPD (opt-in, opt-out, direito esquecimento) | ❌ NÃO formal | ✅ RD Station consentimento explícito | 🟢 NOVO — coluna `lgpd_consent_at` + workflow esquecimento |

### Resumo discovery

- **21 controllers existentes** já cobrem CRUD básico + kanban + follow-up + proposta + dashboard
- **11 entities + 26 migrations** já modelam: lead (via contacts), schedule, call_log, proposal, marketplace, campaign
- **Stack atual = Blade + DataTables + jQuery** (NÃO migrado pra Inertia/React ainda — `migration_priority: baixa` no README)
- **Gap principal #1**: Whatsapp ↔ CRM desconectado (zero matches `grep Crm Modules/Whatsapp`)
- **Gap principal #2**: Conversão Lead → Customer não dispara FSM Sells `quote_draft` (ADR 0143 órfão)
- **Gap principal #3**: Jana IA não classifica intenção de mensagem entrante
- **Gap principal #4**: Sem lead scoring, sem forecast, sem SLA automatizado
- **Gap principal #5**: Sem motivo-perda rastreado → não responde "por que perdemos lead?" (post-mortem Gold)

---

## §1 — Visão (proposta)

CRM Pré-venda **integrado** ao oimpresso, capturando lead em **3 canais** (WhatsApp, landing site, manual/cold) → qualificando via **Jana IA + scoring simples** → convertendo em **Transaction Sells stage `quote_draft`** (ADR 0143 handoff).

**Não-duplicação**: aproveita ~80% do que JÁ existe em `Modules/Crm/` legacy (CRUD lead, follow-up, dashboard). Adiciona somente: (a) ponte Whatsapp ↔ CRM, (b) IA classificação, (c) handoff FSM Sells, (d) lead scoring + SLA + motivo-perda + tags + LGPD.

**Não-escopo**:
- ❌ Marketing automation (workflow multi-step trigger-action complexo) — fora de PME early stage; integração RD Station fica como opção D5
- ❌ Conversa Whatsapp em tempo real (inbox UI) — já é entregue por Modules/Whatsapp Inbox (US-WA-067/069)
- ❌ Substituir `Modules/Crm` legacy — estender + migrar incrementalmente MWART

---

## §2 — Cenários (proposta)

### Cenário A — Lead via WhatsApp (cliente final)

```
Cliente Larissa Cliente recebe foto banner via WhatsApp ROTA LIVRE Comercial
→ daemon Baileys CT 100 recebe → grava whatsapp_messages
→ Listener WhatsappMessageReceived dispara
→ JanaIntencaoAgent classifica intencao={lead_potencial|cliente_existente|cobranca|spam}
→ se "lead_potencial" + remetente desconhecido (sem match em contacts.mobile)
    → CrmLeadFromWhatsappService.createOrUpdate()
    → cria contacts (type=lead, crm_source=whatsapp_business_phone_id, supplier_business_name="Lead WhatsApp ${mobile}")
    → atribui via round-robin entre users com permissão crm.access_own_leads + departamento=comercial
    → SLA: cria Schedule scheduled_at=now()+30min com notify_via=['whatsapp','app']
→ se "cliente_existente" → liga conversa ao Lead/Customer existente (crm_lead_interactions)
```

### Cenário B — Lead via landing site público

```
Form embed oimpresso.com/captura-lead → POST /api/v1/crm/leads (token público com business_uuid)
→ rate-limited 60/min por IP
→ valida campos + reCAPTCHA
→ CrmLeadFromApiService.create() — fonte=landing_page, lgpd_consent_at=now()
→ aplica round-robin vendedor
→ envia email/whatsapp auto-resposta template "recebemos seu pedido"
→ Lead aparece kanban stage="Novo lead"
```

### Cenário C — Lead frio (cold outreach manual)

Já funciona via `LeadController@create` — só adicionar: tags livres + valor estimado + próximo follow-up obrigatório.

### Cenário D — Lead perdido com motivo

```
Vendedor arrasta card kanban pra coluna "Perdido"
→ Modal obrigatório motivo: preço | concorrente | timing | sem-resposta | fora-icp | outro
→ Se "concorrente": qual? (lista WR2/Mubisys/Calcgraf/Zenite)
→ Se "timing": data sugestão reabordagem
→ Salva crm_motivos_perda_log (append-only) ligado ao Lead
→ Cron diário lead:reactivate-cold pega leads "Perdido por timing" com data atingida → reabre stage="Reabordar"
```

### Cenário E — Lead virou venda → handoff FSM Sells

```
Vendedor arrasta card pra coluna "Ganho" (ou clica "Converter")
→ ConvertLeadToSaleService:
   (1) flip contacts.type='lead'→'customer' (preserva contacts.id — referencia legacy)
   (2) cria Transaction (type='sell', status='draft', contact_id=$lead->id, value=$lead->valor_estimado)
   (3) StartFsmPipelineService::start($transaction, processo='venda_com_producao')
       → seta transactions.current_stage_id = stage("quote_draft")
       → loga sale_stage_history com from_stage=NULL, action='converted_from_crm_lead'
   (4) preserva crm_lead_won_log com link bidirecional (lead_id ↔ transaction_id)
→ vendedor é redirecionado pra SaleSheet drawer com pipeline FSM já ativo
```

### Cenário F — Lead scoring automático

```
Cron diário lead:rescore (03:00 BRT):
para cada lead em (stages != Ganho/Perdido):
    score = +30 se origem=whatsapp (alta conversão histórica BR)
          + 20 se origem=indicacao
          + 15 se valor_estimado > p75 do business
          - 10 se ultimo_contato_em > 7 dias
          - 20 se ultimo_contato_em > 30 dias
          + 10 se 3+ interações em <30d
    → atualiza crm_lead_scoring (score + tier)
    → tier hot (>=70) / warm (40-69) / cold (<40)
    → SE tier mudou pra cold E vendedor tem >5 hot → realocar pra vendedor com menos hot
```

---

## §3 — Schema proposto (SOMENTE o que NÃO existe)

### 3.1 Estender `contacts` (legacy UltimatePOS)

Migration `add_crm_pipeline_columns_to_contacts.php`:

```
contacts:
+ valor_estimado            DECIMAL(15,4) NULL
+ ultimo_contato_em         DATETIME NULL  -- denormalizado pra scoring rápido
+ proximo_follow_em         DATETIME NULL  -- idem
+ sla_responder_em          DATETIME NULL  -- 30min após criar lead
+ lgpd_consent_at           DATETIME NULL
+ lgpd_opt_out_at           DATETIME NULL
+ score                     SMALLINT NULL  -- 0-100
+ score_tier                ENUM('hot','warm','cold') NULL
+ score_updated_at          DATETIME NULL
+ won_transaction_id        BIGINT NULL FK transactions.id  -- vínculo bidirecional ao ganhar
+ lost_motivo_id            BIGINT NULL FK crm_motivos_perda.id
+ lost_reabordar_em         DATETIME NULL  -- timing
```

Manter `business_id` global scope ADR 0093 — `contacts` já tem.

### 3.2 `crm_motivos_perda` (catálogo per business)

```
id BIGINT PK
business_id INT UNSIGNED INDEX FK
codigo VARCHAR(40) -- preco|concorrente|timing|sem_resposta|fora_icp|outro
label VARCHAR(120)
ativo TINYINT(1) DEFAULT 1
ordem SMALLINT
created_at, updated_at
UNIQUE(business_id, codigo)
```

Seeder padrão: 6 motivos comuns + Wagner customiza per business.

### 3.3 `crm_lead_interactions` (timeline append-only 360º)

```
id BIGINT PK
business_id INT UNSIGNED INDEX
contact_id INT UNSIGNED FK contacts.id ON DELETE CASCADE
tipo ENUM('whatsapp','email','call','meeting','note','form_submission','status_change','proposal_sent','proposal_opened')
canal_origem_id BIGINT NULL -- ref polimórfica: whatsapp_message_id, schedule_id, call_log_id, proposal_id
payload_snapshot JSON  -- snapshot leitura-fácil (preview, autor, timestamp)
user_id INT NULL -- quem realizou (NULL = sistema/cliente)
occurred_at DATETIME INDEX
created_at
-- append-only (sem updated_at, sem destroy)
INDEX(business_id, contact_id, occurred_at)
```

Hook em `whatsapp_messages.created`, `crm_call_logs.created`, `crm_schedules.completed`, `crm_proposals.sent` → grava interação.

### 3.4 `crm_lead_tags` + pivot `crm_lead_tag_lead`

```
crm_lead_tags:
  id, business_id (FK), label, color (hex), created_by

crm_lead_tag_lead (pivot):
  tag_id, contact_id
  PRIMARY (tag_id, contact_id)
```

### 3.5 `crm_lead_scoring_log` (audit history scoring)

```
id, business_id, contact_id, score_anterior, score_novo, tier_anterior, tier_novo, regras_aplicadas JSON, scored_at
```

### 3.6 `crm_lead_round_robin_state` (fila atribuição)

```
id, business_id, user_id, leads_atribuidos_count, ultima_atribuicao_at
UNIQUE(business_id, user_id)
```

---

## §4 — Pipeline FSM CRM proposto

Stages canônicas pré-Sells (que culminam em Sells FSM `quote_draft` via Cenário E):

```
[INITIAL] novo_lead
   ↓
qualificando             (vendedor inicia contato)
   ↓
qualificado              (passou critérios ICP)
   ↓
proposta_enviada         (envia Proposal — grava interação)
   ↓
negociacao               (cliente respondeu, está discutindo termos)
   ↓
[TERMINAL] ganho         → handoff ConvertLeadToSaleService → Transaction FSM "quote_draft"
[TERMINAL] perdido       → exige motivo + opcional data_reabordagem
[TERMINAL] desqualificado → fora ICP (LGPD opt-out automático opcional)
```

**Decisão de implementação**: usar **`categories.category_type='life_stage'` existente** (Modules/Crm já modela isso) + adicionar coluna `is_terminal` + `terminal_kind` (won/lost/disqualified) na tabela `categories`. NÃO criar FSM nova — economiza complexidade vs ADR 0129/0143. Justificativa: leads movem entre stages como kanban, não tem actions complexas RBAC como Sells.

Side-effect ao chegar em stage terminal:
- `ganho` → dispara `ConvertLeadToSaleService` (cria Transaction + inicia FSM Sells)
- `perdido` → modal obrigatório motivo + log
- `desqualificado` → opcional LGPD opt-out auto

---

## §5 — Integração Whatsapp + Jana

### 5.1 Listener `WhatsappMessageReceivedToCrm`

Em `Modules/Whatsapp/Listeners/`, escutar `WhatsappMessageReceived`:

```
if ($message->direction === 'inbound'):
    $lead = CrmLeadFromWhatsappService::resolve($message->business_id, $message->from_phone)
    if ($lead === null):
        $intencao = JanaIntencaoAgent::classify($message->body)  // laravel/ai
        if ($intencao === 'lead_potencial'):
            $lead = CrmLeadFromWhatsappService::create(
                business_id: $message->business_id,
                mobile: $message->from_phone,
                source: 'whatsapp_phone_id:' . $message->whatsapp_business_phone_id,
                assignee: RoundRobinService::next($message->business_id, departamento: 'comercial')
            )
            $lead->sla_responder_em = now()->addMinutes(30)
    else:
        // Lead/Cliente existente — só grava interação
        CrmLeadInteraction::create(tipo: 'whatsapp', contact_id: $lead->id, ...)
```

### 5.2 JanaIntencaoAgent (laravel/ai ADR 0035)

`Modules/Jana/Ai/Agents/IntencaoAgent.php` — input: texto da mensagem; output: classificação 1-de-N (`lead_potencial`, `cliente_existente`, `cobranca`, `spam`, `nao_classificado`). Provider default Groq Llama 3 (custo baixo) com fallback Sonnet pro HITL quando confidence <0.6.

### 5.3 Auto-resposta template

`whatsapp_templates.context='crm_first_response'` — Wagner aprova template per business. Enviado automaticamente ao criar lead via WhatsApp se `crm_settings.whatsapp_auto_reply_enabled=true`.

### 5.4 Jana lembra vendedor

Cron diário 08:00 BRT — pra cada user com perm `crm.access_own_leads`:
- Lista leads atribuídos sem contato >3d → manda DM Whatsapp (se user tem) "olá Maiara, você tem 3 leads sem resposta: João, Maria, Pedro. Quer agendar follow-up?"

---

## §6 — User Stories (US-CRM-NNN propostas)

> Estimates seguem ADR 0106 (fator 10x IA-pair + margem 2x). H = horas IA-pair Wagner+Claude.

### Bloco A — Foundation (sem features novas, só estender legacy)

#### US-CRM-001 · Migration estender `contacts` com colunas pipeline · **P0** · 2H

**Como** dev oimpresso
**Quero** colunas pipeline em `contacts` (valor_estimado, sla_responder_em, lgpd_consent_at, score, tier, won_transaction_id, lost_motivo_id)
**Para** habilitar todas US seguintes sem duplicar tabela paralela

**Implementado em:** _pendente_ — migration `2026_xx_add_pipeline_columns_to_contacts.php` não construída (US proposta, aguarda ADR-mãe)

**DoD:**
- [ ] Migration up/down idempotente
- [ ] Pest fixture `contacts` com biz=1 carrega novas colunas
- [ ] Skill `multi-tenant-patterns` validada (sem leak business_id)

#### US-CRM-002 · `crm_motivos_perda` catálogo + seeder padrão · **P0** · 2H

**Implementado em:** _pendente_ — tabela/model/seeder `crm_motivos_perda` não construídos (US proposta, aguarda ADR-mãe)

#### US-CRM-003 · `crm_lead_interactions` timeline append-only + observers · **P0** · 4H

**Implementado em:** _pendente_ — model `CrmLeadInteraction` + migration `crm_lead_interactions` + observers inexistentes (US proposta)

Observers em: `WhatsappMessage`, `CrmCallLog`, `Schedule`, `Proposal` → cria interaction row. Trigger MySQL imutabilidade (ADR 0093 Tier 0).

#### US-CRM-004 · `crm_lead_tags` + pivot · **P1** · 2H

**Implementado em:** _pendente_ — tabela `crm_lead_tags` + pivot inexistentes (US proposta)

### Bloco B — Whatsapp ↔ CRM (gap principal)

#### US-CRM-010 · Listener `WhatsappMessageReceived` cria/resolve lead · **P0** · 4H

**Implementado em:** _pendente_ — listener `WhatsappMessageReceived` inexistente no Modules/Crm (US proposta)

#### US-CRM-011 · `JanaIntencaoAgent` classifica intenção mensagem entrante · **P0** · 6H

**Implementado em:** _pendente_ — agent `IntencaoAgent` não construído em `Modules/Jana/Ai/Agents/` (US proposta)

Provider Groq Llama 3 default (custo <$0.001 per call) + fallback Sonnet quando confidence <0.6 — gating ADS-route (skill `ads-decision-flow`).

#### US-CRM-012 · `CrmLeadFromWhatsappService.createOrUpdate` + round-robin · **P0** · 4H

**Implementado em:** _pendente_ — service `CrmLeadFromWhatsappService` inexistente (US proposta)

#### US-CRM-013 · Auto-resposta template WhatsApp ao criar lead · **P1** · 2H

**Implementado em:** _pendente_ — template `crm_first_response` + auto-reply inexistentes (US proposta)

#### US-CRM-014 · Vincular `whatsapp_conversations.contact_id` ao Lead criado · **P0** · 2H

**Implementado em:** _parcial_ · `Modules/Whatsapp/Services/Contacts/ConversationContactLinker.php` · `Modules/Whatsapp/Console/Commands/AutoLinkConversationContactsCommand.php` · verificado@176f9bc (2026-07-01) — infra genérica (US-WA-078) já popula whatsapp_conversations.contact_id por match de phone sem filtro de type (linka leads); falta o wiring imediato ao fluxo de criação de lead do Bloco B (dep. US-CRM-012, não construído)

**DoD:**
1. A conversa de WhatsApp de um contato com `type='lead'` fica com `whatsapp_conversations.contact_id` apontando para ele, só dentro da mesma empresa (ADR 0093).
2. O vínculo acontece quando o lead é criado pelo fluxo do Bloco B (US-CRM-012), não só no passe em lote do `AutoLinkConversationContactsCommand`.
3. Um teste declara `@covers-us US-CRM-014` e usa um contato do tipo lead. Hoje nenhum faz isso: os testes do linker (`Modules/Whatsapp/Tests/Feature/AutoLinkContactTest.php`) não criam lead.

### Bloco C — Handoff Lead → Sells FSM (gap crítico ADR 0143)

#### US-CRM-020 · `ConvertLeadToSaleService` cria Transaction + inicia FSM `quote_draft` · **P0** · 6H

**Implementado em:** _pendente_ — service `ConvertLeadToSaleService` + handoff FSM inexistentes; hoje só existe `LeadController::convertToCustomer` (flip de coluna, é o comportamento que a US substitui). US proposta

Substitui `LeadController::convertToCustomer` que só flipa coluna. DoD: cria Transaction, dispara `StartFsmPipelineService` (ADR 0143), grava `won_transaction_id` em contacts, log bidirecional, Pest cobre cross-tenant.

#### US-CRM-021 · UI kanban "Ganho" dispara ConvertLeadToSale + redireciona SaleSheet · **P0** · 4H

**Implementado em:** _pendente_ — depende de US-CRM-020 (ConvertLeadToSale); kanban atual (`lead_view=kanban`) só faz drag life_stage, não dispara conversão (US proposta)

#### US-CRM-022 · UI kanban "Perdido" modal obrigatório motivo + data reabordagem · **P0** · 4H

**Implementado em:** _pendente_ — modal motivo-perda + data reabordagem inexistentes; depende de US-CRM-002 (US proposta)

#### US-CRM-023 · Cron `lead:reactivate-cold` reabre leads "perdido_timing" com data atingida · **P1** · 2H

**Implementado em:** _pendente_ — comando `lead:reactivate-cold` inexistente (US proposta)

### Bloco D — Inteligência (scoring + SLA)

#### US-CRM-030 · `crm_lead_scoring_log` + cron `lead:rescore` regras simples · **P1** · 6H

**Implementado em:** _pendente_ — tabela `crm_lead_scoring_log` + comando `lead:rescore` inexistentes (US proposta)

#### US-CRM-031 · SLA novo lead → alerta vendedor superior se sla_responder_em vencido · **P1** · 4H

**Implementado em:** _pendente_ — coluna `sla_responder_em` (US-CRM-001) + alerta SLA inexistentes (US proposta)

#### US-CRM-032 · Dashboard pipeline com forecast (sum valor_estimado per stage) · **P2** · 6H

**Implementado em:** _parcial_ · `Modules/Crm/Services/DealPipelineService.php` · `Modules/Crm/Entities/Deal.php` · `Modules/Crm/Http/Controllers/FunilController.php` · `Modules/Crm/Resources/js/Pages/Crm/Funil/Index.tsx` · verificado@3fd5961 (2026-12-22) — o `FunilController` chama o `DealPipelineService`, e a tela do Funil (US-CRM-092) mostra o resumo por etapa e a previsão ponderada do mês. A nota de 2026-07-01 ("service não é chamado por nenhum controller") caducou. Falta só o painel de pipeline separado do kanban, se ele ainda for desejado

**Testado em:** `Modules/Crm/Tests/Feature/Wave27DealPipelineTest.php` · `Modules/Crm/Tests/Feature/CrmFunilContratoTest.php` (UC-CRMFN-05)

**DoD:**
1. `pipelineSummary` soma `valor_estimado` por etapa e `forecastFechamento` pondera pela probabilidade da etapa, só com negócios da empresa (`Modules/Crm/Tests/Feature/Wave27DealPipelineTest.php`).
2. A soma e a previsão chegam à tela por um controller com permissão: hoje o resumo do Funil, `crm.funil.ver` (UC-CRMFN-05 em `Modules/Crm/Tests/Feature/CrmFunilContratoTest.php`).
3. Painel de pipeline próprio, fora do kanban: não construído.

### Bloco E — Captura externa

#### US-CRM-040 · API REST pública `/api/v1/crm/leads` (token `business_uuid` + reCAPTCHA + rate-limit) · **P1** · 6H

**Implementado em:** _pendente_ — rota/controller `/api/v1/crm/leads` inexistentes (US proposta)

> **Sucedida na prática pela [US-CRM-096](#us-crm-096--captura-de-lead-com-origem-e-utm--o-lead-entra-no-funil-já-com-a-origem)** (2026-10-27): a captura pública de lead existe como `POST /api/crm/captura/{chave}` (`Modules/Crm/Routes/api.php`). Ela difere desta proposta em três pontos: a empresa vem da chave do formulário, não de um `business_uuid`; não há reCAPTCHA (o anti-spam é o campo-armadilha `website` e 10 envios por minuto por IP); e o lead vira negócio em `crm_deals`, não `contacts.type='lead'`. A rota `/api/v1/crm/leads` não existe.

#### US-CRM-041 · Form embed JS oimpresso.com captura → POST API · **P2** · 4H

**Implementado em:** _pendente_ — form embed JS inexistente; depende de US-CRM-040 (US proposta)

### Bloco F — LGPD + compliance

#### US-CRM-050 · `lgpd_consent_at` + opt-in/opt-out + endpoint direito esquecimento · **P0** · 6H

**Implementado em:** _pendente_ — coluna `lgpd_consent_at` (US-CRM-001) + opt-in/out + endpoint esquecimento inexistentes (US proposta)

Bloqueador pra escala fora de WR2/ROTA LIVRE — sem isso, lead capturado sem consent vira passivo LGPD.

### Bloco G — MWART (migração Blade → Inertia/React)

#### US-CRM-060 · MWART tela Lead Kanban (atual `crm::lead.index lead_view=kanban`) · **P1** · 12H

**Implementado em:** `Modules/Crm/Resources/js/Pages/Crm/Leads/Index.tsx` · `Modules/Crm/Resources/js/Pages/Crm/Leads/_components/LeadsKanban.tsx` · `Modules/Crm/Http/Controllers/LeadController.php` · verificado@3fd5961 (2026-12-22) — a lista `/crm/leads` abre em Inertia e o kanban vive dentro dela (`?vista=kanban`, prop `kanban`); arrastar o cartão muda o estágio pelo `postLifeStage`. `?classico=1` e `lead_view=kanban` seguem devolvendo a Blade. Charter: `Modules/Crm/Resources/js/Pages/Crm/Leads/Index.charter.md` (status `draft`)

**Testado em:** `Modules/Crm/Tests/Feature/CrmLeadsContratoTest.php` (UC-CRMLD-15/16/17)

**DoD:**
1. O kanban traz todos os leads do escopo da lista, sem paginação, com o estágio, só quando pedido (UC-CRMLD-15).
2. Arrastar muda o estágio só de lead que o usuário vê, e só para estágio da própria empresa (UC-CRMLD-16).
3. Converter alcança só lead visível (UC-CRMLD-17).

5 fases ADR 0104 — esta tela é alta-fricção (drag-drop + ajax patch life_stage). Charter + visual comparison obrigatórios.

#### US-CRM-061 · MWART tela Lead Show (drawer cockpit pattern V2 ADR 0110) · **P2** · 12H

**Implementado em:** _pendente_ — tela Blade legacy; sem Page Inertia nem charter (migração MWART em backlog)

#### US-CRM-062 · MWART CrmDashboard com Recharts · **P2** · 10H

**Implementado em:** _parcial_ · `Modules/Crm/Resources/js/Pages/Crm/Painel/Index.tsx` · `Modules/Crm/Http/Controllers/CrmDashboardController.php` · verificado@3fd5961 (2026-12-22) — `/crm/dashboard` abre em Inertia (PT-04), com KPIs, tabelas e seletor de período filtrando no servidor; `?classico=1` mantém a Blade. Não há gráfico: o painel não usa Recharts nem outra biblioteca de gráfico. Charter: `Modules/Crm/Resources/js/Pages/Crm/Painel/Index.charter.md`

**Testado em:** `Modules/Crm/Tests/Feature/CrmPainelContratoTest.php` (UC-CRMPAI-01..08)

**DoD:**
1. O painel responde em Inertia, e os números ("meus leads convertidos", quadro do negócio) contam só a empresa da sessão (UC-CRMPAI-01..03).
2. Quem não é Admin não recebe o quadro do negócio, e as seções pessoais seguem a permissão (UC-CRMPAI-04/05).
3. O seletor de período recorta os eventos no servidor (UC-CRMPAI-08).
4. Gráficos do pipeline: não construídos.

### Bloco F — Canon migração legacy (gap descoberto 2026-05-27)

#### US-CRM-077 · Pattern canon `officeimpresso_codigo` nos 3 importers de contacts (gap ADR 0200) · **P1** · 6H

**Implementado em:** _pendente_ — os 3 importers (`import-empresas` / `import-contacts-from-venda` / `import-contacts-from-nfe`) ainda não populam `officeimpresso_codigo`; decisão arquitetural (fornecedor NFe sem PESSOAS) deferida a Felipe

> owner: felipe · status: todo · type: story
> blocked_by: — · bloqueia rodar Wave 2 contra Vargas/Gold/Extreme

**Como** dev oimpresso responsável por importers legacy-migration
**Quero** os 3 importers de contacts (`import-empresas` + `import-contacts-from-venda` + `import-contacts-from-nfe`) populando canon `officeimpresso_codigo` + `officeimpresso_dt_alteracao` per [ADR 0200](../../decisions/0200-contacts-sync-canon-amends-0197-0199.md)
**Para** os 9.938 contacts em prod biz=164 + 40k contacts esperados Vargas/Gold/Extreme entrarem no sync bidirecional `BaseApiController::syncData` (hoje estão fora — record sem `officeimpresso_codigo` não vai ser matched)

**Decisão arquitetural pendente:** pattern pra fornecedor de NFe SEM PESSOAS row Delphi (3 opções A/B/C descritas em [session log 2026-05-27](../../sessions/2026-05-27-consolidacao-migracao-martinho-arqueologia.md) §"Lições de comportamento"). Wagner deferiu pra Felipe definir.

**DoD:**
- [ ] ADR amendment a 0200 (ex `proposals/0205-canon-fornecedor-nfe-sem-pessoas.md`) documentando pattern escolhido
- [ ] 3 importers atualizados pra LOOKUP `PESSOAS` Firebird via CNPJ → preencher canon quando match
- [ ] Comportamento "no match" implementado per ADR aprovado (A=SKIP+audit · B=push Delphi · C=outro)
- [ ] Script `scripts/legacy-migration/backfill-contacts-officeimpresso-codigo.py` pra preencher 9.938 contacts Martinho atual
- [ ] Smoke prod biz=164 valida X% canon-completo + Y% pending
- [ ] Pest test (`contacts.officeimpresso_codigo IS NOT NULL OR audit.pending contains cnpj`)
- [ ] Pattern atualizado em `memory/reference/migracao-officeimpresso-pattern.md` §3 (idempotência)

**Delegação opcional:** após ADR aprovado, implementação Python pode ir pra Maiara (codar sob ADR aprovado é zona dela per [TEAM.md §Maiara](../../../TEAM.md)).

**Refs:** ADR 0093 0197 0199 0200 + ADR 0204 Wave 2 + handoff 2026-05-17-1722-migracao-martinho-completa-perfil-canon.md + session log 2026-05-27 consolidação.

---

## §7 — Regras de negócio (Gherkin)

### R-CRM-001 · Multi-tenant isolation (ADR 0093 Tier 0)

```gherkin
Dado que vendedor X pertence ao business 1
Quando ele lista leads via /crm/leads OU /api/v1/crm/leads
Então só vê contacts.type='lead' WHERE business_id=1
E nunca vê contacts de business 4 (ROTA LIVRE)
```

**Testado em:** _lacuna — Modules/Crm/Tests/Feature/CrmLeadCrossTenantTest não existe (Pest biz=1 + biz=99 planejado — convenção ADR refinada; reconciliação 2026-07-01, cobertura a criar)_.

### R-CRM-002 · Lead via WhatsApp exige LGPD opt-in registrado

```gherkin
Dado mensagem WhatsApp entrante de mobile desconhecido
Quando JanaIntencaoAgent classifica "lead_potencial" E cria contacts.type='lead'
Então contacts.lgpd_consent_at = NULL (estado inicial)
E auto-resposta template inclui pergunta "topa receber atualizações? sim/não"
E somente após cliente responder "sim" → lgpd_consent_at = now()
```

### R-CRM-003 · Conversão Lead → Customer cria Transaction FSM

```gherkin
Dado lead com crm_life_stage="qualificado" e valor_estimado=R$ [redacted Tier 0]
Quando vendedor move card kanban pra stage="ganho"
Então ConvertLeadToSaleService cria transactions (type='sell', status='draft', contact_id=$lead->id, value=5000)
E transactions.current_stage_id = stage("quote_draft") do processo "Venda Com Produção" (ADR 0143)
E sale_stage_history registra (from_stage=NULL, to_stage="quote_draft", action='converted_from_crm_lead')
E contacts.won_transaction_id = $transaction->id
```

### R-CRM-004 · Stage "Perdido" exige motivo

```gherkin
Dado lead em qualquer stage
Quando vendedor tenta mover pra stage "perdido"
Então sistema bloqueia PATCH crm_life_stage sem payload motivo_id
E retorna 422 "motivo de perda obrigatório"
E somente com motivo_id válido salva + grava lost_motivo_id + opcional lost_reabordar_em
```

### R-CRM-005 · Round-robin atribui ao vendedor com menos leads quentes

```gherkin
Dado business 1 com 3 vendedores (Maiara, Felipe, Luiz) com perm crm.access_own_leads
E Maiara tem 5 leads hot, Felipe 2 hot, Luiz 8 hot
Quando novo lead WhatsApp chega
Então RoundRobinService::next() retorna Felipe (menor count)
E crm_lead_round_robin_state.ultima_atribuicao_at atualizado
```

### R-CRM-006 · Scoring recalcula diário

```gherkin
Dado cron lead:rescore agendado 03:00 BRT
Quando roda
Então pra cada lead em stages não-terminais, calcula score conforme regras §2 cenário F
E atualiza contacts.score, score_tier, score_updated_at
E grava crm_lead_scoring_log (append-only) com snapshot regras_aplicadas
```

### R-CRM-007 · API pública `/api/v1/crm/leads` exige token + reCAPTCHA + rate-limit

```gherkin
Dado endpoint POST /api/v1/crm/leads
Quando recebe sem header Authorization válido OU reCAPTCHA inválido OU IP >60 reqs/min
Então retorna 401/422/429 sem persistir
E somente com (token business_uuid válido + reCAPTCHA score >0.5 + dentro rate-limit) cria lead
```

### R-CRM-008 · LGPD direito esquecimento

```gherkin
Dado cliente envia request "esquecer meus dados" via WhatsApp ou form
Quando admin aprova
Então contacts.name='[REDACTED]', mobile=NULL, email=NULL
E crm_lead_interactions preserva ESTRUTURA mas payload_snapshot redact
E sale_stage_history mantém audit (LGPD Art. 7º permite preservar dados legais/fiscais)
```

---

## §8 — Decisões pendentes Wagner (mapeadas pra ADR proposta D1-D5)

1. **D1** Estender Modules/Crm legacy OU criar Modules/CrmPipeline novo? — recomendação: **estender** (preserva 21 controllers, segue ADR 0011 imitação)
2. **D2** Conversão Ganho → Transaction automática ou manual? — recomendação: **automática** (ConvertLeadToSaleService dispara FSM)
3. **D3** Lead scoring: regras simples (Sprint 1) OU treinar ML (Sprint N)? — recomendação: **regras simples primeiro**, ML após 6 meses dados
4. **D4** SLA: hard-block (não move stage até atender) OU soft-alert (avisa superior)? — recomendação: **soft-alert** (não bloquear operação)
5. **D5** Integração externa RD Station: nativa OU webhook genérico? — recomendação: **webhook genérico** (ADR 0105 cliente como sinal — só construir se cliente paga)

---

## §9 — Histórico

- **2026-05-12** — Draft inicial proposta (opus-4.7 discovery + research). Discovery encontrou 21 controllers + 11 entities + 26 migrations já existentes no Modules/Crm legacy UltimatePOS. 5 gaps principais mapeados: Whatsapp↔CRM desconectado, conversão FSM órfã, sem Jana intencao classifier, sem scoring/SLA/motivo-perda, sem LGPD compliance formal. 21 US propostas em 7 blocos. Aguarda Wagner aprovar ADR-mãe D1-D5 antes de criar tasks MCP.
- **2026-12-22** — Âncoras alinhadas ao código (auditoria do Crm, lote de documentação): US-CRM-060 e 062 apontam as telas React que já existem; a nota da US-CRM-032 caducou (o `FunilController` chama o service); a US-CRM-040 registra que a 096 a sucede na prática; DoD da 014 e da 032. Frontmatter: `status: ativo` (há US com código em produção) e saiu o `na_justified.D6.a`, que dizia não haver `Inertia::render`. O destino das demais propostas do §6 segue com o [W].

---

_Última geração: 2026-05-12 — opus-4.7_
_Aprovação pendente: Wagner via ADR `memory/decisions/proposals/drafts/crm-pre-venda-pipeline.md`_

### US-CRM-092 · Funil de vendas em kanban — negócios por etapa (ADR 0441)

**Implementado em:** `Modules/Crm/Http/Controllers/FunilController.php` · `Modules/Crm/Services/DealPipelineService.php` · `Modules/Crm/Routes/web.php` · `Modules/Crm/Resources/js/Pages/Crm/Funil/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/CrmFunilContratoTest.php`

> owner: — · priority: p1 · estimate: 10h · type: story
> blocked_by: —

**Origem:** lacuna P1 do levantamento de concorrência de 2026-10-25 (funil de vendas em kanban; motor `DealPipelineService` pronto e sem tela). Destravada por [W] em 2026-10-26 via [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md), que tira só o funil de negócios da depreciação da ADR 0301.

**Critérios de aceite:**
1. `GET /crm/funil` exige `crm.funil.ver` (ninguém tem por padrão); abre as 6 etapas de `Deal::STAGES` com rótulo em PT e probabilidade.
2. Negócios (prop deferida) só da empresa da sessão, com título, etapa, valor, cliente, responsável e fechamento previsto.
3. `POST /crm/funil` exige `crm.funil.editar`: cliente obrigatório e da mesma empresa, valor numérico ≥ 0 arredondado a 2 casas; nasce em Lead com o usuário como responsável.
4. `PATCH /crm/funil/{id}/etapa` exige `crm.funil.editar`: grava a transição (de, para, razão, quando) pelo `DealPipelineService`; ganho/perdido não mudam de etapa; negócio de outra empresa dá 404.
5. Resumo (prop deferida) por etapa e previsão ponderada do mês, só com negócios da empresa.
6. Tela kanban (PT-05) em `Modules/Crm/Resources/js/Pages/Crm/Funil/Index.tsx`, ancorada no protótipo `prototipo-ui/cowork/Felipe/erp-shell-v2/crm-page.jsx` — feita (a tela existe, com charter e casos ao lado).

### US-CRM-094 · Chamado de garantia com SLA — prazo por tipo, fila, responsável e alerta

**Implementado em:** `Modules/Crm/Services/ChamadoGarantiaService.php` · `Modules/Crm/Entities/SlaPolitica.php` · `Modules/Crm/Database/Migrations/2026_10_27_120000_add_chamado_garantia_sla_to_crm_schedules.php` · `Modules/Crm/Http/Controllers/ScheduleController.php` · `Modules/Crm/Resources/js/Pages/Crm/Acompanhamentos/_components/TabelaGarantia.tsx` · `Modules/Crm/Resources/js/Pages/Crm/Acompanhamentos/_components/FormChamadoGarantia.tsx` — parcial: abertura com prazo (fatia 1) e aba Garantia com a janela de abrir chamado (fatia 3, CRM-30). Falta o alerta de prazo vencendo (fatia 2).

**Testado em:** `Modules/Crm/Tests/Feature/CrmChamadoGarantiaSlaContratoTest.php` · `Modules/Crm/Tests/Feature/CrmAcompanhamentosContratoTest.php` (UC-CRMACO-25/26)

> owner: — · priority: p3 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lacuna P3 do levantamento de concorrência ("ticket de garantia com SLA"), destravada por [W] em 2026-10-27 ("pode destravar todos os outros vou fazer todos").

**Decisão de casa:** o chamado é um acompanhamento do CRM (`crm_schedules`) marcado como garantia, não um sistema de tickets novo. Responsável, venda, tipo, lista e histórico já existem ali (`crm_schedule_users`, `crm_followup_invoices`, categoria de acompanhamento). A pesquisa pós-entrega (US-SELL-071) já abre atendimento do mesmo jeito. A SPEC de [Garantia](../Garantia/SPEC.md) (`warranty_claims`, FSM própria) segue wish; o chamado guarda a venda e a OS do Repair, que é o que ela precisaria para reaproveitar.

**Critérios de aceite:**
1. Atrás de `CRM_GARANTIA_SLA_ENABLED`, desligada por padrão; desligada, nada é aberto.
2. O chamado liga o cliente a uma venda (`crm_followup_invoices`) ou a uma OS (`repair_job_sheet_id`); sem nenhuma das duas, recusa.
3. Prazo (`sla_vence_em`, também `end_datetime`) = abertura + horas da política do tipo em `crm_sla_politicas`; sem política do tipo, a padrão da empresa (categoria nula); sem nenhuma, `crm.garantia_sla.prazo_padrao_horas` (48h).
4. Fila e responsável: o pedido, senão a política, senão quem abriu.
5. Cliente, venda, OS, tipo e responsável de outra empresa são recusados (ADR 0093).
6. Fatia 2: comando agendado avisa o responsável quando o prazo está vencendo ou vencido, uma vez por chamado (`sla_alertado_em`).
7. Fatia 3: aba "Garantia" em Acompanhamentos com fila, responsável e prazo, ancorada no protótipo.

### US-CRM-096 · Captura de lead com origem e UTM — o lead entra no funil já com a origem

**Implementado em:** `Modules/Crm/Http/Controllers/CapturaLeadController.php` · `Modules/Crm/Services/CapturaDeLead.php` · `Modules/Crm/Routes/api.php` · `Modules/Crm/Entities/FormularioCaptura.php` · `Modules/Crm/Services/ContatoDoSiteNoFunil.php` · `app/Contracts/Crm/RecebeContatoDoSite.php`

**Testado em:** `Modules/Crm/Tests/Feature/CrmCapturaLeadContratoTest.php` · `Modules/Cms/Tests/Feature/ContatoNoFunilTest.php`

> owner: — · priority: p2 · estimate: 6h · type: story
> blocked_by: —

**Origem:** lacuna P2 do levantamento de concorrência de 2026-10-25 (frente CRM: RD Station, Pipedrive e Agendor capturam o lead do site com a campanha de onde ele veio). Destravada por [W] em 2026-10-27 ("pode destravar todos"). Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): o lead vira **negócio** em `crm_deals` apontando para cliente do cadastro; `contacts.type='lead'` segue em depreciação e não é usado.

**Critérios de aceite:**
1. `POST /api/crm/captura/{chave}` é público (sem sessão, sem CSRF) e responde 404 com a flag `CRM_CAPTURA_LEAD_ENABLED` desligada (padrão) ou com chave inexistente/inativa.
2. A empresa vem só da chave do formulário (`crm_formularios_captura`); o visitante nunca informa empresa e a resposta é só `{ok: true}` (ou o redirecionamento para a página de agradecimento que a própria empresa configurou).
3. O negócio nasce na etapa Lead, com `origem = formulario` e os 5 parâmetros UTM (`utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, até 120 caracteres), responsável = dono do formulário. Negócio criado à mão fica `origem = manual`.
4. O cliente é procurado por e-mail ou celular **só na empresa do formulário**; existindo, é reaproveitado; senão nasce como cliente. Cliente de outra empresa com o mesmo e-mail nunca é usado.
5. Nome e e-mail ou telefone obrigatórios (422 sem gravar).
6. Anti-spam: campo-armadilha `website` preenchido responde sucesso e não grava; 10 envios por minuto por IP (o 11º recebe 429).
7. Formulário criado por `php artisan crm:formulario-captura {business_id} {owner_user_id} {nome} [--obrigado=URL]` (responsável tem de ser da mesma empresa). Tela de gestão de formulários e a origem no cartão do funil ficam para o PR seguinte.
8. O contato do site do oimpresso (`/c/submit-contact-form`) entra pela mesma captura quando `CRM_SITE_FORMULARIO_CHAVE` traz a chave de um formulário ativo e a captura está ligada (geral ou na empresa). Vazia (padrão), segue só o e-mail.
9. O visitante só lê "recebido" quando o contato chegou ao funil ou ao e-mail. Falha de um caminho não derruba o outro.
10. Visitante logado em outra empresa não muda a empresa que recebe.

### US-CRM-098 · Segmentação RFM — recência, frequência e valor por cliente

**Implementado em:** `Modules/Crm/Services/Fidelidade/SegmentacaoRfmDoCrm.php` · `app/Contracts/Crm/SegmentacaoRfm.php` · `Modules/Crm/Console/Commands/RfmCalcularCommand.php` · `Modules/Crm/Database/Migrations/2026_10_27_000002_create_crm_rfm_clientes_table.php` · `Modules/Whatsapp/Http/Controllers/Admin/BroadcastController.php`

**Testado em:** `Modules/Crm/Tests/Feature/CrmRfmContratoTest.php`

> owner: — · priority: p2 · estimate: 6h · type: story
> blocked_by: —

**Origem:** lacuna P2 do levantamento de concorrência (segmentação RFM), destravada por [W] em 2026-10-27. Os consumidores são a campanha de WhatsApp (US-WA-323, #9863) e a régua de relacionamento (US-WA-326, #9892), que leem os segmentos pelo contrato `App\Contracts\Crm\SegmentacaoRfm`, sem tocar nas tabelas do Crm.

**Critérios de aceite:**
1. Por cliente da empresa com venda final (sem o "Cliente padrão"): R = dias desde a última compra, F = vendas nos últimos 365 dias, M = soma dessas vendas (UC-RFM-03).
2. Notas de 1 a 5 por quintil dentro da empresa; valores iguais têm a mesma nota (UC-RFM-01).
3. Segmentos: campeões, novos, leais, promissores, em risco, hibernando, perdidos (UC-RFM-02).
4. `crm:rfm-calcular [--business=]` substitui o cálculo anterior da empresa (UC-RFM-05); agendado às 04:30 com a flag `CRM_RFM_ENABLED`, que nasce desligada.
5. Tier 0: o contrato devolve só contatos da empresa pedida (UC-RFM-04).
6. Público da campanha por segmento: `segmento_rfm` no pré-cálculo do público (`BroadcastController::preflight`), com todos os números contados só dentro do segmento e segmento desconhecido recusado (UC-CXU-11b). Na régua de relacionamento — PR seguinte.
7. Tela com a distribuição por segmento — PR seguinte, ancorada em protótipo.

### US-CRM-099 · Funções de venda por empresa, tudo desligado por padrão

**Implementado em:** `Modules/Crm/Services/Vendas/RecursosDeVendas.php` · `Modules/Crm/Services/Vendas/AjustesDeVendas.php` · `Modules/Crm/Http/Controllers/Vendas/AjustesDeVendasController.php` · `Modules/Crm/Console/Commands/VendasFuncoesCommand.php` · `Modules/Crm/Resources/js/Pages/Crm/VendasAjustes/Index.tsx` · `Modules/Crm/Database/Migrations/2026_12_24_190000_create_crm_vendas_e_implantacao.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` · `Modules/Crm/Tests/Feature/Vendas/TelasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Dezessete funções, uma chave por empresa em `crm_recursos`; sem registro vale desligada, e desligada a rota responde 404 e a tela antiga fica como era.
2. Só `crm.vendas.gerir` liga e desliga; quem ligou e quando ficam gravados (UC-VDAJU-02).
3. Desligar não apaga nada do que foi gravado.
4. Ajuste com pessoa de outra empresa ou número fora da faixa é recusado (ADR 0093).
5. Junto: consertos do cadastro de empresa (assinatura em dobro, teste que não valia, CNPJ repetido), da importação de clientes e da proposta por e-mail (UC-SANEG-20 a 23, UC-CIMP-02 e 03, UC-CRMPRO-10 a 12).

### US-CRM-100 · Negócio completo: página, história, tarefas, pessoas e motivo da perda

**Implementado em:** `Modules/Crm/Services/Vendas/NegocioService.php` · `Modules/Crm/Services/Vendas/TarefasDoNegocio.php` · `Modules/Crm/Services/Vendas/HistoriaDoNegocio.php` · `Modules/Crm/Http/Controllers/Vendas/NegocioController.php` · `Modules/Crm/Resources/js/Pages/Crm/Negocio/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Editar pede a versão que a pessoa viu; se outra pessoa salvou antes, avisa e não apaga (UC-VDNEG-02).
2. Perder pede motivo; reabrir pede motivo e fica na história.
3. Tarefa tem dono e hora; feita duas vezes grava uma.
4. Passar negócios de quem saiu e mudar vários de uma vez passam pelas mesmas regras.
5. Planilha do funil respeita a visão de quem baixa, e texto que começa como fórmula vai como texto.
6. Demonstração tem link da sala, o que o cliente viu, o que faltou e o próximo passo; o roteiro do ramo aparece enquanto ela está marcada.
7. Qualquer um que edita o negócio pode anotar; a história mostra o valor de antes e o de depois.
8. Duas pessoas mexendo nas pessoas do negócio: a segunda é avisada, e nada some.

### US-CRM-101 · Funis e etapas da empresa

**Implementado em:** `Modules/Crm/Services/Vendas/FunilDaEmpresa.php` · `Modules/Crm/Http/Controllers/FunilController.php` · `Modules/Crm/Resources/js/Pages/Crm/Funil/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Até 12 etapas abertas por funil, com chance, prazo e o que precisa estar preenchido; Ganho e Perdido entram sozinhas.
2. Pular etapa não pula exigência (UC-VDAJU-04).
3. Etapa com negócio não some; funil com negócio aberto não encerra.
4. A previsão usa a chance da etapa da empresa.
5. Soma e quantidade de cada coluna vêm do banco, para qualquer tamanho de funil (UC-CRMFN-07).

### US-CRM-102 · Cada um vê os seus, equipes e metas

**Implementado em:** `Modules/Crm/Services/Vendas/VisaoDoVendedor.php` · `Modules/Crm/Services/Vendas/RelatoriosDeVendas.php` · `Modules/Crm/Resources/js/Pages/Crm/Vendas/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php` · `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Vendedor vê os próprios; gerente, os da equipe; `crm.vendas.gerir`, todos. Vale para quadro, página, planilha e números.
2. Meta por pessoa e mês, com quanto falta, previsão e comissão calculada (não paga nem lança).

### US-CRM-103 · Contato novo: sem repetir, com dono e prazo de retorno

**Implementado em:** `Modules/Crm/Services/Vendas/ContatoNovo.php` · `Modules/Crm/Services/Vendas/PrazoDeRetorno.php` · `Modules/Crm/Services/Vendas/ImportacaoDeLista.php` · `Modules/Crm/Jobs/ImportarListaJob.php` · `Modules/Crm/Services/ContatoRepetido.php` · `Modules/Crm/Services/CapturaDeLead.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. O mesmo formulário enviado duas vezes fica um negócio só; telefone escrito de outro jeito é a mesma pessoa.
2. Rodízio por ramo, região e porte, sem dois contatos ao mesmo tempo caírem na mesma pessoa.
3. Prazo do primeiro retorno conta só no horário de atendimento.
4. Conversa do WhatsApp vira negócio com o contato certo; o segundo clique abre o mesmo.
5. Planilha entra em pedaços na fila, diz quem ficou de fora e por quê, não repete e pode ser desfeita sem tirar quem já foi usado.
6. O formulário do site é criado e desligado em Ajustes de venda, sem comando no servidor.
7. A ficha do cliente marca se ele aceita WhatsApp, SMS e e-mail; a campanha respeita.

### US-CRM-104 · Proposta com itens, versões e PDF

**Implementado em:** `Modules/Crm/Services/Vendas/OfertaService.php` · `Modules/Crm/Services/Vendas/OfertaPdf.php` · `Modules/Crm/Http/Controllers/Vendas/OfertaController.php` · `Modules/Crm/Resources/js/Pages/Crm/Proposta/Index.tsx` · `Modules/Crm/Resources/views/vendas/proposta.blade.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Itens por mês e de uma vez, por loja, até três opções; a conta é do servidor, em centavos.
2. Mudar depois de enviada cria versão nova; a antiga fica como foi e o link dela para de valer.
3. Com "Preço só da tabela", o preço vem dela e só o desconto muda.
4. Item da tabela sai pelo preço dela: a diferença aparece como desconto.
5. A proposta pode começar de outra já feita, só entre as que a pessoa pode ver.
6. Com a tabela ligada, a quantidade é inteira e o nome é o da tabela.
7. Mudança no rascunho entra na história, e quem salva por cima de outra pessoa é avisado.
8. Proposta que não vale mais pode ser cancelada; o link passa a dizer isso.

### US-CRM-105 · O cliente aceita ou recusa pelo link

**Implementado em:** `Modules/Crm/Http/Controllers/Vendas/OfertaPublicaController.php` · `Modules/Crm/Services/Vendas/OfertaService.php` · `Modules/Crm/Resources/js/Pages/Crm/PropostaPublica/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Sem login; a empresa vem do token, de que o banco guarda só o resumo; token errado dá 404.
2. Aceitar pede nome e leitura; guarda o retrato do que foi visto com resumo criptográfico, data, IP e navegador.
3. Vencida, substituída ou respondida não aceita outra resposta; o segundo clique não grava outra.
4. Aceite com registro, não assinatura digital com certificado: essa depende de serviço contratado.
5. Negócio fechado, função desligada ou proposta cancelada: o link não aceita resposta.
6. A resposta do cliente sempre vira tarefa do responsável.
7. A prévia que o WhatsApp monta não conta como abertura.

### US-CRM-106 · Aprovação de desconto

**Implementado em:** `Modules/Crm/Services/Vendas/OfertaService.php` · `Modules/Crm/Http/Controllers/Vendas/OfertaController.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/PropostaTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Conta o maior desconto de uma linha, para um item caro não esconder o desconto dado em outro.
2. Acima do limite, a proposta não gera link até ser aprovada; quem fez não aprova.
3. Acima do segundo limite, duas pessoas diferentes; mudar a proposta pede aprovação de novo.
4. Quem mudou os valores também não aprova, mesmo sem ter criado a proposta.

### US-CRM-107 · Fechar com contrato, mensalidade e implantação

**Implementado em:** `Modules/Crm/Services/Vendas/FechamentoService.php` · `Modules/Crm/Http/Controllers/Vendas/ContratoController.php` · `Modules/Crm/Resources/views/vendas/contrato.blade.php` · `Modules/Crm/Services/Vendas/AssinaturaDoContrato.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/FechamentoTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Só é ganho com cliente e proposta aceita ou valor confirmado.
2. O contrato guarda itens, valores, quem aceitou e o que foi prometido.
3. A mensalidade nasce só quando alguém pede e escolhe o dia, com o valor aceito, uma vez por contrato (`rb_subscriptions`).
4. Acréscimo soma no contrato e só muda a cobrança quando alguém confirma o valor que viu.
5. Reabrir desfaz o que ninguém tocou e recusa se já há cobrança ou tarefa feita.
6. O contrato assinado no gov.br ou com certificado só é guardado se for o deste negócio e se nada mudou depois da assinatura; a cadeia do certificado se confere no validador do ITI.
7. Propostas aceitas do mesmo negócio somam no contrato e na mensalidade.
8. Cancelada a implantação ou a mensalidade, o negócio pode ser reaberto; o que foi feito fica guardado.

### US-CRM-108 · O que pede atenção e regras automáticas

**Implementado em:** `Modules/Crm/Services/Vendas/AtencaoDeVendas.php` · `Modules/Crm/Services/Vendas/RegrasDeVendas.php` · `Modules/Crm/Http/Controllers/Vendas/PainelDeVendasController.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` · `Modules/Crm/Tests/Feature/Vendas/NegocioCompletoTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Hoje, atrasadas, negócios sem próximo passo e propostas para retorno, na ordem do que vale mais.
2. Regra cria tarefa ou aviso para a equipe, não repete enquanto a primeira está aberta e nunca fala com o cliente.
3. Mensagem pronta por etapa é texto para copiar.

### US-CRM-109 · Implantação: tarefas, prazos, horas, treinos, riscos e aceite

**Implementado em:** `Modules/Crm/Services/Vendas/ImplantacaoService.php` · `Modules/Crm/Services/Vendas/ModelosDeImplantacao.php` · `Modules/Crm/Services/Vendas/DiasUteis.php` · `Modules/Crm/Http/Controllers/Vendas/ImplantacaoController.php` · `Modules/Crm/Resources/js/Pages/Crm/Implantacoes/Index.tsx` · `Modules/Crm/Resources/js/Pages/Crm/Implantacoes/Ficha.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Modelo por ramo; a empresa pode ter o dela. Tarefa espera a anterior e o prazo conta dias úteis.
2. Pausa por conta do cliente empurra o prazo; por conta da equipe, não.
3. Horas gastas contra as vendidas e o que sobrou.
4. Treino diz quem participou; risco tem dono e data e segura o encerramento; aceite por fase guarda quem aprovou.
5. Mês cheio avisa antes de aceitar mais uma. Rede de lojas liga as implantações entre si.
6. Feriado cadastrado no RH da empresa não conta como dia útil.
7. Reabrir tarefa de fase aceita desfaz o aceite e guarda quem tinha aprovado.
8. Quem implanta liga os primeiros passos na empresa do cliente pela ficha.

### US-CRM-110 · O cliente acompanha a implantação pelo link

**Implementado em:** `Modules/Crm/Http/Controllers/Vendas/ImplantacaoPublicaController.php` · `Modules/Crm/Services/Vendas/ImplantacaoService.php` · `Modules/Crm/Resources/js/Pages/Crm/ImplantacaoPublica/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Mostra andamento e tarefas; o cliente só marca as dele, com o nome.
2. Horas, valores, riscos, notas e anotações nunca vão para a página.

### US-CRM-111 · Primeiros 90 dias e saúde do cliente

**Implementado em:** `Modules/Crm/Services/Vendas/SaudeDoCliente.php` · `Modules/Crm/Services/Vendas/ImplantacaoService.php` · `Modules/Crm/Console/Commands/CuidarDosClientesCommand.php` · `Modules/Crm/Resources/js/Pages/Crm/_components/Aulas.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/ImplantacaoTest.php` · `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Começar a usar marca contatos de 7, 30, 60 e 90 dias e reunião a cada três meses, fora do fim de semana.
2. Saúde lê só contagens de uso da empresa do cliente, só na empresa que opera o sistema, e diz o porquê.
3. Cliente em risco vira um contato para o responsável, uma vez.
4. A aula gravada e as perguntas comuns aparecem para a equipe e no link do cliente.

### US-CRM-112 · Fila de migração do programa instalado

**Implementado em:** `Modules/Crm/Services/Vendas/MigracaoService.php` · `Modules/Crm/Http/Controllers/Vendas/MigracaoController.php` · `Modules/Crm/Resources/js/Pages/Crm/Migracao/Index.tsx`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/MigracaoESaudeTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Só na empresa que opera o sistema, para quem tem acesso às licenças.
2. Não pula passo: simulada só com totais iguais, limite de viradas por semana, confirmada depois de 30 dias e sem lançamento do lado errado.
3. Voltar exige o programa antigo liberado, diz o que refazer e para as próximas viradas até alguém liberar.
4. Não copia dado nem avisa cliente.
5. Na simulação, o lado novo é contado no sistema; a pessoa só digita o do programa antigo.
6. Enquanto os dois rodam juntos, a venda do antigo é aceita; depois do prazo, é apontada.

### US-CRM-113 · Relatórios de venda, ajuda da IA e guarda de dados

**Implementado em:** `Modules/Crm/Services/Vendas/RelatoriosDeVendas.php` · `Modules/Crm/Services/Vendas/AjudaDaIa.php` · `Modules/Crm/Ai/Agents/VendaAgent.php` · `Modules/Crm/Console/Commands/EsquecerContatosCommand.php` · `Modules/Crm/Http/Controllers/Vendas/VendasApiController.php` · `Modules/Connector/Routes/api.php`

**Testado em:** `Modules/Crm/Tests/Feature/Vendas/RelatoriosEAutomacaoTest.php` · `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` · `Modules/Crm/Tests/Feature/Vendas/IntegracaoTest.php` · `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lista de casos de venda e implantação da empresa de software, pedida por [W] em 2026-12-24. Respeita a [ADR 0441](../../decisions/0441-funil-de-vendas-sai-da-depreciacao-emenda-0301.md): tudo parte do negócio em `crm_deals`.

**Critérios de aceite:**
1. Motivos de perda, conversão e tempo por etapa, origem, indicação, primeiro retorno e renovações.
2. Chance pelo histórico só com 20 casos ou mais.
3. A IA só roda ligada e dentro do limite da empresa, sem telefone nem e-mail no pedido; o texto é rascunho.
4. Dados de quem não virou cliente somem no prazo, só com a configuração e o comando em modo de valer.
5. As ações das telas de venda e implantação respondem também por integração em `/connector/api/crm/*`, com a mesma permissão, função ligada e visão. Ajustes e fila de migração ficam só na tela.
6. Origem e indicação contam o ganho no dia em que o negócio fechou.
7. A guarda de dados roda sozinha no dia 1º, só na empresa que ligou.
