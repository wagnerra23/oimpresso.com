---
module: Woocommerce
purpose: "Canal de venda WooCommerce: espelha o catálogo do oimpresso na loja WordPress (produtos, variações, categorias, tax rates, mídia) e converte pedido recebido por webhook em venda (transaction) no núcleo. Subordinado ao hub Vendas; não é loja nem gateway."
migracao_ui: "liberado — decisao [W] 2026-10-27 ('pode destravar todos os outros vou fazer todos'); cada tela segue o MWART da ADR 0104"
contains:
  - "DataController"
  - "InstallController"
  - "WoocommerceController"
  - "WoocommerceWebhookController"
not_contains:
  - "Conhecimento canônico (ADRs, sessions) → Modules/KB"
  - "Tasks Jira-style → Modules/Forja"
  - "MCP server admin → Modules/Forja"
  - "Marketplace (Mercado Livre, Shopee, Amazon, Magalu) e loja externa que não é WordPress/WooCommerce, como a Nuvemshop → Modules/Marketplaces (ADR 0443)"
trust_required: L3
owner: wagner
permission_prefix: woocommerce.*
charter_adr: 0080
related_adrs:
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
  - 0104-processo-mwart-canonico-unico-caminho
  - 0443-nuvemshop-entra-no-marketplaces-como-driver
url_prefixes:
  - /woocommerce/*
  - /webhook/* (order created · updated · deleted · restored)
drift_alerts:
  - "Sobreposição com Modules/Marketplaces (auditoria 2026-12-22): 'pedido de loja externa vira venda' e 'estoque do ERP vai para a loja' existem nos dois módulos, com garantias diferentes. O Marketplaces tem conta por loja, credencial cifrada, log de webhook append-only, conferência do total por dois caminhos antes de criar a venda e processo FSM venda_marketplace (ADR 0443). O Woocommerce grava credencial em texto puro, não deduplica o webhook e cria a venda direto, sem FSM. A fronteira hoje é só a plataforma: loja WordPress/WooCommerce fica aqui, qualquer outra loja vai para o Marketplaces (Marketplaces/SCOPE.md not_contains). Convergir ou manter os dois é a decisão B3, pendente com [W]; até lá, segundo canal de loja não entra aqui."
---

# Modules/Woocommerce

## Missão

Integração POS ↔ WooCommerce: o catálogo e o estoque vão do oimpresso para a loja WordPress, e o pedido da loja vem para o oimpresso como venda.

> **Fronteira com `Modules/Marketplaces` (registrada em 2026-12-22).** Os dois módulos fazem
> "pedido de loja externa → venda". O critério que separa hoje é só a **plataforma**: loja
> WordPress/WooCommerce fica aqui; marketplace e qualquer outra loja própria, como a Nuvemshop,
> vão para o Marketplaces ([ADR 0443](../../decisions/0443-nuvemshop-entra-no-marketplaces-como-driver.md),
> [`Marketplaces/SCOPE.md`](../Marketplaces/SCOPE.md) `not_contains`). As garantias são diferentes
> (ver `drift_alerts`). Se o Woocommerce converge para o modelo do Marketplaces é a decisão B3 de
> [W], que ainda não foi tomada.

> **DECISAO 2026-10-27 [W] — `migracao_ui` sai de `bloqueado-escopo` para `liberado`.**
> Textual, no pedido de migração das áreas restantes: *"pode destravar todos os outros vou fazer
> todos"*. Até esta data o campo dizia `bloqueado-escopo — aguarda decisao [W]; ver proibicoes e o
> SCOPE deste modulo` (fato datado, preservado aqui). A liberação vale para as 4 telas que o censo
> (`blade-migration-census.mjs`) lista no escopo: painel (`/`), configuração (`/api-settings`), log
> de sincronização (`/view-sync-log`) e detalhe do log (`/get-log-details/{id}`). Webhooks de
> pedido (`/webhook/*`) não são tela e ficam fora. Cada tela segue o MWART da ADR 0104.

## Trust level

**L3** — ver [TRUST-TIERS.md](../../governance/TRUST-TIERS.md).

## Quando NÃO é tocado

Ver `not_contains[]` no frontmatter. Em dúvida, consulte
[ARCHITECTURE.md](../../governance/ARCHITECTURE.md).

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Gerado em batch via Fase 3.4 do ADR 0079.
- **v1.1.0** (2026-10-27) — `migracao_ui` liberado por decisão [W] ("pode destravar todos os outros vou fazer todos").
- **v1.2.0** (2026-12-22) — fronteira com `Modules/Marketplaces` em `not_contains` + `drift_alerts` (auditoria do módulo, lote 4.2); sem decisão de convergência (B3 [W]).
