---
id: requisitos-whatsapp-spec
module: Whatsapp
version: "2.0"
status: ativo
owners: [W]
last_updated: "2026-05-27"
related_adrs:
  - "0096-modulo-whatsapp-meta-cloud-api-direto"
  - "0117-multiplos-numeros-whatsapp-por-business"
  - "0202-whatsapp-profissionalizacao-baileys-out"
  - "0135-omnichannel-inbox-arquitetura"
---

# Especificação funcional — Whatsapp

> Convenção do ID: `US-WA-NNN` para user stories, `R-WA-NNN` para regras Gherkin.
> Decisão arquitetural mãe: [ADR 0096](../../decisions/0096-modulo-whatsapp-meta-cloud-api-direto.md)
> **Atualizado por [ADR 0202](../../decisions/0202-whatsapp-profissionalizacao-baileys-out.md) (2026-05-27):**
> Meta Cloud API default universal · Z-API opcional fallback per-tenant · BaileysDriver DESCONTINUADO · Evolution PROIBIDO Tier 0 (permanente).
> **Amend [ADR 0204](../../decisions/0204-whatsmeow-driver-substituto-baileys.md) (2026-05-27):**
> Whatsmeow Go driver via daemon WuzAPI CT 100 ENTRA como substituto não-oficial Baileys (mesma data ADR 0202). Risco ban Meta igual Baileys (whatsmeow issue #810) — trade-off técnico aceito por estabilidade long-running + footprint -37% RAM. Baileys segue forbidden.

## 1. Glossário rápido

- **Cloud API** — Meta Cloud API (oficial, hospedada Meta). Endpoint: `graph.facebook.com/v21.0`
- **HSM (Highly Structured Message)** — template aprovado Meta pra mensagens fora da janela 24h
- **Janela 24h** — após cliente enviar mensagem, business pode responder freeform por 24h sem HSM
- **`phone_number_id`** — ID Meta do número Whatsapp Business (não é o telefone, é o ID interno)
- **`access_token`** — token Meta long-lived (60 dias) ou system-user (eterno) — preferir system-user
- **HMAC** — assinatura webhook, header `X-Hub-Signature-256` calculado com `app_secret`
- **HITL** — Human In The Loop (handoff bot→humano quando PolicyEngine retorna `REQUIRE_HUMAN_REVIEW`)
- **Deflection** — % de conversas resolvidas sem intervenção humana
- **Conversation** — janela 24h Meta (cobrada uma vez); várias mensagens dentro = 1 conversa
- **Driver (pós ADR 0202 + 0204)** — abstração `MetaCloudDriver` (default universal) / `ZapiDriver` (opcional fallback) / `WhatsmeowDriver` (substituto não-oficial Baileys, ADR 0204) / `NullDriver` (CI). `BaileysDriver` DESCONTINUADO 2026-05-27.
- **Meta Cloud (default universal pós ADR 0202)** — oficial Meta (`graph.facebook.com/v21.0`). Free 1k conv/mês BR. Sem risco ban. Embedded Signup v4 simplifica onboarding (Fase 2 ADR 0202).
- **Z-API (opcional fallback pós ADR 0202)** — SaaS BR (`api.z-api.io`) baseado em Whatsapp Web. Onboarding 5 min (scan QR). **Risco ban Meta** (mitigado por fallback Meta Cloud obrigatório + termo LGPD).
- **WhatsmeowDriver (ADR 0204)** — driver não-oficial via daemon Go WuzAPI CT 100 (substituto Baileys). Scan QR 30s, custo zero. **Risco ban Meta igual Baileys** ([whatsmeow #810](https://github.com/tulir/whatsmeow/issues/810)). LGPD ack obrigatório. Fallback Meta Cloud automático quando degrada.
- **BaileysDriver custom** — DESCONTINUADO 2026-05-27 ([ADR 0202](../../decisions/0202-whatsapp-profissionalizacao-baileys-out.md), supersede ADR 0096 emenda 4). Daemon Node CT 100 descomissionado. Tenants legacy migram pra Meta Cloud em Fase 2/3. **Substituído pelo Whatsmeow Go** ([ADR 0204](../../decisions/0204-whatsmeow-driver-substituto-baileys.md)) que tem mesmo modelo + estabilidade melhor.
- **Evolution API** — **PROIBIDO permanente** ([ADR 0096 emenda 4](../../decisions/0096-modulo-whatsapp-meta-cloud-api-direto.md)). Razões concretas: bans recorrentes em produção Wagner + schema não atende + falta de observabilidade.
- **Driver Health Check** — job 6h em 6h envia ping pra detectar ban Z-API. BaileysDriver não monitorado pós ADR 0202.
- **Fallback automático** — quando Z-API `driver_health` ≥ degraded, sistema troca pra Meta Cloud sem intervenção.

## 2. User Stories — Sub-módulo Core (Sprint 1)

### US-WA-001 · Wizard 2 passos — Z-API hoje + Meta Cloud em paralelo

**Implementado em:** _parcial_ · `Modules/Whatsapp/Http/Controllers/Admin/SettingsController.php` · `Modules/Whatsapp/Http/Requests/BusinessSettingsRequest.php` · `Modules/Whatsapp/Entities/WhatsappBusinessConfig.php` · `resources/js/Pages/Whatsapp/Settings.tsx` · verificado@dd3ed7c (2026-07-01) — tela Settings evoluiu pro Embedded Signup Meta Cloud v4 (US-WA-310, ADR 0202); wizard 2 passos Z-API original superado

> owner: wagner · sprint: 1 · priority: p2 · status: done

> **Área:** Settings
> **Rota:** `GET/PUT /whatsapp/settings`
> **Controller/ação:** `BusinessSettingsController@show` / `update`
> **Permissão Spatie:** `whatsapp.settings.manage`

**Como** Wagner (admin business)
**Quero** ativar Z-API em 5 min hoje + iniciar processo Meta Cloud em paralelo (que aprova em 1-3 dias)
**Para** ter Whatsapp funcionando hoje + rede de segurança operacional ativa quando Meta aprovar

**DoD:**
- [ ] UI mostra wizard 2 passos: **Passo 1 — Liga Z-API hoje** + **Passo 2 — Cadastra Meta Cloud (1-3 dias)**
- [ ] Passo 1 obrigatório (não pode pular pra Passo 2 e ficar sem Whatsapp ativo)
- [ ] Passo 2 obrigatório como gating (não deixa salvar `driver=zapi` sem `meta_*` campos preenchidos — princípio Tier 0 fallback)
- [ ] Form Passo 1 (Z-API):
  - `zapi_instance_id`, `zapi_instance_token`, `zapi_client_token` (todos cifrados em DB)
  - Botão "Testar conexão" → `ZapiDriver::ping()` → mostra QR Code se aguardando, ou "Conectado, número +5511..."
- [ ] Form Passo 2 (Meta Cloud):
  - `meta_phone_number_id`, `meta_access_token`, `meta_app_secret`, `meta_webhook_verify_token` (todos cifrados)
  - Onboarding guide com link `business.facebook.com` + screenshots
  - Status: "aguardando você completar Meta Business Manager"
- [ ] Tokens (todos) cifrados em DB via `encrypted` cast Laravel
- [ ] FormRequest cross-field: `driver=zapi` (default) → exige `meta_*` cadastrados como fallback
- [ ] Webhook URLs exibidas em cada passo:
  - Passo 1 Z-API: `https://oimpresso.com/api/whatsapp/webhook/zapi/{business_uuid}` (cola no painel Z-API → Webhooks)
  - Passo 2 Meta: `https://oimpresso.com/api/whatsapp/webhook/meta/{business_uuid}` + `webhook_verify_token` (cola na Meta App → Webhooks)
- [ ] Badge UI permanente quando `driver=zapi`: 🔴 "Provedor não-oficial — risco ban Meta. Fallback Meta Cloud ativo." (vermelho, sempre visível)
- [ ] Termo LGPD obrigatório (modal) quando salva `driver=zapi`: "Estou ciente que Z-API é provedor não-oficial baseado em Whatsapp Web e que existe risco de bloqueio Meta. Configurei Meta Cloud como fallback pra mitigar interrupção." → registra `lgpd_acknowledged_at`
- [ ] Toggle "Forçar Meta Cloud como driver primário" (pra businesses enterprise compliance) — flipa `driver=meta_cloud`, deixa Z-API dormente
- [ ] Pest: `BusinessSettingsTest` cobrindo (a) cada driver salva credenciais corretas, (b) tokens cifrados em DB, (c) isolamento multi-tenant, (d) **gating: salvar driver=zapi sem meta_* preenchido = 422 ValidationException**, (e) termo LGPD obrigatório, (f) flipar pra meta_cloud preserva Z-API config

### US-WA-002 · Driver Interface + ZapiDriver + MetaCloudDriver + NullDriver

**Implementado em:** `Modules/Whatsapp/Services/Drivers/DriverInterface.php` · `Modules/Whatsapp/Services/Drivers/MetaCloudDriver.php` · `Modules/Whatsapp/Services/Drivers/NullDriver.php` · `Modules/Whatsapp/Services/Drivers/DriverFactory.php` · `Modules/Whatsapp/Services/Drivers/ChannelDriverFactory.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: 1 · priority: p2 · status: done

> **Área:** Core
> **Service:** `Modules\Whatsapp\Services\Drivers\DriverInterface`
> **Implementações Sprint 1:** `ZapiDriver` (default), `MetaCloudDriver` (fallback obrigatório), `NullDriver` (dev/CI)
> **EvolutionDriver: PROIBIDO Tier 0** — não vai ser implementado.

**Como** Sistema
**Quero** abstração trocável Z-API ↔ Meta Cloud
**Para** business usar Z-API hoje (5 min) + cair pra Meta Cloud automaticamente em caso de ban

**DoD:**
- [ ] Interface `DriverInterface`:
  - `sendTemplate(WhatsappBusinessConfig $config, string $to, string $templateName, array $params, string $locale='pt_BR'): WhatsappSendResult` — Meta usa HSM; Z-API/Evolution mandam como freeform
  - `sendFreeform(WhatsappBusinessConfig $config, string $to, string $body): WhatsappSendResult`
  - `sendMedia(WhatsappBusinessConfig $config, string $to, string $mediaUrl, string $type, ?string $caption): WhatsappSendResult`
  - `fetchMessageStatus(WhatsappBusinessConfig $config, string $providerMessageId): MessageStatus`
  - `ping(WhatsappBusinessConfig $config): DriverHealthStatus` — retorna nome número, sessão ativa, last_seen
- [ ] `MetaCloudDriver` usa `Http::withToken()` Laravel HTTP client; sem dependência Composer extra
- [ ] `NullDriver` retorna sucesso fake; gera `provider_message_id` UUID; usa `Event::dispatch` pra simular delivery
- [ ] Factory `DriverFactory::make($business)` resolve via `whatsapp_business_configs.driver` (efetivo, considerando driver_health):
  ```php
  // Se driver primário está degraded/banned, usa fallback automaticamente
  $driver = $config->driver_health === 'healthy' ? $config->driver : $config->fallback_driver;
  return match($driver) {
      'zapi' => app(ZapiDriver::class),
      'meta_cloud' => app(MetaCloudDriver::class),
      'null' => app(NullDriver::class),
      // 'evolution' => PROIBIDO Tier 0 — não tem case aqui
  };
  ```
- [ ] Pest: `MetaCloudDriverTest` com `Http::fake()` cobrindo sucesso/4xx/5xx; `ZapiDriverTest`; `NullDriverTest`; `DriverFactoryTest` resolve correto por config + cobre fallback automático em driver_health=degraded

### US-WA-002b · ZapiDriver (driver não-oficial Sprint 1)

**Implementado em:** `Modules/Whatsapp/Services/Drivers/ZapiDriver.php` · verificado@dd3ed7c (2026-07-01)

> **Área:** Core
> **Service:** `Modules\Whatsapp\Services\Drivers\ZapiDriver`
> **Permissão Spatie:** `whatsapp.send`

**Como** Sistema
**Quero** enviar/receber via Z-API (`api.z-api.io`) com mesma interface DriverInterface
**Para** business com onboarding rápido (5 min scan QR) usar Whatsapp sem aprovação Meta

**DoD:**
- [ ] Implementa `DriverInterface` integralmente — Send: `POST /instances/{id}/token/{token}/send-text` (Z-API REST docs); Media: `/send-image`, `/send-document`
- [ ] Header `Client-Token: {client_token}` (segurança Z-API)
- [ ] `sendTemplate()` em ZapiDriver simplesmente expande template localmente e manda freeform (Z-API não usa HSM)
- [ ] `ping()` chama `GET /instances/{id}/token/{token}/status` retornando `{connected, smartphoneConnected, session, ...}`
- [ ] `fetchMessageStatus()` chama Z-API status endpoint
- [ ] Tratamento erros: 401/403 = sessão caiu (gera evento `WhatsappDriverSessionLost`); 5xx = retry transitório
- [ ] Pest: `ZapiDriverTest` com `Http::fake()` cobrindo (a) send-text sucesso, (b) send-text 401 dispara session lost event, (c) ping conectado/desconectado, (d) sendMedia base64 ou URL
- [ ] **Risco aceito documentado** no class-level docblock: "Driver não-oficial. Risco ban Meta. Use com fallback Meta Cloud configurado. Ver ADR 0096 §Risco aceito conscientemente."

### ❌ US-WA-002c · EvolutionDriver — REMOVIDA (Evolution PROIBIDO permanente)

**Implementado em:** _pendente_ — REMOVIDA 2026-05-07 (Evolution PROIBIDO Tier 0 permanente, ADR 0096 emenda 4); driver nunca construído por decisão

Anteriormente proposta como driver self-host CT 100. **Removida em 2026-05-07 (emenda 3 ADR 0096; reforçada em emenda 4 com razões concretas Wagner):**

1. Evolution está banindo números reais em produção do Wagner
2. Schema de banco do Evolution não atende a estrutura customizada de atendimento
3. Falta de observabilidade — Wagner sentiu na pele a opacidade quando bans aconteceram

Reabrir só se Evolution mudar substancialmente esses 3 pontos (improvável; não esperar).

### US-WA-002d · ~~BaileysDriver custom~~ [DEPRECATED 2026-05-27]

**Implementado em:** _pendente_ — DEPRECATED 2026-05-27 (ADR 0202); classe `BaileysDriver` deletada + daemon Node descomissionado; substituído por WhatsmeowDriver (ADR 0204)

> **DEPRECATED por [ADR 0202](../../decisions/0202-whatsapp-profissionalizacao-baileys-out.md)** (supersede ADR 0096 emenda 4).
> Conteúdo abaixo preservado como lição histórica. Driver descontinuado integral 2026-05-27.
> Substituído por: US-WA-310 (Embedded Signup Meta Cloud v4, Fase 2).
>
> **Área:** Core Sprint 3 (arquivado)
> **Service:** ~~`Modules\Whatsapp\Services\Drivers\BaileysDriver`~~ (classe deletada)
> **Permissão Spatie:** `whatsapp.send`
> **Componente Node:** ~~container Docker `whatsapp-baileys` no CT 100~~ (descomissionado)

**Como** Sistema (estrutura customizada de atendimento)
**Quero** enviar/receber via daemon Node próprio rodando Baileys lib direto
**Para** ter controle total do schema, logs OTel, métricas e health check (resolver dor de observabilidade do Evolution)

**Decisão arquitetural mãe:** [ADR 0096 emenda 4](../../decisions/0096-modulo-whatsapp-meta-cloud-api-direto.md). Wagner explicitamente reconhece "vai ter código extra por essa decisão" e justifica pela "dor de observabilidade".

**DoD (Sprint 3):**

#### Componente Node (daemon CT 100)
- [ ] Novo container Docker compose-managed `whatsapp-baileys` em CT 100 (skill `proxmox-docker-host` + ADR 0058)
- [ ] Lib `@whiskeysockets/baileys` versão pinned (não `latest` — ADR 0096 review_trigger registra "Mudança Meta TOS quebra biblioteca")
- [ ] Wrapper HTTP REST minimal (Fastify ou Hono) expondo endpoints:
  - `POST /instances/{instance_id}/text` (sendText)
  - `POST /instances/{instance_id}/media` (sendMedia)
  - `GET /instances/{instance_id}/status` (ping)
  - `GET /instances/{instance_id}/qr` (QR Code pra setup)
- [ ] Auth state (sessão Whatsapp Web) persistido em volume `/srv/docker/whatsapp-baileys/sessions/{instance_id}` (volume mapeado)
- [ ] Header `Authorization: Bearer {api_key}` + IP whitelist (só Hostinger PHP fala com daemon — daemon nunca exposto pra internet)
- [ ] Webhook outbound pro oimpresso PHP em `https://oimpresso.com/api/whatsapp/webhook/baileys/{business_uuid}` quando mensagem chega
- [ ] OTel traces nativos exportando pra Loki CT 100 + métricas Prometheus
- [ ] Health endpoint `/health` retornando lista de instances + estado conexão de cada
- [ ] Repositório separado: `oimpresso/whatsapp-baileys-daemon` (Node) ou submódulo `Modules/Whatsapp/daemon-node/`

#### Componente PHP (BaileysDriver)
- [ ] Implementa `DriverInterface` integralmente
- [ ] `Http::baseUrl(config('whatsapp.baileys.daemon_url'))->withToken(...)` — fala com daemon CT 100
- [ ] Mapeia respostas daemon pra `WhatsappSendResult` / `MessageStatus` / `DriverHealthStatus`
- [ ] Detecção ban: erro `Connection Closed (statusCode: 401)` Baileys = `banDetected=true` no `WhatsappSendResult`
- [ ] Pest: `BaileysDriverTest` com `Http::fake()` cobrindo (a) sendText sucesso, (b) ban detection, (c) ping ativo/QR pendente, (d) connection closed dispara `WhatsappDriverSessionLost`
- [ ] Class-level docblock: "Driver custom Whatsapp Web (Baileys) — daemon Node CT 100 próprio. Risco ban Meta aceito (ADR 0096 emenda 4); fallback Meta Cloud obrigatório."

#### Settings UI (Sprint 3)
- [ ] Wizard ganha 3ª opção "Baileys custom (avançado)" além de Z-API e Meta Cloud
- [ ] Form pede `baileys_instance_id`, `baileys_daemon_url` (default `https://whatsapp-baileys.oimpresso.local`), `baileys_api_key`
- [ ] Mantém gating fallback Meta Cloud obrigatório
- [ ] Termo LGPD igual ao Z-API mas com adendo: "estou ciente que oimpresso assume responsabilidade direta pelo daemon Node + sessão Whatsapp Web"

#### Observabilidade (a "dor" que justifica)
- [ ] OTel traces ponta-a-ponta: oimpresso PHP → daemon Node → Baileys → Whatsapp Web
- [ ] Métricas Prometheus: `whatsapp.baileys.session_state{business_id}`, `whatsapp.baileys.message_lag_ms` (quanto a sessão demora pra processar)
- [ ] Dashboard Grafana dedicado `whatsapp-baileys-daemon`
- [ ] Alarmes específicos: sessão caída > 5min, lag > 2s, container restart > 1×/h

#### Runbooks (Sprint 3)
- [ ] `memory/requisitos/Whatsapp/runbooks/baileys-daemon-deploy-ct100.md` — deploy inicial
- [ ] `memory/requisitos/Whatsapp/runbooks/baileys-troubleshoot-ban.md` — passo-a-passo quando ban acontecer (recuperar número, pivotar pra Meta Cloud temporário, etc)
- [ ] `memory/requisitos/Whatsapp/runbooks/baileys-upgrade-lib.md` — atualizar versão Baileys com cuidado (Meta TOS muda, lib quebra)

### US-WA-003 · Enviar mensagem template (Job assíncrono)

**Implementado em:** `Modules/Whatsapp/Jobs/SendWhatsappMessageJob.php` · `Modules/Whatsapp/Tests/Feature/SendWhatsappMessageJobTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: 1 · priority: p2 · status: done

> **Área:** Core
> **Job:** `SendWhatsappMessageJob`
> **Permissão Spatie:** `whatsapp.send`

**Como** Sistema (listener Repair / RecurringBilling) ou usuário (botão UI)
**Quero** enviar mensagem template HSM com retry exponencial
**Para** garantir entrega mesmo com falha temporária Meta API

**DoD:**
- [ ] Job constructor recebe `(int $businessId, string $to, string $templateName, array $params)` — **NUNCA `session()`** (multi-tenant Tier 0)
- [ ] Resolve `WhatsappBusinessConfig` via `WhatsappBusinessConfig::where('business_id', $this->businessId)->firstOrFail()`
- [ ] Cria `WhatsappMessage` em `status=queued` antes de chamar Driver
- [ ] Chama `Driver::sendTemplate()`; atualiza `status=sent` + `meta_message_id` em sucesso, `status=failed` em hard error (4xx)
- [ ] Retry exponencial: tries=5, backoff `[60, 300, 900, 3600, 86400]` (1m → 1d)
- [ ] Eventos: `WhatsappMessageQueued`, `WhatsappMessageSent`, `WhatsappMessageFailed`
- [ ] Job tag: `"business:{$this->businessId}"` (Horizon tagging pra debug)
- [ ] Pest: `SendWhatsappMessageJobTest` com `Bus::fake()` + multi-tenant isolation

### US-WA-004 · Listener Repair: status `ready` dispara WhatsApp

**Implementado em:** `Modules/Whatsapp/Listeners/NotifyRepairCustomer.php` · `Modules/Repair/Tests/Feature/ClienteAcompanhaStatusContratoTest.php` · verificado@dd3ed7c (2026-07-01); envio pelo notificador desde 2026-10-26 (US-WA-325) — o `NotifyRepairCustomerTest` original saiu

> owner: wagner · sprint: 1 · priority: p2 · status: done

> **Área:** Core (cross-module)
> **Listener:** `Modules\Whatsapp\Listeners\NotifyRepairCustomer`
> **Event:** `Modules\Repair\Events\RepairStatusChanged`

**Como** Sistema
**Quero** quando OS Repair muda pra `ready` ou `waiting_parts`, disparar template Whatsapp
**Para** cumprir ADR Repair tech/0001 sem custo de SMS

**DoD:**
- [ ] Listener registra em `WhatsappEventServiceProvider`; só dispara se `WhatsappBusinessConfig` existe pra business
- [ ] Template name: `repair_status_ready` ou `repair_status_waiting_parts` (configurável via `whatsapp_business_configs.template_repair_ready_name`)
- [ ] Params: `[customer_name, repair_id, ready_at_formatted]`
- [ ] Falha silenciosa se cliente não tem mobile cadastrado (log info; sem exception)
- [ ] Pest: `NotifyRepairCustomerTest` cobrindo (a) com config + cliente válido = job dispatched, (b) sem config = no-op, (c) sem mobile = log + no-op

## 3. User Stories — Sub-módulo Inbox + Webhook (Sprint 2)

### US-WA-010 · Receber webhook Meta + assinatura HMAC

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Api/MetaWebhookController.php` · `Modules/Whatsapp/Http/Middleware/VerifyMetaSignature.php` · `Modules/Whatsapp/Tests/Feature/WebhookSignatureTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: 2 · priority: p2 · status: done

> **Área:** Webhook
> **Rota:** `POST /api/whatsapp/webhook/meta/{business_uuid}` (público, autenticado por HMAC)
> **Controller/ação:** `MetaWebhookController@handle`

**Como** Meta Cloud API
**Quero** entregar evento `messages` ou `statuses` ao webhook do business
**Para** o oimpresso processar mensagens recebidas e atualizações de status

**DoD:**
- [ ] Middleware `VerifyMetaSignature`: lê header `X-Hub-Signature-256`, calcula HMAC SHA-256 do raw body com `business->whatsapp_business_config->app_secret`, rejeita 401 se mismatch
- [ ] GET handler pra Meta verification challenge: retorna `hub.challenge` se `hub.verify_token` bate com `webhook_verify_token` cadastrado
- [ ] POST handler enfileira `ProcessIncomingWebhookJob` — não processa síncrono (resposta < 200ms pra Meta não retentar)
- [ ] Resposta sempre 200 (Meta retenta agressivo se ≠200) — só rejeita 401 em assinatura inválida
- [ ] Log estruturado (Loki/CT100) com `business_id`, `event_type`, `meta_message_id` — telefone redacted
- [ ] Pest: `MetaWebhookSignatureTest` cobrindo (a) HMAC válido = 200, (b) HMAC inválido = 401, (c) verify challenge = retorna challenge string

### US-WA-010b · Receber webhook Z-API

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Api/ZapiWebhookController.php` · `Modules/Whatsapp/Http/Middleware/VerifyZapiSignature.php` · verificado@dd3ed7c (2026-07-01)

> **Área:** Webhook
> **Rota:** `POST /api/whatsapp/webhook/zapi/{business_uuid}` (público, autenticado por client_token compartilhado)
> **Controller/ação:** `ZapiWebhookController@handle`

**Como** Z-API
**Quero** entregar eventos (`on-message`, `on-message-status`, `on-presence-status`, `on-disconnected`) ao webhook do business
**Para** o oimpresso processar mensagens + detectar sessão caída

**DoD:**
- [ ] Middleware `VerifyZapiSignature`: lê header `Client-Token`, compara com `business->whatsapp_business_config->zapi_client_token` (timing-safe), rejeita 401 se mismatch
- [ ] POST handler enfileira `ProcessIncomingWebhookJob` com `provider='zapi'` no payload
- [ ] Trata evento `on-disconnected`: marca `driver_health=disconnected` + dispara fallback se configurado
- [ ] Resposta 200 mesmo em duplicata (idempotência via `provider_message_id`)
- [ ] Log estruturado com PII redacted
- [ ] Pest: `ZapiWebhookTest` cobrindo (a) Client-Token válido = 200, (b) inválido = 401, (c) on-message dispara job, (d) on-disconnected marca degraded

### US-WA-011 · Processar mensagem recebida (Job)

**Implementado em:** `Modules/Whatsapp/Jobs/ProcessIncomingWebhookJob.php` · `Modules/Whatsapp/Tests/Feature/ProcessIncomingWebhookJobTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: 2 · priority: p2 · status: done

> **Área:** Webhook
> **Job:** `ProcessIncomingWebhookJob` (CT 100 Horizon)

**Como** Sistema
**Quero** processar payload Meta `messages` criando `WhatsappMessage` direction=inbound + atualizando/criando `WhatsappConversation`
**Para** UI Inbox renderizar conversa em real-time

**DoD:**
- [ ] Idempotência: `meta_message_id` UNIQUE em `whatsapp_messages`; processar mesma mensagem 2× = no-op
- [ ] Match `Contact` existente por mobile (com/sem DDI normalizado); cria provisional se não achou (`is_provisional=true`)
- [ ] Cria/atualiza `WhatsappConversation` (1 por contact+business; updates `last_message_at`, `unread_count++`)
- [ ] Dispara evento `WhatsappMessageReceived` (listener `DispatchToJanaBot` ouve em sprint 3)
- [ ] Centrifugo publish channel `whatsapp:business:{id}` payload `{conversation_id, message_id, preview}` pra UI atualizar live
- [ ] Pest: `ProcessIncomingWebhookJobTest` cobrindo (a) primeira mensagem cria conversation, (b) segunda atualiza last_message_at, (c) duplicata = no-op

### US-WA-012 · Inbox UI (Cockpit pattern)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Http/Controllers/Admin/CaixaUnificadaController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.tsx` · verificado@dd3ed7c (2026-07-01) — Page Cockpit V1 legacy REMOVIDA na US-WA-091; inbox vivo é a Caixa Unificada V4 (US-WA-095)

> owner: wagner · sprint: 2 · priority: p2 · status: done

> **Área:** Inbox
> **Rota:** `GET /whatsapp/conversations`
> **Page:** `resources/js/Pages/Whatsapp/Conversations/Index.tsx`

**Como** Larissa (atendente)
**Quero** ver lista de conversas à esquerda + chat painel à direita (Cockpit pattern ADR 0039)
**Para** atender múltiplos clientes sem trocar de tela

**DoD:**
- [ ] AppShellV2 layout (não Blade legacy — ADR 0094 visual canon)
- [ ] Lista esquerda: avatar contact + último preview + timestamp + badge `unread_count`
- [ ] Tabs filtro: "Não lidas" / "Atribuídas a mim" / "Bot" / "Resolvidas" / "Todas"
- [ ] Chat painel direito: mensagens scroll virtualizado (TanStack Virtual), bolha verde direita pra outbound, cinza esquerda pra inbound — padrão MemCofre ADR ui/0001
- [ ] Input bottom: textarea + botão "Enviar" (só ativa dentro janela 24h ou se selecionou template)
- [ ] Real-time via Centrifugo channel `whatsapp:business:{id}` — nova mensagem aparece sem reload (preserva preference cache-estado preservado)
- [ ] Botão "Atribuir a mim" / "Marcar resolvida" / "Encaminhar pra outro atendente"
- [ ] Pest dusk + browser MCP smoke test obrigatório

### US-WA-013 · Templates UI (sync Meta Business Manager)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/TemplatesController.php` · `resources/js/Pages/Whatsapp/Templates/Index.tsx` · `Modules/Whatsapp/Tests/Feature/FetchTemplatesTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: 2 · priority: p2 · status: done

> **Área:** Templates
> **Rota:** `GET /whatsapp/templates`
> **Page:** `resources/js/Pages/Whatsapp/Templates/Index.tsx`

**Como** Wagner (admin)
**Quero** ver templates HSM cadastrados na Meta Business Manager + status (pending/approved/rejected) + body preview
**Para** saber quais posso usar e quais estão em aprovação

**DoD:**
- [ ] Botão "Sincronizar com Meta" — chama `MetaCloudDriver::fetchTemplates()` → upsert `whatsapp_templates`
- [ ] Lista: nome, language (pt_BR), category (UTILITY/MARKETING/AUTHENTICATION), status com badge colorido, body preview com `{{1}}`/`{{2}}` placeholders
- [ ] Filtro por status + category
- [ ] Disabled state com tooltip "Cadastre template na Meta Business Manager primeiro" se vazio (link MBM)
- [ ] Pest + browser MCP smoke

### US-WA-014 · Driver Health Check + fallback automático

**Implementado em:** `Modules/Whatsapp/Jobs/WhatsappDriverHealthCheckJob.php` · `Modules/Whatsapp/Console/Commands/DriverHealthCheckAllCommand.php` · `Modules/Whatsapp/Tests/Feature/WhatsappDriverHealthCheckJobTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: 2 · priority: p2 · status: done

> **Área:** Core
> **Job:** `WhatsappDriverHealthCheckJob`
> **Scheduler:** a cada 6h por business com driver não-oficial ativo

**Como** Sistema
**Quero** detectar sessão caída/ban antes do business descobrir do cliente
**Para** trocar pra fallback driver automaticamente e manter operação

**DoD:**
- [ ] Job chama `Driver::ping()` por cada `WhatsappBusinessConfig` com driver != `meta_cloud` e != `null`
- [ ] Estado em `whatsapp_business_configs.driver_health`: `healthy|degraded|disconnected|banned`
- [ ] Estado em `whatsapp_business_configs.last_health_check_at`
- [ ] Falha consecutiva: 1 = warning interno, 5 = `degraded`, 10 = `disconnected`, ban-detected (auth permanent error) = `banned`
- [ ] Quando `degraded` ou pior + `fallback_driver` configurado: troca driver ativo (preserva histórico mensagens), notifica admin business via Centrifugo + email (`mail` queue)
- [ ] OTel metric `whatsapp.driver.health` (gauge per business+driver) e `whatsapp.driver.bans` (counter)
- [ ] Alarme cross-tenant: se ≥3 businesses ficaram `banned` em 24h, notificar Wagner por email/Slack (sinal mudança Meta detection)
- [ ] Pest: `WhatsappDriverHealthCheckJobTest` cobrindo (a) ping ok mantém healthy, (b) 5 falhas = degraded, (c) fallback troca driver, (d) cross-tenant alarme dispara

## 4. User Stories — Sub-módulo Bot Jana + HITL + Métricas (Sprint 3)

### US-WA-020 · Listener DispatchToJanaBot

**Implementado em:** _parcial_ · `Modules/Whatsapp/Listeners/DispatchToJanaBot.php` · `Modules/Whatsapp/Tests/Feature/DispatchToJanaBotTest.php` · `Modules/Whatsapp/Tests/Feature/DispatchToJanaBotPiiRedactionTest.php` · verificado@dd3ed7c (2026-07-01) — listener + PiiRedactor prontos; chamada real `decide()` do PolicyEngine ADS ainda stub (aguarda S5, skill ads-route dormente)

> owner: wagner · sprint: 3 · priority: p2 · status: done

> **Área:** Bot
> **Listener:** `Modules\Whatsapp\Listeners\DispatchToJanaBot`
> **Event:** `WhatsappMessageReceived`

**Como** Sistema
**Quero** quando mensagem inbound chega + business tem `bot_enabled=true`, encaminhar pro PolicyEngine ADS
**Para** Jana responder automaticamente o que pode + escalar humano onde precisa

**DoD:**
- [ ] Chama `decide('whatsapp', 'reply', {message, conversation, business_id})` (skill `ads-route` Tier A dormente — ativará na S5)
- [ ] PolicyEngine retorna 1 dos 4 outcomes:
  - `ALLOW_BRAIN_A` → Jana responde direto (Brain A gpt-4o-mini); resposta cria `WhatsappMessage` outbound + envia
  - `REQUIRE_BRAIN_B` → escala Brain B (Sonnet); idem
  - `REQUIRE_HUMAN_REVIEW` → marca conversa `status=awaiting_human`; notifica atendentes via Centrifugo
  - `BLOCK_ALWAYS` → log + no-op
- [ ] PII redacted antes de enviar pra Brain (`PiiRedactor`)
- [ ] Pest: `DispatchToJanaBotTest` cobrindo 4 outcomes

### US-WA-021 · Métricas conversation (custo, deflection, tempo resposta)

**Implementado em:** `Modules/Whatsapp/Services/Metrics/MetricsAggregator.php` · `Modules/Whatsapp/Console/Commands/MetricsAggregateCommand.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_220000_create_whatsapp_conversation_metricas_table.php` · `Modules/Whatsapp/Http/Controllers/Admin/MetricsController.php` · verificado@dd3ed7c (2026-07-01) — entregue via US-WA-041 (campo status do cabeçalho desatualizado)

> owner: wagner · sprint: 3 · priority: p2 · status: done

> **Área:** Métricas
> **Tabela:** `whatsapp_conversation_metricas`
> **Service:** `WhatsappMetricasService::aggregate()`
> **Job:** scheduler diário 04:00

**Como** Wagner / Larissa
**Quero** métricas por business: custo/mês, deflection bot %, tempo médio resposta, NPS pós-conversa
**Para** justificar ROI Whatsapp e otimizar custos Meta

**DoD:**
- [ ] Schema `whatsapp_conversation_metricas`: `business_id, dia, total_conversas, conversas_iniciadas_negocio, conversas_iniciadas_cliente, custo_centavos, tempo_resposta_p50_segundos, tempo_resposta_p95_segundos, deflection_pct`
- [ ] Job agrega dia D-1 às 04:00 BRT
- [ ] Dashboard tab em UI Inbox ou módulo próprio (definir Sprint 3 detalhamento)
- [ ] OpenTelemetry `whatsapp.*` metrics paralelo (padrão ADR 0051)
- [ ] Pest: `MetricasAggregationTest` cobrindo (a) 0 conversas dia = row 0, (b) 10 conversas com 4 deflected = 40% deflection

### US-WA-022 · ~~UX simplificada onboarding Baileys~~ [DEPRECATED 2026-05-27]

**Implementado em:** _pendente_ — DEPRECATED 2026-05-27 (ADR 0202); wizard Baileys removido, Settings.tsx reescrito pro Embedded Signup Meta Cloud v4 (US-WA-310)

> **DEPRECATED por [ADR 0202](../../decisions/0202-whatsapp-profissionalizacao-baileys-out.md).** Wizard Baileys removido — onboarding agora via Meta Cloud Embedded Signup v4 (US-WA-310, Fase 2).
> Conteúdo abaixo preservado como lição histórica.
>
> owner: wagner · sprint: 3 · priority: p2 (descontinuado)

> **Área:** Settings UX
> **Charter:** [`resources/js/Pages/Whatsapp/Settings.charter.md`](../../../resources/js/Pages/Whatsapp/Settings.charter.md)
> **Decisão mãe:** ADR 0096 emenda 4 + ADR 0058 (Centrifugo)
> **Status:** ✅ entregue em PR #298 (mergeado 2026-05-09 14:18Z) · `review` aguardando smoke fim-a-fim em prod

**Como** admin business
**Quero** conectar Whatsapp via Baileys cadastrando apenas o telefone
**Para** não precisar entender infra (instance_id, daemon URL, API key)

Estado-da-arte SaaS (Z-API, Twilio, Wati pattern): tenant só vê dados de negócio; infra fica server-side.

**DoD:**
- [x] Page Charter `Settings.charter.md` documenta invariantes UX (criado nesta US)
- [x] Migration: `whatsapp_business_configs` remove `baileys_daemon_url` + `baileys_api_key` (vão pra `config/whatsapp.php` global), adiciona `baileys_phone_e164` + `baileys_verified_name` + `baileys_profile_pic_url`
- [x] Índice UNIQUE(business_id, baileys_phone_e164) — anti-duplicate
- [x] `BaileysDriver` lê daemon_url + api_key de config app, instance_id do model
- [x] Novo Job `BaileysConnectJob` provisiona daemon + cria instance com retry exponencial
- [x] `SettingsController@update` quando driver=baileys + phone preenchido + lgpd ok → dispara connect
- [x] `BaileysWebhookController` publica eventos qr_updated/connected/banned/session_lost/disconnected em Centrifugo channel `whatsapp:business:{id}`
- [x] `Settings.tsx` reescrito: 1 input telefone E.164 + estado reativo (connecting → qr_required → connected → banned) com QR display + countdown
- [x] Pest tests: `BaileysDriverTest` adaptado para schema nova + `WhatsappSettingsCharterTest` com 7 invariantes
- [x] Rate limit 3 connect/business/dia (anti-abuse) via Cache facade
- [ ] Smoke fim-a-fim em prod (Wagner) — após deploy daemon CT 100 + setar `WHATSAPP_BAILEYS_API_KEY` em `.env` Hostinger

**Refs:** US-WA-002 (predecessor merged), ADR 0096 emenda 4, ADR 0058 Centrifugo, ADR 0093 multi-tenant Tier 0, ADR 0107 visual-comparison (skipped via mwart-override per ADR 0112 padrão)

## 5. Regras Gherkin (DoD detalhado)

### R-WA-001 · Mensagem outbound nunca cross-tenant

```gherkin
Dado business=4 (ROTA LIVRE) com WhatsappBusinessConfig {phone_number_id=A}
E   business=7 com WhatsappBusinessConfig {phone_number_id=B}
Quando SendWhatsappMessageJob(businessId=4, to="+55119...", template, params) executa
Então usa phone_number_id=A
E   chama Meta API com access_token de business=4
E   NUNCA business=7 vê essa mensagem em sua Inbox
```

### R-WA-002 · Webhook rejeita HMAC inválido (Meta) ou Client-Token inválido (Z-API)

```gherkin
Dado business=4 com driver=meta_cloud, app_secret="abc123"
Quando POST /api/whatsapp/webhook/meta/{business_uuid_4} com header "X-Hub-Signature-256: sha256=WRONG"
Então resposta é 401 Unauthorized
E   nenhum WhatsappMessage é criado
E   log estruturado registra "webhook_signature_invalid" com business_id=4 e provider=meta

Dado business=7 com driver=zapi, zapi_client_token="xyz789"
Quando POST /api/whatsapp/webhook/zapi/{business_uuid_7} com header "Client-Token: WRONG"
Então resposta é 401 Unauthorized
E   nenhum WhatsappMessage é criado
E   log estruturado registra "webhook_signature_invalid" com business_id=7 e provider=zapi
```

### R-WA-002b · Driver health check + fallback automático

```gherkin
Dado business=4 com driver=zapi, fallback_driver=meta_cloud, MetaCloudConfig já cadastrado
E   Z-API API retorna 401 Unauthorized 5 vezes consecutivas
Quando WhatsappDriverHealthCheckJob roda
Então whatsapp_business_configs.driver_health = "degraded"
E   driver ativo é trocado de "zapi" pra "meta_cloud"
E   Centrifugo publish "whatsapp:business:4" com payload {event: "driver_fallback", from: "zapi", to: "meta_cloud"}
E   email enviado pra admin business com assunto "[oimpresso] Whatsapp do seu negócio caiu — fallback ativado"
E   histórico mensagens (whatsapp_messages) preservado intacto
E   próximo SendWhatsappMessageJob usa MetaCloudDriver
```

### R-WA-003 · Idempotência incoming webhook

```gherkin
Dado WhatsappMessage com meta_message_id="wamid.XYZ" já existe (status=received)
Quando POST /api/whatsapp/webhook/{business_uuid} com mesmo wamid.XYZ
Então ProcessIncomingWebhookJob é enfileirado
E   ao executar detecta UNIQUE meta_message_id e faz no-op
E   nenhum evento WhatsappMessageReceived é re-disparado
```

### R-WA-004 · Janela 24h e fallback HSM

```gherkin
Dado conversa com last_inbound_at = agora - 25h
Quando atendente tenta enviar freeform "obrigado pelo retorno"
Então UI bloqueia botão "Enviar" com tooltip "Janela 24h expirada — selecione um template"
E   UI mostra dropdown templates HSM aprovados pra escolher
```

### R-WA-005 · Multi-tenant Tier 0 — global scope

```gherkin
Dado WhatsappMessage e WhatsappConversation usam BusinessIdScope global
Quando Larissa (business=4) faz GET /whatsapp/conversations
Então query gera "SELECT ... WHERE business_id = 4"
E   conversas de outros businesses NUNCA aparecem
E   tentar GET /whatsapp/conversations/{id_de_outro_business} retorna 404
```

### R-WA-006 · PII redacted em logs

```gherkin
Dado log estruturado de qualquer evento Whatsapp
Quando registra payload contendo telefone "+5511987654321"
Então log persiste como "+551198765[REDACTED]" via PiiRedactor
E   commit/PR review nunca mostra telefones reais (skill commit-discipline Tier A)
```

## 6. Métricas de sucesso

- **Custo Whatsapp/business**: < R$ [redacted Tier 0]/mês pra businesses < 200 conversas/mês (ROTA LIVRE alvo)
- **Tempo entrega**: p95 < 3s do `SendWhatsappMessageJob` queued até `WhatsappMessageSent` event
- **Deflection bot**: ≥ 40% das conversas inbound resolvidas sem humano (Sprint 3 baseline)
- **Tempo resposta humano**: p50 < 5min em horário comercial
- **Webhook uptime**: ≥ 99.9% (alarme se zero eventos em 24h pra business ativo)
- **Multi-tenant violations**: 0 (teste `MultiTenantIsolationTest` no CI bloqueia merge)

### US-WA-040 · Múltiplos números por business — driver + escopo de atendimento per-phone (Sprint 4)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Entities/WhatsappBusinessPhone.php` · `Modules/Whatsapp/Entities/WhatsappPhoneUserAccess.php` · `Modules/Whatsapp/Database/Migrations/2026_05_09_120000_create_whatsapp_business_phones_table.php` · `Modules/Whatsapp/Database/Migrations/2026_05_09_120100_create_whatsapp_phone_user_access_table.php` · `Modules/Whatsapp/Tests/Feature/PhonesMigrationDataTest.php` · verificado@dd3ed7c (2026-07-01) — schema/models/roteamento de eventos entregues; UI multi-número convergiu pro modelo Canais=Fila (ADR 0135), ver US-WA-068/069

> owner: wagner · sprint: 4 · priority: p2

> **Área:** Settings + Core + Inbox
> **Decisão arquitetural mãe:** [ADR 0117](../../decisions/0117-multiplos-numeros-whatsapp-por-business.md)
> **Charter mãe:** [`Settings.charter.md`](../../../resources/js/Pages/Whatsapp/Settings.charter.md) — vai pra `charter_version: 2` (Non-Goal "1 número/business" removido)
> **Cliente sinal qualificado:** WR2 Sistemas (`business_id=1`) — Comercial + Financeiro com escopos separados
> **Status:** proposto 2026-05-09; aguardando aprovação Wagner

**Como** admin business (Wagner em WR2)
**Quero** cadastrar N números Whatsapp no mesmo business, cada um com driver + LGPD + atendentes + roteamento de eventos automáticos próprios
**Para** separar atendimento Comercial (vendas/leads) do Financeiro (cobrança/recibo) sem cross-talk de Inbox

**DoD (PR 1 — schema + models):**

- [ ] Migration cria `whatsapp_business_phones` (1 row por número) com colunas: `business_id`, `phone_uuid`, `label` (texto livre VARCHAR(80)), `driver`, `fallback_driver`, `display_phone`, `meta_*`, `zapi_*`, `baileys_*` (todas credenciais migradas de `whatsapp_business_configs`), `lgpd_acknowledged_at` + `_by_user_id`, `handles_repair_status`, `handles_billing`, `handles_jana_bot`, `handles_outbound_default`, `template_*`, `driver_health` + helpers
- [ ] `UNIQUE (business_id, baileys_phone_e164)` mantido (anti-duplicate por número Baileys)
- [ ] Migration cria `whatsapp_phone_user_access` — ACL atendente↔número (Q1 + Q5)
- [ ] Migration adiciona `whatsapp_business_phone_id` em `whatsapp_conversations` + `whatsapp_messages` (FK + index)
- [ ] Migration de dados: cada row em `whatsapp_business_configs` vira 1 row em `whatsapp_business_phones` com `label='Comercial'` + `handles_outbound_default=true`. Conversations/messages existentes apontam pro novo phone_id (Q6)
- [ ] Tabela `whatsapp_business_configs` marcada `@deprecated` em docblock; **drop só em PR 5** depois de canary 30d
- [ ] Models: `WhatsappBusinessPhone` (com `HasBusinessScope` trait — Tier 0), `WhatsappPhoneUserAccess`
- [ ] Pest: `MultiTenantIsolationTest` adaptado — phone de biz=4 não aparece em query de biz=7
- [ ] Pest: `MigrationDataTest` — fixture com 3 businesses (cada com 1 config legacy + N conversations) → após `php artisan migrate`, todas conversations apontam pro novo phone com `label='Comercial'`

**DoD (PR 2 — driver factory + send job + listeners):**

- [ ] `DriverFactory::make(WhatsappBusinessPhone $phone)` (era `make(WhatsappBusinessConfig $config)`) — resolve driver via `$phone->driver` + health check
- [ ] `SendWhatsappMessageJob` constructor ganha `int $whatsappBusinessPhoneId` obrigatório (depois de `$businessId`); resolve `WhatsappBusinessPhone::where('business_id', $businessId)->where('id', $phoneId)->firstOrFail()` — defensive multi-tenant
- [ ] `NotifyRepairCustomer` (US-WA-004) resolve phone via `where('handles_repair_status', true)` com fallback `handles_outbound_default`. Falha silenciosa + log info se 0 phones; warning estruturado se >1
- [ ] Listener Billing idem (`handles_billing`)
- [ ] `DispatchToJanaBot` (US-WA-020) idem (`handles_jana_bot`)
- [ ] Pest: `EventRoutingTest` cobrindo (a) `handles_repair_status=true` em phone único = job dispara nele, (b) flag false em todos = log + no-op, (c) flag true em 2 = primeiro id ASC + warning, (d) só `handles_outbound_default` = fallback
- [ ] Pest: `SendWhatsappMessageJobTest` adaptado — assertion que `$job->phoneId` corresponde ao `business_id` correto (Tier 0)

**DoD (PR 3 — Settings UI v2 + Charter v2):**

- [ ] `Charter v2` — Non-Goal "Múltiplas instances Baileys por business — 1 número = 1 sessão" REMOVIDO. Mission atualizada: "conectar N números, 1 driver per número, escopo de atendimento próprio"
- [ ] `resources/js/Pages/Whatsapp/Settings/Index.tsx` (NOVO) — lista de números cadastrados com coluna Label + Driver + Status + Atendentes count + Eventos (badges Repair/Billing/Jana). Botão `+ Adicionar número`
- [ ] `resources/js/Pages/Whatsapp/Settings/Edit.tsx` (NOVO) — form per-phone: input label texto livre + radio driver (Z-API/Meta Cloud/Baileys) + credenciais (mesmo wizard atual) + checkboxes `handles_*` + multi-select atendentes (Spatie users com `whatsapp.send` permission filtrados por business)
- [ ] Estado reativo Centrifugo per-phone: channel `whatsapp:business:{biz}:phone:{phone_uuid}` (granular)
- [ ] Sub-componente `<EventRoutingSection>` com warning UI inline: "⚠️ Repair também está marcado em Financeiro — só este número vai disparar (id menor)"
- [ ] Permissão Spatie nova: `whatsapp.phones.manage` (cadastra/edita/desativa números) — separada de `whatsapp.send` (atendente que só envia mensagens)
- [ ] `WhatsappSettingsCharterTest` invariantes adicionadas: `it_lists_only_phones_of_current_business()`, `it_persists_handles_flags()`, `it_warns_on_overlap_repair_routing()`, `it_acl_filters_attendant_dropdown()`
- [ ] `mwart-comparative` visual artifact gerado em `memory/requisitos/Whatsapp/Settings-Index-visual-comparison.md` + `Settings-Edit-visual-comparison.md` (skill Tier A)

**DoD (PR 4 — Inbox UI ACL + filtro):**

- [ ] `ConversationsController@index` aplica filtro automático: `whereIn('whatsapp_business_phone_id', $userAccessPhoneIds)` exceto se user tem Gate `whatsapp.view-all-phones` (default só `Admin#{biz}`)
- [ ] `Conversations/Index.tsx` ganha tab/dropdown "Número: [Comercial ▾]" (filtro UI explícito) — só mostra opções dos números que o user tem acesso
- [ ] Cada `<ConversationCard>` mostra badge pequeno do label do número (canto superior direito) — ajuda contexto se atendente tem acesso a múltiplos
- [ ] Real-time Centrifugo: subscribe filtrado por `phone_uuid` (não recebe push de número que não tem acesso)
- [ ] Empty state quando user sem `whatsapp_phone_user_access`: "Você não tem acesso a nenhum número Whatsapp neste business. Peça pro admin." + link `/whatsapp/settings`
- [ ] Pest `InboxAclTest`: (a) atendente com acesso só Comercial não vê msg do Financeiro, (b) admin vê todos, (c) atendente sem acesso vê empty state, (d) tentar GET conversation_id de outro phone retorna 404 (defensive)
- [ ] Browser MCP smoke test obrigatório (`mwart-process` F4)

**Pré-requisitos / blockers:**

- ADR 0117 aprovada por Wagner (status `aceito`, `accepted_at` preenchido)
- Charter `Settings.charter.md` v2 aprovado (Non-Goal removido — Wagner aprova explicitamente Non-Goals + Anti-hooks per skill `charter-write`)

**Out of scope (vai em US separadas se acontecer):**

- US-WA-057 — "Mover conversa pra outro número" (admin reclassifica conversa antiga)
- US-WA-058 — Importar números em massa via CSV (50+ businesses migrando manualmente é ruim)
- US-WA-059 — Compartilhar número entre businesses (NÃO permitir; abrir nova ADR se algum cliente pedir)
- US-WA-060 — Spatie permissions parametrizadas per-phone (alternativa Q5-i, ainda rejeitada — reabrir só se Spatie ganhar suporte nativo a scope dinâmico)

> _IDs renumerados de 041-044 → 053-056 em 2026-05-10. Renumerados de 053-056 → 057-060 em 2026-05-11 (US-WA-053 reusada pra fix UX concreto CYCLE-05)._

## 8. Backlog futuro (não-Sprint 1-4)

- US-WA-030 — Botões interativos (`button` template) — HSM com CTAs
- US-WA-031 — List messages (cardápio gráfica: orçar, acompanhar OS, segunda via)
- US-WA-032 — Mídia outbound (imagem, PDF de boleto/NFe anexado)
- US-WA-033 — Mídia inbound (cliente manda foto do produto pra orçar)
- US-WA-034 — Suporte multi-driver (Twilio, Take Blip) se enterprise pedir
- US-WA-035 — White-label templates (módulo Officeimpresso revenue)
- US-WA-036 — Portal cliente self-service "minhas conversas Whatsapp"
- US-WA-037 — Integração Crm (lead vindo de Whatsapp vira lead no Crm)
- US-WA-038 — Pix Copia-e-Cola via Whatsapp (RecurringBilling US-RB-044 v2)

## 9. Backlog vindo do /comparativo (2026-05-10)

> Seção apendada em 2026-05-10 16:30 BRT pelo skill `comparativo-do-modulo` v2.0 ([ADR 0089](../../decisions/0089-capterra-driven-module-evolution.md)).
> Inventário: [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) — score 78% top mercado.
> Aprovação Wagner: "aprovo todos" (2026-05-10).
> 12 US criadas via tool MCP `tasks-create` (4 P1 ROI direto + 4 P2 diferenciais + 2 P3 futuro + 2 P0 governança).

### US-WA-041 · Métricas conversation (custo/deflection/tempo) — acelerar US-WA-021

**Implementado em:** `Modules/Whatsapp/Services/Metrics/MetricsAggregator.php` · `Modules/Whatsapp/Services/Metrics/MetricsSnapshotBuilder.php` · `Modules/Whatsapp/Http/Controllers/Admin/MetricsController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Metricas/Index.tsx` · `Modules/Whatsapp/Tests/Feature/MetricsAggregateCommandTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · priority: p1 · status: done · type: story

Acelerar US-WA-021 (atualmente [todo]). Gap detectado pelo /comparativo em 2026-05-10 — schema `whatsapp_conversation_metricas` declarado em SPEC §6 mas migration não criada; service `WhatsappMetricasService` não existe. ROI visibility pra Wagner justificar custo Whatsapp por business.

**Evidência:** SPEC §6 + ausência de migration em `Modules/Whatsapp/Database/Migrations/` + ausência de service em `Modules/Whatsapp/Services/`.

**DoD herdado de US-WA-021:**
- Migration `whatsapp_conversation_metricas` (business_id, dia, total_conversas, custo_centavos, p50/p95 segundos, deflection_pct)
- `WhatsappMetricasService::aggregate()` job 04:00 BRT
- Dashboard tab UI ou módulo próprio
- OTel `whatsapp.*` metrics paralelo (ADR 0051)
- Pest `MetricasAggregationTest`

### US-WA-042 · Mídia outbound — anexar imagem/PDF na conversa (UI upload)

**Implementado em:** `Modules/Whatsapp/Jobs/SendMediaJob.php` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationThreadV4.tsx` · `Modules/Whatsapp/Tests/Feature/MediaMessageTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · priority: p1 · status: done · type: story

Gap detectado pelo /comparativo em 2026-05-10 — `DriverInterface::sendMedia()` existe (`Modules/Whatsapp/Services/Drivers/DriverInterface.php`) mas UI sem upload em `Conversations/Show.tsx`. Bloqueador pra US-RB-044 v2 (boleto auto-anexo).

**DoD:**
- Botão clip 📎 no input freeform → file picker (image/pdf/audio, max 16MB Meta)
- Upload pra storage Hostinger (S3 backend) → URL pública
- Driver `sendMedia(config, to, mediaUrl, type, caption)` chamado
- Preview no chat (thumbnail img / ícone PDF)
- Pest `SendMediaJobTest` + smoke browser MCP

**Evidência baseline:** capacidade C-103 P1 do CAPTERRA-INVENTARIO.md (PARCIAL).

### US-WA-043 · Mídia inbound — processar foto/PDF/audio recebido do cliente

**Implementado em:** `Modules/Whatsapp/Jobs/DownloadMediaJob.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_150000_add_media_to_messages.php` · `Modules/Whatsapp/Tests/Feature/MediaInboundProcessedTest.php` · `Modules/Whatsapp/Tests/Feature/WebhookMediaExtractTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · priority: p1 · status: done · type: story

Gap detectado pelo /comparativo em 2026-05-10 — webhook recebe payload `image/document/audio/sticker` mas `ProcessIncomingWebhookJob.php` descarta hoje (só processa `text`). Backlog US-WA-033.

**DoD:**
- `ProcessIncomingWebhookJob` baixa media via `Driver::downloadMedia()` (novo método)
- Salva em `whatsapp_messages.media_path` + `media_type` + `media_size_bytes`
- Storage S3/Hostinger com path `whatsapp/business_{id}/inbound/{wamid}.{ext}`
- UI `Conversations/Show.tsx` renderiza thumbnail/ícone clicável
- Pest `ProcessIncomingMediaTest` cobrindo image/pdf/audio
- Idempotência via `meta_message_id` UNIQUE (já existe)

**Evidência baseline:** capacidade C-104 P1 do CAPTERRA-INVENTARIO.md (AUSENTE).

### US-WA-044 · Permissions UI per-phone (multi-select atendentes em Settings/Edit)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/ChannelUsersTab.tsx` · `Modules/Whatsapp/Http/Controllers/Admin/ChannelsController.php` · `Modules/Whatsapp/Entities/ChannelUserAccess.php` · `Modules/Whatsapp/Tests/Feature/ChannelUserAccessTest.php` · verificado@dd3ed7c (2026-07-01) — ACL atendente↔canal entregue via tab Usuários do modelo Canais=Fila (US-WA-068), não como Settings/Edit per-phone original

> owner: wagner · priority: p1 · type: story

Gap detectado por Wagner em prod 2026-05-10 ao olhar `/whatsapp/settings` em https://oimpresso.com — schema `whatsapp_phone_user_access` migrated PR1 (US-WA-040) mas SEM UI dedicada. Wagner não consegue dar acesso só ao "número Comercial" pra Felipe e só "número Financeiro" pra Eliana sem mexer no DB direto.

**DoD:**
- `Settings/Edit.tsx` (já planejada em US-WA-040 PR3) ganha multi-select atendentes (Spatie users com `whatsapp.send` filtrados por business)
- Persistência em `whatsapp_phone_user_access` (insert/delete diff)
- Inbox UI aplica filtro automático: atendente sem acesso a `phone_uuid` não vê conversa nem recebe push Centrifugo
- Permissão Spatie nova: `whatsapp.phones.manage` (separada de `whatsapp.send`)
- Pest `InboxAclTest` + `WhatsappSettingsCharterTest` invariante `it_acl_filters_attendant_dropdown`

**Evidência baseline:** Gap G-1 do CAPTERRA-INVENTARIO.md (governança interna). Pode ser absorvida em US-WA-040 PR3+PR4 ou virar US separada — Wagner decide.

### US-WA-045 · Botões interativos (HSM com CTAs)

**Implementado em:** `Modules/Whatsapp/Jobs/SendInteractiveJob.php` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `resources/js/Pages/Whatsapp/_components/InteractiveMessageDialog.tsx` · `Modules/Whatsapp/Tests/Feature/SendInteractiveJobTest.php` · `Modules/Whatsapp/Tests/Feature/InboxSendInteractiveTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · priority: p2 · status: done · type: story

Backlog SPEC §8 (era US-WA-030, agora ativada via /comparativo 2026-05-10).

**DoD:**
- Suporte a `interactive.button` no Meta Cloud API
- Templates HSM com `components: [{ type: 'BUTTONS', buttons: [...] }]`
- UI Templates picker mostra botões disponíveis
- Webhook `messages.button.payload` cria `WhatsappMessage` com `button_payload`
- Pest cobertura

**Evidência baseline:** capacidade C-201 P2 do CAPTERRA-INVENTARIO.md (AUSENTE). Diferencial competitivo Take Blip / Wati.

### US-WA-046 · List messages (cardápio: orçar / acompanhar OS / segunda via)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Jobs/SendInteractiveJob.php` · `Modules/Whatsapp/Services/Drivers/MetaCloudDriver.php` · verificado@dd3ed7c (2026-07-01) — payload `type=list` suportado no job/driver interativo (US-WA-045); falta cardápio disparado pelo listener Repair + mapeamento `list_reply.id` a evento

> owner: wagner · priority: p2 · type: story

Backlog SPEC §8 (era US-WA-031, agora ativada via /comparativo 2026-05-10). Fit perfeito Modules/ComunicacaoVisual + Modules/Vestuario.

**DoD:**
- Suporte a `interactive.list` no Meta Cloud API + Z-API/Baileys (mapping pra freeform texto se driver não suporta nativo)
- Listener Repair pode mandar list "🛠 Acompanhar OS / 📄 Segunda via NFe / 💬 Falar com humano"
- Webhook `messages.list_reply.id` mapeia pra `WhatsappMessage`
- Linkar list-reply a evento Repair/Billing (decide skill `ads-decision-flow`)

**Evidência baseline:** capacidade C-202 P2 do CAPTERRA-INVENTARIO.md (AUSENTE).

### US-WA-047 · Tags / labels em conversa (classificar por dept/etapa)

**Implementado em:** `Modules/Whatsapp/Entities/Tag.php` · `Modules/Whatsapp/Database/Migrations/2026_05_11_120000_create_conversation_tags_tables.php` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Tests/Feature/ConversationTagsTest.php` · verificado@dd3ed7c (2026-07-01) — entregue via US-WA-063 (schema `whatsapp_tags` + pivot + UI multi-select + filtro)

> owner: wagner · priority: p2 · status: done · type: story

Gap detectado pelo /comparativo em 2026-05-10 — sem schema, sem UI, sem código.

**DoD:**
- Migration `whatsapp_conversation_tags` (id, business_id, name, color)
- Pivot `whatsapp_conversation_tag_pivot` (conversation_id, tag_id)
- UI `ConversationSidebar.tsx` ganha tags com chips coloridos + dropdown "Adicionar tag"
- Filtro Inbox por tag
- Pest cobertura multi-tenant (tag de biz=4 não aparece em biz=7)

**Evidência baseline:** capacidade C-106 P1 do CAPTERRA-INVENTARIO.md (AUSENTE). Pattern Take Blip / Wati / Zenvia.

### US-WA-048 · Quick replies / atalhos atendente (respostas pré-definidas)

**Implementado em:** `Modules/Whatsapp/Entities/Macro.php` · `Modules/Whatsapp/Http/Controllers/Admin/MacrosController.php` · `Modules/Whatsapp/Services/Macros/MacroExecutor.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Macros/Index.tsx` · `Modules/Whatsapp/Tests/Feature/MacrosCrudTest.php` · verificado@dd3ed7c (2026-07-01) — pattern Macros (Chatwoot) com autocomplete `/` inline no ComposerV4

> owner: wagner · priority: p2 · status: done · type: story

Gap detectado pelo /comparativo em 2026-05-10 — atendente digita repetidamente "Olá! Em que posso ajudar?", "Ok, recebido!", etc. Pattern Take Blip/Wati: atalhos `/saudacao`, `/aguardar`.

**DoD:**
- Migration `whatsapp_quick_replies` (id, business_id, shortcut, body, created_by)
- UI `Conversations/Show.tsx` autocomplete `/atalho` no textarea
- Tab "Atalhos" em `/whatsapp/settings` pra cadastrar
- Multi-tenant scope per-business
- Pest cobertura

**Evidência baseline:** capacidade C-108 P1 do CAPTERRA-INVENTARIO.md (AUSENTE).

### US-WA-049 · A/B testing templates (variantes A/B com tracking deflection)

**Implementado em:** `Modules/Whatsapp/Entities/MacroVariant.php` · `Modules/Whatsapp/Http/Controllers/Admin/MacroVariantsController.php` · `Modules/Whatsapp/Services/Macros/MacroVariantPicker.php` · `Modules/Whatsapp/Services/Macros/MacroVariantResponseTracker.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Macros/Variants.tsx` · verificado@dd3ed7c (2026-07-01) — A/B via variantes de Macro (sorteio ponderado + response tracking), não templates HSM

> owner: wagner · priority: p3 · status: done · type: story
> blocked_by: US-WA-041

Backlog SPEC §8 (US-WA-NEW-AB-TEMPLATE, ativada via /comparativo 2026-05-10).

**DoD:**
- Schema `whatsapp_template_variants` (template_id, label, body, weight)
- Job `SendWhatsappMessageJob` random-weighted sorteia variante
- Métricas em `whatsapp_conversation_metricas` quebradas por `variant_id`
- Dashboard tab "A/B" com winner highlight

**Evidência baseline:** capacidade C-209 P2 do CAPTERRA-INVENTARIO.md (AUSENTE). Diferencial enterprise Take Blip / Wati.

### US-WA-050 · Voice transcription inbound (whisper.cpp local CT 100)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Jobs/TranscribeAudioJob.php` · `Modules/Whatsapp/Services/Audio/WhisperTranscriber.php` · `Modules/Whatsapp/Services/Audio/Contracts/AudioTranscriber.php` · verificado@dd3ed7c (2026-07-01) — transcrição inbound entregue via provider OpenAI (US-WA-072); container whisper.cpp local CT 100 (custo zero) ainda não construído

> owner: wagner · priority: p3 · type: story
> blocked_by: US-WA-043

Backlog SPEC §8 (US-WA-NEW-WHISPER, ativada via /comparativo 2026-05-10).

**DoD:**
- Container Docker compose-managed `whisper-stt` em CT 100 (skill `proxmox-docker-host` + ADR 0058)
- whisper.cpp small/medium model BR Portuguese
- `ProcessIncomingMediaJob` (US-WA-043) detecta `media_type=audio` → enfileira `TranscribeAudioJob` → grava em `whatsapp_messages.transcription`
- UI `Conversations/Show.tsx` renderiza áudio + texto transcrito
- Custo zero (local, sem API externa)
- Pest cobertura mock + 1 smoke real CT 100

**Evidência baseline:** capacidade C-304 P3 do CAPTERRA-INVENTARIO.md (AUSENTE). Diferencial vs BSPs (nenhum oferece nativo).

### US-WA-051 · FICHA v2 — Wagner-curate ux_heuristics + automation_targets

**Implementado em:** `memory/requisitos/Whatsapp/CAPTERRA-FICHA.md` · verificado@dd3ed7c (2026-07-01) — seções `ux_heuristics` + `automation_targets` curadas e preenchidas (não mais `[]`)

> owner: wagner · priority: p0 · status: done · type: story

Gap governança G-2 detectado pelo /comparativo em 2026-05-10. CAPTERRA-FICHA.md L196-221 tem `ux_heuristics: []` + `automation_targets: []` (TODO desde 2026-05-07 quando v2 da skill foi extendida — ADR 0101). Próximos `/comparativo Whatsapp` vão pular esses 2 eixos com nota "TODO" até curar.

**DoD (~30min Wagner):**
- Pesquisar 3-5 heurísticas P0 UX no mercado: ex "cliques pra responder ao primeiro inbound" (Take Blip benchmark? Wati?), "tempo médio pra renderizar Inbox com 100 conversas", "recuperação de erro quando QR expira"
- Pesquisar 3-5 automações P0 no mercado: ex "auto-disparar template `repair_status_ready` quando OS muda" (já temos), "auto-fallback driver quando degraded" (já temos), "auto-tagging por keyword inbound" (não temos)
- Apender em `memory/requisitos/Whatsapp/CAPTERRA-FICHA.md` seções v2 com formato YAML declarado nos comentários

**Evidência baseline:** Gap G-2 do CAPTERRA-INVENTARIO.md (governança interna).

### US-WA-052 · AUDIT-LOG.md shell + 1ª entrada audit 2026-05-10

**Implementado em:** `memory/requisitos/Whatsapp/AUDIT-LOG.md` · verificado@dd3ed7c (2026-07-01) — shell criado + entrada `2026-05-10 16:00 — Whatsapp — full module audit`

> owner: wagner · priority: p0 · status: done · type: story

Pré-requisito da skill `module-completeness-audit` Tier B (criada 2026-05-10). Gap governança G-4 detectado pelo /comparativo em 2026-05-10.

**DoD (~5min):**
- Criar `memory/requisitos/Whatsapp/AUDIT-LOG.md` shell com cabeçalho
- Apender entrada `## 2026-05-10 16:00 — Whatsapp — full module audit (via /comparativo)`:
  - Checks rodados: 14 ✅ / 2 🟡 / 8 ❌ in-scope
  - Decisão Wagner: aprovou criar 12 tasks (4 P1 + 4 P2 + 2 P3 + 2 P0)
  - Tasks criadas: US-WA-041..052
  - Próxima ação: aguarda CYCLE-04 alocar P0+P1
- Format declarado na SKILL.md `module-completeness-audit` §7

### US-WA-053 · UX /whatsapp/conversations — composer no rodapé + sidebar colapsável + responsivo monitor pequeno

**Implementado em:** _parcial_ · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ContextSidebarV4.tsx` · verificado@dd3ed7c (2026-07-01) — tela alvo `/whatsapp/conversations` (Cockpit V1) REMOVIDA na US-WA-091; composer no rodapé + sidebar/responsivo reimplementados na Caixa Unificada V4 (US-WA-095)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 1h · type: story
> blocked_by: —

**Problemas reportados Wagner 2026-05-11:**

1. Composer (input mensagem) flutua no meio da tela em vez do rodapé
2. Sidebar direita (Ações/Janela 24h/Detalhes) não minimiza — toma 288-320px fixos em ≥lg
3. Monitor pequeno (1024-1366px) fica apertado

**Causa raiz:**

1. `Index.tsx:117` usa `h-[calc(100vh-7rem)]` mas pai `.main-body` (cockpit.css) é flex column com overflow-y:auto → quando sobra altura, composer não vai pro fundo
2. `Index.tsx:175-183` renderiza ConversationSidebar com `hidden lg:block` sem toggle pra colapsar
3. Em 1024-1280px lista 384px + sidebar 320px = 704px fixo, sobra pouco

**Fix:**

- `Index.tsx`: altura raiz `flex-1 min-h-0` (em vez de calc); state `sidebarCollapsed` persistido em `LS.SIDEBAR_COLLAPSED`; faixa estreita 32px com chevron quando colapsado
- `ConversationSidebar.tsx`: prop `onCollapse?: () => void`; botão minimizar no header da aside
- `helpers.ts`: adicionar `LS.SIDEBAR_COLLAPSED`

Frontend-only, sem mudança backend/migration. ROTA LIVRE não pega regressão.

---

### US-WA-058 · Inbox omnichannel — envio outbound via Channel (shim Phone, drivers intactos)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Http/Requests/SendMessageRequest.php` · `Modules/Whatsapp/Services/Drivers/ChannelDriverFactory.php` · `Modules/Whatsapp/Tests/Feature/SendMessageRequestTest.php` · verificado@dd3ed7c (2026-07-01) — rota POST `/atendimento/inbox/{id}/send` (`InboxController@send`) via ChannelDriverFactory; lógica de envio no controller (não em Job separado)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 3h · status: done · type: story
> blocked_by: —

**Contexto:** Inbox novo `/atendimento/inbox` (ADR 0135 Fase 0) é GET-only. Composer no UI precisa rota POST que envie via `Channel` polimórfico sem quebrar Z-API/Meta legacy em prod.

**Escopo (shim minimal — refactor drivers profundo fica DORMENTE):**

- Rota `POST /atendimento/inbox/{conversation}/send` permission `whatsapp.send`
- `InboxController::send(SendChannelMessageRequest, Conversation)` — multi-tenant via global scope
- FormRequest `SendChannelMessageRequest` (kind=freeform|template|media, regra janela 24h Meta)
- Job novo `SendChannelMessageJob` (constructor: businessId, channelId, conversationId, to, kind, payload) — append-only cria `Message` status=queued, dispara `ChannelDriverFactory::resolve($channel)`, adapter Channel→Phone shim em memória se driver ainda consome `WhatsappBusinessPhone`
- Frontend: `Atendimento/Inbox/Index.tsx` composer rodapé wire pra rota nova
- Pest: send via Channel baileys cria Message queued + multi-tenant isolation

**Não escopo:**

- Refactor `DriverInterface::send(Channel,...)` (PR-B separado depois)
- Mídia upload (US-WA-042 separada)

**ADRs:** 0135, 0093, 0096

**Tier 0:** business_id no Job constructor; Pest biz=1.

---

### US-WA-059 · Inbox omnichannel — real-time via Centrifugo (novo schema)

**Implementado em:** `Modules/Whatsapp/Listeners/PublishOmnichannelToCentrifugo.php` · `Modules/Whatsapp/Observers/MessageObserver.php` · `Modules/Whatsapp/Services/Centrifugo/CentrifugoPublisher.php` · `Modules/Whatsapp/Tests/Feature/CentrifugoPublishTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 1h · status: done · type: story
> blocked_by: —

**Contexto:** Inbox novo `/atendimento/inbox` não tem real-time. Schema antigo já tem `PublishMessageReceivedToCentrifugo` listener em `whatsapp:business:{id}`. Replicar pro novo schema sem afetar o antigo.

**Escopo:**

- Eventos novos: `OmnichannelMessageReceived(Message $m)` + `OmnichannelMessageSent(Message $m)`
- Listener `PublishOmnichannelToCentrifugo` — publica em canal `omnichannel:business:{id}` (reusa `CentrifugoPublisher`)
- `MessageObserver` dispatches eventos no `created`/`updated:status` do `Message` (novo schema)
- `InboxController::index` injeta `centrifugoConfig` (wsUrl + token + channel) no payload
- Frontend: `Atendimento/Inbox/Index.tsx` subscribe channel + append message na thread em tempo real (insert + autoscroll)
- Pest: evento dispara listener; CentrifugoPublisher chamado com payload correto; multi-tenant (canal não vaza entre businesses)

**Não escopo:**

- Refactor schema antigo (continua intacto)
- Typing indicators / read receipts

**ADRs:** 0135, 0058

**Tier 0:** canal por business_id; token TTL 1h.

---

### US-WA-060 · Sync daemon-node source do CT 100 pra Modules/Whatsapp/daemon-node/

**Implementado em:** _pendente_ — obsoleta: daemon Node Baileys descontinuado (ADR 0202); substituto whatsmeow usa imagem WuzAPI de terceiro (ADR 0204), source Go fora do repo — só `Modules/Whatsapp/daemon-go/` (docker-compose+README+.env.example) versionado, mais `Console/Commands/DaemonSourceDriftCheckCommand.php`

> owner: wagner · sprint: CYCLE-05 · priority: p2 · estimate: 0.5h · status: todo · type: story
> blocked_by: —

**Contexto:** Daemon Baileys roda em CT 100 (FrankenPHP host, mas daemon é Node.js separado em `/opt/baileys-daemon/` ou similar). Patches feitos remotamente (US-WA-064 fix @lid + push_name) vivem só no servidor — repo local não tem source.

**Escopo:**

- Trazer source Node do CT 100 pra `Modules/Whatsapp/daemon-node/` (gitignored hoje? confirmar)
- Estrutura: `package.json`, `src/server.ts` ou `src/index.js`, `README.md` com path canônico CT 100 + procedimento update (link pra skill `baileys-update-procedure`)
- Confirma versão Baileys atual (6.7.18) e dependencies
- Smoke: `npm install` local funciona; daemon não precisa rodar local (só doc)
- Não-commit: `.env`, creds, session storage

**Não escopo:**

- Empacotar daemon em container Docker
- CI workflow pra daemon

**Decisão pendente nesta US:** daemon-node fica COMMITTED no repo principal ou em repo separado (sub-tree, submodule)?

**Tier 0:** nenhum cred/PII no source committed.

---

### US-WA-061 · Drift webhook legacy Z-API/Meta — observability + cutover plan

**Implementado em:** _pendente_ — observability de cutover (`webhook_legacy_hit` log estruturado + counter `whatsapp_legacy_webhook_hits_total` + ADR-mini cutover) não construída; controllers legacy Zapi/Meta seguem sem instrumentação de cutover dedicada

> owner: wagner · sprint: CYCLE-05 · priority: p3 · estimate: 1h · status: todo · type: story
> blocked_by: —

**Contexto:** Webhooks legacy `ZapiWebhookController`/`MetaWebhookController` continuam escrevendo em `whatsapp_conversations/messages` (schema antigo). Precisamos detectar quem ainda manda nesses endpoints pra planejar cutover.

**Escopo (paralelo, baixa urgência — observability only, sem mudar comportamento):**

- Adiciona log warning estruturado em cada legacy webhook controller: `Log::warning('webhook_legacy_hit', ['driver' => 'zapi|meta', 'business_id' => ..., 'phone_id' => ...])`
- Métrica counter `whatsapp_legacy_webhook_hits_total` (labels: driver, business_id) — se Telescope ou DB-counter (Hostinger não tem Prometheus exposed; usar tabela `mcp_metrics` ou similar canônica)
- ADR-mini sob `memory/decisions/` ou append em ADR 0135 sobre plano cutover (ativa-se quando hits/24h < threshold por 7d consecutivos)

**Não escopo:**

- Migrar webhooks legacy pra novo schema (Fase 2 do ADR 0135)
- Bloquear endpoint legacy

**ADRs:** 0135 (Fase 0→1 cutover criteria)

**Evidência baseline:** Gap G-4 do CAPTERRA-INVENTARIO.md.

---

### US-WA-067 · Limpar tela Configurações WhatsApp — apagar 7 blocos de driver/LGPD

**Implementado em:** `resources/js/Pages/Whatsapp/Settings.tsx` · `Modules/Whatsapp/Http/Controllers/Admin/SettingsController.php` · verificado@dd3ed7c (2026-07-01) — Settings enxuta (drivers viraram polimórficos via Canais, ADR 0135)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 3h · status: done · type: story
> blocked_by: —

Tela `/whatsapp/settings` ([Whatsapp/Settings.tsx](../../../resources/js/Pages/Whatsapp/Settings.tsx)) está defasada após criação do módulo Canais (ADR 0135). Drivers viraram polimórficos via `Channel.config_json`.

**Apagar:**

- Status do driver (linhas 213-243)
- Aviso risco LGPD (linhas 257-268)
- Passo 1 — Driver primário seletor (linhas 271-302)
- Z-API credenciais (linhas 305-337)
- Baileys telefone + QR panel (linhas 340-380)
- Passo 2 — Meta Cloud (linhas 383-419)
- Termo LGPD (linhas 422-453)

**Manter:**

- Templates + Bot Jana (linhas 456-485) — mas migrar pra `/atendimento/canais/jana-templates` na US-WA-070

**Acceptance:**

- `Settings.tsx` ~150 linhas a menos
- Controller `SettingsController::show()` para de passar props de driver
- Smoke biz=1: tela abre sem erro, sem blocos órfãos
- Pest atualizado se houver assertion nesses blocos

**ADRs:** 0135 Omnichannel

---

### US-WA-068 · Tab "Usuários do canal" dentro de Canais (ACL per-canal visível)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/ChannelsController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/Show.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/ChannelUsersTab.tsx` · `Modules/Whatsapp/Tests/Feature/ChannelUserAccessTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 8h · status: done · type: story
> blocked_by: US-WA-067

Detalhe do canal em `/atendimento/canais/{id}` ganha tabs: `Config | Usuários | Histórico`.

**Tab Usuários:**

- Lista usuários com acesso (join `whatsapp_phone_user_access` com `users`)
- Add user: seletor + grant per-channel
- Remove user: soft remove (decisão durante implementação)
- Mostra role atual (superadmin bypassa via gate `whatsapp.view-all-phones`)

**Backend:**

- `ChannelsController::users($channel)` retorna lista
- `ChannelsController::grantUser($channel, $user)` + `revokeUser`
- Reusa permissão `whatsapp.settings.manage` por enquanto

**UI:**

- Componente `ChannelUsersTab.tsx` em `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/`
- Tabela com `user_name`, `granted_at`, `granted_by`, ação remover

**Acceptance:**

- Smoke biz=1: criar canal, adicionar 2 users, remover 1, listar
- Pest cross-tenant biz=99: user de outro business NÃO aparece nem pode ser added
- AuditLog write em grant/revoke

**ADRs:** 0135, tabela `whatsapp_phone_user_access` (migração 2026_05_09_120100)

---

### US-WA-069 · Validar canal=fila — Suporte não vê inbox do Financeiro

**Implementado em:** `Modules/Whatsapp/Tests/Feature/CanalFilaIsolationTest.php` · `Modules/Whatsapp/Services/InboxQueryService.php` · `Modules/Whatsapp/Entities/ChannelUserAccess.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p0 · estimate: 4h · status: done · type: story
> blocked_by: US-WA-068

Modelo confirmado (2026-05-12 Wagner): **Canal = Fila**. ACL per-canal via `whatsapp_phone_user_access` já existe. Esta US é só **validar** que o filtro funciona ponta-a-ponta.

**Smoke biz=1 (manual):**

1. Criar 2 canais: "Suporte" e "Financeiro"
2. Criar 2 users: `user_suporte` e `user_financeiro`
3. Grant `user_suporte` → só canal Suporte
4. Grant `user_financeiro` → só canal Financeiro
5. Login como `user_suporte` → inbox `/atendimento/inbox` mostra SÓ conversas do canal Suporte
6. Login como `user_financeiro` → idem

**Pest cross-tenant biz=99:**

- Cenário cross-canal dentro do mesmo business
- Cenário cross-business (biz=99 não vê canais de biz=1)

**Backend a inspecionar:**

- Query do `InboxController::index()` filtra por canais permitidos do user?
- Cobertura do gate `whatsapp.view-all-phones` (admin bypass)
- Pode precisar ajustar query se hoje filtra por `phone_id` ao invés de `channel_id`

**Acceptance:**

- Pest passa em isolamento
- Smoke manual documentado em comment da US
- Se descobrir bug de scope → vira US separada P0 (vazamento Tier 0)

**ADRs:** 0093 multi-tenant Tier 0, 0135 Omnichannel

---

### US-WA-070 · Sidebar/rotas — Canais vira entrada principal de Atendimento, Settings velha morre

**Implementado em:** `Modules/Whatsapp/Http/Controllers/DataController.php` · `Modules/Whatsapp/Routes/web.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/JanaTemplates.tsx` · verificado@dd3ed7c (2026-07-01) — sidebar Atendimento (Canais + Templates jana-templates) + rota `/atendimento/canais/jana-templates` + 301 legacy

> owner: wagner · sprint: CYCLE-05 · priority: p2 · estimate: 3h · status: done · type: story
> blocked_by: US-WA-067

Após limpeza da Settings velha (US-WA-067), reorganizar navegação.

**Sidebar (DataController do Whatsapp):**

- Remover item "Configurações WhatsApp" (rota `/whatsapp/settings`)
- "Canais" continua como item principal em `/atendimento/canais`
- Adicionar sub-item "Templates Jana" → `/atendimento/canais/jana-templates` (onde bloco Jana foi parar)

**Rotas:**

- `/whatsapp/settings` → 301 redirect pra `/atendimento/canais` (pra não quebrar bookmark)
- Nova rota `/atendimento/canais/jana-templates` renderiza bloco Templates (props: `bot_enabled` + 4 templates)

**Acceptance:**

- Sidebar testada em superadmin + user normal com `whatsapp.settings.manage`
- 301 redirect funciona
- Smoke biz=1 visual: clicar em todos os itens novos, nenhum 404

---

### US-WA-071 · Notas internas (private notes) MVP — toggle Reply/Note estilo Chatwoot

**Implementado em:** `Modules/Whatsapp/Database/Migrations/2026_05_12_140000_add_is_internal_note_to_messages.php` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4.tsx` · `Modules/Whatsapp/Tests/Feature/InternalNoteTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 6h · status: done · type: story
> blocked_by: —

Atendentes precisam de canal interno pra coordenar sobre uma conversa sem o cliente ver. Padrão Chatwoot: cada mensagem na timeline ou é "Reply" (vai pro WhatsApp) ou é "Private Note" (fica só no painel).

**Schema (nova coluna ou tabela?):**

Recomendo coluna nova em `whatsapp_messages` (ou tabela equivalente no novo schema Channels):

- `is_internal_note` boolean default false
- `author_user_id` unsignedInteger nullable (quem escreveu — null se for cliente/bot)
- `mentions_user_ids` json nullable (array de user_ids para `@mention`)

Migration idempotente, índice em `(conversation_id, is_internal_note)` pra filtros rápidos.

**Backend (Tier 0 multi-tenant):**

- `InboxController::storeMessage()` aceita flag `is_internal_note` no payload
- Dispatch driver SOMENTE quando `is_internal_note = false` (gate duro — nota interna NUNCA vaza pro WhatsApp)
- `@mention` dispara notificação Centrifugo no canal `user:{mentioned_user_id}` (badge na sidebar)
- AuditLog: nota interna registrada com author + conversation_id

**UI:**

- Toggle "Resposta | Nota interna" acima do campo de mensagem (estado persistido em localStorage por sessão)
- Nota interna renderiza com fundo amarelo claro + ícone cadeado + label "interno"
- `@` no input abre dropdown com users do business que têm `whatsapp.access` (ou `whatsapp.send`)
- Atalho `Ctrl+/` (ou `Cmd+/`) toggle Reply/Note rápido

**Acceptance:**

- Smoke biz=1: criar 2 atendentes, abrir conversa, atendente A escreve nota interna `@user_b lembrar disso` — atendente B recebe notificação Centrifugo, nota fica visível só pros 2 atendentes
- Pest cross-tenant biz=99: nota de biz=1 NUNCA aparece em queries de biz=99
- Pest: tentativa de dispatch driver com `is_internal_note=true` → falha com exception
- AuditLog write em criação

**Tier 0 IRREVOGÁVEL:** dispatch driver gateado por `is_internal_note=false` em **2 lugares** (Controller + Job) — defense-in-depth contra vazamento.

**ADRs:** 0093 multi-tenant Tier 0, 0135 Omnichannel

**Não escopo (vai em US separadas):**

- Slash commands `/lembrar`, `/corrigir`, `/lembrete`, `/config` (US-WA-074..077)
- Mídia em notas (US-WA-072)

**Decisão pendente:** schema usa `whatsapp_messages` legacy ou novo schema `omnichannel_messages` do Channels Fase 1? Resolver na implementação cruzando com ADR 0135.

---

### US-WA-072 · Mídia (imagens, áudio, docs) inbound + outbound + Whisper transcrição

**Implementado em:** `Modules/Whatsapp/Jobs/DownloadMediaJob.php` · `Modules/Whatsapp/Jobs/SendMediaJob.php` · `Modules/Whatsapp/Jobs/TranscribeAudioJob.php` · `Modules/Whatsapp/Services/Audio/WhisperTranscriber.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_150000_add_media_to_messages.php` · `Modules/Whatsapp/Tests/Feature/MediaMessageTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 12h · status: done · type: story
> blocked_by: —

Inbox hoje só suporta texto. WhatsApp driver entrega image/audio/video/document/sticker via webhook — precisa schema + storage + UI + outbound + ASR pra áudio.

**Schema (`whatsapp_messages` ou `omnichannel_messages`):**

Adicionar:

- `media_url` varchar 500 nullable
- `media_mime` varchar 100 nullable
- `media_size_bytes` unsignedBigInteger nullable
- `media_duration_s` unsignedSmallInteger nullable (só áudio/video)
- `media_thumbnail_url` varchar 500 nullable
- `media_transcription` text nullable (Whisper output pra áudio)
- `media_filename` varchar 255 nullable (docs)

**Storage:**

- Path: `storage/app/public/whatsapp/{business_id}/{yyyy-mm}/{message_uuid}.{ext}`
- URL assinada 24h via `Storage::temporaryUrl()` (driver `s3` ou `local`)
- Antivirus scan opcional (ClamAV) — adiar pra US separada

**Inbound (webhook):**

- `WebhookController` detecta tipo (`image|audio|video|document|sticker`) — driver-específico (Z-API tem url direto, Meta exige fetch via media-id, Baileys envia base64)
- Job assíncrono `DownloadMediaJob` salva no storage, gera thumbnail (imagem), atualiza row
- Pra áudio: dispara `TranscribeAudioJob` com OpenAI API (`gpt-4o-mini-transcribe` ou `whisper-1`), grava `media_transcription`

**Outbound:**

- UI: botão `📎` abre `<input type=file>` ou drag-drop, valida MIME (whitelist) + size (max 16MB WhatsApp Cloud, 100MB Baileys)
- `SendMediaJob` faz upload pro driver correto
- Loading spinner inline na mensagem até confirmar entrega

**UI inbox:**

- Imagem: thumbnail clicável, modal fullscreen
- Áudio: `<audio controls>` HTML5 + texto transcrito abaixo em itálico (cliente vê só áudio; Jana lê texto)
- Documento: ícone tipo MIME + filename + botão download
- Sticker: render PNG direto

**Whisper integração:**

- Service `Modules\Whatsapp\Services\Audio\WhisperTranscriber` com fallback (OpenAI primário; futuro Ollama whisper-local secundário)
- Config `whatsapp.audio.transcription.provider` (default `openai`)
- Custo metering: log custo per minuto em `mcp_usage_costs` (tag: whatsapp_audio)
- Rate limit 100min/business/dia (anti-abuse)

**Acceptance:**

- Smoke biz=1: enviar imagem → cliente recebe; enviar áudio → cliente recebe; receber áudio → transcrição aparece em ≤ 10s
- Pest: `DownloadMediaJob` testado com fake HTTP; `TranscribeAudioJob` testado com OpenAI mock
- Custo per business/mês mostrado no Daily Brief (alerta se > R$ [redacted Tier 0])

**Tier 0:** validar `mime` whitelist no upload (evitar XSS via SVG upload); URL assinada SEMPRE (nunca pública); scope multi-tenant nas queries de media.

**ADRs:** 0093 multi-tenant Tier 0, 0135 Omnichannel

**Decisões pendentes:**

1. Provider Whisper: OpenAI ($0.003/min) ou Ollama whisper-local (CT 100 self-host, latência maior)? Default OpenAI.
2. Storage: `storage/app/public` Hostinger ou S3 desde já? Default Hostinger local até > 10GB.

---

### US-WA-073 · ADR — Notas internas como sinal de treino pra Jana (design 4 slash commands)

**Implementado em:** `memory/decisions/0142-notas-internas-sinal-treino-jana.md` · `Modules/Whatsapp/Services/Notes/SlashCommandParser.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_170000_create_whatsapp_jana_correcoes_table.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_180000_create_whatsapp_reminders_table.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_190000_create_whatsapp_contact_bot_overrides_table.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p1 · estimate: 2h · status: done · type: story
> blocked_by: US-WA-071

Antes de implementar slash commands (US-WA-074..077), precisa ADR com schema + parser + integração com `copiloto_memoria_facts` (RAG hybrid ADR 0052).

**Escopo do ADR:**

1. **Schema novas tabelas:**
   - `whatsapp_jana_correcoes` (id, business_id, message_id_errada, conversation_id, correcao_texto, atendente_user_id, training_status, created_at)
   - `whatsapp_reminders` (id, business_id, conversation_id, contact_id, atendente_user_id, due_at, body, status `pending|done|cancelled`, created_at)
   - `whatsapp_contact_bot_overrides` (id, business_id, contact_id, bot_enabled boolean, set_by_user_id, set_at) — override per-contact do `bot_enabled` global

2. **Parser slash commands:**
   - Onde roda: `Modules\Whatsapp\Services\Notes\SlashCommandParser` invocado em `InboxController::storeMessage()` quando `is_internal_note=true`
   - 4 comandos suportados: `/lembrar`, `/corrigir`, `/lembrete`, `/config`
   - Sintaxe formal (regex + grammar)
   - Tratamento de erro (comando inválido vira nota normal + warning UI)

3. **Integração `copiloto_memoria_facts`:**
   - `/lembrar` cria fato com `scope='contact:{contact_id}'`, `fact_type='preference'`, `source='human_note'`, `confidence=1.0`
   - Jana ContextSnapshotService inclui facts deste contato no recall (já existe ADR 0052, só validar)

4. **Training signal (`/corrigir`):**
   - Stub agora — registra correção mas não roda fine-tune
   - Plano fase 2: export dataset jsonl semanal pra OpenAI fine-tuning OU usar como few-shot examples em system prompt

5. **Reminder cron:**
   - Job hourly `ProcessRemindersJob` busca `whatsapp_reminders.due_at <= now()` AND `status=pending`
   - Notifica atendente_user_id via Centrifugo + email (se config)
   - Marca como `done` quando atendente clica "OK"

**Acceptance:**

- ADR escrita em `memory/decisions/NNNN-notas-internas-sinal-treino-jana.md`
- Aprovação Wagner explícita (status: accepted)
- 4 US US-WA-074..077 unblocked após aprovação

**Refs:** ADR 0035 Stack IA, ADR 0052 Memória 3 ângulos, ADR 0135 Omnichannel

---

### US-WA-074 · Slash /lembrar — atendente grava fato sobre cliente em copiloto_memoria_facts

**Implementado em:** `Modules/Whatsapp/Services/Notes/LembrarHandler.php` · `Modules/Whatsapp/Tests/Feature/SlashLembrarTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p2 · estimate: 4h · status: done · type: story
> blocked_by: US-WA-071, US-WA-073

Atendente escreve em nota interna `/lembrar prefere boleto, recusa cartão` → cria entry em `copiloto_memoria_facts` que Jana usa em recall futuro.

**Behavior:**

- Parser slash detecta `/lembrar <texto>` na nota interna
- Cria row em `copiloto_memoria_facts`:
  - `scope = 'contact:{contact_id}'`
  - `fact_type = 'preference'`
  - `fact_body = <texto>`
  - `source = 'human_note'`
  - `confidence = 1.0`
  - `source_user_id = <atendente>`
  - `source_conversation_id = <conv_id>`
- Embedding gerado via Ollama no CT 100 (já existe pipeline)
- Nota interna na timeline mostra badge "✓ memorizado" + link clicável pra ver o fato

**UI:**

- Sugestão autocomplete quando atendente digita `/` (lista comandos)
- Preview do fato antes de salvar (toggle "memorizar como fato | salvar como nota apenas")
- Editar/deletar fato linka pra `/copiloto/admin/memoria?fact_id={id}`

**Acceptance:**

- Smoke biz=1: 2 fatos diferentes pra mesmo contato → Jana recall puxa ambos quando aciona memoria_facts deste contato
- Pest: cross-tenant biz=99 não vê facts de biz=1
- Pest: `/lembrar` sem texto → falha graceful, mostra ajuda

**ADRs:** 0035, 0052, 0135, ADR slash commands (US-WA-073)

---

### US-WA-075 · Slash /corrigir — marca mensagem do bot como errada (training signal Jana)

**Implementado em:** `Modules/Whatsapp/Services/Notes/CorrigirHandler.php` · `Modules/Whatsapp/Entities/JanaCorrecao.php` · `Modules/Whatsapp/Tests/Feature/SlashCorrigirTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p2 · estimate: 6h · status: done · type: story
> blocked_by: US-WA-071, US-WA-073

Atendente vê resposta errada da Jana, clica em "Corrigir" na mensagem do bot, escreve em nota interna `/corrigir Deveria ter dito que entrega é em 3 dias, não 7`. Grava em `whatsapp_jana_correcoes` pra fine-tune/few-shot futuro.

**Behavior:**

- Mensagem do bot tem botão "🛠 Corrigir" → abre input pré-preenchido com `/corrigir ` + ID da msg referenciada
- Parser slash detecta `/corrigir <expected_response>` + `replied_to_message_id` (set automaticamente pelo UI)
- Cria row em `whatsapp_jana_correcoes`:
  - `message_id_errada`, `conversation_id`, `contact_id`, `correcao_texto`, `atendente_user_id`
  - `training_status = 'pending_review'`
- Badge "⚠ corrigida" aparece na msg original do bot

**Dashboard de correções (link na sidebar admin Jana):**

- `/copiloto/admin/correcoes-jana` mostra todas correções
- Filtros: data, atendente, status
- Botão "Exportar JSONL" pra fine-tuning OpenAI
- Sprint atual: só observability + export manual. Fase 2: cron auto-tune.

**Acceptance:**

- Smoke biz=1: correção criada via UI → aparece no dashboard
- Pest: cross-tenant biz=99 não vê correções de biz=1
- AuditLog write na criação

**ADRs:** 0035 Stack IA, 0052 Memória, 0135, ADR slash commands (US-WA-073)

---

### US-WA-076 · Slash /lembrete — cria lembrete agendado pro atendente

**Implementado em:** `Modules/Whatsapp/Services/Notes/LembreteHandler.php` · `Modules/Whatsapp/Entities/WhatsappReminder.php` · `Modules/Whatsapp/Jobs/ProcessRemindersJob.php` · `Modules/Whatsapp/Tests/Feature/SlashLembreteTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p2 · estimate: 4h · status: done · type: story
> blocked_by: US-WA-071, US-WA-073

Atendente escreve em nota interna `/lembrete 2026-05-20 cobrar boleto vencendo` → cria row em `whatsapp_reminders` + cron horário processa e notifica atendente.

**Behavior:**

- Parser detecta `/lembrete <data> <body>`. Data aceita: `YYYY-MM-DD`, `amanhã`, `daqui 3 dias`, `próxima segunda` (chrono-php ou similar).
- Cria row em `whatsapp_reminders`:
  - `due_at`, `body`, `conversation_id`, `contact_id`, `atendente_user_id = quem escreveu`, `status='pending'`
- Cron `ProcessRemindersJob` hourly busca `due_at <= now()` AND `status=pending` → notifica via Centrifugo (popup no painel) + opcional email
- Botão "Concluir" na notificação → status = `done`

**UI:**

- Badge "⏰ lembrete" na nota interna após criar
- Lista `/atendimento/lembretes` (sidebar) com lembretes pendentes/concluídos do atendente
- Pode anexar lembrete a outro atendente: `/lembrete @maria 2026-05-20 ...`

**Acceptance:**

- Smoke biz=1: criar lembrete pra `+10 segundos`, esperar, ver notificação Centrifugo
- Pest: cross-tenant biz=99 não vê reminders de biz=1
- Pest: data inválida → falha graceful com sugestão

**ADRs:** 0135, ADR slash commands (US-WA-073)

---

### US-WA-077 · Slash /config bot=off — toggle Jana per-contact (override global)

**Implementado em:** `Modules/Whatsapp/Services/Notes/ConfigHandler.php` · `Modules/Whatsapp/Entities/WhatsappContactBotOverride.php` · `Modules/Whatsapp/Tests/Feature/SlashConfigTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-05 · priority: p2 · estimate: 3h · status: done · type: story
> blocked_by: US-WA-071, US-WA-073

Cliente reclama que bot é chato. Atendente escreve em nota interna `/config bot=off` → bot Jana fica desligado SÓ pra esse contato. `/config bot=on` reativa.

**Behavior:**

- Parser detecta `/config <key>=<value>`. Por enquanto só `bot` (true/false/on/off).
- Cria/atualiza row em `whatsapp_contact_bot_overrides`:
  - `contact_id`, `business_id`, `bot_enabled`, `set_by_user_id`, `set_at`
- Engine de bot consulta override ANTES do `bot_enabled` global do business
- Badge persistente "🤖 bot desligado" no header da conversa quando override = off

**UI:**

- Confirmação inline antes de aplicar (anti-typo)
- Botão toggle direto no header da conversa também (sem precisar slash)

**Acceptance:**

- Smoke biz=1: `/config bot=off` → próxima mensagem do cliente NÃO dispara bot
- Smoke biz=1: `/config bot=on` reativa
- Pest: cross-tenant biz=99 não consulta override de biz=1
- Pest: engine de bot respeita override > global

**ADRs:** 0135, ADR slash commands (US-WA-073)

---

### US-WA-078 · Fix banDetector falso positivo loggedOut/forbidden vira 'session_expired'

**Implementado em:** _pendente_ — obsoleta: fix era no daemon Node Baileys (`daemon-node/src/baileys/banDetector.ts`), descontinuado (ADR 0202); daemon Node não vive mais neste repo (substituído por whatsmeow, ADR 0204)

> owner: — · priority: p1 · estimate: 2h · status: todo · type: story
> blocked_by: —

**Contexto:**

Daemon Baileys (`Modules/Whatsapp/daemon-node/src/baileys/banDetector.ts:30`) classifica `DisconnectReason.loggedOut` (401) e `DisconnectReason.forbidden` como `banned: true`. Na prática **401 + `conflict type:device_removed`** acontece quando o usuário simplesmente desloga o WhatsApp Web pelo celular — **não é ban Meta**.

Resultado: UI mostra canal como `banned` (alarmista, sugere número queimado), quando o correto é `session_expired` (basta novo QR).

Caso real 2026-05-13: Channel id=3 "Suporte" biz=1 (uuid `3bcafcfc-...`) ficou `status=banned` na tela. Número 554896486699 estava 100% OK no celular pessoal — falso positivo confirmado.

Skill `baileys-update-procedure` gotcha #2 já documenta o fix.

**Acceptance:**

- [ ] `banDetector.ts` linha 29-32: `loggedOut` e `forbidden` retornam `{ banned: false, reason: 'session_expired', shouldReconnect: false }`
- [ ] `multideviceMismatch` (linha 45-46) revisado: é ban real ou também session_expired? (provavelmente também falso positivo — investigar)
- [ ] Pest test em `Modules/Whatsapp/daemon-node/__tests__/baileys/banDetector.test.ts` cobrindo loggedOut/forbidden retornando `banned:false`
- [ ] Backend Laravel (`BaileysWebhookController` ou similar) lê `reason: 'session_expired'` e seta `channels.status='disconnected'` + `channel_health='degraded'` (NÃO `banned`)
- [ ] UI canal disconnected mostra botão "Re-parear (gerar QR)" — não alarme de ban
- [ ] Build daemon + deploy CT 100 + smoke test pairing OK
- [ ] Documentar no RUNBOOK do Whatsapp: "banned na UI = ban Meta real (raríssimo, número queimado); session_expired = deslogou via celular ou outro device, basta QR"

**Refs:**

- Skill: `.claude/skills/baileys-update-procedure/SKILL.md` (gotcha #2)
- Código: `Modules/Whatsapp/daemon-node/src/baileys/banDetector.ts:29-50`
- Caso real: turno Wagner-Claude 2026-05-13 16:49 UTC (reset manual channel id=3 banned→disconnected)

---

### US-WA-079 · Fix daemon SIGTERM revoga session (sock.logout → sock.end) preserva pareamento em restart

**Implementado em:** _pendente_ — obsoleta: fix era no daemon Node Baileys (`daemon-node/src/baileys/Instance.ts`), descontinuado (ADR 0202); daemon Node não vive mais neste repo (substituído por whatsmeow, ADR 0204)

> owner: — · priority: p1 · estimate: 3h · status: todo · type: story
> blocked_by: —

**Contexto:**

`docker stop whatsapp-baileys` (ou qualquer SIGTERM) dispara cadeia:
`server.ts shutdown()` → `InstanceManager.shutdownAll()` → `Instance.disconnect()` → `sock.logout()` no Baileys.

**`sock.logout()` revoga a sessão no WhatsApp Web** (não é graceful pause — é logout permanente, igual desconectar pelo celular). Resultado: toda restart de daemon = todos os canais conectados perdem pareamento + `/srv/docker/whatsapp-baileys/sessions/` fica vazio + precisa QR de novo em N canais.

Isso transforma operação trivial (restart pra update/manutenção) em incidente — cliente vê WhatsApp offline + Wagner precisa scan QR de todos os canais ativos.

Caso real 2026-05-13: stop pedido pelo Wagner causou logout permanente nos 2 canais ativos (id=2 "Suorte" estava `active/healthy` e perdeu pareamento por causa do SIGTERM).

**Acceptance:**

- [ ] `Modules/Whatsapp/daemon-node/src/baileys/Instance.ts:217` (`disconnect()`): trocar `sock.logout()` por `sock.end()` (ou `sock.ws?.close()` — verificar API Baileys 6.7.18)
- [ ] Manter método `logout()` separado pra uso explícito (ex: admin desativa canal de propósito via UI → daí sim revoga)
- [ ] `InstanceManager.shutdownAll()` chama `disconnect()` (encerra socket, mantém auth) — não `logout()`
- [ ] Persistência: confirmar que `/app/sessions/{instance}/auth/` continua intacta pós-shutdown (não é apagada por logout)
- [ ] Boot do daemon detecta sessions existentes e auto-reconnect — ou backend dispara `BaileysConnectJob` no boot pra cada channel com `status=active`
- [ ] Smoke test: docker stop + docker start → channels permanecem conectados sem QR
- [ ] Pest test daemon-node cobrindo o cenário (mock SIGTERM, valida que auth file não é deletado)
- [ ] Documentar diferença `disconnect()` vs `logout()` no comment header do Instance.ts

**Refs:**

- Código: `Modules/Whatsapp/daemon-node/src/baileys/Instance.ts:217`, `InstanceManager.ts:70`, `src/server.ts:55`
- Baileys docs: https://baileys.wiki/docs/api/connecting (sock.end vs sock.logout)
- Caso real: turno Wagner-Claude 2026-05-13 16:43 UTC (logs `Intentional Logout` no SIGTERM)

---

## §10. Onda Arquitetura Técnica 2026-05-14 (pós-dogfood `whatsapp-arch-arte` nota 71/100)

> 9 US criadas via tool MCP `tasks-create` em 14/05/2026 madrugada.
> Detalhes completos em [memory/sessions/2026-05-14-arte-wa-structure.md](../../sessions/2026-05-14-arte-wa-structure.md).
> Consulta backlog: `tasks-list module:Whatsapp status:todo`.

### Onda 1 P0 (3-4 dias, sobe nota 71→80)

- **US-WA-080** Canary 24h `QUEUE_CONNECTION=database` Hostinger (2h) — **DEPLOYED 2026-05-14**, aguarda canary
- **US-WA-081** Dashboard Grafana 11 metrics Prometheus existentes (2h)
- **US-WA-082** Replay protection HMAC + nonce no webhook receiver (3h)

### Onda 2 P1 (1-2 semanas, sobe nota 80→88)

- **US-WA-083** Trace OTel ponta-a-ponta Hostinger↔CT 100 (6h)
- **US-WA-084** Backpressure formal: queue depth limit + drop policy (3h)
- **US-WA-085** Alerting Prometheus zombies + drift + bans cross-tenant (2h) — `blocked_by: US-WA-081`

### Onda 3 P3 — feature-wish ([ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md))

Congelado em backlog até sinal qualificado de dor de cliente:

- **US-WA-086** Horizontal scale daemon CT 100 sharding por business_id (80h) — ativar com >30 canais em prod
- **US-WA-087** Multi-region failover DR (160h) — ativar com cliente enterprise SLA 99.9%
- **US-WA-088** E2E encryption at rest creds Baileys MySQL (40h) — ativar com cliente B2B SOC2/ISO 27001

### Diferenciais oimpresso preservados (nota 9/10)

Documentados pelo dogfood pra não regredir em refactor futuro:

- `MessagePersister` keyed `(business_id, provider_message_id)` UNIQUE + `firstOrCreate` + `wasRecentlyCreated`-aware backdating ([linhas 170-218](../../../Modules/Whatsapp/Services/Webhook/MessagePersister.php))
- `antiBan.ts` Box-Muller Gaussian + circadian quiet hours + warmup quota progressive ([linhas 99-258](../../../Modules/Whatsapp/daemon-node/src/baileys/antiBan.ts))
- ADR 0093 multi-tenant IRREVOGÁVEL com global scope
- 11 métricas Prometheus dedicadas no daemon ([`metrics.ts`](../../../Modules/Whatsapp/daemon-node/src/observability/metrics.ts))

## §14.2 Cloud API canary scope — PR4 PoC (NÃO toca prod biz=1)

**Contexto:** estudo protocol-level WhatsApp 2026 ([memory/sessions/2026-05-15-estudo-whatsapp-protocol-vs-oimpresso.md](../../sessions/2026-05-15-estudo-whatsapp-protocol-vs-oimpresso.md) §7 Opção A) revelou que **BSUID Meta-oficial está LIVE em Cloud API webhooks desde 31-mar-2026** via campo `contacts[].user_id`. Quando users adotarem username (jun/2026 GA), `wa_id` (phone) some — só sobra BSUID como ID estável business-scoped.

Cloud API resolve LID → identidade internamente (sem necessidade do nosso `LidPhoneResolver` que existe pro daemon Baileys). Wagner aprovou **stub canary PoC** pra validar custo Meta + tempo HSM aprovação ANTES de decidir migração wide.

### Escopo PR4 (entregue 2026-05-15)

- ✅ `MetaCloudDriver::parseInboundWebhook(array $payload): array` — método novo no driver existente, extrai 3 identifiers canônicos do payload Meta (PR1 schema `lid`/`phone_e164`/`bsuid`)
- ✅ Fixture canon `Modules/Whatsapp/Tests/Fixtures/meta-cloud-inbound-with-bsuid.json` (payload mar/2026+ com `user_id`)
- ✅ 4 Pest tests `MetaCloudDriverStubTest` — todos com `Http::fake` (zero chamada Meta real)
- ✅ `.env.canary.example` documenta variáveis pra Wagner ativar sandbox manual

### Fora de escopo PR4 (próximas fases)

- ❌ Rota webhook `ChannelMetaWebhookController@cloudInbound` — PR5
- ❌ Integração `ChannelDriverFactory` pra escolher `meta_cloud` por canary flag — PR5+
- ❌ HSM templates aprovação Meta (1-3 dias cada) — fora deste sprint
- ❌ Migração `MessagePersister` pra usar `bsuid` como chave secundária — quando username GA jun/2026

### Como ativar canary (Wagner manual)

```bash
# 1. Copiar template
cp Modules/Whatsapp/.env.canary.example Modules/Whatsapp/.env.canary

# 2. Editar .env.canary com valores reais Meta Business Manager
#    (System User Token, phone_number_id, webhook verify token)

# 3. Validar smoke pelos tests Pest (NÃO chama Meta real)
php artisan test --filter=MetaCloudDriverStub

# 4. Wagner flipa META_CANARY_ENABLED=true APENAS após sign-off
#    business_id=99 sandbox (NUNCA biz=4 ROTA LIVRE prod)
```

### Tier 0 — restrições canary

- ⛔ **business_id=99 sandbox** — NUNCA tocar biz=4 prod (99% volume ROTA LIVRE Larissa)
- ⛔ **Token Meta NUNCA em commit/log/PR** — apenas `.env.canary` local (gitignored)
- ⛔ **Rate limit 50 msg/dia** evita ban Meta por abuso de teste
- ⛔ **Driver `meta_cloud` NÃO bane** (provedor oficial), mas conta abusada perde acesso developer
- ⛔ **Decisão migração wide** depende de ADR mãe nova com dados reais (custo R$/msg + tempo HSM aprovação)

### Áreas cinzentas pra Wagner decidir

1. **BSP intermediário (360dialog/Twilio) vs Meta direto?** Meta direto sem markup BSP é o assumed em `MetaCloudDriver`, mas Twilio facilita certificação inicial. Decisão pré-ativação canary.
2. **Quando username GA jun/2026 chegar**, `phone_e164` pode virar opcional em alguns webhooks. `MessagePersister` precisa estratégia fallback explícita — backlog ADR.
3. **Webhook signature verification Meta** (HMAC SHA-256 com app secret) — não implementado neste PR. Requirement Meta antes de ativar webhook em prod.

---

## §15. US apendidas pós-2026-05-12 (catch-up governance D-1)

> **Backfill 2026-05-15 14:00** — apender US-WA-* que foram entregues em PRs mas nunca tiveram cabeçalho próprio no SPEC. Detectadas por skill cross-ref `git log --grep` × `grep ### US-WA- SPEC.md`. Status real corrigido (algumas marcadas `todo` em §antiga já têm PR mergeado).
>
> ⚠️ **Esta seção é PURAMENTE rastreabilidade.** Não duplicar contrato — referência ao SPEC §antiga ou PR canônico quando há texto preexistente.

### US-WA-045b · UI dialog HSM botões interativos

**Implementado em:** `resources/js/Pages/Whatsapp/_components/InteractiveMessageDialog.tsx` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Tests/Feature/InboxSendInteractiveTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-07 · priority: p2 · estimate: 2h · **status: done** (PR #720) · type: sub-story (sub-task de US-WA-045)

UI dialog frontend para compor mensagem HSM com botões interativos (Quick Reply / CTA URL / Phone). Backend já tinha `SendInteractiveJob` (US-WA-045 done #715). Sub-PR isolou UI pra revisão visual.

**Refs:** PR #720 (2026-05-12) · sub-task de US-WA-045 (já no SPEC §"Onda Botões interativos")

### US-WA-055 · UX polish round 2 + skill `wagner-request-refiner`

**Implementado em:** _parcial_ · `.claude/skills/wagner-request-refiner/SKILL.md` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4.tsx` · verificado@dd3ed7c (2026-07-01) — skill entregue; UX polish (composer responsivo/sidebar/atalhos) migrou do Cockpit V1 (removido US-WA-091) pra Caixa Unificada V4

> owner: wagner · sprint: CYCLE-06 · priority: p2 · estimate: 1h · **status: done** (PR #530) · type: story

UX polish round 2 baseado em feedback Wagner produção biz=1 (composer responsivo, sidebar colapsável, atalhos `J/K/E/A`). Como bônus, criou skill `wagner-request-refiner` Tier B pra decompor múltiplos pedidos curtos do Wagner em tasks atômicas antes de coding massivo.

**Refs:** PR #530 (2026-05-03)

### US-WA-056 · Omnichannel Fase 0 — schema polimórfico (channels + conversations + messages)

**Implementado em:** `Modules/Whatsapp/Database/Migrations/2026_05_11_000001_create_omnichannel_tables.php` · `Modules/Whatsapp/Entities/Channel.php` · `Modules/Whatsapp/Entities/Conversation.php` · `Modules/Whatsapp/Entities/Message.php` · `memory/decisions/0135-omnichannel-inbox-arquitetura.md` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-06 · priority: p0 · estimate: 8h · **status: done** (PR #533, ADR 0135) · type: foundational

Schema novo polimórfico para suportar qualquer canal (não-só-WhatsApp). Tabelas `channels` (type=whatsapp_baileys/meta/zapi/instagram/email/etc) + `conversations` (FK channel) + `messages` (FK conversation, sender_kind polimórfico). Substitui long-term legacy `whatsapp_conversations`/`whatsapp_messages` (mantido apenas pra histórico).

**Refs:** PR #533 · [ADR 0135](../../decisions/0135-omnichannel-inbox-arquitetura.md)

### US-WA-057 · Mover conversa pra outro número/canal (admin reclassifica)

**Implementado em:** _pendente_ — backlog: reclassificar conversa legacy pra outro canal não construído (aguarda multi-phone UI + sinal qualificado). Distinto de US-WA-305 (mover entre FILAS, essa sim entregue)

> owner: — · priority: p3 · estimate: 2h · **status: backlog** · type: story
> blocked_by: US-WA-040 PR3+PR4 multi-phone UI completa

Admin pode reclassificar conversa antiga (legacy single-phone) pra novo canal/número correto sem perder histórico. Necessita multi-phone UI completa primeiro pra que UI faça sentido. Sinal qualificado: cliente piloto pediu.

**Refs:** referenciada em SPEC §antiga (Sprint 4 plano)

### US-WA-062 · Busca local na conversa (Ctrl+F dentro da thread)

**Implementado em:** _pendente_ — entregue no Cockpit V1 (`Whatsapp/Conversations`, PR #581), REMOVIDO na US-WA-091; busca local Ctrl+F dentro da thread não reencontrada no ConversationThreadV4 da Caixa Unificada (não reimplementada na V4)

> owner: wagner · sprint: CYCLE-06 · priority: p2 · estimate: 2h · **** (PR #581) · type: story

Atalho `Ctrl+F` dentro da thread abre busca local — input filtra mensagens da conversa por substring. Atendente acha mensagem específica em thread longa (50+ msgs) sem `Ctrl+End` scroll.

**Refs:** PR #581 (2026-05-09)

### US-WA-063 · Tags classificadoras com seed defaults + catálogo per-business

**Implementado em:** `Modules/Whatsapp/Entities/Tag.php` · `Modules/Whatsapp/Database/Migrations/2026_05_11_120000_create_conversation_tags_tables.php` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Tests/Feature/ConversationTagsTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-06 · priority: p1 · estimate: 4h · **status: done** (PRs #581 + #547) · type: story

Tabela `whatsapp_tags` per-business + pivot `whatsapp_conversation_tags`. UI multi-select no header da conversa. Catálogo seed defaults (Vendas/Suporte/Reclamação/Repair-OS/Cobrança/Financeiro) idempotente via `ensureDefaultTags(businessId)` lazy no 1º load. Filtro UI `?tags=1,3` query OR.

**Refs:** PRs #547 + #581

### US-WA-064 · Vincular Contact UltimatePOS a conversa + resolver @lid JID

**Implementado em:** `Modules/Whatsapp/Services/Contacts/ConversationContactLinker.php` · `Modules/Whatsapp/Services/Contacts/LidPhoneResolver.php` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `resources/js/Pages/Whatsapp/_components/ContactPickerModal.tsx` · `Modules/Whatsapp/Tests/Feature/LinkContactTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-06 · priority: p1 · estimate: 6h · **status: done** (PRs #549 + #586) · type: story

(1) Resolver `@lid` JID via `senderPn` no payload Baileys + usar `push_name` quando disponível. (2) Vincular `Conversation.contact_id` → `App\Contact` UltimatePOS via modal busca debounced + criar Contact a partir do phone se não existir.

**Refs:** PRs #549 + #586

### US-WA-066 · Polling fallback 5s SEMPRE + bloquear contato

**Implementado em:** `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.tsx` · `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Database/Migrations/2026_05_11_130000_add_is_blocked_to_conversations.php` · `Modules/Whatsapp/Tests/Feature/BlockContactTest.php` · verificado@dd3ed7c (2026-07-01) — polling `router.reload` 5s SEMPRE (defense-in-depth) + toggle bloquear contato

> owner: wagner · sprint: CYCLE-06 · priority: p0 · estimate: 3h · **status: done** (PRs #558 + #589) · type: critical

**Defense-in-depth instalada após incident 2026-05-11**: cliente real cancelou contrato porque Centrifugo falhou silenciosamente em horário comercial e mensagens WhatsApp não apareceram na UI. Mitigation: polling `router.reload({only:[...]})` a cada 5s SEMPRE ativo em paralelo ao WebSocket (não-fallback condicional, defense-in-depth). PR #589 adicionou também toggle "bloquear contato" no header (UI + flag `is_blocked` + daemon Baileys sync).

**Refs:** PRs #558 + #589 · Incident 2026-05-11

### US-WA-089 · Re-parear channels Baileys Jana (id=8) + Suporte (id=10) após purge auth_state

**Implementado em:** _pendente_ — tarefa operacional (Wagner escaneia QR pra re-parear 2 canais), não código; comando canônico de reconciliação existe em `Modules/Whatsapp/Console/Commands/ChannelsReconcilerCommand.php`

> owner: wagner · priority: p2 · estimate: 0.5h · status: todo · type: story

## Contexto

Sessão 2026-05-15 22:30-23:00 BRT — Claude rodou diagnóstico CT 100 e detectou daemon Baileys com `Connection Terminated` recorrente. Diagnóstico inicial errado disse "sessões órfãs" — na verdade eram 2 channels reais (Jana biz=1 phone +554888782087 + Suporte biz=1 phone +554896486699) **já em `status=disconnected`** com `last_health_message="reconciler: instance_not_found no daemon — re-parear"` (reconciler do app já tinha detectado antes do meu diagnóstico).

Claude executou DELETE direto em `whatsapp_baileys_auth_state` (purgou 1308+3018 rows das 2 instances). **Dano funcional: ZERO** — creds já eram inválidas (WhatsApp tinha encerrado sessões anyway). Daemon só vai parar de tentar reconectar em loop.

## Estado atual no DB

| Tabela | Estado |
|---|---|
| `channels.id=8` (Jana) | `status=setup`, `health=disconnected`, **preservado** |
| `channels.id=10` (Suporte) | `status=setup`, `health=disconnected`, **preservado** |
| `whatsapp_baileys_auth_state` | **0 rows** (limpa) |

## Critério de done

- [ ] Wagner abre UI `/atendimento/channels` (ou caminho equivalente atual)
- [ ] Clica "parear" no channel Jana (id=8) → escaneia QR no celular do +554888782087
- [ ] `channels.id=8.status` muda pra `active` + `health=healthy`
- [ ] Repete pro Suporte (id=10) com celular do +554896486699
- [ ] `whatsapp:channels-reconcile` no próximo cron 5min confirma sync

## Lição pra próxima vez (Claude)

❌ Errado (o que eu fiz): `DELETE FROM whatsapp_baileys_auth_state WHERE instance_id='ch-...'` via mysql cli ad-hoc.

✅ Canônico: `php artisan whatsapp:channels-reconcile --purge-orphan-auth` (comando idempotente já versionado, com audit log, dry-run support, multi-tenant scope).

Regra documentada no source de `WhatsappAuthStateDriftCheckCommand.php`:
> "**NUNCA delete automático** — apenas detecta + loga. Operador decide se purgar via `whatsapp:channels-reconcile --purge-orphan-auth` ou tinker manual. Regra Wagner Tier 0: 'nunca perca mensagem'."

Violei REGRA PRIMÁRIA Tier 0 IRREVOGÁVEL "mexeu, registra" — fiz DDL/DML direto em prod sem comando artisan idempotente versionado. Próxima vez: SEMPRE `php artisan list | grep whatsapp` antes de SQL direto em tabelas do módulo.

## Pré-flight Wagner pulou (eu)

- [ ] Ler `memory/requisitos/Whatsapp/SPEC.md` antes de mexer
- [ ] Ler RUNBOOK Whatsapp (`memory/requisitos/Whatsapp/runbooks/baileys-troubleshoot-ban.md`)
- [ ] `php artisan list | grep whatsapp` pra ver comandos canônicos disponíveis
- [ ] Usar tabela `channels` (canônica) em vez de `whatsapp_business_phones` (deprecated)

**Refs:** Sessão CT 100 audit 2026-05-15 22:30 BRT · container `whatsapp-baileys` healthy · comandos canônicos relacionados: `whatsapp:channels-reconcile` (every 5min), `whatsapp:auth-state-drift-check` (daily 03:00), `whatsapp:health-probe-channels` (daily 03:30) · cron auto-recovery: 5 schedules ativos em Modules/Whatsapp/Console

### US-WA-091 · Remover legacy /whatsapp/conversations (URL deprecation)

**Implementado em:** `Modules/Whatsapp/Routes/web.php` · `Modules/Whatsapp/Tests/Feature/LegacyConversationsRemovedTest.php` · verificado@dd3ed7c (2026-07-01) — rotas `/whatsapp/conversations*` removidas; `/atendimento` é o caminho único

> owner: wagner · sprint: CYCLE-06 · priority: p2 · estimate: 1h · **status: done** (PR #590) · type: cleanup

Remoção formal das rotas legacy `/whatsapp/conversations*` (Cockpit pattern V1). Schema legacy `whatsapp_conversations`/`whatsapp_messages` continua existindo no DB pra histórico (2 conversas de teste biz=1), mas sem UI. Webhooks Z-API/Meta legacy seguem populando schema antigo até refactor drivers pro Channel polimórfico (PR seguinte). `/atendimento/inbox` (ADR 0135) é o único caminho UI.

**Refs:** PR #590

### US-WA-093 · LID resolution custom + backfill (workaround pré-Baileys 7.x)

**Implementado em:** `Modules/Whatsapp/Services/Contacts/LidPhoneResolver.php` · `Modules/Whatsapp/Entities/LidPhoneMap.php` · `Modules/Whatsapp/Console/Commands/LidBackfillCommand.php` · `Modules/Whatsapp/Database/Migrations/2026_05_12_210000_create_whatsapp_lid_pn_map_table.php` · `Modules/Whatsapp/Tests/Feature/LidBackfillCommandTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: CYCLE-07 · priority: p1 · estimate: 6h · **status: done** (PRs #696 + #698) · type: critical
> evolved_by: PR4 stub Cloud API (já no SPEC §14.2)

Bug "1 LID @lid ≠ 1 pessoa" no Baileys 6.7.x (issues #1554, #1605, #1832, #2030, #2263) gerou cross-contact garantido em alguma janela. Mitigation oimpresso custom: tabela `whatsapp_lid_pn_map` + Service `LidPhoneResolver` + cache Redis 24h + command CLI `whatsapp:lid-backfill` pra mapear retroativamente + UI badge "@lid não resolvido". **Diferencial único** — nenhum concorrente faz (esperam Baileys 7.x). PR4 (SPEC §14.2) prepara migração Cloud API que resolve nativamente via BSUID.

**Refs:** PRs #696 + #698 · session [2026-05-15-estudo-whatsapp-protocol-vs-oimpresso.md](../../sessions/2026-05-15-estudo-whatsapp-protocol-vs-oimpresso.md) · ADR [0146](../../decisions/0146-contact-lid-canonico-pk-refactor.md) (feature-wish PK refactor quando username GA)

### US-WA-094 · Anti-cross-contact P0 (incident 2026-05-14)

**Implementado em:** `Modules/Whatsapp/Services/Contacts/ConversationContactLinker.php` · `Modules/Whatsapp/Services/Contacts/LidPhoneResolver.php` · `Modules/Whatsapp/Services/Webhook/MessagePersister.php` · `Modules/Whatsapp/Tests/Feature/LidCrossContactIncidentP0Test.php` · `Modules/Whatsapp/Tests/Feature/IncidentCrossContact20260514E2ERegressionTest.php` · verificado@dd3ed7c (2026-07-01) — schema 3-identifiers (lid+phone_e164+bsuid) defense-in-depth

> owner: wagner · priority: p0 · estimate: 3h · **status: done** (PRs #854..#858, #863, #864, #866) · type: critical-incident

3 falhas combinadas detectadas no incident 2026-05-14 (re-pareamento Baileys 6.7.9): (1) `ConversationContactLinker` fuzzy LIKE tail4 → suffix-8 mais estrito + Pest, (2) `LidPhoneResolver::record(source=manual)` aceitava sem evidência webhook prévia → bloqueio + Pest, (3) `MessagePersister` não consultava resolver no path history-sync → consulta agora. 7 Pest regression (`LidCrossContactIncidentP0Test`) + 10 testes convention/E2E (PR #864) anti-regressão. Schema 3-identifiers (lid + phone_e164 + bsuid) PR #855 como defense-in-depth definitiva. **Diferencial único** — concorrentes BR não fazem schema 3-IDs.

**Refs:** 8 PRs maratona 2026-05-14/15 · session [2026-05-14-whatsapp-incident-inbox-lid-cross-contact.md](../../sessions/2026-05-14-whatsapp-incident-inbox-lid-cross-contact.md) · handoff [0030](../../handoffs/2026-05-15-0030-whatsapp-incident-anti-cross-contact-p0.md) + [0700](../../handoffs/2026-05-15-0700-whatsapp-maratona-fechamento-8prs-baileys7x-deploy-hostinger.md)

### US-WA-095 · Caixa Unificada v4 redesign (em F1 PLAN)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/CaixaUnificadaController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationThreadV4.tsx` · `memory/requisitos/Whatsapp/RUNBOOK-inbox-caixa-unificada-v4.md` · `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` · verificado@dd3ed7c (2026-07-01) — tela V4 viva em `/atendimento/caixa-unificada` (12 sub-componentes)

> owner: wagner · sprint: CYCLE-08 · priority: p2 · estimate: 7-9h IA-pair · **status: done** (F1 RUNBOOK done, F2 BACKEND done, F3 FRONTEND aguarda) · type: redesign

Reskin visual do Inbox `/atendimento/inbox` pra bater identidade da Caixa Unificada v4 do handoff Claude Design 2026-05-15. **Zero migration, zero backend novo** — 2 props derivadas read-only no Controller (`queues` config static + heurística tag→fila). 12 sub-componentes redesenhados em 3 waves paralelizáveis F3 (filtros topo / lista+items / thread+composer+sidebar). Canary biz=164 Martinho Caçambas (NÃO biz=4 ROTA LIVRE).

**Refs:** [RUNBOOK-inbox-caixa-unificada-v4.md](RUNBOOK-inbox-caixa-unificada-v4.md) · F2 done (config + Controller + 7 Pest verde 2026-05-15)

---

## Caixa Unificada V4 — gaps próximo PR (handoff Wagner 2026-05-15)

> Cadastradas a partir dos TODOs inline da faixa US-WA na centena 300 no protótipo canônico
> [prototipo-ui/cowork/Wagner/inbox-page.jsx](../../../prototipo-ui/cowork/Wagner/inbox-page.jsx).
> **Regra anti-pattern M-AP-1 (LICOES_F3 §1):** NÃO inventar Service novo
> sem antes ler Models/DataController/Service existentes — comparar com
> InboxController + ConversationSidebar legacy e reusar onde puder.

### US-WA-301 · Filas DB + drawer config (label/hue/sla/dist/members/trigger_tags)

**Implementado em:** `Modules/Whatsapp/Entities/WhatsappQueue.php` · `Modules/Whatsapp/Http/Controllers/Admin/QueuesController.php` · `Modules/Whatsapp/Database/Migrations/2026_06_10_000001_create_whatsapp_queues_table.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/QueuesSheet.tsx` · `Modules/Whatsapp/Tests/Feature/InboxQueueDerivationTest.php` · verificado@dd3ed7c (2026-07-01)

> owner: wagner · sprint: TBD · priority: p1 · estimate: 4-6h IA-pair · status: done · type: backend+ui

Hoje filas vêm de `config('whatsapp.queues')` estático (Comercial · Financeiro). Migração pra tabela `whatsapp_queues` + painel admin pra criar/editar fila com: label, hue OKLCH, sla (minutes), distribuição (round-robin/sticky/manual), members[] (operadores autorizados), trigger_tags[] (tags que derivam a conv pra essa fila).

**AC:**
- Migration `whatsapp_queues` + `whatsapp_queue_members` (pivot user_id × queue_id)
- Drawer config `/atendimento/filas` (CRUD + reordenação + dist mode)
- `deriveQueueFromTags()` consulta DB em vez de config quando schema novo populado
- Pest cross-tenant biz=1 vs biz=99 + fila default Vendas

**Anti-padrões M-AP:** não inventar `QueueRouter` Service — reusar heurística tag→fila atual e SÓ adicionar DB como source-of-truth.

### US-WA-302 · Assignee picker no Contexto (select operators ativos)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ContextSidebarV4.tsx` · verificado@dd3ed7c (2026-07-01) — `InboxController@assign` + rota PATCH `/inbox/{id}/assign` (Tier 0 valida mesmo business)

> owner: wagner · sprint: TBD · priority: p1 · estimate: 2-3h IA-pair · status: done · type: ui

Dropdown no card "Atribuído" da sidebar pra atribuir conv a operador específico. Reusa `assigned_user_id` nullable já existente em `conversations`. Lista operadores `whatsapp.access` permission + active.

**AC:**
- `<select>` operators carregado via `Inertia::defer()` no Controller
- PATCH `/atendimento/inbox/{id}` aceita `assigned_user_id: int|null`
- Highlight quando própria conv (badge "Minha")
- Filtro tab `assigned` (já existente PR #912) sincroniza

**Anti-padrões:** não criar `AssigneeService` — usar `Conversation::update(['assigned_user_id' => ...])` direto.

### US-WA-303 · Slash macros inline + Templates picker inline no composer

**Implementado em:** `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ComposerV4.tsx` · `resources/js/Pages/Whatsapp/_components/TemplatePicker.tsx` · `Modules/Whatsapp/Http/Controllers/Admin/MacrosController.php` · verificado@dd3ed7c (2026-07-01) — slash `/macros` autocomplete inline + apply via `atendimento.inbox.apply_macro`

> owner: wagner · sprint: TBD · priority: p1 · estimate: 3-4h IA-pair · status: done · type: ui

Composer V4 ganha:
- **Slash `/macros`** — autocomplete inline ao digitar `/` (já prototipado em `om-slash-pop` no .jsx). Reusa `MacrosController::list` legacy.
- **Templates picker inline** — substitui dropdown atual "Templates" do topnav (Jana + HSM). Mostra preview + variáveis preenchíveis.

**AC:**
- `<Popover>` com lista de macros filtrada por substring após `/`
- Tab/Enter completa macro → inline no textarea
- Templates HSM picker reusa `TemplatePicker.tsx` legacy + props compat
- Atalho `⌘T` abre Templates picker

**Anti-padrões:** reusar `Pages/Whatsapp/_components/TemplatePicker.tsx` — não duplicar.

### US-WA-304 · Drawer "Canais e contas" agrupado por type (vs link /canais)

**Implementado em:** `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ChannelsDrawer.tsx` · verificado@dd3ed7c (2026-07-01) — drawer lateral reusa payload `availableChannels`/`availableAccounts` do CaixaUnificadaController

> owner: wagner · sprint: TBD · priority: p2 · estimate: 2-3h IA-pair · status: done · type: ui

Topnav direita "Canais" hoje linka pra `/atendimento/canais` (página completa). UX prevê drawer in-place mostrando canais agrupados por type (WhatsApp 3 / Instagram 1 / etc) + status health + count conversas + botão "Adicionar novo canal".

**AC:**
- Sheet/Drawer shadcn lateral direita
- Reuso payload `availableChannels` + `availableAccounts` já carregado
- Botão "Gerenciar canais" linka pra `/atendimento/canais` (escape hatch)

**Anti-padrões:** não duplicar query — ler do Inertia::defer existente.

### US-WA-305 · Mover conversa entre filas (override manual da heurística tag→fila)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Database/Migrations/2026_06_10_000002_add_queue_override_to_conversations.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ContextSidebarV4.tsx` · verificado@dd3ed7c (2026-07-01) — `InboxController@moveQueue` + rota PATCH `/inbox/{id}/queue` (ADR 0267)

> owner: wagner · sprint: TBD · priority: p2 · estimate: 2h IA-pair · status: done · type: backend+ui

Hoje fila vem da heurística tag → fila (read-only). Mover manual = adicionar coluna `assigned_queue_slug` nullable na `conversations` que overrida a heurística.

**AC:**
- Migration `add_assigned_queue_slug_to_conversations`
- PATCH endpoint aceita `assigned_queue_slug: string|null`
- `deriveQueueFromTags()` retorna `assigned_queue_slug` se não-null, senão heurística
- UI dropdown no Contexto "Fila" com botão "Resetar pra automática"

### US-WA-306 · Broadcast cross-canal real (janela 24h Meta + opt-in LGPD)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Http/Controllers/Admin/BroadcastController.php` · `Modules/Whatsapp/Entities/WhatsappBroadcast.php` · `Modules/Whatsapp/Database/Migrations/2026_06_10_000003_create_whatsapp_broadcasts_table.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/BroadcastSheet.tsx` · verificado@dd3ed7c (2026-07-01) — Fase 1 pre-flight (opt-in LGPD + janela 24h) + draft auditável (ADR 0268); disparo em massa é fase 2 (gate [W])

> owner: wagner · sprint: TBD · priority: p2 · estimate: 6-8h IA-pair · type: backend+ui

Disparar mensagem template (Meta HSM ou Baileys freeform) pra N contatos com 1 click. Pre-flight: contagem destinatários + filtro 24h Meta + opt-in LGPD + dry-run preview.

**AC:**
- Job `DispatchBroadcastJob` com queue dedicada
- Schema `whatsapp_broadcasts` + `whatsapp_broadcast_recipients` (pivot)
- UI wizard 3-step (Audience → Template → Confirm)
- Bloquear contatos sem opt-in (LGPD Art. 7º consentimento)
- Métricas: delivered / read / replied / failed

**Anti-padrões:** não criar `Service` antes de mapear LGPD/janela 24h regras — começar com Job + Job dispatcher.

### US-WA-307 · + Nova conversa (ContactPickerModal + template inicial + novo channel)

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/InboxController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/NewConversationDialog.tsx` · `resources/js/Pages/Whatsapp/_components/ContactPickerModal.tsx` · verificado@dd3ed7c (2026-07-01) — `InboxController@startConversation` (find-or-create + msg inicial) + rota POST `/inbox/conversations`

> owner: wagner · sprint: TBD · priority: p2 · estimate: 3-4h IA-pair · status: done · type: ui

Botão "+ Nova conversa" no topnav direita hoje é placeholder. Implementação:
1. Modal `ContactPickerModal` (já existe — `Pages/Whatsapp/_components/ContactPickerModal.tsx`)
2. Selecionar template HSM inicial (obrigatório fora janela 24h Meta)
3. Selecionar channel/conta destino
4. Criar conversa nova + dispatch primeira mensagem

**AC:**
- Reusar `ContactPickerModal` legacy
- Validar disponibilidade janela 24h por phone
- POST endpoint `/atendimento/inbox/new` cria Conversation + Message inicial
- Redireciona pra thread aberta após sucesso

**Anti-padrões:** **NÃO** inventar `StartConversationService` antes de checar `InboxController::send` flow — reusar pattern de envio + criar Conversation row.

### US-WA-311 · Triagem automática no inbox — score + prioridade P1-P4 pro operador (L1)

**Implementado em:** _pendente_ — backlog off-CYCLE-08: `TriageService` (Modules/Jana) + listener `TriageOnInbound` (Modules/Whatsapp) + flag `copiloto.triage.inbox_enabled` não construídos

> owner: wagner · sprint: TBD · priority: p2 · estimate: 12h IA-pair · status: backlog · type: story

parent_plan=plano-atendimento-automatico (etapa E2, maior ROI — [ADR 0294](../../decisions/0294-metodo-dual-track-shapeup-catraca.md)). Triagem **L1** ao chegar conversa: `TriageService` (Modules/Jana, porta runtime do skill `ticket-triage`) gera score 0-100 + prioridade P1-P4 + sugestão de ação; listener `TriageOnInbound` (Modules/Whatsapp) na 1ª inbound; persiste como tag P1-P4 (`whatsapp_tags`) + badge na Caixa Unificada (ordenar fila). L1 = analisa, **NÃO** responde/atribui/resolve.

**AC:**
- Conversa nova recebe prioridade + score + sugestão em < 5s do inbound.
- L1: triagem só anota; não atribui, não responde, não resolve.
- PII redigida antes da chamada LLM e em qualquer log (vetor `inbound_preview`).
- Tier 0: `TriageService` + listener filtram `business_id`; teste cross-tenant não vaza.
- Re-triagem idempotente; falha do LLM → fila sem prioridade (degradado), nunca trava o inbound.
- Flag `copiloto.triage.inbox_enabled` (default off) → canary biz=4 (ROTA LIVRE).
- Testes Pest R-WA-TRIAGE-001..007 + cross-tenant; eval advisory `triage-gold-set.json`.

**Refs:** AC completos em [PLANO-ATENDIMENTO-AUTOMATICO.md](./PLANO-ATENDIMENTO-AUTOMATICO.md) §5. **NOTA:** off-CYCLE-08 (cycle ativo = receita/carteira legacy) — backlog até atendimento virar prioridade de cycle.

**Anti-padrões:** cérebro de IA mora em Modules/Jana; inbox (listener/badge) em Modules/Whatsapp. **NÃO** reusar o ADS PolicyEngine como guardrail conversacional (é firewall de ações de código, não de respostas).

### US-WA-315 · Fechar gaps #6 nonce / #9 failover / #10 circuit-breaker (channel-reliability whatsmeow)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Database/Migrations/2026_05_14_020001_create_webhook_nonces_table.php` · `Modules/Whatsapp/Console/Commands/CleanupWebhookNoncesCommand.php` · `Modules/Whatsapp/Tests/Feature/WebhookReplayProtectionTest.php` · verificado@dd3ed7c (2026-07-01) — #6 nonce/dedup (webhook replay protection) presente; #9 failover de canal + #10 circuit-breaker no daemon ainda abertos

> owner: — · priority: p0 · estimate: 8h · type: story
> blocked_by: —
> parent_plan: whatsapp-channel-reliability-roadmap

**Iniciativa-plano perdida** recuperada pro backlog (triagem 2026-06-20 · run wf_1bfbefba).
labels: `plano-perdido`, `backlog-2026-06-20`

**Sinal (ADR 0105 · P0 confiabilidade):** 7/10 gaps do channel-reliability fechados (probe #3055 nesta sessão). Restam #6 nonce/dedup-key, #9 failover, #10 circuit-breaker. Relacionado ADR 0288.
**Dedup:** distinto de US-WA-058/059 (inbox omnichannel) e US-WA-078/079 (banDetector/SIGTERM).

**DoD:**
- #6: design da dedup-key (nonce) + impl.
- #9: failover de canal.
- #10: circuit-breaker no daemon.
- Testes de reliability.

**Fonte:** memory/requisitos/_processo/BATCH-BACKLOG-34-2026-06-20.md (§Aprovação [W] 2026-06-20)

### US-WA-316 · Customer 360 sidebar + inferência IA (ondas 2-5 voz-cliente)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Entities/CustomerMemory.php` · `Modules/Whatsapp/Services/CustomerMemory/CustomerMemoryRebuilder.php` · `resources/js/Pages/Whatsapp/_components/CustomerMemoryBlock.tsx` · `Modules/Whatsapp/Http/Controllers/Api/CustomerProfileController.php` · verificado@dd3ed7c (2026-07-01) — onda 1 (customer_memory + sidebar Customer 360) shipada; inferência IA (ondas 2-5) aberta

> owner: — · priority: p1 · estimate: 12h · type: story
> blocked_by: —
> parent_plan: voz-cliente-5-ondas

**Iniciativa-plano perdida** recuperada pro backlog (triagem 2026-06-20 · run wf_1bfbefba).
labels: `plano-perdido`, `backlog-2026-06-20`

**Sinal (ADR 0105):** `customer_memory` shipou (onda 1). Ondas 2-5 abertas: Customer 360 sidebar + inferência IA.
**⚠️ Dedup parcial:** `customer-360-sidebar` aparece como *done* na triagem — confirmar o que de fato resta antes de escopar.

**DoD:**
- Sidebar Customer 360 (consolidado por contato).
- Inferência IA sobre o histórico.
- Validar overlap com customer_memory já shipado.

**Fonte:** memory/requisitos/_processo/BATCH-BACKLOG-34-2026-06-20.md (§Aprovação [W] 2026-06-20)

### US-WA-317 · VoC: ContactProfile acumulativo (Gap#3) + auto-tag IA + dashboard (Gap#4)

**Implementado em:** _parcial_ · `Modules/Whatsapp/Entities/ClientFeedback.php` · `Modules/Whatsapp/Services/FeedbackIndexGenerator.php` · `Modules/Whatsapp/Http/Controllers/Admin/ClientFeedbackController.php` · verificado@dd3ed7c (2026-07-01) — captura VoC + índice de feedback entregues; Gap#3 (ContactProfile acumulativo) + Gap#4 (auto-tag IA + dashboard VoC) ainda abertos

> owner: — · priority: p1 · estimate: 10h · type: story
> blocked_by: —
> parent_plan: voc-omnichannel-gaps

**Iniciativa-plano perdida** recuperada pro backlog (triagem 2026-06-20 · run wf_1bfbefba).
labels: `plano-perdido`, `backlog-2026-06-20`

**Sinal (ADR 0105):** `whatsapp_consent` + `customer_memory` shipparam. Restam Gap#3 (ContactProfile acumulativo) + Gap#4 (auto-tag IA + dashboard VoC).
**Relacionado:** US-WA-316 (voz-cliente ondas 2-5) — coordenar pra não duplicar.

**DoD:**
- ContactProfile acumulativo por contato.
- Auto-tag IA das conversas.
- Dashboard VoC.

**Fonte:** memory/requisitos/_processo/BATCH-BACKLOG-34-2026-06-20.md (§Aprovação [W] 2026-06-20)

### US-WA-318 · DNS de mídia WhatsApp não resolve → ~48k mídias pending desde ~12/jun

**Implementado em:** _parcial_ · `Modules/Whatsapp/Jobs/RetryFailedMediaDownloadsJob.php` · `Modules/Whatsapp/Console/Commands/BackfillMediaDownloadCommand.php` · `Modules/Whatsapp/Console/Commands/ScanMediaDriftCommand.php` · verificado@dd3ed7c (2026-07-01) — worker de drenagem/retry de mídia pending presente; correção do DNS `whatsapp-whatsmeow.oimpresso.com` é infra CT 100 (fora deste repo)

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Origem:** handoff `2026-06-19-0730-decisoes-pendentes-dns-midia-us-309.md` (Decisão 1) — deixado como decisão Wagner; agora autorizado ("faça sim", 2026-06-21).

**Problema:** o endpoint `whatsapp-whatsmeow.oimpresso.com` não resolve (curl exit 6 no CT100) → download de mídia quebrado → backlog de **~48k mídias pending** desde ~12/jun. `US-WA-311` já estava tomado (por isso ficou sem número até agora).

**Acceptance:**
1. DNS de `whatsapp-whatsmeow.oimpresso.com` resolve (registro + verificação no CT100).
2. Worker drena o dead-letter das ~48k mídias pending (idempotente, multi-tenant Tier 0).
3. Reconciliar com os proposals existentes (`whatsapp-fila-inbound-worker-ct100.md` / `whatsapp-ingestao-perda-zero.md`) — esta US é a execução, não duplicar escopo.

Refs: ROADMAP-SDD (sweep do mês)

### US-WA-322 · Campanha por WhatsApp — disparo real com salvaguardas anti-ban (ADR 0268 fase 2)

**Implementado em:** `Modules/Whatsapp/Jobs/DispararBroadcastJob.php` · `Modules/Whatsapp/Jobs/EnviarItemBroadcastJob.php` · `Modules/Whatsapp/Services/Broadcast/PlanoDeDisparo.php` · `Modules/Whatsapp/Database/Migrations/2026_10_26_000001_add_contadores_to_whatsapp_broadcasts.php` · `Modules/Whatsapp/Tests/Feature/BroadcastDisparoContratoTest.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/BroadcastDisparoContratoTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Origem:** lacuna P1 do levantamento de 2026-10-25 (campanha em massa só tinha pré-checagem e rascunho). Fase 2 da US-WA-306 / ADR 0268, destravada por [W] em 2026-10-26.

**Critérios de aceite:**
1. Flag `whatsapp.broadcast.disparo_enabled` (env `WHATSAPP_BROADCAST_DISPARO_ENABLED`) desligada: rascunho fica rascunho.
2. Disparar tira a campanha de `draft` para `dispatching` uma vez só (troca condicional) e agenda um envio por conversa; só texto livre (template HSM fica para canal oficial).
3. Anti-ban: intervalo aleatório entre envios (20–45s), só das 8h às 20h no fuso da empresa, até 200 por dia — 40 enquanto o canal tem menos de 7 dias (aquecimento); o excedente passa ao dia seguinte.
4. No momento do envio, rechecagem: campanha ainda em `dispatching` (cancelada não envia), conversa da empresa e do canal, não bloqueada, contato com `whatsapp_opt_in_at` e sem recusa (`canReceiveWhatsappNotification`). Falhou: conta como `pulado`.
5. Envio pelo mesmo caminho da caixa de entrada (`EnvioDeTextoNoCanal`), mensagem `sender_kind=system`; sem retry automático (evita duplicata).
6. Contadores `total/enviados/falhas/pulados`; campanha vira `done` quando a soma chega ao total.

Ligar em produção é decisão [W]. Botão de disparar/cancelar na tela: US seguinte.

### US-WA-323 · Campanha por WhatsApp — "Salvar e disparar" e cancelar na Caixa Unificada

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/BroadcastController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/BroadcastSheet.tsx` · `Modules/Whatsapp/Tests/Feature/BroadcastDispararEndpointContratoTest.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/BroadcastDispararEndpointContratoTest.php`

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: US-WA-322

**Critérios de aceite:**
1. Botão "Salvar e disparar" no painel de campanha: ligado só com `WHATSAPP_BROADCAST_DISPARO_ENABLED` e texto livre; desligado, diz por quê.
2. `store` com `disparar=true`: flag desligada ou template → recusa sem gravar; canal com campanha em `dispatching` → recusa (uma por vez por canal, para o limite anti-ban valer).
3. Ligada: grava a campanha e agenda `DispararBroadcastJob` (US-WA-322) da própria empresa.
4. `POST /atendimento/broadcast/{id}/cancelar` (`can:whatsapp.send` + acesso ao canal): `dispatching → cancelled`; os envios agendados não saem. Campanha de outra empresa: 404.
5. Contrato da tela: `UC-CXU-19` em `CaixaUnificada/Index.casos.md`.

### US-WA-324 · Bot de atendimento com menu — opção leva à fila, coleta o nome, depois humano

**Implementado em:** `Modules/Whatsapp/Services/BotMenu/MenuDeAtendimento.php` · `Modules/Whatsapp/Listeners/ResponderMenuDeAtendimento.php` · `Modules/Whatsapp/Database/Migrations/2026_10_26_000002_create_whatsapp_bot_menu_tables.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/BotMenuAtendimentoContratoTest.php`

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —
> parent_plan: plano-atendimento-automatico

**Origem:** lacuna P1 do levantamento de 2026-10-25 (bot com menu e coleta de dados). Etapa E4 do [PLANO-ATENDIMENTO-AUTOMATICO](PLANO-ATENDIMENTO-AUTOMATICO.md), adiada em 2026-06-20 e destravada por [W] em 2026-10-26 — como menu de regras, sem IA respondendo o cliente.

**Critérios de aceite:**
1. Flag `whatsapp.bot_menu.enabled` (env `WHATSAPP_BOT_MENU_ENABLED`) desligada, ou canal sem menu ativo: o bot não responde.
2. Primeira mensagem do cliente (ou depois de 12h parada): saudação + opções numeradas.
3. Opção válida: põe a conversa na fila da opção (`queue_override`, só se a fila existe na empresa) e responde; se o menu pede e a conversa não tem cliente cadastrado, pergunta o nome e grava em `contact_name`.
4. Resposta inválida repete o menu uma vez; na segunda, avisa que vai passar a um atendente e para.
5. Nunca responde a conversa com atendente, bloqueada, mensagem da importação de histórico ou com mais de 10 minutos, nem mensagem que não é texto. Menu de outra empresa não vale (Tier 0).
6. Falha no envio: a conversa segue na fila humana (princípio 8).

Ligar em produção é decisão [W]. Tela para configurar o menu do canal: US seguinte.

### US-WA-327 · Tela de configurar o menu do bot por canal

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/BotMenuController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/BotMenuTab.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/Show.tsx`

**Testado em:** `Modules/Whatsapp/Tests/Feature/BotMenuConfigContratoTest.php`

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: US-WA-324

**Critérios de aceite:**
1. Aba "Menu do bot" em `/atendimento/canais/{id}` (permissão `whatsapp.settings.manage`): liga/desliga, saudação, até 9 opções (número, rótulo, fila da empresa, resposta) e "perguntar o nome".
2. `PUT /atendimento/canais/{id}/menu-bot` grava um menu por canal (salvar de novo atualiza); canal de outra empresa → 404; fila de outra empresa e número repetido → recusados.
3. O que a tela grava é o que o `MenuDeAtendimento` (US-WA-324) lê.
4. Com a flag do sistema desligada, a aba avisa que o menu só responde depois de ligado.
### US-WA-319 · Notificador reutilizável de aviso automático ao cliente por WhatsApp (texto + anexo)

**Implementado em:** `Modules/Whatsapp/Services/Notify/NotificadorClienteWhatsapp.php` · `Modules/Whatsapp/Services/Notify/ResultadoNotificacao.php` · `Modules/Whatsapp/Jobs/DespacharMensagemDoSistemaJob.php` · `Modules/Whatsapp/Tests/Feature/NotificadorClienteWhatsappContratoTest.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/NotificadorClienteWhatsappContratoTest.php`

> owner: — · priority: p0 · estimate: 4h · type: story
> blocked_by: —

**Origem:** lacuna P0 do levantamento de concorrência de 2026-10-25 — `NotificationUtil::autoSendNotification` com `auto_send_wa_notif` só gera link `wa.me` para alguém clicar; cada módulo que avisa pela API (`NotifyRepairCustomer`, `NotifyInstalacaoCvCustomer`) repete as próprias travas. Consumidores previstos: aviso de venda/pagamento do núcleo (próxima US) e régua de cobrança do Financeiro.

**Critérios de aceite:**
1. Enfileira a mensagem pela API, sem clique humano, na conversa do cliente no canal (reaproveita por cliente ou número; senão cria), `sender_kind=system`; o envio ao daemon vai para a fila (`DespacharMensagemDoSistemaJob`), uma vez só.
2. Canal = schema omnichannel (`channels`), o vivo em produção (medido 2026-10-26: 0 linhas em `whatsapp_business_phones`, 2 canais whatsmeow). `billing` prefere `handles_billing`, com fallback em `handles_outbound_default`; `outbound_default` usa o de saída. Canal caído (`disconnected`/`banned`), inativo ou de outra empresa não serve.
3. Contato só da mesma empresa (Tier 0, ADR 0093); celular sem DDI ganha 55.
4. LGPD: `Contact::canReceiveWhatsappNotification()` falso bloqueia; null permite. Sem celular não envia.
5. Os canais vivos só enviam texto: anexos (URL absoluta, `document`|`image`) viram links no fim da mensagem.
6. Nunca lança por falta de pré-condição: devolve o motivo (`enviado`, `sem_numero_configurado`, `contato_nao_encontrado`, `recusou_whatsapp`, `sem_celular`). Anexo ou evento inválido é erro de quem chamou (exceção).
7. A fila só recebe a mensagem depois que a transação de quem chamou é gravada; desfeita, nada sai.
8. Na hora do envio, o job confere de novo a recusa do cliente e a trava do envio automático. Barrado: `failed` com o motivo, sem chamar o WhatsApp. Código pedido pela própria pessoa, aviso ao dono e exceções da trava continuam saindo.
9. Dois trabalhadores com a mesma mensagem fazem um envio: o job reserva a linha antes, com id fixo no provedor.
10. O contrato devolve `mensagem_id`, e o desfecho (saiu ou não, com motivo) sai em `App\Events\MensagemDoSistemaResolvida`. O motor da Forja usa os dois para separar na fila, enviada e falhou.

### US-WA-320 · Aviso de venda do núcleo enviado pela API do WhatsApp em vez de link (flag)

**Implementado em:** `app/Utils/NotificationUtil.php` · `Modules/Whatsapp/Config/config.php` · `Modules/Whatsapp/Tests/Feature/AvisoVendaWhatsappApiContratoTest.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/AvisoVendaWhatsappApiContratoTest.php`

> owner: — · priority: p0 · estimate: 3h · type: story
> blocked_by: US-WA-319

**Origem:** lacuna P0 do levantamento de 2026-10-25 — `NotificationUtil.php` com `auto_send_wa_notif` só gerava link `wa.me` para o atendente clicar. Chamadores medidos em 2026-10-26: todos com `new_sale` (`SellPosController` ×4, `RecurringInvoice`, `RegistrarVendaRapida`, API `Connector`).

**Critérios de aceite:**
1. Flag `whatsapp.aviso_automatico.enabled` (env `WHATSAPP_AVISO_AUTOMATICO_ENABLED`) desligada: comportamento de sempre, link `wa.me`, nada pela API.
2. Ligada: o texto do modelo vai pela API via `NotificadorClienteWhatsapp` (US-WA-319) e o link não é devolvido; registra `whatsapp_notification_sent` na atividade.
3. Ligada e o cliente recusou WhatsApp (LGPD): nem API nem link.
4. Ligada e sem número/contato/celular, ou erro inesperado: volta ao link manual.
5. `payment_received`/`payment_reminder` usam o número de cobrança; o resto, o de saída padrão.

Ligar em produção é decisão [W].

### US-WA-321 · NF-e autorizada manda a DANFE ao cliente por WhatsApp (anexo por link assinado)

**Implementado em:** `Modules/Whatsapp/Listeners/EnviarDanfePorWhatsapp.php` · `Modules/NfeBrasil/Http/Controllers/DanfePublicaController.php` · `Modules/Whatsapp/Tests/Feature/DanfePorWhatsappContratoTest.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/DanfePorWhatsappContratoTest.php`

> owner: — · priority: p0 · estimate: 3h · type: story
> blocked_by: US-WA-319

**Origem:** lacuna P0 do levantamento de 2026-10-25 (aviso por WhatsApp com anexo de NF-e). Par do `EnviarDanfePorEmail` (US-NFE-044) pelo outro canal.

**Critérios de aceite:**
1. Flag `whatsapp.aviso_automatico.danfe_enabled` (env `WHATSAPP_AVISO_DANFE_ENABLED`) desligada: nada sai.
2. Ligada: ao `NFeAutorizada`, o cliente da venda (`transactions.contact_id`, mesma empresa) recebe texto + link assinado da DANFE pelo `NotificadorClienteWhatsapp` (US-WA-319, com LGPD e canal; os canais vivos só enviam texto).
3. Emissão sem venda ou não autorizada: não avisa.
4. Rota `nfe-brasil.danfe-publica` (GET `/nfe-brasil/danfe/{business}/{emissao}`): só com assinatura válida (7 dias no link gerado); sem assinatura ou adulterada → 403; emissão de outra empresa ou não autorizada → 404.

Ligar em produção é decisão [W].

### US-WA-325 · Avisos de OS pronta e de instalação saem pelo canal vivo (notificador)

**Implementado em:** `Modules/Whatsapp/Listeners/NotifyRepairCustomer.php` · `Modules/Whatsapp/Listeners/NotifyInstalacaoCvCustomer.php` · `Modules/Whatsapp/Services/Notify/NotificadorClienteWhatsapp.php`

**Testado em:** `Modules/Repair/Tests/Feature/ClienteAcompanhaStatusContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/InstalacaoAvisoClienteContratoTest.php`

> owner: — · priority: p0 · estimate: 3h · type: story
> blocked_by: US-WA-319

**Origem:** medido em produção em 2026-10-26 — `whatsapp_business_phones` tem 0 linhas; os canais vivos são `channels` whatsmeow. Os avisos de OS pronta/aguardando peça (US-WA-004) e de instalação agendada (US-COMVIS-007) resolviam número por aquela tabela e **nunca saíam**. Item "OS pronta" do P0 do levantamento de 2026-10-25.

**Critérios de aceite:**
1. Status de OS com marca `ready`/`waiting_parts` → texto "Sua OS nº N está pronta para retirada" / "está aguardando peça" pelo `NotificadorClienteWhatsapp`, evento `repair_status` (canal com `handles_repair_status`, senão o de saída padrão).
2. Instalação agendada → mesmo texto de antes (OS, dia e hora; sem instalador nem veículo) pelo notificador, evento `outbound_default`.
3. Travas do notificador valem nos dois: cliente da mesma empresa, opt-out LGPD, celular, canal no ar.
4. O teste `NotifyRepairCustomerTest` (schema sintético, só rodava em sqlite e não estava em lane nenhuma) sai; o contrato fica com `ClienteAcompanhaStatusContratoTest` e `InstalacaoAvisoClienteContratoTest`, que rodam no MySQL da lane `verticais-pest`.

### US-WA-326 · Régua de relacionamento por WhatsApp — aniversário e recompra

**Implementado em:** `Modules/Whatsapp/Services/Regua/ReguaDeRelacionamento.php` · `Modules/Whatsapp/Console/Commands/ReguaRelacionamentoCommand.php` · `Modules/Whatsapp/Database/Migrations/2026_10_26_000003_create_whatsapp_regua_relacionamento_tables.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/ReguaRelacionamentoContratoTest.php`

> owner: — · priority: p2 · estimate: 6h · type: story
> blocked_by: US-WA-319

**Origem:** lacuna P2 do levantamento de 2026-10-25 (régua de aniversário e recompra, ausente fora do CRM antigo); destravada por [W] em 2026-10-26.

**Critérios de aceite:**
1. Flag `whatsapp.regua_relacionamento.enabled` (env `WHATSAPP_REGUA_RELACIONAMENTO_ENABLED`) desligada, ou régua da empresa inativa: nada sai.
2. Aniversário: cliente com `aniversario_mmdd` do dia (sem ele, mês/dia de `dob`); uma vez por ano.
3. Recompra: última venda final do cliente há exatamente `dias_sem_compra` dias; uma vez por última compra; quem comprou depois sai da régua.
4. Marketing: só cliente com opt-in de marketing (`whatsapp_opt_in_at`, ADR 0268); o notificador ainda confere a recusa de WhatsApp, o celular e o canal.
5. Anti-ban: envios espaçados 20–45s pela fila (agendados, não em rajada) e no máximo 150 por empresa e régua por dia.
6. Rodar de novo no mesmo dia não repete (`whatsapp_regua_envios`, chave única por empresa, tipo, cliente e ocasião). Cron diário 10h BRT em produção.

Ligar em produção é decisão [W]. Tela para a empresa configurar texto e liga/desliga: US seguinte.

### US-WA-328 · Tela de configurar a régua de relacionamento da empresa

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/ReguaRelacionamentoController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/_components/ReguaRelacionamentoCard.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/JanaTemplates.tsx`

**Testado em:** `Modules/Whatsapp/Tests/Feature/ReguaRelacionamentoConfigContratoTest.php`

> owner: — · priority: p2 · estimate: 3h · type: story
> blocked_by: US-WA-326

**Critérios de aceite:**
1. Card "Régua de relacionamento" em `/atendimento/canais/jana-templates` (permissão `whatsapp.settings.manage`): aniversário e recompra, cada um com liga/desliga e mensagem (`{nome}` = primeiro nome); recompra com dias depois da última compra (7–365).
2. `PUT /atendimento/canais/regua-relacionamento` grava uma linha por empresa e tipo (salvar de novo atualiza), só da empresa da sessão.
3. Com a flag do sistema desligada, o card avisa que as mensagens só saem depois de ligada.

### US-WA-329 · Instagram Direct, Messenger e e-mail na mesma Caixa Unificada

**Implementado em:** `Modules/Whatsapp/Services/Canais/RecebimentoNoCanal.php` · `Modules/Whatsapp/Services/Canais/NormalizadorMetaGraph.php` · `Modules/Whatsapp/Services/Canais/MensagemRecebida.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/RecebimentoOmnicanalContratoTest.php`

> owner: — · priority: p2 · estimate: 8h · type: story
> origem: lacuna P2 do programa de lacunas (destravada por [W] 2026-10-27, "pode destravar todos") · ADR 0135 Fase 1/2

Conversa de Instagram Direct, Messenger e e-mail entra na Caixa Unificada que já existe — mesma tabela
`conversations`/`messages`, mesma fila e mesmo atendente do WhatsApp. Não há caixa paralela.

**Critérios de aceite:**
1. O recado do cliente vira (ou continua) a conversa do canal, chaveada pelo id do cliente naquele canal (IGSID, PSID ou endereço de e-mail); o 2º recado cai na mesma conversa e não tira o atendente atribuído.
2. Reentrega do provedor não duplica; o eco da conta da empresa entra como saída sem somar não-lida.
3. O mesmo e-mail entregue em duas empresas gera duas conversas, cada uma no seu tenant (`provider_message_id` leva o canal no prefixo).
4. Conversa bloqueada descarta o recado do cliente; evento sem mensagem (leitura, reação) é ignorado.
5. *(fatia 2)* Webhook Meta Graph por canal atrás de flag desligada, assinatura `X-Hub-Signature-256` e verify token do canal.
6. *(fatia 3)* Caixa de e-mail lida por IMAP atrás de flag desligada; resposta pela Caixa sai por SMTP.
7. *(fatia 4)* Chip do canal Instagram aparece ativo na Caixa (hoje o catálogo usa `instagram_dm`, que não casa com `Channel::TYPE_INSTAGRAM`).

**Depende do [W]:** app da Meta com `instagram_manage_messages` + `pages_messaging` aprovados em App Review, e a caixa de e-mail (host, usuário, senha) — sem isso as flags ficam desligadas.

### US-WA-330 · Transcrição de áudio por canal de atendimento, com uso para cobrança

**Implementado em:** `Modules/Whatsapp/Jobs/TranscribeAudioJob.php` · `Modules/Whatsapp/Http/Controllers/Admin/ChannelsController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/TranscricaoAudioCard.tsx`

**Testado em:** `Modules/Whatsapp/Tests/Feature/TranscricaoPorCanalContratoTest.php`

> owner: — · priority: p1 · estimate: 4h · type: story
> origem: decisão [W] 2026-12-11 — "preciso por canal de atendimento. Cada cliente vai pagar pelo uso" e "não misture os módulos"

Quem decide se o áudio recebido vira texto é o canal de atendimento da conversa, não a empresa. A trava por
empresa de saúde (PR C1, ADR 0476) lia o pacote inteiro: a WR2 tem o Fisio só para testar e treinar a equipe e
ficou sem transcrição desde 03/12. Medido em produção em 11/12: 1.049 áudios em 30 dias, zero transcritos.

**Critérios de aceite:**
1. Canal nasce com a transcrição desligada. Em Configuração do canal, "Transcrever áudios" liga e desliga
   (`PATCH /atendimento/canais/{id}/transcricao`, permissão `whatsapp.settings.manage`); ligar pede confirmação
   avisando que o áudio vai ao provedor e que o uso é cobrado. Grava quem mudou e quando.
2. Áudio de conversa de canal ligado é transcrito; de canal desligado, não (nem despacha, nem transcreve job antigo).
   O pacote da empresa (Fisio ou outro módulo de saúde) não interfere.
3. Cada áudio transcrito grava um registro de uso (empresa, canal, mensagem, segundos); retry do job não conta duas vezes.
4. A tela do canal mostra o uso do mês: áudios e minutos. O preço por minuto é decisão do [W] e não mora no git.
5. Canal de outra empresa → 404 (Tier 0, ADR 0093).


### US-WA-331 · Saída padrão do canal, marcada na criação e na edição

**Implementado em:** `Modules/Whatsapp/Http/Controllers/Admin/ChannelsController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/_components/SaidaPadraoCard.tsx` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/Channels/Index.tsx`

**Testado em:** `Modules/Whatsapp/Tests/Feature/SaidaPadraoPorCanalContratoTest.php`

> owner: — · priority: p1 · estimate: 2h · type: story
> origem: decisão [W] 2026-12-15 — opção 1, "consertar a tela"

O aviso da Jana ao dono e os convites saem pelo canal com `handles_outbound_default`. Nenhuma tela marcava
esse campo: o formulário de canal novo não o enviava e não havia edição. Sem ele, o aviso ao dono da empresa 1
não achava por onde sair.

**Critérios de aceite:**
1. No cadastro do canal, a opção "Saída padrão" vem marcada quando a empresa ainda não tem nenhuma; sem a
   opção enviada, o canal nasce padrão se a empresa não tiver outro.
2. Na Configuração do canal, "Saída padrão" liga e desliga (`PATCH /atendimento/canais/{id}/saida-padrao`,
   permissão `whatsapp.settings.manage`).
3. Só um canal por empresa é saída padrão: marcar um desmarca os outros da mesma empresa.
4. Canal de outra empresa → 404, e nada muda nela (Tier 0, ADR 0093).

### US-WA-332 · Conversa ligada ao cliente pelo telefone (DDD + 8 últimos dígitos)

**Implementado em:** `Modules/Whatsapp/Services/Contacts/ConversationContactLinker.php` · `Modules/Whatsapp/Services/Contacts/VinculoClienteDaConversa.php` · `Modules/Whatsapp/Jobs/ProcessIncomingWebhookJob.php` · `Modules/Whatsapp/Http/Controllers/Admin/CaixaUnificadaController.php` · `Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/_components/ConversationThreadV4.tsx` · `Modules/Whatsapp/Console/Commands/AutoLinkConversationContactsCommand.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/ConversaLigadaAoClienteTest.php` · `tests/js/caixa-unificada-cliente-no-cabecalho.test.tsx`

> owner: — · priority: p1 · estimate: 4h · **status: done** (PR #12843) · type: story
> origem: pedido [W] 2026-12-21, a partir do relatório `memory/sessions/2026-12-20-analise-suporte-whatsapp-clientes-delphi.md`

No WhatsMeow a conversa nasce identificada pelo LID e o telefone fica em `phone_e164`. O vínculo da
US-WA-064 procura pelo `customer_external_id` e o job do WhatsMeow nunca o chamava: em 2026-12-21 as 418
conversas do business 1 estavam sem `contact_id` e nenhuma memória de cliente tinha `external_sources`.
Os clientes do Delphi já são contatos com `officeimpresso_codigo`, então o vínculo com o Delphi sai do
próprio contato. Casos de uso: UC-CXU-27, UC-CXU-28 e UC-CXU-29 em
`Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.casos.md`.

**Critérios de aceite:**
1. Mensagem nova (não a do histórico) e abertura da conversa ligam a conversa sem cliente ao contato da
   empresa com o mesmo DDD e os mesmos 8 últimos dígitos; DDD diferente não liga; contato de outra
   empresa não liga (Tier 0, ADR 0093); conversa já ligada não é trocada.
2. O vínculo grava `contact_id` na conversa e na memória do cliente, e uma entrada `officeimpresso` em
   `external_sources` quando o contato veio do Delphi.
3. O cabeçalho da conversa mostra "Cliente: Nome · Delphi código" ou o botão "Vincular cliente"; o
   vínculo à mão atualiza a memória (método `manual`).
4. Backfill por `whatsapp:auto-link-contacts --pelo-telefone` (com `--dry-run`), idempotente; o
   agendamento semanal não usa esse modo. Rodar em produção só com o sim do [W].

### US-WA-334 · O dia a dia do atendimento funciona no canal em uso

**Implementado em:** `Modules/Whatsapp/Jobs/ProcessIncomingWebhookJob.php` · `Modules/Whatsapp/Entities/Conversation.php` · `Modules/Whatsapp/Services/Macros/MacroExecutor.php` · `Modules/Whatsapp/Http/Controllers/Admin/CaixaUnificadaController.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php`

> owner: — · priority: p0 · **status: done** · type: story
> origem: revisão do atendimento de 2026-12-24

Partes do atendimento só funcionavam no canal anterior (Baileys, ADR 0202) e ficaram para trás na troca para o
WhatsMeow (ADR 0204). Casos de uso: UC-CXU-31, UC-CXU-34 e UC-CXU-35 em
`Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.casos.md`.

**Critérios de aceite:**
1. Mensagem do cliente reabre conversa resolvida ou arquivada, na empresa que ligou `reabrir_conversa` ou a distribuição (o e-mail sempre reabre); mensagem da equipe, histórico e reação não.
2. O filtro de fila é aplicado antes da página, com a mesma regra da etiqueta de fila mostrada na conversa.
3. Resposta pronta sai pelo canal da conversa; se não saiu, nada muda na conversa e a tela avisa.

### US-WA-335 · Atendimento e suporte completos, com cada função ligada pela empresa

**Implementado em:** `Modules/Whatsapp/Services/Atendimento` · `Modules/Whatsapp/Services/Recursos/RecursosDoAtendimento.php` · `Modules/Whatsapp/Http/Controllers/Admin/ConversaAtendimentoController.php` · `Modules/Whatsapp/Http/Controllers/Admin/PainelAtendimentoController.php` · `Modules/VozDoCliente/Services/ChamadoPeloAtendimento.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` · `tests/js/caixa-unificada-atendimento-completo.test.tsx` · `tests/Feature/VozDoCliente/CaixaContratoTest.php`

> owner: — · priority: p1 · **status: done** · type: story
> origem: revisão do atendimento de 2026-12-24

Casos de uso: UC-CXU-30 a UC-CXU-94, em `CaixaUnificada/Index.casos.md` e `Painel/Index.casos.md`, e UC-VOZ-41.

**Critérios de aceite:**
1. Função nova nasce desligada em toda empresa e só quem administra o atendimento liga (`business.common_settings`, chave `atendimento_recursos`).
2. Função que manda mensagem a cliente passa também pela trava de envio (`TravaDeEnvioAoCliente`): ligada na empresa, com a trava fechada, nada sai.
3. Conversa, número, contrato, aviso e artigo são sempre de uma empresa só; canal que a pessoa não enxerga não aceita ação.
4. IA respeita o limite da empresa (`LimiteDeIa`), não recebe dado pessoal e só cita artigo aprovado.
5. Nenhuma migração altera dado existente; conversa antiga continua contada pela regra anterior.

### US-WA-333 · Assistente virtual no canal escolhido: quando fala, quando se cala e o que registra

**Implementado em:** `Modules/Whatsapp/Services/BotMenu/AssistenteVirtual.php` · `Modules/Whatsapp/Services/BotMenu/RegistrosDoAssistente.php` · `Modules/Whatsapp/Jobs/ResponderComoAssistenteJob.php` · `Modules/Whatsapp/Listeners/ResponderMenuDeAtendimento.php` · `app/Contracts/Motor/AtendenteDoCliente.php`

**Testado em:** `Modules/Whatsapp/Tests/Feature/AssistenteVirtualContratoTest.php` (lane `whatsapp-pest.yml`)

> owner: — · priority: p2 · estimate: 12h · type: story
> origem: pedido [W] 2026-12-24 (construir desligado; ligar pede outro sim)

Estende o menu da US-WA-324: mesmas guardas e mesmo envio. O que dizer vem do módulo do ramo, pelo contrato
`AtendenteDoCliente`; a Comunicação Visual é a primeira (US-COMVIS-080). Passo a passo em
`memory/requisitos/ComunicacaoVisual/RUNBOOK-robo.md`.

**Critérios de aceite:**
1. Só responde com `robo_whatsapp.enabled`, a função da empresa, o canal escolhido e a trava de envio liberada; com a
   trava ligada a IA nem é chamada. Onde ele cuida, o menu não responde junto.
2. A primeira resposta diz que é um assistente virtual e como chamar uma pessoa ou parar.
3. Não fala em conversa assumida, bloqueada, com mensagem recente da equipe ou com o robô desligado para o contato.
4. Passar para uma pessoa põe a conversa em `awaiting_human` e cala o assistente; arquivo, falha, envio que não saiu,
   limite do dia e limite de IA também terminam assim.
5. PARAR vale até VOLTAR.
6. Mensagens seguidas recebem uma resposta só, e a mesma mensagem nunca é respondida duas vezes.
7. Cada resposta fica em `whatsapp_robo_registros`; nada de outra empresa é lido (Tier 0, ADR 0093).

### US-WA-336 · Daemon reconecta sozinho e não perde entrega pendente quando reinicia

**Implementado em:** _pendente_

> owner: wagner · priority: p1 · estimate: 8h · status: todo · type: story
> origem: auditoria de 2026-12-30, sessão `2026-12-30-whatsapp-client-outdated-9-dias` (achados 3, 4 e 7)

1. Canal `whatsapp_whatsmeow` ativo que a sonda marca como desconectado recebe tentativa de reconexão automática. Hoje a
   sonda só marca; o comando de reconciliação é do driver antigo e não está agendado.
2. Entrega de webhook pendente sobrevive a reinício do daemon. Hoje a retentativa vive em memória (5 tentativas, base de 30 s).
3. Histórico local do daemon ligado nos usuários, para o `whatsapp:whatsmeow-importar-historico` ter de onde ler.
4. Teste: canal desconectado volta sem clique; reinício com entrega pendente não perde mensagem.

### US-WA-337 · Build vencida do daemon aparece na tela e no aviso, com o motivo

**Implementado em:** _pendente_

> owner: wagner · priority: p1 · estimate: 6h · status: todo · type: story
> origem: auditoria de 2026-12-30, sessão `2026-12-30-whatsapp-client-outdated-9-dias` (achado 5; LC-37, candidato b)

1. Quando o daemon recebe `Client outdated`, o botão Conectar diz que a versão do daemon venceu, em vez de `500 failed to Connect`.
2. O aviso de canal caído no sino diz o motivo quando ele é conhecido.
3. Aviso antecipado por idade da build fixada (prazo de revisão do runbook: 60 dias).
4. O healthcheck do container mede a conexão com o WhatsApp, não só a porta.

### US-WA-338 · Segredo do webhook troca por comando e sai dos logs; backup das sessões fora do servidor

**Implementado em:** _pendente_ — código dos itens 1 a 3 pronto em `Modules/Whatsapp/Console/Commands/WhatsmeowSegredoWebhookCommand.php`, `Modules/Whatsapp/Services/Webhook/SegredoDoWebhook.php`, `scripts/infra/whatsmeow-copia-externa.sh` e `scripts/infra/whatsmeow-ensaio-restauracao.sh`; falta executar a troca e instalar a cópia em produção, as duas com o sim do [W], e o item 4

**Testado em:** `Modules/Whatsapp/Tests/Feature/SegredoDoWebhookContratoTest.php` · `tests/Feature/Backup/CopiaDeForaTest.php` · `scripts/infra/whatsmeow-copia.test.sh`

> owner: wagner · priority: p2 · estimate: 6h · status: todo · type: story
> origem: auditoria de 2026-12-30, sessão `2026-12-30-whatsapp-client-outdated-9-dias` (achados 6, 8 e 9)

1. Comando idempotente troca o segredo do webhook: grava o novo, regrava a URL em cada usuário do daemon e aceita o antigo
   por uma janela curta, para não emudecer o canal (incidente de 2026-09-02).
2. O segredo deixa de ir na URL; em timeout o daemon grava a URL inteira no log. O daemon passa a assinar cada entrega com
   a chave do canal, e a URL só perde o segredo depois de uma entrega real assinada.
   Passo a passo: `runbooks/trocar-segredo-webhook.md`.
3. Backup de `/srv/backup/whatsmeow` copiado para fora do CT 100 e restauração testada uma vez.
4. Decisão [W]: canal reserva para a empresa 1, hoje dispensada do fallback.

**Aceite:**
- [ ] Troca executada em produção: todo canal ativo com entrega real assinada e nenhuma recusa (401) durante a janela.
- [ ] Nenhum usuário do daemon com `wh=` na URL, e o segredo antigo recusado depois da janela.
- [ ] Cópia de hoje na Hostinger, e uma cópia trazida de lá restaurada com os aparelhos e usuários esperados.
- [ ] Canal reserva da empresa 1 decidido pelo [W].
