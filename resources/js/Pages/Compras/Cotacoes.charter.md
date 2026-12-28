---
id: resources-js-pages-compras-cotacoes-charter
page: /compras/cotacoes
component: resources/js/Pages/Compras/Cotacoes.tsx
related_prototype: n/a (herda PT-01 Lista; sem desenho próprio no protótipo)
related_us: [US-COM-036]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Compras
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter: /compras/cotacoes (DRAFT)

## Mission
Comparar o que cada fornecedor cobra, com prazo e frete, e gerar o pedido de quem ganhou.

## Goals (faz)
- Abrir cotação com produtos escolhidos ou com os de uma requisição.
- Digitar a resposta de cada fornecedor: preço e prazo por item, e o frete.
- Marcar o melhor de cada item, deixar trocar e somar cada pedido com o frete.
- Avisar quando comprar tudo de um só sai mais barato que dividir.
- Mostrar o que já foi pago pelo produto, por fornecedor.

## Non-Goals (não faz)
- Não move estoque nem gera conta a pagar.
- Não envia mensagem ao fornecedor.

## Permissões e chave
`purchase_order.view_all` vê; `purchase_order.create` cota e gera pedido, nas filiais do usuário. Desligada por empresa: regra `cotacao_de_compra`.
