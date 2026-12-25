---
id: resources-js-pages-loja-colecao-index-charter
page: /loja/colecao
component: resources/js/Pages/Loja/Colecao/Index.tsx
related_prototype: n/a — segue Relatorios/LucroAbas (abas, filtros e tabela)
related_casos: resources/js/Pages/Loja/Colecao/Index.casos.md
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_us: [US-VEST-029, US-VEST-031]
related_adrs: [93, 104, 358]
tier: B
charter_version: 1
---

# Page Charter — /loja/colecao (DRAFT)

> Chaves por empresa `colecao` (desempenho) e `remanejamento` (remanejar; recolher pede as duas). Permissões: `stock_report.view` no desempenho e `purchase.create` nas outras.
> Casos: [`Index.casos.md`](Index.casos.md).

## Mission

Mostrar o que girou e o que encalhou da coleção em cada loja, e o que vale mandar de uma loja para a outra antes de liquidar.

## Goals — Features (faz)

- Aba Desempenho: por coleção e loja, por tamanho e cor, mais vendidas e encalhadas, com atalho para a remarcação já filtrada
- Aba Remanejar: por par de lojas, o tamanho que sobra numa e falta na outra
- Aba Recolher: o saldo livre da coleção em todas as lojas para uma só
- Gera a transferência como pendente por POST /stock-transfers; dá para tirar uma peça antes

## Regras

- R1 Recebido inclui o que chegou por transferência e desconta o que saiu; vendido já desconta o devolvido; giro = vendido ÷ recebido
- R2 Receita é o que a cliente pagou, com os descontos do item e do total
- R3 Precisa quem está zerada e vendeu no período; manda quem tem mais sobra (saldo livre menos o que ela mesma vendeu)
- R4 Reservado e já em transferência nunca é sobra
- R5 Cada pessoa vê só as suas lojas; custo e margem só com `view_purchase_price`

## Non-Goals — Features (NÃO faz)

- ❌ NÃO conclui transferência: quem conclui é a lista de transferências
- ❌ NÃO muda preço: isso é da remarcação
- ❌ NÃO transfere entre empresas (CNPJ diferente)

## UX targets

- Cabe em 1280 px e no celular; tabela larga rola dentro do próprio quadro
- A sugestão é carregada depois (`Inertia::defer`), com erro e "Tentar de novo"

## Anti-hooks

- ❌ NÃO calcula valor nem estoque na tela
- ❌ NÃO grava nada ao abrir
