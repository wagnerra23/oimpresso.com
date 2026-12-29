---
id: requisitos-woocommerce-briefing
module: Woocommerce
status: parcial
updated_at: "2026-12-28"
---

# BRIEFING — Modules/Woocommerce

> **Estado:** 🟡 código completo herdado do UltimatePOS + 3 telas React prontas atrás da flag `useV2WoocommercePainel` (desligada) · nenhum cliente com loja ligada em produção · consertos de webhook em curso (auditoria 2026-12-22) | **Atualizado:** 2026-12-22 | **Owner:** sem owner ativo
>
> ❓ **Pergunta aberta para [W] (B8 da auditoria 2026-12-22):** qual é o status deste módulo e se ele recebe investimento agora. A frase "não investir até surgir cliente piloto" (revisão de 2026-08-01) **saiu**, porque não vale para trabalho que [W] pede ([ADR 0382](../../decisions/0382-remove-trava-de-sinal-para-trabalho-dirigido-por-w.md)) e porque [W] já pediu: migrar as telas para React (decisão de 2026-10-07, [RUNBOOK-painel](RUNBOOK-painel.md)) e liberar a migração (2026-10-27, [SCOPE](SCOPE.md)). Este documento descreve o estado e não decide a resposta.

> **Portas canônicas:** [`SCOPE.md`](SCOPE.md) (fronteira e dono) · [`SUPERFICIE.md`](SUPERFICIE.md) (índice de código gerado por `module-surface.mjs`) · [`SPEC.md`](SPEC.md) (US e status) · [`RUNBOOK-painel.md`](RUNBOOK-painel.md) · [`RUNBOOK-configuracao.md`](RUNBOOK-configuracao.md) · [`RUNBOOK-log.md`](RUNBOOK-log.md). Não recopie aqui a lista de arquivos; consulte a porta.

## O que é

Integração entre o oimpresso e uma loja WooCommerce (WordPress + plugin WC) pela REST API v3. Cada tipo de dado anda num sentido só:
- **Do oimpresso para a loja:** produtos, variações, categorias e mídia (sync manual ou 2×/dia), e o estoque do produto simples, que vai sozinho quando muda (US-WOO-007, parcial).
- **Da loja para o oimpresso:** pedidos. Chegam por webhook (criado, atualizado, excluído, restaurado) e pelo sync de pedidos (manual ou 2×/dia), e viram venda no núcleo.
- **Não existe sentido inverso** para catálogo nem para estoque: mudar produto ou estoque na loja não muda nada no oimpresso. Por isso "bidirecional" ([ADR 0013](../../decisions/0013-ecossistema-modulos-inventario.md)) e "unidirecional" ([CHANGELOG](CHANGELOG.md)) estão os dois incompletos: o catálogo é unidirecional para a loja, e o pedido é unidirecional para o oimpresso.

Herdado do UltimatePOS v6: pacote `automattic/woocommerce`, controllers e telas Blade.

## Por que existe

WooCommerce é a plataforma de e-commerce mais usada pelas PMEs brasileiras que já têm WordPress. Com o módulo, o oimpresso atende esse lojista sem que ele troque de site.

**Hoje:** nenhum cliente piloto roda o sync em produção. A ROTA LIVRE não usa. Se a flag do painel React está ligada para algum negócio não foi medido.

## Capacidades hoje (o que o código faz em `origin/main`, 2026-12-22)

- 🟡 **Configurar a API** (URL + consumer key/secret + segredos dos 4 webhooks). Os valores ficam **em texto puro**: o JSON da coluna `business.woocommerce_api_settings` e as colunas `woocommerce_wh_*_secret`. Não há `Crypt` no módulo. O save não testa a credencial. Cifrar é a decisão B7, pendente com [W]
- ✅ Sync de produtos e variações, com `disable_woocommerce_sync` por produto
- 🟡 Sync de categorias. **Imposto não sincroniza:** existe só o mapa manual imposto do oimpresso ↔ taxa da Woo
- ✅ Log de sincronização com detalhe por rodada
- ✅ **Cliente da API** (lote 2.1, #13589): verifica o SSL, espera até 30 s e faz até 3 tentativas para 429/5xx/erro de rede (POST só repete o 429, para não duplicar lote). A loja fora do ar vira erro no sync em vez de lista vazia
- ✅ Webhook de pedido atualizado ou restaurado **sem id do pedido** devolve 200 e não consulta nem grava (antes pegava a primeira venda que não veio da loja). Lote 2.1, #13589
- ✅ **Webhook que falha não perde o pedido** (lote 2.2, decisão [W] 2026-12-28): responde 200 (o WooCommerce não reenvia e desliga o webhook depois de 5 erros) e guarda o pedido em `woocommerce_skipped_orders`, que o próximo sync processa mesmo antes do corte e tira da lista quando dá certo. Pedido da lista que falha de novo é desfeito sozinho e não trava o sync. O log do webhook guarda só ids e tamanho do corpo
- 🟡 Webhook de pedido criado vira venda, mas não deduplica: a reentrega da Woo cria venda e baixa estoque de novo (o cron deduplica). Conserto no lote 0
- 🟡 Webhook de pedido atualizado ajusta venda e estoque pela troca de status. Cancelado e reembolsado **viram rascunho**: não há devolução no oimpresso e o pagamento fica `paid`
- 🔴 Webhook de pedido excluído põe a venda em rascunho, mas **não devolve o estoque** (US-WOO-009). Conserto no lote 0
- 🔴 **Assinatura HMAC dos webhooks:** é conferida, mas com segredo vazio ela é calculada com chave vazia e qualquer um que saiba o `business_id` a forja. Assinatura errada só loga e devolve 200. Conserto no lote 0
- 🟡 **Valor da venda vinda da loja:** `total_before_tax` = total do pedido na Woo, `tax` = 0, venda final nasce paga (`WoocommerceUtil.php:973-976`). Qual valor vale é a decisão B1, pendente com [W]
- ✅ Sync agendado 2×/dia (01h e 13h), por empresa com sync automático ligado (`WoocommerceServiceProvider`, `twiceDaily(1, 13)`). O agendamento duplicado foi corrigido no #7075. Sem sobreposição (`withoutOverlapping(120)`) e a consulta das empresas só roda no `artisan schedule:*`, não em todo request (lote 2.3, #13590)
- 🟢 Estoque do ERP → loja automático para **produto simples** (US-WOO-007 parcial, 2026-10-26): um envio por produto a cada rajada, por job na fila. Produto variável ainda só pelo sync manual
- ✅ Saúde: `php artisan woocommerce:health --business-id=N [--detail]`, agendado todo dia às 06:45 por empresa com sync automático e gravado no log `[woocommerce.health]`. Lê as credenciais do JSON `woocommerce_api_settings` (antes acusava "ausentes" sempre). Lote 2.3, #13590
- ✅ Permissões Spatie (`add_woocommerce_permissions`) e notificação `SyncOrdersNotification` ao fim do sync
- ✅ Multi-tenant por `business_id`

## Telas

| Tela | Blade (servindo hoje) | React (atrás da flag `useV2WoocommercePainel`, OFF) |
|---|---|---|
| Painel `/woocommerce` | `woocommerce/index.blade.php` | `Pages/Woocommerce/Painel/Index.tsx`, com sincronizar, reiniciar e mapa de impostos em React (#9284, #10036, #10056) |
| Configuração `/woocommerce/api-settings` | `woocommerce/api_settings.blade.php` | `Pages/Woocommerce/Configuracao/Index.tsx` (#9352) |
| Log `/woocommerce/view-sync-log` | `woocommerce/sync_log.blade.php` | `Pages/Woocommerce/Log/Index.tsx` (#9352) |

Cada tela React tem charter e `casos.md` ao lado, e a pasta é `Modules/Woocommerce/Resources/js/Pages/Woocommerce/`. Ligar a flag é toggle no GrowthBook (`flag:set --biz=1`), não deploy. O smoke em biz=1 do DoD dos três RUNBOOKs ainda está em aberto (F4/F5 do MWART, com [W]).

## Diferencial vs concorrentes

- Vs Bling/Tiny: também integram com Woo, mas por app de marketplace pago. O oimpresso traz nativo
- Vs SaaS específico (LWS Loja, Wbuy): o oimpresso integra como módulo do próprio ERP, sem assinatura adicional
- Vs sync manual por CSV: o pedido chega por webhook

## Gaps reconhecidos

- 🔴 Webhook forjável com segredo vazio, pedido duplicado pelo webhook e estoque do pedido excluído (lote 0 da auditoria 2026-12-22)
- 🟡 Credenciais e segredos em texto puro (B7)
- 🟡 Valor e imposto da venda vinda da loja sem regra escrita (B1)
- 🟡 Sobreposição com `Modules/Marketplaces`, onde pedido de loja externa também vira venda, com garantias mais fortes (ver [SCOPE](SCOPE.md) e [ADR 0443](../../decisions/0443-nuvemshop-entra-no-marketplaces-como-driver.md); decisão B3)
- 🟡 Não testado contra WooCommerce 8.x/9.x (escrito para 3.x–6.x; US-WOO-008)
- 🟡 Estoque de produto variável não volta sozinho para a loja (resto da US-WOO-007)
- 🟡 Sem sync de cupons
- 🟡 Sem sync inverso de estoque (loja → oimpresso): só o pedido vira venda
- 🟡 Telas React prontas e desligadas: ligar é a decisão B2, pendente com [W]
- 🟡 Sem painel de vendas da loja (receita, conversão): fica na própria Woo

## Estado de testes

**15 arquivos** em `Modules/Woocommerce/Tests/Feature/` (contados em 2026-12-22; a contagem viva está na porta gerada [`SUPERFICIE.md`](SUPERFICIE.md) §Testes): `ArchitectureTest`, `MultiTenantIsolationTest`, `ScaffoldTest`, `SmokeRoutesTest`, `Wave18/23/25/27SaturationTest`, `PainelBaselineTest`, `PainelContratoTest`, `ConfiguracaoBaselineTest`, `ConfiguracaoContratoTest`, `LogBaselineTest`, `LogContratoTest`, `EstoqueVoltaParaWooContratoTest`. As telas e o estoque de volta rodam na lane `acessos-pest.yml`. **Nenhum teste cobre os quatro webhooks**, e só o de estoque declara `@covers-us`.

## Decisões relacionadas

- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0
- [ADR 0011](../../decisions/0011-alinhamento-padrao-jana.md) — Padrão modular
- [ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) — MWART, o caminho das telas React
- [ADR 0382](../../decisions/0382-remove-trava-de-sinal-para-trabalho-dirigido-por-w.md) — a trava de sinal da [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md) não vale para trabalho que [W] pede
- [ADR 0443](../../decisions/0443-nuvemshop-entra-no-marketplaces-como-driver.md) — Nuvemshop foi para o Marketplaces, não para o Woocommerce

## Próximo passo

Depende das decisões pendentes com [W] (auditoria 2026-12-22): **B8** (status e investimento deste módulo), **B1** (valor da venda), **B2** (ligar as telas React), **B3** (convergir com o Marketplaces) e **B7** (cifrar as credenciais). Independe delas e já está em curso: os consertos de webhook do lote 0. Antes de ligar a loja de um cliente:
1. Smoke contra Woo 9.x atual (US-WOO-008)
2. Re-validar o HMAC com payloads atuais, depois do lote 0
3. Ativar com cliente real em biz ≥ 10 (nunca biz=1/4 em produção)
