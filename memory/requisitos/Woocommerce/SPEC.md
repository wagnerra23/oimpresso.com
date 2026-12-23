---
id: requisitos-woocommerce-spec
module: Woocommerce
version: "1.0"
last_updated: "2026-12-22"
owner: wagner
status: rascunho
na_justified:
  D5: "Gateway de integração WooCommerce webhook — não módulo cliente-facing direto. Integração técnica entre oimpresso e lojas WooCommerce externas (B2B2C). ADR 0121 §integrações + ADR 0105 §cliente como sinal qualificado: módulo dormente preservado pra futuro, sem cliente ativo reportando dor pra justificar UX investigation."
  D6.b: "Sync WooCommerce REST API depende de latência rede externa do site cliente — fora do controle oimpresso. p99 OTel <500ms N/A enquanto módulo dormante sem cliente ativo + instrumentação OTel project-wide pendente. ADR 0105 (cliente como sinal qualificado)."
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0105-cliente-como-sinal-guiar-sem-mandar
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0382-remove-trava-de-sinal-para-trabalho-dirigido-por-w
  - 0443-nuvemshop-entra-no-marketplaces-como-driver
  - 0153-module-grade-rubrica-v1
  - 0154-module-grade-v2-na-justificado
  - 0155-module-grade-v3-sub-dimensoes-gate-ci
  - 0156-module-grade-v3-errata-otel-helper-na-justified
---

# SPEC — Modules/Woocommerce

> Integração com lojas WooCommerce externas — sync de produtos/categorias/tax/atributos via REST API + webhook receiver pra ordens. Herdado do UltimatePOS v6. **Sem cliente ativo hoje.** Desde 2026-10 o painel, a configuração e o log têm tela React atrás da flag `useV2WoocommercePainel` (desligada).

> **Revisão 2026-12-22 (auditoria do módulo, lote 4):** as US-WOO-001..006 ganharam aceite no formato que o `anchor-lint` lê, e o status passou a dizer o que o código faz hoje em `origin/main` (`3fd5961`). Três delas foram rebaixadas para `_parcial_` porque o aceite antigo prometia o que o código não faz (005, 006 e a nova 009). Os consertos do webhook (assinatura com segredo vazio, estoque do pedido excluído, pedido duplicado) estão no lote 0 da mesma auditoria; quando entrarem no `main`, o status sobe de novo com o PR que os prova.

## Contexto

- **Stack:** Laravel 13.6 + WooCommerce REST API v3 (via `automattic/woocommerce` SDK)
- **Tabelas:** `woocommerce_sync_logs` + colunas adicionadas em `business`, `categories`, `products`, `tax_rates`, `variation_templates`, `media`
- **Owner:** sem owner ativo — manutenção dormente
- **Pré-requisito Tier 0:** `business_id` em todas tabelas/queries ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))

## User Stories

### US-WOO-001 — Configurar credenciais API (consumer key/secret + URL)
**Como** lojista, **quero** cadastrar URL da loja WooCommerce + consumer_key + consumer_secret, **pra** o oimpresso conseguir falar com a API.
**Implementado em:** _parcial_ · `Modules/Woocommerce/Http/Controllers/WoocommerceController.php` · `Modules/Woocommerce/Resources/views/woocommerce/api_settings.blade.php` · verificado@8af585a (2026-07-02) — tela e save existem (`apiSettings`/`updateSettings`); falta validação da credencial no save e criptografia do secret (settings gravadas em JSON plaintext na coluna `woocommerce_api_settings` de business, sem `Crypt::encrypt`)
- Tela: `woocommerce/api_settings.blade.php` + partial `partials/api_settings.blade.php`
- Controller: `WoocommerceController::apiSettings|updateSettings`
- Tela React (flag `useV2WoocommercePainel`): `Modules/Woocommerce/Resources/js/Pages/Woocommerce/Configuracao/Index.tsx`
- Tabela: colunas `woocommerce_*` em `business`

**Aceite:** ao salvar, o oimpresso valida a credencial com um GET `/wp-json/wc/v3/products?per_page=1` e guarda `consumer_secret` e os segredos de webhook cifrados. Hoje nenhuma das duas coisas acontece: o save grava sem testar, e o JSON da coluna `woocommerce_api_settings` e as colunas `woocommerce_wh_*_secret` ficam em texto puro (zero `Crypt` no módulo). Cifrar é a decisão B7 pendente com [W].

### US-WOO-002 — Sync de produtos (oimpresso → WooCommerce)
**Como** lojista, **quero** rodar sync manual ou agendado dos produtos do oimpresso pra Woo, **pra** manter catálogo público alinhado com estoque interno.
**Implementado em:** `Modules/Woocommerce/Console/WoocommerceSyncProducts.php` · `Modules/Woocommerce/Http/Controllers/WoocommerceController.php` · `Modules/Woocommerce/Utils/WoocommerceUtil.php` · verificado@8af585a (2026-07-02)
- Command: `WoocommerceSyncProducts` (artisan + scheduled)
- Controller: `WoocommerceController::syncProducts`
- Util: `WoocommerceUtil::syncProducts` (L250) · `syncProd` (L569) · `syncProductVariations` (L673)
- Agendado: 2×/dia (01h e 13h) por empresa com sincronização automática ligada (`WoocommerceServiceProvider`, `twiceDaily(1, 13)`)

**Aceite:** produto com `disable_woocommerce_sync=true` é pulado; o sync grava `woocommerce_product_id` no produto do oimpresso; cada rodada deixa uma linha em `woocommerce_sync_logs`.

### US-WOO-003 — Sync de categorias e tax rates
**Como** lojista, **quero** que categorias/taxas configuradas no oimpresso sejam refletidas na Woo, **pra** evitar manutenção dupla.
**Implementado em:** _parcial_ · `Modules/Woocommerce/Utils/WoocommerceUtil.php` · `Modules/Woocommerce/Http/Controllers/WoocommerceController.php` · verificado@8af585a (2026-07-02) — `syncCategories` completo; tax rates têm só mapeamento manual (`mapTaxRates`, sentido Woo→oimpresso), sem `syncTaxRates` oimpresso→Woo nem observer auto-create
- Util: `WoocommerceUtil::syncCategories` (L141). Não existe `syncTaxRates`; o imposto só tem o mapeamento manual `WoocommerceController::mapTaxRates`
- Tabela: colunas `woocommerce_category_id` em `categories`, `woocommerce_tax_rate_id` em `tax_rates`

**Aceite:** o sync de categorias é idempotente (rodar duas vezes não duplica na Woo); categoria nova no oimpresso chega à Woo no próximo sync, manual ou agendado; cada imposto do oimpresso pode ser ligado a uma taxa da Woo pelo mapa de impostos. Falta o sync de impostos oimpresso→Woo.

### US-WOO-004 — Visualizar sync log + diagnóstico
**Como** lojista/admin, **quero** ver histórico de syncs (timestamp, status, erros, itens afetados), **pra** depurar falha de sync.
**Implementado em:** `Modules/Woocommerce/Http/Controllers/WoocommerceController.php` · `Modules/Woocommerce/Entities/WoocommerceSyncLog.php` · `Modules/Woocommerce/Resources/views/woocommerce/sync_log.blade.php` · verificado@8af585a (2026-07-02)
- Tela: `woocommerce/sync_log.blade.php` + partial `partials/log_details.blade.php`
- Tela React (flag `useV2WoocommercePainel`): `Modules/Woocommerce/Resources/js/Pages/Woocommerce/Log/Index.tsx`
- Entity: `WoocommerceSyncLog` (`status`, `details` JSON, `business_id`)

**Aceite:** a lista mostra só os logs da empresa logada, filtrável por tipo e operação; o detalhe de uma linha abre os itens e os erros daquela rodada; log de outra empresa devolve 404.

### US-WOO-005 — Webhook: pedido criado na Woo → venda no oimpresso
**Como** lojista, **quero** que pedido novo na Woo crie automaticamente Transaction tipo `sell` no oimpresso, **pra** o estoque baixar sem retrabalho.
**Implementado em:** _parcial_ · `Modules/Woocommerce/Http/Controllers/WoocommerceWebhookController.php` · `Modules/Woocommerce/Routes/web.php` · `Modules/Woocommerce/Utils/WoocommerceUtil.php` · verificado@3fd5961 (2026-12-22) — a venda nasce, mas (1) o webhook não procura venda com o mesmo `woocommerce_order_id` antes de criar (o caminho do cron procura), então a Woo reentregando o webhook duplica a venda e baixa o estoque duas vezes; (2) com o segredo vazio a assinatura é calculada com chave vazia e qualquer um a forja; (3) a assinatura inválida só loga e devolve 200. Os três estão no lote 0 da auditoria 2026-12-22
- Controller: `WoocommerceWebhookController::orderCreated`
- Endpoint: POST `/webhook/order-created/{business_id}` (`Routes/web.php:13`, sem prefixo `/woocommerce`)
- Valor da venda: `total_before_tax` = total do pedido na Woo e `tax` = 0 (`WoocommerceUtil.php:973-976`), e a venda final nasce paga. Qual valor vale é a decisão B1 pendente com [W]

**Aceite:** só cria venda quando a assinatura `x-wc-webhook-signature` confere com `woocommerce_wh_oc_secret` não vazio; o mesmo pedido entregue duas vezes gera uma venda só; a venda nasce com cliente, itens e pagamento, com `woocommerce_order_id` preenchido; respeita `skipped_orders_fields`; status `final` baixa o estoque do local configurado da Woo.

### US-WOO-006 — Webhook: pedido atualizado na Woo → atualizar no oimpresso
**Como** lojista, **quero** que mudança de status do pedido (paid/refunded/cancelled) reflita na Transaction do oimpresso, **pra** financeiro/estoque ficar coerente.
**Implementado em:** _parcial_ · `Modules/Woocommerce/Http/Controllers/WoocommerceWebhookController.php` · `Modules/Woocommerce/Routes/web.php` · `Modules/Woocommerce/Utils/WoocommerceUtil.php` · verificado@3fd5961 (2026-12-22) — a venda é atualizada e o estoque acompanha a troca de status, mas `cancelled` e `refunded` só viram `draft` (`WoocommerceUtil.php:1436-1437`); não existe devolução (refund) no oimpresso, o pagamento continua `paid`, e não há idempotência por `wh_id` (zero ocorrências no módulo)
- Controller: `WoocommerceWebhookController::orderUpdated` → `WoocommerceUtil::updateSaleFromOrder` (L1333)
- Endpoint: POST `/webhook/order-updated/{business_id}` (`Routes/web.php:17`)
- Mapa de status padrão (`woocommerceOrderStatusToPosSellStatus`): `processing`/`completed`/`shipped` → `final`; `pending`/`on-hold`/`cancelled`/`refunded`/`failed` → `draft`; a empresa pode trocar o mapa em `order_statuses`

**Aceite:** só aplica com assinatura válida (`woocommerce_wh_ou_secret` não vazio); pedido sem venda correspondente é ignorado; mudança de status ajusta o estoque pela diferença entre o status anterior e o novo (`adjustProductStockForInvoice`). Ainda não entregue: `refunded` gerar devolução no oimpresso, `cancelled` marcar a venda como cancelada (hoje vira rascunho) e o mesmo evento entregue duas vezes não aplicar de novo.

### US-WOO-007 · Estoque do ERP volta para a loja WooCommerce sozinho quando muda

> owner: — · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — parcial em 2026-10-26: o produto simples já volta para a loja (Modules/Woocommerce/Jobs/EnviarEstoqueWooJob.php e Modules/Woocommerce/Listeners/EstoqueMudouParaWoo.php); produto variável (estoque por variação, como o `syncProductVariations`) fica para o próximo PR, e só então a US fecha

**Testado em:** `Modules/Woocommerce/Tests/Feature/EstoqueVoltaParaWooContratoTest.php`

**DoD:** o estoque enviado é o do local configurado da Woo, provado por dois caminhos; o job manda só manage_stock e stock_quantity; não envia sem pacote, sem local, com sync desligado no produto ou para produto de outra empresa; a baixa de estoque de produto ligado à Woo agenda o envio e a de produto solto não.

Origem: levantamento de lacunas 2026-10-25 (P1 Plataforma — WooCommerce atualizado com estoque de volta).
- Hoje o estoque só vai para a Woo quando alguém roda o sync de produtos; venda no balcão não atualiza a loja.
- Mudança de estoque de produto já sincronizado (`woocommerce_product_id` preenchido) agenda job com `business_id` que envia só `stock_quantity` daquele produto/variação, com debounce por produto.
- Respeita `disable_woocommerce_sync` e a configuração de local da Woo.
- Não altera o estoque do ERP (só lê). Regra mestre de estoque: prova por dois caminhos do valor enviado.
- Teste com HTTP falso da Woo: produto da 98 nunca vai para a loja da 99.

### US-WOO-008 · Contrato do WooCommerce 8/9 na API REST v3 (pedido e produto)

> owner: — · priority: p1 · estimate: 6h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — planejada (lacunas 2026-10-25); o código foi escrito para Woo 3.x–6.x e nunca testado nas versões atuais

Origem: levantamento de lacunas 2026-10-25 (P1 Plataforma — WooCommerce sem teste nas versões novas).
- Fixtures de resposta (anonimizadas) do WooCommerce 8.x e 9.x para pedido, produto e variação.
- Testes que passam `formatOrderToSale` e `syncProd` por essas fixtures e afirmam os campos que o ERP grava.
- Divergência encontrada vira correção no mesmo épico, um PR por campo.

### US-WOO-009 · Webhook: pedido excluído ou restaurado na Woo → venda vai para rascunho ou volta no oimpresso

> owner: — · priority: p2 · estimate: 4h · status: todo · type: story
> blocked_by: —

**Implementado em:** _pendente_ — os dois endpoints existem desde o UltimatePOS (`WoocommerceWebhookController.php`, `Routes/web.php`, verificado em `3fd5961`, 2026-12-22) e não tinham US. Fica pendente até o conserto abaixo entrar com teste: o pedido excluído não devolve o estoque, porque o laço sobrescreve `$input['products']` a cada linha e monta um vetor de escalares no lugar de uma lista de linhas (`WoocommerceWebhookController.php:211-233`), e lê `$transaction->invoice_no` antes de checar se a venda existe. Conserto no lote 0 da auditoria 2026-12-22

Origem: auditoria do módulo 2026-12-22 (eixo de documentação: endpoints `order-deleted` e `order-restored` sem US).
- Controller: `WoocommerceWebhookController::orderDeleted` (L184) e `orderRestored` (L266)
- Endpoints: POST `/webhook/order-deleted/{business_id}` (`Routes/web.php:21`) e POST `/webhook/order-restored/{business_id}` (`Routes/web.php:25`)
- Excluído: a venda vai para `draft` e o estoque deveria voltar. Restaurado: se a venda existe, é atualizada pelo pedido; se não existe, nasce uma venda nova como no pedido criado

**Aceite:** só aplica com assinatura válida (`woocommerce_wh_od_secret` / `woocommerce_wh_or_secret` não vazios); pedido excluído põe a venda em `draft` e devolve ao estoque cada linha que tinha baixado; pedido excluído sem venda correspondente não quebra e não grava log falso; pedido restaurado sem venda cria uma só, com a mesma regra do pedido criado.

## Anti-padrões (NÃO fazer)

- ❌ Armazenar `consumer_secret` em plaintext — sempre `Crypt::encrypt`
- ❌ Webhook sem validação HMAC — qualquer um cria venda no business
- ❌ Sync síncrono pesado no request HTTP — usar queue
- ❌ Apagar `woocommerce_sync_logs` (audit append-only)
- ❌ Compartilhar `consumer_key`/`secret` entre businesses — cada business tem seu

## Testes existentes

15 arquivos em `Modules/Woocommerce/Tests/Feature/` (contados em 2026-12-22; recontar com `ls`): `ArchitectureTest`, `MultiTenantIsolationTest`, `ScaffoldTest`, `SmokeRoutesTest`, `Wave18/23/25/27SaturationTest`, `PainelBaselineTest`, `PainelContratoTest`, `ConfiguracaoBaselineTest`, `ConfiguracaoContratoTest`, `LogBaselineTest`, `LogContratoTest`, `EstoqueVoltaParaWooContratoTest`. Só o último declara `@covers-us` (US-WOO-007). Nenhum teste cobre os quatro webhooks.
