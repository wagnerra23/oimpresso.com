---
id: resources-js-pages-loja-minimomaximo-index-charter
page: /loja/minimo-maximo
component: resources/js/Pages/Loja/MinimoMaximo/Index.tsx
related_prototype: n/a — segue Relatorios/LucroAbas (abas, filtros e tabela)
related_casos: resources/js/Pages/Loja/MinimoMaximo/Index.casos.md
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Vestuario
related_us: [US-VEST-029, US-VEST-031]
related_adrs: [93, 104, 358]
tier: B
charter_version: 1
---

# Page Charter — /loja/minimo-maximo (DRAFT)

> Chave por empresa `minimo_maximo`. Permissão `purchase.create`; a requisição pede `purchase_requisition.create`.
> Casos: [`Index.casos.md`](Index.casos.md).

## Mission

Dizer quanto cada loja deve ter de cada tamanho e cor e repor o que falta, transferindo ou comprando.

## Goals — Features (faz)

- Definir em grade: tamanho e cor nas linhas, lojas nas colunas, com o saldo e a venda de 30 dias ao lado
- Repetir a linha em todos os tamanhos
- Repor da loja com mais sobra, de uma loja escolhida (o centro) ou só comprando
- Gera transferência pendente (POST /stock-transfers) e requisição de compra (POST /purchase-requisition)

## Regras

- R1 Repõe quando saldo − reservado + o que já vem é menor ou igual ao mínimo, até o máximo
- R2 O que já vem conta transferência, compra, pedido e requisição em aberto
- R3 Quem manda fica com o máximo dela; o centro fica com o mínimo; sem regra, fica com o que vende em 30 dias
- R4 Vazio nos dois: a loja não entra na reposição daquele tamanho

## Non-Goals — Features (NÃO faz)

- ❌ NÃO troca o estoque mínimo do produto (`alert_quantity`), que segue valendo para o aviso e o pedido automático
- ❌ NÃO faz pedido ao fornecedor: só a requisição
- ❌ NÃO sugere os números de mínimo e máximo

## UX targets

- Cabe em 1280 px e no celular; tabela larga rola dentro do próprio quadro
- A sugestão é carregada depois (`Inertia::defer`), com erro e "Tentar de novo"

## Anti-hooks

- ❌ NÃO grava a grade pela metade: uma célula ruim recusa o pedido inteiro
- ❌ NÃO mostra loja que não é da pessoa
