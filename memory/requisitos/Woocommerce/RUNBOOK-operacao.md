---
slug: woocommerce-runbook-operacao
title: "Woocommerce — Runbook de operação (saúde, reinício, segredos, fila, agendamento, webhooks)"
type: runbook
module: Woocommerce
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - '0093-multi-tenant-isolation-tier-0'
  - '0062-separacao-runtime-hostinger-ct100'
---

# Woocommerce — Runbook de operação

> Para quem vai **ligar ou manter** a loja WooCommerce de uma empresa. Os RUNBOOKs de tela
> ([painel](RUNBOOK-painel.md), [configuração](RUNBOOK-configuracao.md), [log](RUNBOOK-log.md))
> cobrem a migração de cada tela. Este cobre a operação. Fatos lidos no código de `origin/main`
> `3fd5961` em 2026-12-22, com arquivo:linha para conferir.
>
> **Antes de ligar a loja de um cliente:** a auditoria de 2026-12-22 achou três defeitos de webhook
> (assinatura forjável com segredo vazio, pedido duplicado e estoque do pedido excluído). Eles estão
> sendo consertados no lote 0. Até esse conserto estar no `main`, não ligue webhook de cliente real.

## 1. Saúde: `woocommerce:health`

```bash
php artisan woocommerce:health --business-id=N
php artisan woocommerce:health --business-id=N --detail
```

`Modules/Woocommerce/Console/Commands/WoocommerceHealthCommand.php`. Não chama a API da loja, então
não gasta nada. Faz quatro checagens:

1. a tabela `woocommerce_sync_logs` responde;
2. o container resolve os três Services do módulo;
3. a empresa tem credenciais em `business.woocommerce_*` (sem elas, só avisa);
4. a última sincronização tem menos de 7 dias (`SYNC_STALE_DAYS`) ou nunca aconteceu.

| Saída | Significa |
|---|---|
| `0` | saudável |
| `1` | degradado: falta configuração ou a sincronização está velha |
| `2` | erro: banco ou container falhou, falta `--business-id` ou a empresa não existe |

`--business-id` é obrigatório (Tier 0, ADR 0093). Use `--detail`, nunca `--verbose`, que é reservado
pelo Symfony.

## 2. Reiniciar categorias e produtos

Painel → **Reiniciar categorias** / **Reiniciar produtos** (rotas `GET /woocommerce/reset-categories`
e `/woocommerce/reset-products`), ou o mesmo botão na tela React.
`Modules/Woocommerce/Services/WoocommerceResetService.php`.

O reinício **não apaga nada na loja nem no cadastro do oimpresso**. Ele só zera os vínculos:

- categorias: `woocommerce_cat_id` → `null`;
- produtos: `woocommerce_product_id` e `woocommerce_media_id` nos produtos, `woocommerce_variation_id`
  nas variações, `woocommerce_attr_id` nos modelos de variação, `woocommerce_media_id` nas mídias;
- grava uma linha de log do reinício em `woocommerce_sync_logs`.

**Risco:** sem o vínculo, o próximo sync trata tudo como novo e **cria de novo na loja**. Se os itens
antigos ainda estão lá, a loja fica com produtos e categorias duplicados. Use quando a loja foi
esvaziada ou trocada, não para "consertar" um sync.

## 3. Trocar a credencial e os segredos de webhook

Onde fica cada valor (texto puro, sem `Crypt`, que é a decisão B7 pendente com [W]):

| Valor | Onde |
|---|---|
| URL da loja, consumer key, consumer secret | JSON em `business.woocommerce_api_settings` |
| Segredo de cada webhook | colunas `business.woocommerce_wh_oc_secret` (criado), `_ou_` (atualizado), `_od_` (excluído), `_or_` (restaurado) |

Passo a passo:

1. Na loja (WooCommerce → Configurações → Avançado → REST API), gere uma chave nova com permissão de leitura e escrita.
2. No oimpresso, abra Configuração e cole a key e o secret. O save **não testa** a credencial, então rode um sync manual de categorias logo depois e confira o log.
3. Para trocar o segredo de um webhook, mude o segredo **nos dois lados**: no webhook da loja (§6) e no campo correspondente do oimpresso. Enquanto os dois diferem, a assinatura não confere e o pedido é descartado (só fica uma linha de log `signature mismatch`; a loja recebe 200 e não reenvia).
4. Revogue a chave antiga na loja.

Pegadinhas:

- **Tela clássica (Blade):** campo de segredo enviado vazio **apaga** o segredo (`WoocommerceController.php:439-442`). Na tela React, campo vazio mantém o valor guardado (marcador `manter_segredos`).
- **Nunca deixe segredo de webhook vazio** com o webhook ligado na loja: com segredo vazio a assinatura é calculada com chave vazia e qualquer um que saiba o `business_id` monta uma válida (`WoocommerceWebhookController.php:342-354`; conserto no lote 0).

## 4. Fila: o estoque que volta para a loja

Quando o estoque de um produto simples ligado à loja muda, o listener
`Listeners/EstoqueMudouParaWoo.php:41-42` agenda `EnviarEstoqueWooJob` com 1 minuto de atraso. O job
é único por produto por 600 s (`uniqueFor`), tenta 3 vezes com espera progressiva e não declara fila,
então vai para a fila `default` da conexão `database` (US-WOO-007).

**Quem processa:** o worker de backlog, agendado no `app/Console/Kernel.php:1588`
(`queue:work database --queue=nfe,default,...`, a cada minuto, `--max-time=55`, só em `live`). Ele
**só existe se `QUEUE_BACKLOG_WORKER_ENABLED=true`** no `.env` (`config/queue.php:123`, padrão
`false`). Com a flag desligada, o job fica parado na tabela `jobs` e o estoque nunca chega à loja.
Ligar a flag é decisão de [W] e tem sequência própria, descrita no comentário do Kernel: purgar o
backlog antigo antes (`jobs:purge-represados`, dry-run aprovado), porque o worker processa todas as
filas da lista, não só a do Woocommerce.

Conferir: `SELECT queue, COUNT(*) FROM jobs GROUP BY queue;` e `failed_jobs` com
`EnviarEstoqueWooJob` no payload.

## 5. Agendamento: sync 2×/dia por empresa

`Providers/WoocommerceServiceProvider.php:191-192`. Não está no `Kernel.php`. Para cada empresa com
`woocommerce_api_settings` preenchido **e** `enable_auto_sync` marcado, o provider agenda:

- `pos:WoocommerceSyncProducts {business_id}` às 01h e às 13h;
- `pos:WooCommerceSyncOrder {business_id}` às 01h e às 13h.

Só agenda com `APP_ENV=live` e o módulo instalado. A lista de empresas é lida quando a aplicação
sobe, então empresa que liga o sync automático entra no próximo ciclo do `schedule:run`. Para
conferir: `php artisan schedule:list | grep -i woo`.

Para parar a loja que não é mais usada sem entrar na empresa:
`php artisan woocommerce:sync-automatico {business_id}` mostra o estado e, com `--desligar`, desliga.
Endereço, chaves e segredos ficam guardados; para religar, use a tela de configuração da empresa. Os
webhooks não dependem deste interruptor: param quando são removidos na loja.

O sync de pedidos pelo cron **deduplica**: pedido que já tem venda com aquele `woocommerce_order_id`
é atualizado, não criado de novo (`WoocommerceUtil.php:879-890`). O webhook de pedido criado ainda **não** deduplica (lote 0).

## 6. Cadastrar os webhooks na loja

Na loja: WooCommerce → Configurações → Avançado → Webhooks → **Adicionar webhook**, quatro vezes:

| Tópico na Woo | URL de entrega | Segredo no oimpresso |
|---|---|---|
| Pedido criado | `https://<domínio do oimpresso>/webhook/order-created/{business_id}` | `woocommerce_wh_oc_secret` |
| Pedido atualizado | `https://<domínio do oimpresso>/webhook/order-updated/{business_id}` | `woocommerce_wh_ou_secret` |
| Pedido excluído | `https://<domínio do oimpresso>/webhook/order-deleted/{business_id}` | `woocommerce_wh_od_secret` |
| Pedido restaurado | `https://<domínio do oimpresso>/webhook/order-restored/{business_id}` | `woocommerce_wh_or_secret` |

- Rotas em `Modules/Woocommerce/Routes/web.php:13-25`, **sem** prefixo `/woocommerce`, com limite de 200 requisições por minuto por IP. O `/webhook/*` está fora do CSRF (`app/Http/Middleware/VerifyCsrfToken.php:20`).
- Status: **Ativo**. Versão da API: **WP REST API v3**. O segredo pode ser qualquer texto longo e aleatório, desde que seja o mesmo nos dois lados.
- A tela de configuração mostra a URL de entrega pronta, com o `business_id` da empresa (`partials/webhook_settings.blade.php`).
- Teste: crie um pedido de teste na loja e confira o log de sincronização (operação `created`). Se nada aparecer, procure `Woocommerce webhook signature mismatch` no `laravel.log`.

## 7. Onde olhar quando algo dá errado

| Sintoma | Olhar |
|---|---|
| Pedido não virou venda | `laravel.log`: `signature mismatch` (segredo diferente) ou `[woocommerce.webhook.order_created] exception` |
| Venda duplicada | dois webhooks entregues para o mesmo pedido (sem deduplicação até o lote 0) |
| Estoque não chegou à loja | §4: `QUEUE_BACKLOG_WORKER_ENABLED`, tabela `jobs`, `failed_jobs`; produto variável ainda não volta sozinho |
| Sync parou | `woocommerce:health` (checagem 4) e §5 (`enable_auto_sync`, `APP_ENV`) |
| Produtos duplicados na loja | reinício (§2) feito com a loja ainda cheia |

## Histórico

- **2026-12-22** — criado na auditoria do módulo (lote 4.3), a partir do código de `origin/main` `3fd5961`. Nada foi rodado em produção para escrevê-lo.
