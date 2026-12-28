---
slug: marketplaces-runbook-pedidos
title: "Marketplaces — Runbook da tela Pedidos"
type: runbook
module: Marketplaces
tela: Marketplaces/Pedidos
owner: W
status: rascunho
last_validated: "2026-10-26"
related_adrs:
  - '0439-ativacao-modulo-marketplaces-mercado-livre-primeiro'
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
  - '0358-doutrina-de-teste-tenant-98-supersede-0101'
---

# RUNBOOK — Pedidos dos marketplaces (`/marketplaces/pedidos`)

> **Tipo:** runbook reproduzível · F1 PLAN do MWART ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) para tela **nova** (não há Blade a migrar).
> **Fonte de design:** o protótipo versionado [`prototipo-ui/cowork/Wagner/marketplaces-pedidos-page.jsx`](../../../prototipo-ui/cowork/Wagner/marketplaces-pedidos-page.jsx) (27/10/2026, [ADR 0443](../../decisions/0443-nuvemshop-entra-no-marketplaces-como-driver.md) fatia e), fonte pela [ADR 0438](../../decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md). A primeira versão da tela (26/10) nasceu do Padrão de Tela **PT-01 Lista** via `criar-tela.mjs`, quando ainda não havia protótipo; o charter aponta para o protótipo desde 2026-12-22.
> **US:** US-MKT-008 ([SPEC](SPEC.md)) · decisões [W] 2026-10-26 (local escolhido na conta).

## Estado final esperado

`GET /marketplaces/pedidos` (`PedidosController::index`) responde Inertia `Marketplaces/Pedidos` para empresa com o pacote
`marketplaces_module` e usuário com `marketplaces.access`. Sem pacote ou sem permissão: 403. O item "Marketplaces"
aparece no grupo COMERCIAL do sidebar pela mesma regra (`MarketplacesAcesso`).

## 1. Objetivo

Ver os pedidos que chegaram do Mercado Livre e se já viraram venda, e escolher em que local de venda cada conta
conectada joga as vendas — sem local escolhido, o pedido não vira venda.

## 2. Pré-condições

- Módulo `Marketplaces` instalado; pacote `marketplaces_module` ligado para a empresa no superadmin.
- Permissões `marketplaces.access` (ver) e `marketplaces.account.connect` (conectar conta e escolher local).
- App do Mercado Livre configurado no `.env` para o botão "Conectar Mercado Livre" funcionar (sem ele, a rota avisa e volta).

## 3. Passo-a-passo

1. Carimbo do PT-01: `node scripts/governance/criar-tela.mjs Marketplaces/Pedidos PT-01 --sem-prototipo "..." --rota marketplaces/pedidos`.
2. Backend: `PedidosController::index` (props `contas`, `locais` e `pedidos` deferidas) e `definirLocal` (PATCH, só local e conta da empresa).
3. Rotas em `Modules/Marketplaces/Routes/web.php` atrás de `MarketplacesLiberado`; menu em `DataController::modifyAdminMenu`.
4. Página `resources/js/Pages/Marketplaces/Pedidos.tsx`: contas no topo, filtros (número, com/sem venda), DataTable de pedidos.
5. Contrato: `Pedidos.casos.md` (UC-PEDIDO-00..04) citado por `Modules/Marketplaces/Tests/Feature/MarketplacesPedidosTelaContratoTest.php`.

## 4–8. Tokens · estados · responsividade · atalhos · contrato

- Só componentes do DS (`PageHeader`, `shared/DataTable`, `Badge`, `Button`, `Input`, `Skeleton`); sem cor crua.
- Estados: carregando (Skeleton por bloco deferido), vazio (sem conta / sem pedido), conta sem local (aviso na própria linha).
- Cabe em 1280 px; a linha da conta quebra em duas no estreito.
- Contrato de tela em `governance/design/contracts/marketplaces-pedidos.contract.json` (copy literal é decisão [W]).

## 9. DoD checklist

- [ ] Pest de contrato verde na lane verticais-pest (98 × 99).
- [ ] CI visual verde.
- [ ] Screenshot da tela em produção depois do deploy.
- [ ] [W] aprova o screenshot → charter sai de `draft`.

## 10. Pegadinhas

- O `select` de local grava na hora (PATCH com `only: ['contas']`); usuário sem `marketplaces.account.connect` vê o select desabilitado e o servidor recusa com 403.
- O motivo da pendência (`mkt_orders.falha_motivo`) aparece embaixo da venda (UC-PEDIDO-08). Só guarda a última: uma etapa que falha depois troca o texto. Pedido esperando pagamento não é pendência e só fica no log.
- Pedido cancelado no ML com venda já enviada, nota autorizada ou dinheiro recebido não é desfeito sozinho. Resolva pela venda (cancelar ou devolver); cancelar pede a permissão de excluir venda (`sell.delete`, que o administrador já tem) ou o papel de gerente de marketplace; a pendência some no próximo aviso do ML para aquele pedido.
- Motivo "situação do envio não é conhecida": o ML devolveu um status fora da lista do `CancelarVendaDoPedido`. Confira o envio lá; `ready_to_ship` sozinho cai aqui de propósito (não diz se o pacote já foi coletado); se for status novo, acrescente à lista `ENVIO_SAIU` com teste.
- Motivo "vendeu uma variação que não dá para reconhecer": o anúncio tem variações no ML e está ligado a um tamanho só, e o SKU vendido não é de nenhuma variação do produto. Preencha no anúncio o SKU de cada variação igual ao do cadastro; o pedido entra no próximo aviso do ML.
- Motivo "não deu para consultar se a mercadoria já saiu": a consulta `GET /shipments/{id}` falhou. O job tenta até 3 vezes; se o motivo continuar, confira a conexão da conta e resolva pela venda.

## 11. ADR de origem

[ADR 0439](../../decisions/0439-ativacao-modulo-marketplaces-mercado-livre-primeiro.md).
