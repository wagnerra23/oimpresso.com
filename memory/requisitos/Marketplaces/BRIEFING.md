---
id: requisitos-marketplaces-briefing
module: Marketplaces
status: em-construcao
status_nota: "Ativado por decisão [W] em 2026-10-26 (ADR 0439). Entregue até aqui: esqueleto + schema (001), catálogo (002) e OAuth do ML sem tela (003)."
updated_at: "2026-12-28"
---

# BRIEFING — Marketplaces

## O que é

Integração do ERP com marketplaces brasileiros: o pedido feito no marketplace vira venda no
oimpresso, com NF-e e rastreio, e o estoque e os anúncios ficam sincronizados. Serve a qualquer
vertical (não é módulo de vertical). Separado do `Woocommerce`, que é loja própria.

## Estado

- **Ativado em 2026-10-26** pela [ADR 0439](../../decisions/0439-ativacao-modulo-marketplaces-mercado-livre-primeiro.md)
  (decisão [W], pela ADR 0382). Até então era wish à espera de sinal de cliente.
- **Mercado Livre primeiro.** Shopee depois do fluxo do ML completo; Amazon e Magalu mais tarde.
- **Código:** `Modules/Marketplaces` com instalação 1-clique, pacote `marketplaces_module` (desligado
  por padrão), as 5 tabelas do primeiro pedido (US-MKT-001), o catálogo (US-MKT-002) e a conexão
  da conta do Mercado Livre por OAuth, sem tela ainda (US-MKT-003, `/marketplaces/contas/mercado-livre/conectar`).
  As notificações do ML chegam em `/webhook/marketplaces/mercado-livre` e o pedido é gravado em
  `mkt_orders` (US-MKT-006). Pedido **pago** vira venda final no local escolhido na conta, com baixa
  de estoque e total conferido contra o do ML (US-MKT-007, decisões [W] 2026-10-26); a venda nasce
  "a receber" até a conciliação do Mercado Pago. Kit baixa os componentes (na NF-e sai só o kit). Pedido **cancelado** no ML
  desfaz a venda que ainda não foi enviada (estoque e título, uma vez só); enviada, com nota autorizada
  ou com dinheiro recebido, a venda fica e o pedido mostra o motivo; quem pode excluir venda (`sell.delete`) cancela à mão. Se o pedido não traz a situação do
  envio, ou traz só `ready_to_ship`, ela é consultada no ML; sem resposta, não cancela e tenta de novo; sem detalhe,
  vira pendência. Anúncio ligado a um tamanho baixa o tamanho do SKU vendido; sem reconhecer a variação, recusa o pedido. O anúncio de kit recebe quantos
  kits o componente mais escasso permite, com a chave `saldo_no_mercado_livre` ligada.
  A venda entra no processo FSM `venda_marketplace` (pago → enviado → entregue). A NF-e do pedido
  sai no "marcar como enviado" com o destinatário do faturamento do ML e o CFOP configurado, mas a
  flag está desligada e o CFOP não tem valor padrão até [W] conferir com o contador (US-MKT-009).
  A tela `/marketplaces/pedidos` (menu COMERCIAL → Marketplaces) lista os pedidos e a venda gerada,
  e é onde se escolhe o local de venda de cada conta (US-MKT-008, sem o painel lateral ainda).
  Próximas US em [SPEC.md](SPEC.md) §11.2: rastreio do envio → anúncio e estoque para o ML.

## O que depende de [W]

- Criar o aplicativo em developers.mercadolivre.com.br (client_id, client_secret, URLs de retorno
  e de notificação) e guardar no Vaultwarden.
- Conferir com o contador o mapeamento de CFOP (SPEC §5) antes de ligar a NF-e automática.
- Indicar a empresa que testa primeiro em produção.
- Cadastrar no app do ML a URL de notificação `https://oimpresso.com/webhook/marketplaces/mercado-livre`, tópico `orders_v2`.

## Regras que não mudam

- Credencial por `business_id`, cifrada; uma empresa pode ter mais de uma conta (ADR 0117).
- Webhook só com assinatura válida, gravado append-only; todo job leva `business_id`.
- Mudança de etapa da venda só pelo `ExecuteStageActionService` (ADR 0143).
- Dados do comprador em log e PR só em hash.
