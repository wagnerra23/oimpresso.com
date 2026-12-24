---
id: requisitos-payment-gateway-spec
slug: paymentgateway
title: "Especificação funcional — PaymentGateway"
type: spec
module: PaymentGateway
status: ativo
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
  - "0094-constituicao-v2-7-camadas-8-principios"
  - "0105-cliente-como-sinal-guiar-sem-mandar"
  - "0106-recalibracao-velocidade-fator-10x-ia-pair"
  - "0170-paymentgateway-extracao-camada-cobranca"
pii: true
updated_at: "2026-12-24"
last_updated: "2026-06-24"
version: "0.1"
owner: wagner
---

# Especificação funcional — PaymentGateway

> Convenção do ID: `US-PG-NNN` user stories, `R-PG-NNN` regras Gherkin.
> SPEC.md criada em 2026-05-25 pela Onda Audit Sênior — antes só existia [PLANO-ONDA5-SIMPLIFICADA.md](PLANO-ONDA5-SIMPLIFICADA.md) + [RUNBOOK-settings-gateways.md](RUNBOOK-settings-gateways.md). D3 Doc 0/15 → primeiro passo pra subir nota.

## User stories — Onda Audit Sênior 2026-05-25 PR-0 Sec Hardening

> Origem: dossier inline `audit-senior-expert` 2026-05-25 (não persistido em .md devido a system reminder do agente). PaymentGateway 57/100 Médio. **3 vulnerabilidades P0 críticas detectadas** — Larissa biz=4 NÃO pode cobrar até PR-0 mergeado.
> Bypass MCP `tasks-create` (mcp_jira_projects ainda não tem entry "PaymentGateway") — webhook sincroniza no próximo push.

### US-PG-001 · [SEC P0] Encrypted cast config_json (drift ADR 0170 §G) + rewrap command + 3 Pest

**Implementado em:** `Modules/PaymentGateway/Models/PaymentGatewayCredential.php` · `Modules/PaymentGateway/Console/Commands/RewrapCredentialsCommand.php` · `Modules/PaymentGateway/Tests/Feature/EncryptedCredentialCastTest.php` · verificado@98cae0a (2026-06-18)

> owner: — · priority: p0 · estimate: 8h · status: todo · type: story
> blocked_by: —

**VULN P0-#1:** `api_key` Asaas (`$aact_*`), `client_secret` Inter, `secret_key` Pagar.me, `webhook_secret`, `cert_password` mTLS — TODOS armazenados **em texto claro** em `payment_gateway_credentials.config_json`. Dump SQL (backup Hostinger, leak Hostinger CT 100, replicação mal-configurada) expõe tudo.

**Drift confirmado:** ADR 0170 §G linha 241 dizia "client_secret(encrypted), mTLS cert(encrypted), webhook_secret(encrypted)" mas IMPLEMENTAÇÃO atual (controller linha 152 + model cast `'array'`) NÃO implementou.

**Fix:**
```php
// PaymentGatewayCredential.php — trocar cast
protected $casts = [
    'config_json'       => 'encrypted:array',   // AES-256-CBC + MAC nativo Laravel 12
    'ativo'             => 'boolean',
    'health_checked_at' => 'datetime',
];
```

**Acceptance:**
- [ ] Encrypted cast aplicado
- [ ] Artisan command `paymentgateway:rewrap-credentials` (migration de rewrap dos `config_json` existentes)
- [ ] 3 Pest cenários (encrypt/decrypt/rewrap)
- [ ] PCI-DSS 4.0 compliance file/app-layer

**Refs:** ADR 0170 §G, [Laravel 12 Encrypted Casts](https://laravel-news.com/eloquent-encrypted-casting), [PCI-DSS 4.0](https://www.upguard.com/blog/pci-compliance)

### US-PG-002 · [SEC P0] HMAC validation 4 webhooks legacy (espelhar Pagarme/InterPix) + WebhookProcessor refactor + 8 Pest

**Implementado em:** `Modules/PaymentGateway/Http/Controllers/Webhooks/WebhookProcessor.php` · `Modules/PaymentGateway/Http/Controllers/Webhooks/AsaasWebhookController.php` · `Modules/PaymentGateway/Http/Controllers/Webhooks/InterWebhookController.php` · `Modules/PaymentGateway/Http/Controllers/Webhooks/C6WebhookController.php` · `Modules/PaymentGateway/Http/Controllers/Webhooks/BcbPixWebhookController.php` · `Modules/PaymentGateway/Tests/Feature/WebhookSignatureValidationTest.php` · verificado@98cae0a (2026-06-18)

> owner: — · priority: p0 · estimate: 12h · status: todo · type: story
> blocked_by: —

**VULN P0-#2:** `WebhookProcessor.php:55` grava `signature_valid: false` HARDCODED. 4 controllers SEM validação HMAC: AsaasWebhookController, InterWebhookController (legacy), C6WebhookController, BcbPixWebhookController. Atacante POST a `/paymentgateway/webhooks/asaas/1` com `{"event":"PAYMENT_RECEIVED"}` → sistema marca cobrança como paga FALSAMENTE.

**Blast radius:** fraude sobre `business.officeimpresso_bloqueado` (libera tenants sem pagamento) + fraude financeira `FinTitulo` listener Onda 5.

**Modelo de referência canon:** `PagarmeWebhookController` (Onda 4e) + `InterPixWebhookController` (Onda 26 US-FIN-032) JÁ implementam HMAC certo — só espelhar.

**Acceptance:**
- [ ] `WebhookProcessor::validateSignature(string $gatewayKey, Request $req, PaymentGatewayCredential $cred): bool`
- [ ] asaas → `asaas-access-token` header via `hash_equals` ([changelog fev/2026 mandatório](https://docs.asaas.com/changelog/obrigatoriedade-e-auto-gera%C3%A7%C3%A3o-de-tokens-para-webhooks))
- [ ] inter (legacy) → HMAC-SHA256 espelhando InterPixWebhookController
- [ ] c6 → `X-Hub-Signature-256` (GitHub-style)
- [ ] bcb_pix → mTLS cert fingerprint (Open Finance v2.1.0+)
- [ ] Fail-secure (sem secret cadastrado → 401)
- [ ] 8 Pest (4 happy path + 4 fail-secure)
- [ ] Marcar `signature_valid: true` SOMENTE se OK

**Refs:** ADR 0170, [Webhook signature 2026](https://hookray.com/blog/webhook-signature-verification-2026), [Replay prevention](https://webhooks.fyi/security/replay-prevention)

### US-PG-003 · [SEC P0] Throttle 120/min webhooks + timestamp window 5min + nonce-cache

**Implementado em:** _parcial_ · `Modules/PaymentGateway/Routes/web.php` · `Modules/PaymentGateway/Tests/Feature/InterWebhookTest.php` · `Modules/PaymentGateway/Tests/Feature/WebhookSignatureValidationTest.php` — limite de 300/min por IP nas rotas de webhook, resposta única 401 `unauthorized` (não revela quem tem gateway) e credencial inativa recusada no Inter PIX. Ficou em 300, e não nos 120 do rascunho abaixo, para caber a rajada de reenvio dos bancos. Faltam a janela de timestamp e o nonce

**Testado em:** `Modules/PaymentGateway/Tests/Feature/InterWebhookTest.php` · `Modules/PaymentGateway/Tests/Feature/WebhookSignatureValidationTest.php`

> owner: — · priority: p0 · estimate: 4h · type: story
> blocked_by: —

**VULN P0-#3:** Webhook routes `Modules/PaymentGateway/Routes/web.php:88-112` usam apenas `['web']`. Sem throttle, sem timestamp window, sem nonce-replay-cache. Vulnerável a (a) DoS 10k req/s aproveitando UNIQUE contention; (b) replay de webhook legítimo capturado em sniff.

**Fix:**
```php
// Routes/web.php
Route::middleware(['web', 'throttle:120,1'])
    ->prefix('paymentgateway/webhooks')
    ->group(...)

// WebhookProcessor::handle adicionar:
$timestamp = $payload['timestamp'] ?? $payload['horario'] ?? null;
if ($timestamp && abs(now()->timestamp - Carbon::parse($timestamp)->timestamp) > 300) {
    return response()->json(['ok'=>false,'error'=>'timestamp_outside_tolerance'], 401);
}
```

**Aceite:**
- [x] Throttle nos webhook routes (300/min por IP)
- [ ] Timestamp window 5min (Stripe-standard)
- [ ] Nonce-cache pra prevenção replay
- [ ] Pest cobre DoS rate-limit + replay rejection

**Refs:** [Stripe 5min default tolerance](https://www.hooklistener.com/learn/webhook-security-fundamentals), [Laravel ThrottleRequests](https://laravel.com/docs/12.x/rate-limiting)

### US-PG-004 · Doc mínimo: BRIEFING + CAPTERRA-FICHA + RUNBOOK-integrar-provider

**Implementado em:** _parcial_ · `memory/requisitos/PaymentGateway/BRIEFING.md` · `Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.charter.md` · `Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.charter.md` · `memory/requisitos/PaymentGateway/CAPTERRA-FICHA.md` · verificado@bedeeb0 (2026-11-19) — falta `RUNBOOK-integrar-provider.md` (a CAPTERRA-FICHA existe desde 2026-08-12)

> owner: — · priority: p1 · estimate: 12h · type: story
> blocked_by: —

**Sintoma:** D3 Doc 0/15 — sem documentação canon. SPEC.md atual (este arquivo) é primeiro passo.

**Acceptance:**
- [ ] `BRIEFING.md` (1-pager ≤90d, estado consolidado)
- [ ] `CAPTERRA-FICHA.md` (providers suportados: Asaas, Inter, C6, BCB-Pix, Pagarme; taxas; SLA; fallback)
- [ ] `RUNBOOK-integrar-provider.md` passo-a-passo adicionar novo gateway (espelhar PagarmeDriver como modelo)
- [ ] Charters `.charter.md` ao lado dos 5 .tsx (Index, DrawerGateway, SheetNovoGateway, etc)

**Refs:** Audit dossier inline 2026-05-25 §PR-0 Doc-1/2/3

### US-PG-005 · Registrar URL de webhook PIX no Inter (PUT /pix/v2/webhook)

**Implementado em:** _parcial_ · `Modules/PaymentGateway/Services/Drivers/InterDriver.php` · `Modules/PaymentGateway/Console/Commands/RegisterInterWebhookCommand.php` · `Modules/PaymentGateway/Tests/Feature/InterDriverRegisterWebhookTest.php` · verificado@bedeeb0 (2026-11-19) — existe só o comando; faltam o botão/step no wizard `/settings/payment-gateways` (nenhuma ocorrência de registerWebhook nas pastas Resources e Http do módulo) e o smoke no sandbox Inter

> owner: eliana · priority: p2 · status: todo · type: story
> blocked_by: US-PG-006, US-PG-007

**Contexto:** o webhook PIX Inter (`InterPixWebhookController`, US-FIN-032) está pronto pra RECEBER, mas ninguém cadastra a URL de callback no Inter — por isso o Inter nunca chama. Hoje a confirmação roda por polling (`paymentgateway:inter-reconcile-pix`, commit fa22d5313), que é o fallback canônico. Esta task adiciona o webhook como otimização de latência.

**Aceite:**
- Comando/serviço que chama `PUT /pix/v2/webhook/{chave}` na API Pix do Inter com a URL `/webhooks/inter/{credentialId}` (escopo OAuth `webhook.write`).
- Botão/step no wizard `/settings/payment-gateways` pra (re)cadastrar + consultar (`GET /pix/v2/webhook/{chave}`) + remover.
- Idempotente; loga sucesso/falha; multi-tenant Tier 0 (credencial por business).
- Smoke no sandbox Inter validando que o callback chega.

### US-PG-006 · Corrigir autenticação do webhook Inter (mTLS em vez de HMAC x-inter-signature)

**Implementado em:** _pendente_ — correção não aplicada: `InterPixWebhookController::validateSignature()` e `WebhookProcessor::validateInterHmac()` seguem exigindo header HMAC `x-inter-signature` (fail-secure); nenhuma validação mTLS pro Inter (só o BCB usa `validateBcbPixMtls`) @176f9bc

> owner: eliana · priority: p2 · status: todo · type: story
> blocked_by: —

**Bug latente (P0 quando o webhook entrar):** `InterPixWebhookController::validateSignature()` e `WebhookProcessor::validateInterHmac()` exigem header `x-inter-signature` (HMAC-SHA256) e são *fail-secure* (sem header → 401). Mas a doc oficial do Inter diz que o webhook PIX é autenticado por **mTLS** (certificado mútuo), NÃO por header HMAC. Do jeito atual, **todo webhook real do Inter seria rejeitado com 401**.

**Aceite:**
- Confirmar o mecanismo real contra a doc/sandbox do Inter (developers.inter.co/references/pix).
- Validar o webhook por mTLS (fingerprint do cert do Inter no proxy/Caddy → `SSL_CLIENT_CERT`, espelhando o pattern `validateBcbPixMtls` já existente) OU pelo mecanismo que o Inter realmente usar.
- Não quebrar os testes existentes (`InterWebhookTest`) — ajustar expectativas.
- Documentar no SCOPE/CONTRACTS qual é o mecanismo canônico do Inter.

**Nota:** enquanto não resolvido, manter o polling como caminho primário de confirmação.

### US-PG-007 · Expor URL pública HTTPS do webhook Inter (deploy/proxy CT100)

**Implementado em:** _pendente_ — infra não landou (deploy/proxy CT100, humano-limitado ADR 0062): `docker/oimpresso-workers/Caddyfile` não roteia `/webhooks/inter/{credentialId}`, nenhum RUNBOOK documenta a URL pública nem reachability externa

> owner: eliana · priority: p2 · status: todo · type: story
> blocked_by: —

**Contexto:** o Inter só entrega webhook em endpoint HTTPS público com TLS válido, e retenta 4x (20/30/60/120min) se falhar. Hoje `/webhooks/inter/{credentialId}` existe nas rotas mas precisa estar acessível da internet no ambiente de runtime correto.

**Aceite:**
- Definir e expor a URL pública (respeitando separação Hostinger ≠ CT100, ADR 0062 — Centrifugo/FrankenPHP no CT100).
- TLS válido + roteamento do proxy/Caddy pra `/webhooks/inter/{credentialId}`.
- Confirmar reachability externa (curl de fora) e considerar mTLS no handshake (ver US-PG-006).
- Documentar a URL final no RUNBOOK do PaymentGateway pra cadastrar no Inter (US-PG-005).

### US-PG-008 · Linkage cobranca_id no webhook genérico + re-resolve do órfão

**Implementado em:** _parcial_ · `Modules/PaymentGateway/Services/Webhook/CobrancaWebhookResolver.php` · `Modules/PaymentGateway/Services/PaymentGatewayService.php` · `Modules/PaymentGateway/Http/Controllers/Webhooks/WebhookProcessor.php` · `Modules/PaymentGateway/Jobs/RetryOrphanWebhookJob.php` · `Modules/PaymentGateway/Console/Commands/RetryOrphanWebhookCommand.php` · `Modules/PaymentGateway/Tests/Feature/WebhookProcessorLinkageTest.php` · `Modules/PaymentGateway/Tests/Feature/RetryOrphanWebhookJobTest.php` · verificado@176f9bc (2026-07-01) — código do linkage mergeado (PR #3371, 007a418f40); falta o Gate REGRA MESTRE (cutover webhooks Onda 3 + `--dry-run` antes→depois + aprovação Wagner) antes de `PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED=true` — humano-limitado, flag OFF (valor/estoque)

> owner: wagner · priority: p1 · type: story
> blocked_by: —

**Arquivos (linkage · mergeado PR #3371 · ver âncora `Implementado em:` acima, ADR 0302/0273):** `Modules/PaymentGateway/Services/Webhook/CobrancaWebhookResolver.php` · `Modules/PaymentGateway/Services/PaymentGatewayService.php` (driverForKey) · `Modules/PaymentGateway/Http/Controllers/Webhooks/WebhookProcessor.php` (+ 6 controllers) · `Modules/PaymentGateway/Jobs/RetryOrphanWebhookJob.php` (re-resolve) · `Modules/PaymentGateway/Console/Commands/RetryOrphanWebhookCommand.php` (--dry-run) · Pest `WebhookProcessorLinkageTest` + `RetryOrphanWebhookJobTest`

**Contexto (drift SCOPE.md + censo artisan 2026-06-24):** `gateway_webhook_events.cobranca_id` nascia SEMPRE NULL — o `WebhookProcessor` não resolvia a Cobrança e nenhum outro caminho setava o campo. Logo a branch de quitação do `RetryOrphanWebhookJob` (dispatch `CobrancaPaga` = quita título = VALOR) era INALCANÇÁVEL: todo órfão caía em `still_orphan`. O cron `paymentgateway:retry-orphan-webhooks` está registrado mas DORMENTE (flag `PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED` default OFF — REGRA MESTRE valor/estoque). A quitação PIX biz=1 LIVE roda por outro caminho (`inter_webhook_log` + `ProcessarWebhookPixInterJob`).

**Aceite:**
- [x] Resolver único `payload → Cobrança` (`CobrancaWebhookResolver`) reusando `driver->processWebhook` (parser puro por driver — correto p/ o caso BCB `idRec` ≠ `txid` e Asaas/Pagar.me `payment.id`/`data.id` ≠ id do evento).
- [x] `WebhookProcessor` linka `cobranca_id` + persiste `payment_gateway_credential_id` no recebimento (best-effort: falha de linkage NUNCA impede a persistência/idempotência do webhook).
- [x] `RetryOrphanWebhookJob` re-resolve órfão `cobranca_id` NULL (race: webhook antes da emissão) em vez de desistir.
- [x] `--dry-run` mostra a taxa de linkage (antes→depois no nível do webhook — ferramenta do gate REGRA MESTRE).
- [x] Pest: extração por driver + multi-tenant biz=1 nunca casa biz=99 ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)/[0101](../../decisions/0101-tests-business-id-1-nunca-cliente.md)).
- [ ] **Gate REGRA MESTRE (pré-flag, humano-limitado, Wagner):** cutover dos webhooks Onda 3 (registrar URLs nos gateways; tabela VAZIA em prod hoje) → `php artisan paymentgateway:retry-orphan-webhooks --dry-run` → tabela antes→depois dos títulos afetados → aprovação explícita ANTES de `PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED=true`.

**Refs:** [ADR 0170](../../decisions/0170-paymentgateway-extracao-camada-cobranca.md), SCOPE.md `drift_alerts`, censo [memory/sessions/2026-06-24-censo-artisan.md](../../sessions/2026-06-24-censo-artisan.md).

## Referências

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0
- [ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md) — Constituição v2
- [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md) — Cliente como sinal
- [ADR 0106](../../decisions/0106-recalibracao-velocidade-fator-10x-ia-pair.md) — Recalibração 10x
- [ADR 0170](../../decisions/0170-paymentgateway-extracao-camada-cobranca.md) — Extração camada cobrança (drift §G detectado)
- [PLANO-ONDA5-SIMPLIFICADA.md](PLANO-ONDA5-SIMPLIFICADA.md)
- [RUNBOOK-settings-gateways.md](RUNBOOK-settings-gateways.md)

### US-PG-009 · Executar smokes humano-limitados PaymentGateway Onda 5 (biz=1 + canary Larissa)

**Implementado em:** _pendente_ — tarefa humano-limitada (relógio real, ADR 0106): smoke biz=1 + canary Larissa não executados; sem roteiro nem evidência (screenshots/logs) anexada @176f9bc

> owner: — · priority: p1 · estimate: 3h · status: todo · type: story
> blocked_by: —
> parent_plan: paymentgateway-onda-5-dogfooding

**Iniciativa-plano perdida** recuperada pro backlog (triagem 2026-06-20 · run wf_1bfbefba).
labels: `plano-perdido`, `backlog-2026-06-20`

**Sinal (ADR 0105):** código da Onda 5 já feito (PR #1148); restam pendências **humano-limitadas** (relógio do mundo real, ADR 0106): smoke biz=1 + canary Larissa biz=4.
**Dedup:** distinto de US-PG-002/003 (SEC webhooks) e US-PG-005/006/007 (webhook Inter).

**DoD:**
- Roteiro de smoke real biz=1.
- Canary controlado Larissa.
- Evidência (screenshots/logs) anexada.

**Fonte:** memory/requisitos/_processo/BATCH-BACKLOG-34-2026-06-20.md (§Aprovação [W] 2026-06-20)

## User stories — Passo 2 CAPTERRA-INVENTARIO 2026-07-03 (aprovadas [W] "todos")

> Origem: [CAPTERRA-FICHA.md](CAPTERRA-FICHA.md) (nota 67) → [CAPTERRA-INVENTARIO.md](CAPTERRA-INVENTARIO.md) batch T1-T4. Criadas via `tasks-create` MCP, aprovação Wagner 2026-07-03.

### US-PG-010 · Refund uniforme nos 6 drivers (full+partial + Pix devolução generalizada)

**Implementado em:** _pendente_ — o aceite (refund uniforme nos 6 drivers) não foi entregue: em 2026-11-19 @bedeeb0 só AsaasDriver, InterDriver e PagarmeDriver fazem refund pela API; C6Driver, SicoobApiDriver e BcbPixDriver lançam DriverNotSupportedException

> owner: — · priority: p0 · estimate: 12h · status: todo · type: story
> blocked_by: —

**Origem:** CAPTERRA-INVENTARIO 2026-07-03 (T1) — bucket 🟡 PARCIAL, gap P0.

**Estado atual:** refund/estorno via API só em AsaasDriver, InterDriver (PIX) e PagarmeDriver. C6Driver/SicoobApiDriver/BcbPixDriver lançam DriverNotSupportedException. Boleto Inter exige TED reverso manual (não via API).

**Concorrentes:** Asaas/Iugu/Pagar.me/Stripe/MercadoPago/Cielo têm refund full+partial via API.

**Aceite:**
- refund() real em C6 e Sicoob (ou doc canônica TED-reverso pra boleto onde a API não suporta)
- Pix devolução generalizada além do Inter
- Pest por driver (full + parcial + valor > original rejeitado)
- REGRA MESTRE valor/estoque: dry-run antes→depois + 2 caminhos de prova antes de habilitar em prod

**Refs:** CAPTERRA-FICHA §4 (refund-api, pix-devolucao), ADR 0170, ADR 0093 (multi-tenant nos jobs de refund).

### US-PG-011 · Boleto híbrido (boleto + QR Pix no mesmo documento)

**Implementado em:** _pendente_ — nenhum driver emite boleto com QR Pix embutido nem a UI oferece a opção (2026-11-19 @bedeeb0)

> owner: — · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: —

**Origem:** CAPTERRA-INVENTARIO 2026-07-03 (T2) — bucket 🟡 PARCIAL, gap P1.

**Estado atual:** boletos emitidos sem QR Pix embutido. Inter e Asaas suportam boleto híbrido (código de barras + QR Pix no mesmo documento — liquidação em segundos vs até 3 dias úteis).

**Concorrentes:** Asaas e Iugu oferecem boleto híbrido nativo.

**Aceite:**
- Expor boleto híbrido no CnabBoletoAdapter / drivers Inter+Asaas
- Documento renderiza código de barras + QR Pix
- UI de emissão permite optar por híbrido
- Pest cobre geração do payload híbrido

**Refs:** CAPTERRA-FICHA §3 (linha Boleto), §6 G7, ADR 0170.

### US-PG-012 · Extrato/saldo bancário unificado + conciliação contábil

**Implementado em:** _pendente_ — só existe o import de recebimentos do Inter (`Modules/PaymentGateway/Console/Commands/InterImportarRecebimentosCommand.php`); sem extrato/saldo unificado nem relatório de conciliação (`git grep saldo_cached` no módulo = 0, 2026-11-19 @bedeeb0)

> owner: — · priority: p2 · estimate: 20h · status: todo · type: story
> blocked_by: —

**Origem:** CAPTERRA-INVENTARIO 2026-07-03 (T3) — bucket 🟡 PARCIAL, gap P2.

**Estado atual:** só InterImportarRecebimentosCommand puxa recebimentos. Sem saldo_cached unificado nem relatório de conciliação contábil.

**Concorrentes:** Cielo (Conciliador/EDI) e Stripe (Sigma/Reporting) têm conciliação contábil madura; Asaas expõe saldo/extrato.

**Aceite:**
- Integra fin_contas_bancarias.saldo_cached (atualizado por webhook/import)
- Extrato por conta com casamento título↔recebimento
- Relatório de conciliação (fechamento contábil) exportável
- REGRA MESTRE valor: prova por 2 caminhos ao alterar saldo

**Refs:** CAPTERRA-FICHA §4 (extrato-saldo-api), §6 G9, ADR 0170, integração Modules/Financeiro.

### US-PG-013 · Split de pagamento (múltiplos recebedores) — feature-wish até sinal de cliente

**Implementado em:** _pendente_ — feature-wish (ADR 0105), sem código de split no módulo (2026-11-19 @bedeeb0)

> owner: — · priority: p2 · estimate: 24h · status: todo · type: story
> blocked_by: —

**Origem:** CAPTERRA-INVENTARIO 2026-07-03 (T4) — bucket ❌ AUSENTE, gap P2.

⚠️ **Feature-wish (ADR 0105):** os 6 concorrentes (Asaas/Iugu/Pagar.me/Stripe/MercadoPago/Cielo) têm split, mas **não há sinal de cliente** no oimpresso pedindo. Manter como US registrada mas NÃO iniciar sem cliente pagante/reportando OU drift de métrica. Se sinal aparecer, promover a ativa.

**Estado atual:** zero implementação (grep split → só menção em CONTRACTS.md/README).

**Aceite (quando ativar):**
- Modelo SplitConfig + endpoint de configuração por cobrança
- Divisão por % ou valor fixo entre N recebedores
- Funciona em Pix/boleto/cartão nos drivers que suportam (Asaas/Pagar.me nativos)
- Estorno reverte split proporcionalmente
- Pest de divisão correta + multi-tenant Tier 0

**Refs:** CAPTERRA-FICHA §4 (split-pagamento), §6 G6, ADR 0105 (cliente como sinal), ADR 0170.

### US-PG-014 · Driver da API de cobrança do Banco do Brasil (registro, PDF e baixa de boleto)

> owner: wagner · priority: p1 · estimate: 16h · status: done · type: story
> blocked_by: —

**Origem:** decisão [W] 2026-11-18, textual *"vai ser api"* e *"arquivo é um pé no saco"*: boleto do Banco do Brasil pela API, não por CNAB, em toda empresa migrada (regra no [pattern de migração](../../reference/migracao-officeimpresso-pattern.md), Fase 4). Trava a virada da Sabor Brasil, biz=199 ([plano](../../research/clientes-legacy-officeimpresso/06-sabor-brasil/02-plano-migracao.md), seção "Boleto BB: CNAB ou API?").

**Estado atual:** para o BB só existe o `BBCnabDriver` (remessa 240, PDF e retorno, P-157). A chave `bb_api` já está no enum de `payment_gateway_credentials`, mas nenhum driver a usa. Inter, Sicoob, C6 e Asaas têm driver de API em `Modules/PaymentGateway/Services/Drivers/`.

**Como o cliente usa hoje (Delphi, conta 11 da 199):** registra o boleto pela API (a conta tem `CLIENTID`, `CLIENTSECRET`, `APPKEY`, `WS_SCOPO` e `API_AMBIENTE = P`; zero remessas geradas) e baixa pelo arquivo de retorno CNAB 240.

**Aceite:**
- `BBApiDriver` implementando `PaymentDriverContract`, imitando o `SicoobApiDriver` (autenticação, credencial por empresa, erros).
- Registra o boleto na API do BB, com juros, multa e desconto até o vencimento; devolve linha digitável, código de barras e PDF.
- Baixa: consulta do boleto pela API ou webhook do BB; o retorno CNAB do `BBCnabDriver` segue como alternativa.
- Conferir se a produção exige certificado (mTLS), como o Sicoob: não exige (o Delphi da 199 roda sem certificado). Cadastro das credenciais seguiu para a US-PG-015.
- Valor do boleto segue a regra mestre ([proibicoes.md](../../proibicoes.md) §Cálculo de valor): dupla prova de juros, multa e desconto + antes→depois antes do merge.
- Pest com o BB simulado (`Http::fake`) e isolamento multi-tenant (empresa 98 × outra empresa).
- Smoke na homologação do BB: seguiu para a US-PG-015.

**Implementado em:** `Modules/PaymentGateway/Services/Drivers/BBApiDriver.php` (registro, PDF pela lib quando o código de barras bate, consulta, baixa e token por empresa) · teste `Modules/PaymentGateway/Tests/Feature/BBApiDriverTest.php`. Protocolo tirado do ACBr que o Delphi da 199 usa em produção: sem certificado (mTLS não se aplica), app key em `gw-dev-app-key`, só convênio de 7 dígitos. O cadastro da credencial e o smoke na homologação do BB são a US-PG-015.

**Testado em:** `Modules/PaymentGateway/Tests/Feature/BBApiDriverTest.php`

**Refs:** ADR 0170, [RUNBOOK-sicoob-api.md](RUNBOOK-sicoob-api.md), #11151.

### US-PG-015 · Cadastro da credencial BB API e smoke na homologação do BB

> owner: wagner · priority: p1 · estimate: 4h · status: todo · type: story
> blocked_by: US-PG-014

**Origem:** resto da US-PG-014 (driver `bb_api` entregue no #12130). Sem cadastro na tela, a credencial só nasce por API; sem smoke, o registro real no BB não foi provado.

**Aceite:**
- Assistente de gateways (`/settings/payment-gateways`) oferece "Banco do Brasil (API)" com os campos client_id, client_secret, app key, convênio de 7 dígitos, carteira, variação, agência, conta e dados do cedente, sem campo de certificado.
- Credenciais cadastradas no oimpresso pelo cliente ou pelo [W]; não saem do Delphi pelo importer.
- Smoke na homologação do BB (registro, consulta e baixa de um boleto) antes da homologação da 199 com o Ricardo, com o código de barras devolvido igual ao do PDF.

**Implementado em:** _pendente_

### US-PG-016 · Trocar os arquivos do Inter por um caminho guiado

> owner: wagner · priority: p1 · estimate: 8h · status: doing · type: story
> blocked_by: —

**Origem:** decisão [W] 2026-12-24: a API do Inter está fechada para a conta por 6 meses, e a cobrança vai por arquivo. Depois do boleto por arquivo (#13373), ele perguntou se quem usa faria a troca de forma fluida e escolheu *"Construir a tela"*.

**Aceite:**
- A página do retorno da conta Inter por arquivo vira "Arquivos do Inter", aberta no passo do dia: enviar ao banco, trazer a confirmação, trazer os pagamentos (UC-PGCNAB-21 a 24).
- A Cobrança diz o que falta hoje e leva ao passo (UC-COB-23).
- Quem troca arquivos tem permissão própria, que nasce sem nenhum papel (UC-PGCNAB-25).
- Gerar o arquivo não envia nada ao banco, e só a confirmação da conferência dá baixa.

**Implementado em:** `Modules/PaymentGateway/Services/Cnab/Inter/InterPassoDoDia.php` · `Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.tsx` · `resources/js/Pages/Financeiro/Cobranca/_components/HojeNoInter.tsx`

**Testado em:** `Modules/PaymentGateway/Tests/Feature/BoletoInterPorArquivoPontaAPontaTest.php` · `tests/js/paymentgateway-inter-por-arquivo.test.tsx`
