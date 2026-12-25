---
id: resources-js-pages-estoque-consultas-index-charter
page: /estoque/consultas
component: resources/js/Pages/Estoque/Consultas/Index.tsx
related_us: [US-ESTOQUE-011]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Estoque
related_adrs: [93, 104]
tier: B
charter_version: 1
---

# Page Charter: /estoque/consultas (DRAFT)

## Mission
Responder, sem mexer em nada, o que está acabando, o que está parado, quanto havia em qualquer dia e por onde andou cada lote.

## Goals (faz)
- Hoje: saldo, a chegar, prometido, previsto, para quantos dias dá e a situação de cada produto por filial, com giro e pedidos atrasados.
- Numa data: saldo e valor no fim do dia escolhido, com planilha para o contador.
- Rastrear lote: fornecedor, insumos, ordens, clientes e o que sobrou, atravessando fabricação e transferência.
- Conferir: saldo negativo, saldo que não fecha com o extrato e custo que pulou 5 vezes.
- Fornecedores: prazo, devolução, preço e nota dos últimos 12 meses.

## Non-Goals (não faz)
- Não grava nem corrige saldo: a correção é a contagem ou o ajuste.
- Não gera o arquivo do SPED: a planilha é a posição de estoque para o contador conferir.
- Não estima venda futura: a cobertura é a média do que saiu nos últimos 90 dias.

## Permissões e chave
`stock_report.view` abre; `view_purchase_price` mostra custo e valor, e o servidor não manda o número a quem não pode. Só as filiais do usuário. Desligada por empresa: regra `consultas_de_estoque` (`php artisan suprimentos:regras`).
