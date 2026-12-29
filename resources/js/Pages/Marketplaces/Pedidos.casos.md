---
casos: Marketplaces/Pedidos — carimbado do Padrão de Tela
irmaos: Pedidos.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-29"
---

# Casos de Uso & Aceite — Marketplaces/Pedidos

> Nascido de `criar-tela.mjs`. **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão. Os UCs são citados pelo Pest de contrato `MarketplacesPedidosTelaContratoTest`.

---

## UC-PEDIDO-00 · Chego na tela pelo menu, sem digitar URL
- **Persona:** Larissa — abre o sistema e encontra a tela pelo sidebar.
- **Aceite:** Dado usuário com a permission `marketplaces.access` · Quando abre o sistema ·
  Então o item "Marketplaces" existe no sidebar e leva a `/marketplaces/pedidos`; sem o pacote, o item some.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.
- **Regressão que defende:** a tela responder 200 e ninguém alcançar — `modifyAdminMenu()`
  no-op passa por todo gate de código, porque um método vazio é sintaticamente perfeito.
- **Status: ⬜**

---

## UC-PEDIDO-01 · Vejo os pedidos da minha empresa e quais já viraram venda
- **Persona:** dona da loja que vende no Mercado Livre (US-MKT-008).
- **Aceite:** Dado pedidos do marketplace na empresa 98 e na 99 · Quando a usuária da 98 abre `/marketplaces/pedidos` ·
  Então a lista traz só os pedidos da 98, com número, situação, total e o id da venda quando já virou venda.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.
- **Regressão que defende:** pedido de outra empresa aparecer na lista (ADR 0093).
- **Status: ⬜**

---

## UC-PEDIDO-02 · Filtro os pedidos que ainda não viraram venda
- **Aceite:** Dado um pedido com venda e outro sem · Quando filtro "Ainda sem venda" · Então só o sem venda aparece; com "Com venda", só o outro.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.
- **Status: ⬜**

---

## UC-PEDIDO-03 · Escolho o local de venda da conta conectada
- **Persona:** quem tem `marketplaces.account.connect` (decisão [W] 2026-10-26: "escolhido ao conectar a conta").
- **Aceite:** Dado uma conta da empresa sem local · Quando escolho um local da empresa · Então a conta passa a ter esse local;
  local de outra empresa é recusado (422) e conta de outra empresa não é encontrada (404); sem a permissão de conectar, 403.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.
- **Regressão que defende:** venda de marketplace cair em local de outra empresa.
- **Status: ⬜**

---

## UC-PEDIDO-04 · Sem o pacote, a tela não abre
- **Aceite:** Dado a empresa sem o pacote `marketplaces_module` · Quando abro `/marketplaces/pedidos` · Então 403.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.
- **Status: ⬜**

---

## UC-PEDIDO-05 · Conecto a loja Nuvemshop da minha empresa
- **Persona:** dona da loja que vende na própria loja Nuvemshop e quer os pedidos aqui (ADR 0443, US-MKT-026).
- **Aceite:** Dado a integração ligada (`MARKETPLACES_NUVEMSHOP_ATIVO`) e usuário com `marketplaces.account.connect` · Quando conecto a loja ·
  Então volto da autorização da Nuvemshop com a loja gravada na **minha** empresa (98, nunca na 99), com o token cifrado e sem vencimento;
  reconectar a mesma loja não duplica; retorno com `state` de outra sessão não grava nada; com a integração desligada, nada sai do ERP.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesOAuthNuvemshopContratoTest.php` (todos os `it('UC-PEDIDO-05 · …')`) e, para o botão "Conectar Nuvemshop" na tela (só com a flag ligada e a permissão) e o selo "Reconectar" que leva ao conectar do canal, `MarketplacesPedidosTelaContratoTest.php`.
- **Retorno:** a autorização (Mercado Livre e Nuvemshop) volta para `/marketplaces/pedidos` com a mensagem de status, não para `/home`.
- **Regressão que defende:** loja de um cliente ligada à empresa de outro por um link de retorno forjado (ADR 0093); a conta
  Nuvemshop cair na renovação de token do Mercado Livre e virar "token expirado" sem ter vencido.
- **Status: ⬜** (roda só no CI; CT 100 fora do ar)

---

## UC-PEDIDO-06 · Vendi um kit no Mercado Livre e o estoque dos componentes baixa
- **Persona:** dona da loja que anuncia kit (US-MKT-007).
- **Aceite:** Dado o kit de 2 A + 1 B, com A = 6 e B = 5 · Quando chega um pedido pago de 2 kits · Então a venda grava o kit e as linhas dos componentes,
  A fica em 2 e B em 3, cada um casado com o lote de compra, e o aviso repetido não baixa de novo; kit sem composição, com outro kit dentro ou com
  componente de outra empresa não vira venda e o pedido fica pendente com o motivo. A NF-e do pedido sai só com o kit, pelo total do pedido e sem desconto.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidoViraVendaContratoTest.php`.
- **Regressão que defende:** kit vendido no marketplace sem baixar nada, e o componente vendido duas vezes.
- **Status: ⬜** (veredito pendente da lane verticais-pest)

---

## UC-PEDIDO-07 · O comprador cancelou no Mercado Livre e a venda se desfaz sozinha, se ainda não saiu
- **Persona:** dona da loja que vende no Mercado Livre (US-MKT-007).
- **Aceite:** Dado um pedido que já virou venda (saldo 10 → 7) · Quando o Mercado Livre avisa que foi cancelado · Então a venda vai para Cancelado pela ação
  `cancelar_pedido`, o saldo volta a 10 e o lote é liberado, uma vez só mesmo com aviso repetido; se a venda já foi enviada, tem nota autorizada ou dinheiro
  recebido, nada muda e o pedido guarda o motivo; se o pedido traz só o id do envio, ou `ready_to_ship` sem detalhe, a situação é consultada no Mercado Livre: não saiu desfaz, saiu ou
  situação desconhecida vira pendência, e consulta que falha não cancela e tenta de novo; pedido cancelado antes de virar venda não vira venda; outra empresa não cancela.
  O valor recebido aparece no motivo do pedido, nunca no log.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidoViraVendaContratoTest.php`.
- **Regressão que defende:** peça presa numa venda que não existe mais; estoque devolvido duas vezes, ou de mercadoria que está na rua.
- **Status: ⬜** (veredito pendente da lane verticais-pest)

---

## UC-PEDIDO-08 · Vejo por que o pedido está pendente
- **Aceite:** Dado um pedido com pendência gravada (não virou venda, nota não saiu ou venda não desfeita) · Quando abro a lista · Então o motivo aparece
  embaixo da venda; pedido sem pendência não mostra nada, e o motivo de outra empresa não aparece.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.
- **Regressão que defende:** pendência que só o log conhecia.
- **Status: ⬜** (veredito pendente da lane verticais-pest)

---

## UC-PEDIDO-09 · O anúncio está ligado a um tamanho, mas vendeu outro
- **Persona:** dona da loja que anuncia roupa com tamanhos (US-MKT-007).
- **Aceite:** Dado o anúncio com P e M ligado só ao P, com 5 de cada · Quando chega um pedido pago de 2 M · Então o M fica em 3 e o P em 5, e o
  cancelamento devolve o M uma vez só; se o Mercado Livre vendeu uma variação e o SKU está vazio, não é do produto ou é de outra empresa, o pedido
  não vira venda e guarda o motivo; anúncio sem variações no Mercado Livre segue valendo a ligação.
- **Teste:** `Modules/Marketplaces/Tests/Feature/MarketplacesPedidoViraVendaContratoTest.php`.
- **Regressão que defende:** baixar o P quando saiu o M: os dois saldos ficam errados.
- **Status: ⬜** (veredito pendente da lane verticais-pest)

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** abrir o pedido num painel lateral com itens, envio e histórico do FSM (US-MKT-008, drawer `OrderSheet`).

## Trilha do tempo
- 2026-10-26 · [CC] carimbado por criar-tela.mjs — trio nascido junto (charter + casos + teste). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-10-27 · UC-PEDIDO-05 (conectar a loja Nuvemshop, ADR 0443 fatia a). Fonte do caso: ADR 0443 + SPEC US-MKT-026.
- 2026-10-28 · `last_run` 2026-10-26 → 2026-10-27: a tela não mudou desde que nasceu (#9916, 2026-10-27, mesmo commit do trio); o G-6 acusava só a data do carimbo, anterior ao commit. UC-PEDIDO-01..04 relidos contra o `.tsx`.
- 2026-12-22 · UC-PEDIDO-05 ganha o botão na tela e o selo "Reconectar" com link; o retorno do OAuth passa a ser a própria tela (lote L4 da auditoria Marketplaces). Fonte: SPEC US-MKT-026 + protótipo `marketplaces-pedidos-page.jsx`.
- 2026-12-28 · UC-PEDIDO-06 (kit baixa os componentes), 07 (cancelamento no ML desfaz a venda não enviada) e 08 (motivo da pendência na lista). Fonte: SPEC US-MKT-007 + correção de estoque.
- 2026-12-28 · UC-PEDIDO-07: `ready_to_ship` sem detalhe deixa de contar como "não saiu". UC-PEDIDO-09: anúncio ligado a um tamanho baixa o tamanho vendido. Fonte: revisão de estoque do PR #13567.
- 2026-12-29 · UC-PEDIDO-07: o valor recebido deixa de ir para o log. `last_run` → 2026-12-29: os testes dos UC-PEDIDO-00 a 09 passaram na lane verticais-pest do PR #13617, com a tela atual.
